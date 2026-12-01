import { readdir, readFile, stat } from 'node:fs/promises';
import { basename, dirname, extname, join, relative, resolve } from 'node:path';
import matter from 'gray-matter';
import type { ContentSource, Document } from './types.js';
import {
  extractHtmlMetadata,
  markdownDescriptionFromContent
} from './convert.js';
import {
  firstHeading,
  normalizePath,
  normalizeSiteUrl
} from './utils.js';

export interface FileSystemSourceOptions {
  root: string;
  siteUrl: string;
  extensions?: string[];
  exclude?: string[];
}

const DEFAULT_EXTENSIONS = ['.md', '.markdown', '.html', '.htm'];
const SKIP_DIRS = new Set(['.git', '.github', 'node_modules', 'dist', 'coverage', 'build']);

function humanize(value: string): string {
  return value
    .replace(/[-_]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function stringValue(value: unknown): string | undefined {
  return typeof value === 'string' && value.trim() ? value.trim() : undefined;
}

function jsonLdValue(value: unknown): string[] {
  if (typeof value === 'string' && value.trim()) {
    return [value.trim()];
  }

  if (Array.isArray(value)) {
    return value.filter((item): item is string => typeof item === 'string' && item.trim().length > 0);
  }

  return [];
}

export class FileSystemSource implements ContentSource {
  private readonly root: string;
  private readonly siteUrl: string;
  private readonly extensions: string[];
  private readonly exclude: string[];
  private documents: Document[] | null = null;
  private byPath = new Map<string, Document>();

  constructor(options: FileSystemSourceOptions) {
    this.root = resolve(options.root);
    this.siteUrl = normalizeSiteUrl(options.siteUrl);
    this.extensions = (options.extensions || DEFAULT_EXTENSIONS).map((value) =>
      value.startsWith('.') ? value.toLowerCase() : `.${value.toLowerCase()}`
    );
    this.exclude = options.exclude || [];
  }

  async list(): Promise<Document[]> {
    if (this.documents) {
      return this.documents;
    }

    const files: string[] = [];
    await this.walk(this.root, files);
    const documents: Document[] = [];
    this.byPath.clear();

    for (const file of files) {
      const document = await this.readDocument(file);

      if (!document || this.byPath.has(document.path)) {
        continue;
      }

      this.byPath.set(document.path, document);
      documents.push(document);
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

  private async walk(dir: string, files: string[]): Promise<void> {
    const entries = await readdir(dir, { withFileTypes: true });

    for (const entry of entries) {
      if (entry.name.startsWith('.')) {
        continue;
      }

      const fullPath = join(dir, entry.name);

      if (entry.isDirectory()) {
        if (!SKIP_DIRS.has(entry.name)) {
          await this.walk(fullPath, files);
        }
        continue;
      }

      if (entry.isFile() && this.extensions.includes(extname(entry.name).toLowerCase())) {
        files.push(fullPath);
      }
    }
  }

  private async readDocument(file: string): Promise<Document | null> {
    const extension = extname(file).toLowerCase();
    const raw = await readFile(file, 'utf8');
    const fileStat = await stat(file);
    const relativePath = relative(this.root, file).replace(/\\/g, '/');
    const withoutExtension = relativePath.slice(0, -extension.length);
    const isIndex = basename(withoutExtension) === 'index';
    const directory = dirname(withoutExtension).replace(/\\/g, '/');
    const path = isIndex
      ? directory === '.' || directory === ''
        ? '/'
        : `/${directory}/`
      : `/${withoutExtension}/`;
    const slug = isIndex
      ? directory === '.' || directory === ''
        ? 'home'
        : basename(directory)
      : basename(withoutExtension);

    const document: Document = {
      path,
      url: `${this.siteUrl}${path}`,
      slug,
      title: humanize(slug),
      type: 'page',
      updatedAt: fileStat.mtime.toISOString(),
      sourcePath: file
    };

    if (extension === '.md' || extension === '.markdown') {
      const parsed = matter(raw);
      const data = parsed.data as Record<string, unknown>;
      const content = parsed.content.trim();
      const title = stringValue(data.title) || firstHeading(content) || humanize(slug);

      document.title = title;
      document.description = stringValue(data.description) || markdownDescriptionFromContent(content);
      document.image = stringValue(data.image);
      document.type = stringValue(data.type) || 'page';
      document.noindex = Boolean(data.noindex);
      document.jsonLd = jsonLdValue(data.jsonLd);
      document.markdown = content;
    } else {
      const metadata = extractHtmlMetadata(raw);
      document.title = metadata.title || humanize(slug);
      document.description = metadata.description;
      document.image = metadata.image;
      document.noindex = Boolean(metadata.noindex);
      document.jsonLd = metadata.jsonLd;
      document.html = raw;
    }

    if (this.exclude.some((prefix) => prefix.trim() && document.path.startsWith(prefix.trim()))) {
      document.excluded = true;
    }

    return document;
  }
}
