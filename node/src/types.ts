export interface Document {
  /** Normalized URL path, for example `/hello-world/` or `/`. */
  path: string;
  /** Absolute canonical URL. */
  url: string;
  slug: string;
  title: string;
  description?: string;
  image?: string;
  type?: string;
  updatedAt?: string;
  /** Rendered HTML. Used when markdown is not already available. */
  html?: string;
  /** Markdown body without front matter. */
  markdown?: string;
  noindex?: boolean;
  excluded?: boolean;
  jsonLd?: string[];
  sourcePath?: string;
}

export interface ContentSource {
  list(): Promise<Document[]>;
  get(path: string): Promise<Document | null>;
}

export interface SiteInfo {
  name: string;
  url: string;
  description?: string;
}

export type RequestVariant = 'md' | 'query' | 'accept' | 'search' | 'llms' | 'llms-full';

export interface RequestEvent {
  path: string;
  method: string;
  variant: RequestVariant;
  status: number;
  bytes?: number;
  durationMs: number;
}

export interface SearchOptions {
  limit?: number;
  rateLimit?: number;
}

export interface MarkdownForAgentsOptions {
  source: ContentSource;
  site: SiteInfo;
  /** Sent as Content-Signal when set. Set false to disable. */
  contentSignal?: string | false;
  /** Input HTML limit. Default 6 MiB. */
  maxBytes?: number;
  /** Markdown cache lifetime in milliseconds. Default 12 hours. */
  cacheTtl?: number;
  search?: boolean | SearchOptions;
  llmsTxt?: boolean;
  llmsFull?: boolean;
  excludePaths?: string[];
  onRequest?: (event: RequestEvent) => void;
}

export interface Converted {
  markdown: string;
  title: string;
  description?: string;
  image?: string;
  jsonLd: string[];
  inputBytes: number;
  outputBytes: number;
  flags: string[];
}

export interface HtmlMetadata {
  title?: string;
  description?: string;
  image?: string;
  canonical?: string;
  noindex?: boolean;
  jsonLd: string[];
}

export interface SearchHit {
  document: Document;
  score: number;
}
