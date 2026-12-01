import { createServer as createHttpServer, type IncomingMessage, type Server, type ServerResponse } from 'node:http';
import type {
  Converted,
  Document,
  MarkdownForAgentsOptions,
  RequestVariant
} from './types.js';
import { renderDocument } from './convert.js';
import { buildLlmsFullTxt, buildLlmsTxt } from './llms.js';
import { formatSearchResults, SearchIndex } from './search.js';
import {
  canonicalUrl,
  isExcluded,
  normalizePath,
  normalizeSiteUrl,
  pathFromMarkdownRequest,
  tokenEstimate
} from './utils.js';

const DEFAULT_MAX_BYTES = 6 * 1024 * 1024;
const DEFAULT_CACHE_TTL = 12 * 60 * 60 * 1000;
const DEFAULT_CONTENT_SIGNAL = 'ai-train=yes, search=yes, ai-input=yes';

type NextFunction = (error?: unknown) => void;

function acceptQuality(accept: string, type: string): number {
  const parts = accept.split(',').map((part) => part.trim());
  let best = 0;

  for (const part of parts) {
    const [media, ...params] = part.split(';').map((value) => value.trim());
    if (media.toLowerCase() !== type) {
      continue;
    }

    let quality = 1;
    for (const param of params) {
      const match = param.match(/^q=([0-9.]+)$/i);
      if (match) {
        quality = Number(match[1]);
      }
    }

    best = Math.max(best, Number.isFinite(quality) ? quality : 0);
  }

  return best;
}

function acceptsMarkdown(req: IncomingMessage): boolean {
  const accept = String(req.headers.accept || '');
  if (!accept) {
    return false;
  }

  const markdown = acceptQuality(accept, 'text/markdown');
  const html = acceptQuality(accept, 'text/html');

  return markdown > 0 && markdown >= html;
}

export class MarkdownForAgents {
  private readonly options: MarkdownForAgentsOptions;
  private readonly siteUrl: string;
  private readonly maxBytes: number;
  private readonly cacheTtl: number;
  private documents: Document[] | null = null;
  private byPath = new Map<string, Document>();
  private searchIndex: SearchIndex | null = null;
  private cache = new Map<string, { expires: number; data: Converted }>();
  private rateLimits = new Map<string, { count: number; reset: number }>();

  constructor(options: MarkdownForAgentsOptions) {
    this.options = options;
    this.siteUrl = normalizeSiteUrl(options.site.url);
    this.maxBytes = options.maxBytes ?? DEFAULT_MAX_BYTES;
    this.cacheTtl = options.cacheTtl ?? DEFAULT_CACHE_TTL;
  }

  async ready(): Promise<void> {
    if (this.documents) {
      return;
    }

    const documents = await this.options.source.list();
    const eligible = documents.filter((doc) => !isExcluded(doc, this.options.excludePaths));

    this.documents = eligible;
    this.byPath = new Map(eligible.map((doc) => [normalizePath(doc.path), doc]));
    this.searchIndex = this.options.search === false ? null : new SearchIndex(eligible);
  }

  refresh(): void {
    this.documents = null;
    this.byPath.clear();
    this.searchIndex = null;
    this.cache.clear();
    this.rateLimits.clear();
  }

