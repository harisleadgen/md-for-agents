import type { Document, SiteInfo } from './types.js';
import { markdownForDocument } from './convert.js';
import { escapeMarkdownText, markdownUrl } from './utils.js';

function groupLabel(type: string): string {
  if (type === 'post') {
    return 'Posts';
  }
  if (type === 'page') {
    return 'Pages';
  }
  return type.charAt(0).toUpperCase() + type.slice(1);
}

function groupDocuments(documents: Document[]): Map<string, Document[]> {
  const groups = new Map<string, Document[]>();

  for (const doc of documents) {
    const type = doc.type || 'page';
    const group = groups.get(type) || [];
    group.push(doc);
    groups.set(type, group);
  }

  for (const group of groups.values()) {
    group.sort((a, b) => a.title.localeCompare(b.title));
  }

  return groups;
}

export function buildLlmsTxt(site: SiteInfo, documents: Document[]): string {
  const lines = [`# ${site.name}`, ''];

  if (site.description) {
    lines.push(site.description);
    lines.push('');
  }

  const groups = groupDocuments(documents);
  const order = ['page', 'post'];

  for (const type of order) {
    const group = groups.get(type);
    if (group?.length) {
      lines.push(`## ${groupLabel(type)}`, '');
      for (const doc of group) {
        const description = doc.description ? `: ${doc.description.replace(/\s+/g, ' ').trim()}` : '';
        lines.push(
          `- [${escapeMarkdownText(doc.title)}](${markdownUrl(site.url, doc.path)})${description}`
        );
      }
      lines.push('');
      groups.delete(type);
    }
  }

  for (const [type, group] of groups) {
    if (!group.length) {
      continue;
    }
    lines.push(`## ${groupLabel(type)}`, '');
    for (const doc of group) {
      const description = doc.description ? `: ${doc.description.replace(/\s+/g, ' ').trim()}` : '';
      lines.push(
        `- [${escapeMarkdownText(doc.title)}](${markdownUrl(site.url, doc.path)})${description}`
      );
    }
    lines.push('');
  }

  return `${lines.join('\n').trim()}\n`;
}

export function buildLlmsFullTxt(
  site: SiteInfo,
  documents: Document[],
  maxBytes = 5 * 1024 * 1024
): string {
  const header = [`# ${site.name}`, site.description || ''].filter(Boolean).join('\n\n');
  const parts: string[] = [];
  let bytes = Buffer.byteLength(header, 'utf8');
  let omitted = false;

  for (const doc of documents) {
    const markdown = markdownForDocument(doc).trim();
    const size = Buffer.byteLength(markdown, 'utf8');

    if (bytes + size > maxBytes) {
      omitted = true;
      break;
    }

    parts.push(markdown);
    bytes += size;
  }

  let body = [header, parts.join('\n\n---\n\n')].filter(Boolean).join('\n\n');

  if (omitted) {
    body += '\n\n<!-- Truncated at 5 MiB -->';
  }

  return `${body.trim()}\n`;
}
