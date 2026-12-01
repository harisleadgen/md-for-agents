import { mkdtemp, mkdir, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { FileSystemSource } from '../src/source-filesystem.js';

let root: string;

beforeAll(async () => {
  root = await mkdtemp(join(tmpdir(), 'md-for-agents-source-'));
  await mkdir(join(root, 'posts'), { recursive: true });
  await writeFile(
    join(root, 'index.md'),
    '---\ntitle: Home\ndescription: Home page.\n---\n\n# Home\n\nWelcome.\n',
    'utf8'
  );
  await writeFile(join(root, 'about.md'), '# About\n\nAbout this site.\n', 'utf8');
  await writeFile(
    join(root, 'posts', 'hello-world.md'),
    '---\ntitle: Hello world\ntype: post\n---\n\n# Hello world\n\nFirst post.\n',
    'utf8'
  );
  await writeFile(
    join(root, 'rendered.html'),
    '<html><head><title>Rendered</title><meta name="description" content="Rendered page."></head><body><main><h1>Rendered</h1><p>Body.</p></main></body></html>',
    'utf8'
  );
});

afterAll(async () => {
  await rm(root, { recursive: true, force: true });
});

describe('FileSystemSource', () => {
  it('maps files to URL paths', async () => {
    const source = new FileSystemSource({ root, siteUrl: 'https://example.com' });
    const documents = await source.list();

    expect(documents.map((doc) => doc.path).sort()).toEqual([
      '/',
      '/about/',
      '/posts/hello-world/',
      '/rendered/'
    ]);
    expect(await source.get('/about/')).toMatchObject({
      title: 'About',
      url: 'https://example.com/about/'
    });
    expect(await source.get('/posts/hello-world/')).toMatchObject({
      title: 'Hello world',
      type: 'post'
    });
    expect(await source.get('/')).toMatchObject({ title: 'Home' });
  });

  it('does not resolve paths outside the content root', async () => {
    const source = new FileSystemSource({ root, siteUrl: 'https://example.com' });
    expect(await source.get('../../etc/passwd')).toBeNull();
  });

  it('extracts metadata from HTML files', async () => {
    const source = new FileSystemSource({ root, siteUrl: 'https://example.com' });
    expect(await source.get('/rendered/')).toMatchObject({
      title: 'Rendered',
      description: 'Rendered page.'
    });
  });
});
