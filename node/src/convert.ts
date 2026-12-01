import { parseHTML } from 'linkedom';
import TurndownService from 'turndown';
import { gfm } from 'turndown-plugin-gfm';
import type { Converted, Document, HtmlMetadata } from './types.js';
import {
  fenceFor,
  firstParagraph,
  frontMatter,
  stripHtml
} from './utils.js';

const DEFAULT_MAX_BYTES = 6 * 1024 * 1024;

const REMOVE_SELECTORS = [
  'script',
  'style',
  'noscript',
  'nav',
  'header',
  'footer',
  'aside',
  'form',
  'iframe',
  'svg',
  'canvas',
  '[role="navigation"]',
  '[aria-hidden="true"]',
  '.site-header',
  '.site-footer',
  '.sidebar',
  '.widget',
  '.menu',
  '.nav',
  '.comments',
  '.comment-respond',
  '.sharedaddy',
  '.jp-relatedposts',
  '.wp-block-navigation',
  '.wp-block-template-part'
].join(',');

function metaContent(document: any, selector: string): string | undefined {
  const element = document.querySelector(selector);
  const value = element?.getAttribute('content');
  return typeof value === 'string' && value.trim() ? value.trim() : undefined;
}

function textOf(document: any, selector: string): string | undefined {
  const element = document.querySelector(selector);
  const value = element?.textContent?.trim();
  return value || undefined;
}