  async handle(req: IncomingMessage, res: ServerResponse, next?: NextFunction): Promise<void> {
    const started = Date.now();
    const method = String(req.method || 'GET').toUpperCase();
    const url = new URL(req.url || '/', this.siteUrl);
    const rawPath = url.pathname;
    const path = normalizePath(rawPath);
    const filePath = rawPath.replace(/\/+$/, '') || '/';
    const llmsEnabled = this.options.llmsTxt !== false;
    const llmsFullEnabled = this.options.llmsFull === true;

    try {
      if (llmsEnabled && filePath === '/llms.txt') {
        await this.ready();
        const body = buildLlmsTxt(this.options.site, this.documents || []);
        this.sendText(req, res, body, 'text/plain; charset=utf-8', 'llms', 200);
        this.report(path, method, 'llms', 200, Buffer.byteLength(body), started);
        return;
      }

      if (llmsFullEnabled && filePath === '/llms-full.txt') {
        await this.ready();
        const body = buildLlmsFullTxt(this.options.site, this.documents || []);
        this.sendText(req, res, body, 'text/plain; charset=utf-8', 'llms-full', 200);
        this.report(path, method, 'llms-full', 200, Buffer.byteLength(body), started);
        return;
      }

      if (filePath === '/.well-known/search' && this.options.search !== false) {
        await this.handleSearch(req, res, path, method, started);
        return;
      }

      const variant = this.variant(req, url, rawPath);

      if (!variant) {
        if (next) {
          next();
        } else {
          this.notFound(res);
        }
        return;
      }

      await this.ready();
      const docPath = variant.path;
      const doc = this.byPath.get(docPath);

      if (!doc) {
        if (variant.variant === 'accept' && next) {
          next();
          return;
        }

        this.notFound(res);
        this.report(path, method, variant.variant, 404, 0, started);
        return;
      }

      const data = this.render(doc);
      this.sendMarkdown(req, res, doc, data, variant.variant);
      this.report(path, method, variant.variant, 200, data.outputBytes, started);
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Unknown error';
      this.sendError(res, message);
      this.report(path, method, 'md', 500, 0, started);
    }
  }

  private variant(
    req: IncomingMessage,
    url: URL,
    rawPath: string
  ): { variant: RequestVariant; path: string } | null {
    const markdownPath = pathFromMarkdownRequest(rawPath);

    if (markdownPath) {
      return { variant: 'md', path: markdownPath };
    }

    if (url.searchParams.get('output_format') === 'md') {
      return { variant: 'query', path: normalizePath(rawPath) };
    }

    if (acceptsMarkdown(req)) {
      return { variant: 'accept', path: normalizePath(rawPath) };
    }

    return null;
  }

  private render(doc: Document): Converted {
    const key = `${doc.path}|${doc.updatedAt || ''}`;
    const cached = this.cache.get(key);

    if (cached && cached.expires > Date.now()) {
      return cached.data;
    }

    const data = renderDocument(doc, { maxBytes: this.maxBytes });
    this.cache.set(key, { expires: Date.now() + this.cacheTtl, data });

    return data;
  }

  private async handleSearch(
    req: IncomingMessage,
    res: ServerResponse,
    path: string,
    method: string,
    started: number
  ): Promise<void> {
    const url = new URL(req.url || '/', this.siteUrl);
    const query = (url.searchParams.get('q') || '').trim().slice(0, 200);

    if (!query) {
      this.sendText(req, res, 'Missing q parameter.\n', 'text/plain; charset=utf-8', 'search', 400);
      this.report(path, method, 'search', 400, 0, started);
      return;
    }

    const options = typeof this.options.search === 'object' ? this.options.search : {};
    const limit = Math.max(1, Math.min(50, options.limit ?? 10));
    const rateLimit = Math.max(1, options.rateLimit ?? 30);
    const ip = req.socket.remoteAddress || 'unknown';

    if (!this.rateLimitOk(ip, rateLimit)) {
      this.sendText(
        req,
        res,
        'Too many requests. Try again shortly.\n',
        'text/plain; charset=utf-8',
        'search',
        429
      );
      this.report(path, method, 'search', 429, 0, started);
      return;
    }

    await this.ready();
    const hits = this.searchIndex?.search(query, limit) || [];
    const body = formatSearchResults(this.siteUrl, query, hits);

    this.sendText(req, res, body, 'text/markdown; charset=utf-8', 'search', 200);
    this.report(path, method, 'search', 200, Buffer.byteLength(body), started);
  }

