#!/usr/bin/env node
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { Command } from 'commander';
import { FileSystemSource } from './source-filesystem.js';
import { createMarkdownServer } from './handler.js';
import { renderDocument } from './convert.js';
import { buildLlmsFullTxt, buildLlmsTxt } from './llms.js';
import { SearchIndex } from './search.js';
import type { Document, MarkdownForAgentsOptions } from './types.js';
import { isExcluded, normalizeSiteUrl } from './utils.js';

const VERSION = '0.1.0';

interface CommonOptions {
  source: string;
  site: string;
  name: string;
  description?: string;
  contentSignal?: string;
  maxBytes: string;
  exclude?: string;
  search: boolean;
  llms: boolean;
  llmsFull?: boolean;
}

function excludes(value?: string): string[] {
  return (value || '')
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean);
}

function site(options: CommonOptions) {
  return {
    name: options.name,
    url: normalizeSiteUrl(options.site),
    description: options.description
  };
}

function source(options: CommonOptions) {
  return new FileSystemSource({
    root: resolve(options.source),
    siteUrl: normalizeSiteUrl(options.site),
    exclude: excludes(options.exclude)
  });
}

function handlerOptions(options: CommonOptions): MarkdownForAgentsOptions {
  return {
    source: source(options),
    site: site(options),
    contentSignal:
      options.contentSignal === 'false'
        ? false
        : options.contentSignal,
    maxBytes: Number(options.maxBytes),
    excludePaths: excludes(options.exclude),
    search: options.search,
    llmsTxt: options.llms,
    llmsFull: Boolean(options.llmsFull)
  };
}

function outputFile(path: string): string {
  if (path === '/') {
    return 'index.md';
  }

  return `${path.replace(/^\/|\/$/g, '')}.md`;
}

async function build(options: CommonOptions & { out: string }): Promise<void> {
  const sourceInstance = source(options);
  const documents = (await sourceInstance.list()).filter(
    (doc) => !isExcluded(doc, excludes(options.exclude))
  );
  const out = resolve(options.out);
  const maxBytes = Number(options.maxBytes);

  await mkdir(out, { recursive: true });

  const manifest: Array<Record<string, unknown>> = [];

  for (const doc of documents) {
    const data = renderDocument(doc, { maxBytes });
    const file = outputFile(doc.path);
    const target = join(out, file);

    await mkdir(dirname(target), { recursive: true });
    await writeFile(target, data.markdown, 'utf8');

    manifest.push({
      path: doc.path,
      url: doc.url,
      title: doc.title,
      description: doc.description,
      type: doc.type || 'page',
      updatedAt: doc.updatedAt,
      file,
      bytes: data.outputBytes,
      sha256: createHash('sha256').update(data.markdown).digest('hex')
    });
  }

  const info = site(options);

  if (options.llms) {
    await writeFile(join(out, 'llms.txt'), buildLlmsTxt(info, documents), 'utf8');
  }

  if (options.llmsFull) {
    await writeFile(join(out, 'llms-full.txt'), buildLlmsFullTxt(info, documents), 'utf8');
  }

  if (options.search) {
    const index = new SearchIndex(documents);
    await writeFile(
      join(out, 'search-index.json'),
      `${JSON.stringify(index.toJSON(), null, 2)}\n`,
      'utf8'
    );
  }

  await writeFile(
    join(out, 'manifest.json'),
    `${JSON.stringify({ site: info, count: manifest.length, items: manifest }, null, 2)}\n`,
    'utf8'
  );

  console.log(`Wrote ${documents.length} Markdown files to ${out}`);
}

const program = new Command();

program
  .name('md-for-agents')
  .description('Serve Markdown to AI agents and build static Markdown corpora.')
  .version(VERSION);

const common = (command: Command): Command =>
  command
    .option('--source <dir>', 'content directory', './content')
    .option('--site <url>', 'site URL', 'http://localhost:3000')
    .option('--name <name>', 'site name', 'md-for-agents')
    .option('--description <text>', 'site description')
    .option('--content-signal <value>', 'Content-Signal header; use "false" to disable')
    .option('--max-bytes <number>', 'maximum HTML bytes', String(6 * 1024 * 1024))
    .option('--exclude <paths>', 'comma-separated path prefixes to exclude')
    .option('--no-search', 'disable the search endpoint and index')
    .option('--no-llms', 'disable llms.txt')
    .option('--llms-full', 'enable llms-full.txt');

common(program.command('build'))
  .description('Build static .md files, llms.txt, search index, and manifest')
  .requiredOption('--out <dir>', 'output directory')
  .action(async (options: CommonOptions & { out: string }) => {
    await build(options);
  });

common(program.command('serve'))
  .description('Serve Markdown for agents over HTTP')
  .option('--port <number>', 'port', '3000')
  .option('--host <host>', 'host', '127.0.0.1')
  .action((options: CommonOptions & { port: string; host: string }) => {
    const server = createMarkdownServer(handlerOptions(options));
    const port = Number(options.port);

    server.listen(port, options.host, () => {
      console.log(`md-for-agents listening on http://${options.host}:${port}`);
    });
  });

program.parseAsync(process.argv).catch((error: unknown) => {
  console.error(error instanceof Error ? error.message : error);
  process.exitCode = 1;
});
