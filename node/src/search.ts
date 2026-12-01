import MiniSearch from 'minisearch';
import type { Document, SearchHit } from './types.js';
import { escapeMarkdownText, markdownUrl, stripHtml } from './utils.js';

interface IndexedDocument {
  path: string;
  url: string;
  title: string;
  description: string;
  type: string;
  content: string;
}

function indexedDocument(doc: Document): IndexedDocument {
  return {
    path: doc.path,
    url: doc.url,
    title: doc.title,
    description: doc.description || '',
    type: doc.type || 'page',
    content: doc.markdown || stripHtml(doc.html || '')
  };
}

export class SearchIndex {
  private readonly documents = new Map<string, Document>();
  private readonly index: MiniSearch<IndexedDocument>;

  constructor(documents: Document[]) {
    this.index = new MiniSearch<IndexedDocument>({
      fields: ['title', 'description', 'content'],
      storeFields: ['path', 'url', 'title', 'description', 'type'],
      idField: 'path',
      searchOptions: {
        boost: { title: 3, description: 2 },
        fuzzy: 0.2,
        prefix: true
      }
    });

    const records: IndexedDocument[] = [];

    for (const doc of documents) {
      this.documents.set(doc.path, doc);
      records.push(indexedDocument(doc));
    }

    this.index.addAll(records);
  }

  search(query: string, limit = 10): SearchHit[] {
    const results = this.index.search(query).slice(0, Math.max(1, Math.min(50, limit)));
    const hits: SearchHit[] = [];

    for (const result of results) {
      const document = this.documents.get(String(result.id));
      if (document) {
        hits.push({ document, score: result.score });
      }
    }

    return hits;
  }

  toJSON(): unknown {
    return this.index.toJSON();
  }
}

export function formatSearchResults(siteUrl: string, query: string, hits: SearchHit[]): string {
  const lines = [`# Search results for "${query.replace(/"/g, '\\"')}"`, ''];

  if (hits.length === 0) {
    lines.push('No results found.');
    return `${lines.join('\n')}\n`;
  }

  for (const hit of hits) {
    const doc = hit.document;
    const title = escapeMarkdownText(doc.title);
    const description = doc.description || '';
    const md = markdownUrl(siteUrl, doc.path);

    lines.push(`## [${title}](${doc.url})`);
    lines.push(`Relevance: ${hit.score.toFixed(2)} · Markdown: ${md}`);
    lines.push('');
    if (description) {
      lines.push(description);
      lines.push('');
    }
    lines.push('---');
    lines.push('');
  }

  return `${lines.join('\n').trim()}\n`;
}