function cleanMarkdown(value: string): string {
  return value
    .replace(/\r\n/g, '\n')
    .replace(/[ \t]+\n/g, '\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim();
}

function createTurndown(): TurndownService {
  const turndown = new TurndownService({
    headingStyle: 'atx',
    hr: '---',
    bulletListMarker: '-',
    codeBlockStyle: 'fenced',
    emDelimiter: '*',
    strongDelimiter: '**'
  });

  turndown.use(gfm);
  turndown.remove(['script', 'style', 'noscript', 'iframe', 'form']);
  turndown.addRule('empty-links', {
    filter: (node) => node.nodeName === 'A' && !(node.textContent || '').trim(),
    replacement: () => ''
  });

  return turndown;
}

export function extractHtmlMetadata(html: string): HtmlMetadata {
  const { document } = parseHTML(html) as { document: any };
  const robots = metaContent(document, 'meta[name="robots"]') || '';
  const jsonLd: string[] = [];

  document.querySelectorAll('script[type="application/ld+json"]').forEach((element: any) => {
    const value = element.textContent?.trim();
    if (value) {
      jsonLd.push(value);
    }
  });

  return {
    title:
      metaContent(document, 'meta[property="og:title"]') ||
      metaContent(document, 'meta[name="twitter:title"]') ||
      textOf(document, 'title') ||
      textOf(document, 'h1'),
    description:
      metaContent(document, 'meta[name="description"]') ||
      metaContent(document, 'meta[property="og:description"]') ||
      metaContent(document, 'meta[name="twitter:description"]'),
    image:
      metaContent(document, 'meta[property="og:image"]') ||
      metaContent(document, 'meta[name="twitter:image"]'),
    canonical: document.querySelector('link[rel="canonical"]')?.getAttribute('href') || undefined,
    noindex: /\bnoindex\b/i.test(robots),
    jsonLd
  };
}

export interface ConvertHtmlOptions {
  url?: string;
  title?: string;
  description?: string;
  image?: string;
  jsonLd?: string[];
  maxBytes?: number;
}

export function convertHtml(html: string, options: ConvertHtmlOptions = {}): Converted {
  const maxBytes = options.maxBytes ?? DEFAULT_MAX_BYTES;
  const inputBytes = Buffer.byteLength(html, 'utf8');
  const flags: string[] = [];
  let source = html;

  if (inputBytes > maxBytes) {
    source = Buffer.from(html, 'utf8').subarray(0, maxBytes).toString('utf8');
    flags.push('input_truncated');
  }

  const { document } = parseHTML(source) as { document: any };
  const metadata = extractHtmlMetadata(source);
  let bodyElement: any = null;

  try {
    bodyElement = document.body;
  } catch {
    bodyElement = null;
  }

  const root =
    document.querySelector('main') ||
    document.querySelector('article') ||
    document.querySelector('[role="main"]') ||
    document.querySelector('.entry-content') ||
    document.querySelector('.post-content') ||
    document.querySelector('.wp-block-post-content') ||
    bodyElement ||
    document.documentElement ||
    null;

  if (root) {
    root.querySelectorAll(REMOVE_SELECTORS).forEach((element: any) => element.remove());
  }

  const turndown = createTurndown();
  let body = cleanMarkdown(turndown.turndown(root?.innerHTML || source));

  if (!body) {
    body = stripHtml(root?.innerHTML || source);
    flags.push('empty_content');
  }

  const title = (options.title || metadata.title || 'Untitled').trim();
  const description =
    options.description ||
    metadata.description ||
    firstParagraph(body) ||
    stripHtml(root?.innerHTML || '').slice(0, 200).trim() ||
    undefined;
  const image = options.image || metadata.image;
  const jsonLd = Array.from(new Set([...(options.jsonLd || []), ...metadata.jsonLd]));

  const yaml = frontMatter([
    ['title', title],
    ['description', description],
    ['image', image],
    ['url', options.url]
  ]);

  let markdown = yaml ? `${yaml}\n\n${body}` : body;

  if (jsonLd.length > 0) {
    const json = jsonLd.join('\n');
    const fence = fenceFor(json);
    markdown += `\n\n${fence}json\n${json}\n${fence}`;
  }

  markdown = `${markdown.trim()}\n`;

  return {
    markdown,
    title,
    description,
    image,
    jsonLd,
    inputBytes,
    outputBytes: Buffer.byteLength(markdown, 'utf8'),
    flags
  };
}

export interface RenderDocumentOptions {
  maxBytes?: number;
}

export function renderDocument(doc: Document, options: RenderDocumentOptions = {}): Converted {
  if (typeof doc.markdown === 'string') {
    const body = cleanMarkdown(doc.markdown);
    const yaml = frontMatter([
      ['title', doc.title],
      ['description', doc.description],
      ['image', doc.image],
      ['url', doc.url]
    ]);
    let markdown = yaml ? `${yaml}\n\n${body}` : body;
    const jsonLd = doc.jsonLd || [];

    if (jsonLd.length > 0) {
      const json = jsonLd.join('\n');
      const fence = fenceFor(json);
      markdown += `\n\n${fence}json\n${json}\n${fence}`;
    }

    markdown = `${markdown.trim()}\n`;

    return {
      markdown,
      title: doc.title,
      description: doc.description,
      image: doc.image,
      jsonLd,
      inputBytes: Buffer.byteLength(doc.markdown, 'utf8'),
      outputBytes: Buffer.byteLength(markdown, 'utf8'),
      flags: []
    };
  }

  return convertHtml(doc.html || '', {
    url: doc.url,
    title: doc.title,
    description: doc.description,
    image: doc.image,
    jsonLd: doc.jsonLd,
    maxBytes: options.maxBytes
  });
}

export function markdownForDocument(doc: Document, options: RenderDocumentOptions = {}): string {
  return renderDocument(doc, options).markdown;
}

export function markdownFromMarkdownSource(
  content: string,
  title: string,
  description: string | undefined,
  url: string,
  image?: string
): string {
  const yaml = frontMatter([
    ['title', title],
    ['description', description],
    ['image', image],
    ['url', url]
  ]);

  return `${(yaml ? `${yaml}\n\n` : '') + cleanMarkdown(content)}\n`;
}

export function markdownDescriptionFromContent(content: string): string {
  return firstParagraph(content);
}
