import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { once } from 'node:events';
import type { AddressInfo } from 'node:net';
import type { Server } from 'node:http';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { createMarkdownServer } from '../src/handler.js';
import { FileSystemSource } from '../src/source-filesystem.js';

let root: string;
let server: Server;
let base: string;

beforeAll(async () => {
  root = await mkdtemp(join(tmpdir(), 'md-for-agents-handler-'));
  await writeFile(
    join(root, 'index.md'),
    '---\ntitle: Home\ndescription: Home page.\n---\n\n# Home\n\nWelcome.\n',
    'utf8'
  );
  await writeFile(
    join(root, 'about.md'),
    '---\ntitle: About\ndescription: About page.\n---\n\n# About\n\nAbout this site.\n',
    'utf8'
  );

  server = createMarkdownServer({
    source: new FileSystemSource({ root, siteUrl: 'https://example.com' }),
    site: { name: 'Example', url: 'https://example.com', description: 'Example site.' },
    search: true,
    llmsTxt: true
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const address = server.address() as AddressInfo;
  base = `http://127.0.0.1:${address.port}`;
});

afterAll(async () => {
  await new Promise<void>((resolve, reject) => {
    server.close((error) => (error ? reject(error) : resolve()));
  });
  await rm(root, { recursive: true, force: true });
});

describe('MarkdownForAgents handler', () => {
  it('serves .md URLs', async () => {
    const response = await fetch(`${base}/about.md`);
    const body = await response.text();

    expect(response.status).toBe(200);
    expect(response.headers.get('content-type')).toContain('text/markdown');
    expect(response.headers.get('x-content-type-options')).toBe('nosniff');
    expect(body).toContain('title: "About"');
    expect(body).toContain('# About');
  });

  it('serves Markdown through content negotiation', async () => {
    const response = await fetch(`${base}/about/`, {
      headers: { Accept: 'text/markdown' }
    });
    expect(response.status).toBe(200);
    expect(response.headers.get('content-type')).toContain('text/markdown');
  });

  it('serves Markdown through the query parameter', async () => {
    const response = await fetch(`${base}/about/?output_format=md`);
    expect(response.status).toBe(200);
    expect(await response.text()).toContain('# About');
  });

  it('serves llms.txt', async () => {
    const response = await fetch(`${base}/llms.txt`);
    const body = await response.text();

    expect(response.status).toBe(200);
    expect(body).toContain('# Example');
    expect(body).toContain('[About](https://example.com/about.md)');
  });

  it('serves search results', async () => {
    const response = await fetch(`${base}/.well-known/search?q=About`);
    const body = await response.text();

    expect(response.status).toBe(200);
    expect(response.headers.get('content-type')).toContain('text/markdown');
    expect(body).toContain('## [About](https://example.com/about/)');
  });

  it('returns 404 for missing documents', async () => {
    const response = await fetch(`${base}/missing.md`);
    expect(response.status).toBe(404);
  });

  it('supports HEAD', async () => {
    const response = await fetch(`${base}/about.md`, { method: 'HEAD' });
    expect(response.status).toBe(200);
    expect(await response.text()).toBe('');
  });
});
