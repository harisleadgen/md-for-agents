import type { Document } from './types.js';

export function normalizeSiteUrl(url: string): string {
  return url.replace(/\/+$/, '');
}

export function normalizePath(input: string): string {
  let path = input || '/';

  try {
    path = decodeURIComponent(path);
  } catch {
    // Keep the encoded path if it is malformed.
  }

  path = path.replace(/\\/g, '/').replace(/\/+/g, '/');

  if (!path.startsWith('/')) {
    path = `/${path}`;
  }

  if (path !== '/' && !path.endsWith('/')) {
    path = `${path}/`;
  }

  return path;
}

export function pathFromMarkdownRequest(path: string): string | null {
  if (!path.endsWith('.md')) {
    return null;
  }

  const base = path.slice(0, -3);

  if (base === '' || base === '/index') {
    return '/';
  }

  if (base.endsWith('/index')) {
    return normalizePath(base.slice(0, -6));
  }

  return normalizePath(base);
}

export function markdownPath(path: string): string {
  const normalized = normalizePath(path);

  if (normalized === '/') {
    return '/index.md';
  }

  return `${normalized.replace(/\/$/, '')}.md`;
}

export function markdownUrl(siteUrl: string, path: string): string {
  return `${normalizeSiteUrl(siteUrl)}${markdownPath(path)}`;
}

export function canonicalUrl(siteUrl: string, path: string): string {
  return `${normalizeSiteUrl(siteUrl)}${normalizePath(path)}`;
}

export function isExcluded(doc: Document, prefixes: string[] = []): boolean {
  if (doc.noindex || doc.excluded) {
    return true;
  }

  return prefixes.some((prefix) => {
    const value = prefix.trim();
    return value.length > 0 && doc.path.startsWith(value);
  });
}

export function escapeMarkdownText(value: string): string {
  return value.replace(/([\\[\]])/g, '\\$1');
}

export function escapeMarkdownUrl(value: string): string {
  return value.replace(/\)/g, '%29').replace(/\(/g, '%28');
}

export function yamlScalar(value: string): string {
  return JSON.stringify(value);
}

export function frontMatter(fields: Array<[string, string | undefined]>): string {
  const lines = fields
    .filter((entry): entry is [string, string] => typeof entry[1] === 'string' && entry[1].trim().length > 0)
    .map(([key, value]) => `${key}: ${yamlScalar(value.trim())}`);

  if (lines.length === 0) {
    return '';
  }

  return `---\n${lines.join('\n')}\n---`;
}

export function fenceFor(value: string): string {
  let max = 0;

  for (const match of value.matchAll(/`+/g)) {
    max = Math.max(max, match[0].length);
  }

  return '`'.repeat(Math.max(3, max + 1));
}

export function tokenEstimate(bytes: number): number {
  return Math.floor(Math.max(0, bytes) / 4);
}

export function stripHtml(value: string): string {
  return value
    .replace(/<script[\s\S]*?<\/script>/gi, ' ')
    .replace(/<style[\s\S]*?<\/style>/gi, ' ')
    .replace(/<[^>]+>/g, ' ')
    .replace(/&nbsp;/gi, ' ')
    .replace(/&amp;/gi, '&')
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&quot;/gi, '"')
    .replace(/&#39;/gi, "'")
    .replace(/\s+/g, ' ')
    .trim();
}

export function firstParagraph(markdown: string): string {
  const withoutFrontMatter = markdown.replace(/^---[\s\S]*?---\s*/, '');
  const blocks = withoutFrontMatter
    .split(/\n{2,}/)
    .map((block) => block.trim())
    .filter(Boolean);

  for (const block of blocks) {
    if (block.startsWith('#')) {
      continue;
    }

    const text = block
      .replace(/^[-*+]\s+/gm, '')
      .replace(/^>\s?/gm, '')
      .replace(/!\[[^\]]*\]\([^)]*\)/g, '')
      .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
      .replace(/[`*_~]/g, '')
      .replace(/\s+/g, ' ')
      .trim();

    if (text.length > 0) {
      return text;
    }
  }

  return '';
}

export function firstHeading(markdown: string): string {
  const match = markdown.match(/^#\s+(.+)$/m);
  return match ? match[1].replace(/[#*_`]/g, '').trim() : '';
}

export function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}
