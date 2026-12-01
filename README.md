# .md for Agents

Agent-ready Markdown for your site.

The .md for Agents plugin serves clean Markdown to AI agents while leaving the normal HTML site untouched. It adds `.md` URLs, `Accept: text/markdown` negotiation, YAML front matter, JSON-LD, agent search, `llms.txt`, analytics, and a downloadable Markdown corpus.

## Two packages

- **WordPress plugin:** this repository root, installed from the release zip.
- **Node.js package:** [`node/`](node/README.md), published as `@harisgg88/md-for-agents`. The npm listing is pending; the release tarball is available now.

```bash
npm install https://github.com/harisleadgen/md-for-agents/releases/download/node-v0.1.0/harisgg88-md-for-agents-0.1.0.tgz
```

The Node package serves Markdown from Express, plain Node, Markdown/HTML files, or the WordPress REST API. It also has a static build CLI for `llms.txt`, search indexes, and `.md` files.

## WordPress requirements

- PHP 7.4 or later
- WordPress 6.4 or later
- No Composer, API keys, or external services

## Install

1. Copy this folder to `wp-content/plugins/md-for-agents`, or build and upload the zip.
2. Activate **.md for Agents** in Plugins.
3. Open **.md for Agents** in the admin menu.
4. Test a public post:

```bash
curl -i https://example.com/hello-world.md
curl -i -H "Accept: text/markdown" https://example.com/hello-world/
curl -i "https://example.com/.well-known/search?q=hello"
curl -i https://example.com/llms.txt
```

## Endpoints

| URL | Purpose |
|---|---|
| `/post-slug.md` | Markdown file for a public post or page |
| `/post-slug/?output_format=md` | Cache-safe Markdown URL |
| `/post-slug/` + `Accept: text/markdown` | Content negotiation |
| `/.well-known/search?q={query}` | Markdown search results |
| `/llms.txt` | Site index for agents |
| `/llms-full.txt` | Optional full corpus (up to 5 MiB) |

## Architecture

```text
md-for-agents.php           bootstrap and plugin header
includes/
  class-mdgate-settings.php   options and sanitisation
  class-mdgate-converter.php  HTML -> Markdown (DOMDocument only)
  class-mdgate-renderer.php   loopback capture + direct fallback
  class-mdgate-service.php    render, convert, cache, classify outcome
  class-mdgate-cache.php      post-meta cache and invalidation
  class-mdgate-endpoints.php  .md, query, Accept, headers, discovery
  class-mdgate-search.php     /.well-known/search
  class-mdgate-llms.php       llms.txt and llms-full.txt
  class-mdgate-analytics.php  aggregate stats table
  class-mdgate-export.php     zip export
  class-mdgate-admin.php      admin screens and meta box
admin/views/                  overview, settings, analytics, tools
assets/admin.css              admin styles
tests/run.php                 converter unit tests
build/                        packaging and brand gate
```

## Testing

The full test report is in `TEST-REPORT.md`. It covers LocalWP, WordPress Playground, PHP 7.4 to 8.4, WordPress 6.4 to latest, MySQL 8.4 and SQLite.

The converter is standalone and does not need WordPress:

```bash
php tests/run.php
```

Expected output: `26 tests, 0 failures`.

Lint every PHP file:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

## Build

```powershell
powershell -ExecutionPolicy Bypass -File build/package.ps1
```

The zip is written to `dist/md-for-agents-<version>.zip`. The build script:

- copies only runtime files,
- runs the brand gate on the staged plugin,
- creates a WordPress-installable zip.

## WordPress.org submission

- Add `Contributors:` with your WordPress.org username to `readme.txt` if you want contributor credit.
- Keep `Stable tag` in `readme.txt` in sync with the plugin version.
- Add icons, banners and screenshots to the top-level SVN `assets/` folder (not the zip).
- Run `build/package.ps1` and upload `dist/md-for-agents-<version>.zip` to the plugin review queue.
- The `build/playground.json` blueprint is for local testing only and is not shipped.

## Design notes

- **Fail open.** If conversion fails, the normal HTML page is served.
- **Rendered HTML, not source.** CSS, PHP, and JavaScript are not converted.
- **Loopback first.** The plugin fetches the public page to capture theme and builder output, then falls back to post content if the host blocks loopback.
- **Cache behavior.** `.md` and `?output_format=md` are separate URLs, but some caches ignore query strings, so `.md` is the reliable route. `Accept` responses are `private, no-store` because many page caches ignore `Vary`.
- **No third-party calls.** The only HTTP request is to the site's own public URL.

## License

GPLv2 or later. See `LICENSE`.
