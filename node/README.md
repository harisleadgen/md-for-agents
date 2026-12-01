# md-for-agents

Serve clean Markdown to AI agents from a Node.js site. Package name: `@harisgg88/md-for-agents`.

`md-for-agents` adds:

- `.md` URLs
- `Accept: text/markdown`
- `?output_format=md`
- YAML front matter
- JSON-LD preservation
- `Content-Signal`
- `/llms.txt` and optional `/llms-full.txt`
- `/.well-known/search`
- a static build CLI

It works with any Node HTTP server. Express and Connect can use the handler directly.

## Requirements

- Node.js 20 or later
- A content source: Markdown/HTML files or the WordPress REST API

## Install

Install the release tarball until the npm listing is live:

```bash
npm install https://github.com/harisleadgen/md-for-agents/releases/download/node-v0.1.0/harisgg88-md-for-agents-0.1.0.tgz
```

Once the npm listing is live:

```bash
npm install @harisgg88/md-for-agents
```

## Express

```ts
import express from 'express';
import { createMarkdownHandler, FileSystemSource } from '@harisgg88/md-for-agents';

const app = express();

app.use(
  createMarkdownHandler({
    source: new FileSystemSource({
      root: './content',
      siteUrl: 'https://example.com'
    }),
    site: {
      name: 'Example',
      url: 'https://example.com',
      description: 'An example site.'
    },
    search: true,
    llmsTxt: true
  })
);

app.use(express.static('public'));
app.listen(3000);
```

The handler is Connect-style, so it also works with plain Node:

```ts
import { createMarkdownServer, FileSystemSource } from '@harisgg88/md-for-agents';

const server = createMarkdownServer({
  source: new FileSystemSource({
    root: './content',
    siteUrl: 'https://example.com'
  }),
  site: { name: 'Example', url: 'https://example.com' }
});

server.listen(3000);
```

## Content layout

```text
content/
  index.md              -> /index.md
  about.md              -> /about.md
  posts/
    hello-world.md      -> /posts/hello-world.md
  rendered.html         -> /rendered.md
```

Markdown files can use front matter:

```md
---
title: About
description: What this page is for.
type: page
image: https://example.com/cover.jpg
noindex: false
---

# About
```

HTML files are parsed, stripped of navigation and theme chrome, and converted to Markdown.

## CLI

Build a static Markdown corpus:

```bash
npx @harisgg88/md-for-agents build \
  --source ./content \
  --out ./public \
  --site https://example.com \
  --name "Example"
```

This writes:

- one `.md` file per document
- `llms.txt`
- `llms-full.txt` when `--llms-full` is set
- `search-index.json`
- `manifest.json`

Run a standalone Markdown server:

```bash
npx @harisgg88/md-for-agents serve \
  --source ./content \
  --site https://example.com \
  --name "Example" \
  --port 3000
```

Useful flags:

```text
--exclude /private/,/account/
--max-bytes 6291456
--content-signal "ai-train=yes, search=yes, ai-input=yes"
--no-search
--no-llms
--llms-full
```

## WordPress REST

```ts
import { createMarkdownHandler, WordPressSource } from '@harisgg88/md-for-agents';

const handler = createMarkdownHandler({
  source: new WordPressSource({
    baseUrl: 'https://wordpress.example.com',
    postTypes: ['posts', 'pages']
  }),
  site: {
    name: 'Example',
    url: 'https://wordpress.example.com'
  }
});
```

The WordPress source reads public posts and pages from the REST API. For a WordPress-only site, the companion plugin is the better fit.

## Endpoints

| URL | Result |
|---|---|
| `/post.md` | Markdown for a document |
| `/post/?output_format=md` | Markdown through a query parameter |
| `/post/` + `Accept: text/markdown` | Markdown through content negotiation |
| `/llms.txt` | Site index for agents |
| `/llms-full.txt` | Full corpus, when enabled |
| `/.well-known/search?q=...` | Markdown search results |

## API

### `createMarkdownHandler(options)`

Returns a `(req, res, next?) => Promise<void>` handler.

### `createMarkdownServer(options)`

Returns a Node `http.Server`.

### `new MarkdownForAgents(options)`

Lower-level class with `ready()`, `handle()`, and `refresh()`.

### `FileSystemSource`

```ts
new FileSystemSource({
  root: './content',
  siteUrl: 'https://example.com',
  extensions: ['.md', '.html'],
  exclude: ['/private/']
});
```

### `WordPressSource`

```ts
new WordPressSource({
  baseUrl: 'https://wordpress.example.com',
  postTypes: ['posts', 'pages'],
  perPage: 100
});
```

## Security

- File paths are resolved only inside the configured content root.
- HTML input is capped at 6 MiB by default.
- Markdown responses send `X-Content-Type-Options: nosniff`.
- Search is rate-limited in memory.
- The WordPress source only reads public REST endpoints.
- No telemetry or external services are used by the package.

## WordPress plugin

The companion WordPress plugin is in the repository root:

https://github.com/harisleadgen/md-for-agents

## License

MIT. The WordPress plugin is GPLv2 or later.