  private rateLimitOk(ip: string, limit: number): boolean {
    const now = Date.now();
    const current = this.rateLimits.get(ip);

    if (!current || current.reset <= now) {
      this.rateLimits.set(ip, { count: 1, reset: now + 60_000 });
      return true;
    }

    if (current.count >= limit) {
      return false;
    }

    current.count += 1;
    return true;
  }

  private sendMarkdown(
    req: IncomingMessage,
    res: ServerResponse,
    doc: Document,
    data: Converted,
    variant: RequestVariant
  ): void {
    const headers: Record<string, string | number> = {
      'Content-Type': 'text/markdown; charset=utf-8',
      'Content-Length': Buffer.byteLength(data.markdown, 'utf8'),
      'Cache-Control':
        variant === 'accept' ? 'private, no-store, max-age=0' : 'public, max-age=300',
      'Vary': 'Accept',
      'X-Content-Type-Options': 'nosniff',
      'X-Markdown-Tokens': String(tokenEstimate(data.outputBytes)),
      'Link': `<${canonicalUrl(this.siteUrl, doc.path)}>; rel="canonical"`
    };
    const signal = this.options.contentSignal ?? DEFAULT_CONTENT_SIGNAL;

    if (signal !== false) {
      headers['Content-Signal'] = String(signal).replace(/[\r\n]/g, '');
    }

    res.writeHead(200, headers);

    if (String(req.method || 'GET').toUpperCase() === 'HEAD') {
      res.end();
      return;
    }

    res.end(data.markdown);
  }

  private sendText(
    req: IncomingMessage,
    res: ServerResponse,
    body: string,
    contentType: string,
    variant: 'search' | 'llms' | 'llms-full',
    status: number
  ): void {
    const headers: Record<string, string | number> = {
      'Content-Type': contentType,
      'Content-Length': Buffer.byteLength(body, 'utf8'),
      'Cache-Control': variant === 'search' ? 'public, max-age=300' : 'public, max-age=300',
      'X-Content-Type-Options': 'nosniff'
    };

    if (variant === 'search') {
      headers['X-Robots-Tag'] = 'noindex, nofollow';
      headers.Vary = 'Accept';
    }

    res.writeHead(status, headers);

    if (String(req.method || 'GET').toUpperCase() === 'HEAD') {
      res.end();
      return;
    }

    res.end(body);
  }

  private notFound(res: ServerResponse): void {
    const body = 'Not found.\n';
    res.writeHead(404, {
      'Content-Type': 'text/plain; charset=utf-8',
      'Content-Length': Buffer.byteLength(body, 'utf8'),
      'Cache-Control': 'no-store',
      'X-Content-Type-Options': 'nosniff'
    });
    res.end(body);
  }

  private sendError(res: ServerResponse, message: string): void {
    const body = `md-for-agents error: ${message}\n`;
    res.writeHead(500, {
      'Content-Type': 'text/plain; charset=utf-8',
      'Content-Length': Buffer.byteLength(body, 'utf8'),
      'Cache-Control': 'no-store',
      'X-Content-Type-Options': 'nosniff'
    });
    res.end(body);
  }

  private report(
    path: string,
    method: string,
    variant: RequestVariant,
    status: number,
    bytes: number,
    started: number
  ): void {
    try {
      this.options.onRequest?.({
        path,
        method,
        variant,
        status,
        bytes,
        durationMs: Date.now() - started
      });
    } catch {
      // Observability must never break the response.
    }
  }
}

export type MarkdownHandler = (
  req: IncomingMessage,
  res: ServerResponse,
  next?: NextFunction
) => Promise<void>;

export function createMarkdownHandler(options: MarkdownForAgentsOptions): MarkdownHandler {
  const app = new MarkdownForAgents(options);
  return app.handle.bind(app);
}

export function createMarkdownServer(options: MarkdownForAgentsOptions): Server {
  const app = new MarkdownForAgents(options);

  return createHttpServer((req, res) => {
    void app.handle(req, res);
  });
}
