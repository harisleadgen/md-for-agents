import type { ContentSource, Document } from './types.js';
import { normalizePath, normalizeSiteUrl, stripHtml } from './utils.js';

export interface WordPressSourceOptions {
  baseUrl: string;
  postTypes?: string[];
  perPage?: number;
  fetch?: typeof fetch;
  timeoutMs?: number;
}

function singularType(type: string): string {
  if (type === 'posts') {
    return 'post';
  }
  if (type === 'pages') {
    return 'page';
  }
  return type.replace(/s$/, '');
}

export class WordPressSource implements ContentSource {
  private readonly baseUrl: string;
  private readonly postTypes: string[];
  private readonly perPage: number;
  private readonly fetchImpl: typeof fetch;
  private readonly timeoutMs: number;
  private documents: Document[] | null = null;
  private byPath = new Map<string, Document>();

  constructor(options: WordPressSourceOptions) {
    this.baseUrl = normalizeSiteUrl(options.baseUrl);
    this.postTypes = options.postTypes || ['posts', 'pages'];
    this.perPage = Math.min(100, Math.max(1, options.perPage || 100));
    this.fetchImpl = options.fetch || fetch;
    this.timeoutMs = options.timeoutMs || 15000;
  }

  async list(): Promise<Document[]> {
    if (this.documents) {
      return this.documents;
    }

    const documents: Document[] = [];
    this.byPath.clear();

    for (const postType of this.postTypes) {
      let page = 1;
      let totalPages = 1;

      do {
        const url = new URL(`${this.baseUrl}/wp-json/wp/v2/${postType}`);
        url.searchParams.set('per_page', String(this.perPage));
        url.searchParams.set('page', String(page));
        url.searchParams.set('_embed', '1');

        const response = await this.fetchImpl(url, {
          headers: {
            Accept: 'application/json',
            'User-Agent': 'md-for-agents'
          },
          signal: AbortSignal.timeout(this.timeoutMs)
        });

        if (!response.ok) {
          throw new Error(`WordPress REST request failed: ${response.status} ${response.statusText}`);
        }

        totalPages = Number(response.headers.get('x-wp-totalpages') || '1');
        const items = (await response.json()) as any[];

        for (const item of items) {
          if (!item?.link || !item?.slug) {
            continue;
          }

          let path: string;

          try {
            path = normalizePath(new URL(item.link).pathname);
          } catch {
            continue;
          }

          const featured = item._embedded?.['wp:featuredmedia']?.[0];
          const title = stripHtml(item.title?.rendered || '') || item.slug;
          const description = stripHtml(item.excerpt?.rendered || '') || undefined;
          const document: Document = {
            path,
            url: item.link,
            slug: item.slug,
            title,
            description,
            image: featured?.source_url,
            type: singularType(postType),
            updatedAt: item.modified_gmt ? new Date(`${item.modified_gmt}Z`).toISOString() : undefined,
            html: item.content?.rendered || '',
            noindex: item.yoast_head_json?.robots?.noindex === true
          };

          if (!this.byPath.has(path)) {
            this.byPath.set(path, document);
            documents.push(document);
          }
        }

        page += 1;
      } while (page <= totalPages);
    }

    documents.sort((a, b) => a.path.localeCompare(b.path));
    this.documents = documents;

    return documents;
  }

  async get(path: string): Promise<Document | null> {
    await this.list();
    return this.byPath.get(normalizePath(path)) || null;
  }

  refresh(): void {
    this.documents = null;
    this.byPath.clear();
  }
}
