# .md for Agents 0.2.1: test report

**Date:** 1 December 2026
**Build:** `dist/md-for-agents-0.2.1.zip` (53,590 bytes; SHA-256 `1dac60d55df537976b2710ff1d3b4d540608a21d4ec5e8d09d8037ae607d4124`; plugin name `.md for Agents`; slug `md-for-agents`)
**Verdict:** PASS for staging and user acceptance. Plugin Check clean. Version matrix green.


## 1. Summary

The plugin was installed on a real LocalWP site, updated from 0.1.0 to 0.2.1, and tested end to end. A separate WordPress Playground matrix covered PHP 7.4 through 8.4 and WordPress 6.4 through the latest release.

The LocalWP run exposed several real bugs that are now fixed:

- The blog homepage was not served as Markdown.
- The first homepage implementation only picked the first post from the query loop.
- The homepage listing leaked opted-out, noindex, and password-protected posts.
- Tables inside `<figure>` blocks were dropped.
- Cached Markdown survived code updates when the version did not change.
- Date-based permalinks could fail `.md` resolution.
- Custom post type search failed because the search endpoint ran before CPT registration.
- Plugin Check found BOMs, `parse_url`, a restricted word in the plugin name, nonce warnings, and mixed line endings.
- A final compliance pass removed the public commercial documentation link, made the master switch apply to search and `llms.txt`, applied path exclusions to every public surface, capped the search body, and added `nosniff` headers.
- The plugin was renamed to .md for Agents 0.2.1 with slug and text domain `md-for-agents`; the version bump flushes cached Markdown.


## 2. Environments tested

| Environment | WordPress | PHP | Database | Server / theme |
|---|---|---|---|---|
| LocalWP `test.local` | 7.1.5 | 8.2.29 | MySQL 8.4.0 | nginx 1.26.1 |
| LocalWP themes | 7.1.5 | 8.2.29 | MySQL 8.4.0 | Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three, Twenty Twenty-One (classic) |
| Playground | 6.4 | 7.4 | SQLite | Playground |
| Playground | 6.6 | 8.0 | SQLite | Playground |
| Playground | 6.7 | 8.1 | SQLite | Playground |
| Playground | latest | 8.4 | SQLite | Playground |
| CLI lint/tests | — | 7.4.33, 8.2.29, and 8.4.28 | — | Standalone |

Minimum supported stack: **WordPress 6.4 / PHP 7.4**. Tested clean.


## 3. Version matrix

| PHP | WordPress | Home `/index.md` | Post via query | Search endpoint |
|---|---|---|---|---|
| 7.4 | 6.4 | 200 text/markdown | 200 text/markdown | 200 text/markdown |
| 8.0 | 6.6 | 200 text/markdown | 200 text/markdown | 200 text/markdown |
| 8.1 | 6.7 | 200 text/markdown | 200 text/markdown | 200 text/markdown |
| 8.4 | latest | 200 text/markdown | 200 text/markdown | 200 text/markdown |

All four combos booted, installed the plugin from the zip, and served Markdown. The matrix was rerun against the final 53,590-byte 0.2.1 zip after the rename and compliance fixes; all four returned 200 for home, post query, and search.


## 4. Endpoint results

| Test | Result |
|---|---|
| `/hello-world.md` | 200, `text/markdown; charset=utf-8` |
| `/sample-page.md` | 200 |
| `/index.md` on blog home | 200 |
| `/index.md` on static front page | 200, page content |
| `?output_format=md` on a post | 200 |
| `Accept: text/markdown` | 200 Markdown |
| `Accept: text/html` | 200 HTML, unchanged |
| `Accept: text/html, text/markdown;q=0.9` | HTML (HTML has higher q) |
| `Accept: text/markdown;q=0.9, text/html;q=0.5` | Markdown |
| `Accept: */*` | HTML |
| `Accept: text/markdown;q=0` | HTML |
| `HEAD /hello-world.md` | 200, headers, no body |
| `GET /.well-known/search?q=...` | 200 Markdown results |
| `QUERY /.well-known/search` (plain text and JSON) | 200 Markdown results |
| Search rate limit | 429 after the per-minute limit |
| `/llms.txt` | 200 `text/plain` |
| `/llms-full.txt` disabled | 404 |
| `/llms-full.txt` enabled | 200 `text/plain` |
| Master switch off | `.md`, `/llms.txt`, `/llms-full.txt`, and search return 404 |
| Excluded path prefix | Post missing from search, home listing, `llms.txt`, and export |
| `agent:documentation` | `https://wordpress.org/plugins/md-for-agents/` in HTML and front matter |
| `X-Content-Type-Options` | `nosniff` on Markdown, search, and `llms.txt` responses |
| Draft / private / password / noindex / opt-out | No Markdown; 404 or safe HTML |
| Unknown `.md` URL | 404 `text/plain` |

### Response headers

Markdown responses send:

- `Content-Type: text/markdown; charset=utf-8`
- `Vary: Accept` (one header)
- `Content-Signal: ai-train=yes, search=yes, ai-input=yes`
- `Cache-Control: public, max-age=300` for `.md` and query URLs
- `Cache-Control: private, no-store, max-age=0` for `Accept` responses
- `X-Mdgate-Outcome`, `X-Mdgate-Source`, `X-Markdown-Tokens`
- `Link: <page>; rel="canonical"`

Removed: `Content-Length`, `Content-Encoding`, `Content-Range`, `Transfer-Encoding`, `ETag`, `Last-Modified`, `Expires`, `Pragma`.

HTML responses send `Vary: Accept` and `Link: <…md>; rel="alternate"; type="text/markdown"`.


## 5. Content fidelity

- Headings, paragraphs, emphasis, links, images, blockquotes.
- Nested lists and task lists.
- GFM tables, including tables inside `<figure class="wp-block-table">`.
- Fenced code with language class.
- Absolute URLs for relative links and images.
- Linked images (`[![alt](src)](href)`).
- YAML front matter from meta tags, with SEO plugin fallbacks.
- JSON-LD preserved in one fenced `json` block.
- Yoast SEO test:
  - Yoast meta description appeared in front matter.
  - Yoast OG image appeared as `image`.
  - Yoast JSON-LD graph was preserved.
  - Yoast noindex still blocked Markdown.
- Home page listing is generated only from eligible posts. Opted-out, noindex, and password-protected posts are excluded.
- Custom post type (`guide`) served Markdown and appeared in `llms.txt` after it was enabled.
- Tested with Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three, and the classic Twenty Twenty-One. Table/code/content output stayed intact.


## 6. Admin and operations

| Screen / action | Result |
|---|---|
| Admin menu | `.md for Agents`, slug `md-for-agents` |
| Overview | 200; status, sample URL, 7-day metrics |
| Settings | 200; all fields render; save works |
| Analytics | 200; counts, outcomes, top pages/agents, token reduction |
| Tools | 200; export and cache-clear forms |
| Post editor meta box | 200; “Disable Markdown for this content” present |
| Settings save | Redirect + “Settings saved”; search off/on and `llms-full` toggle verified |
| Cache invalidation | Post update changed `.md` title immediately |
| Home/llms invalidation | New post appeared in home and `llms.txt` |
| Export | Zip with posts, pages, `home.md`, `llms.txt`, `llms-full.txt`, `manifest.json` |
| Analytics object types | `post`, `page`, `home` recorded correctly |
| Uninstall | Table, options, version, and plugin meta removed when opted in |
| Reinstall | Clean activation; Markdown served again |

Analytics are aggregate and do not store IP addresses, cookies, page content, or credentials. The search endpoint uses a short-lived salted IP hash for rate limiting.


## 7. Bugs found and fixed during the run

1. **Blog homepage not converted:** `/index.md` returned 404 for `show_on_front=posts`. Added a home request path and a dedicated home document.
2. **Home page picked only the first post:** the converter preferred the first `.wp-block-post-content` in the query loop. Home now uses the full listing container.
3. **Home listing leaked hidden content:** opted-out, noindex, and password-protected posts appeared in the rendered listing. Home now builds a listing only from eligible posts.
4. **Tables inside `<figure>` were dropped:** table blocks use `<figure class="wp-block-table">`. The figure renderer now detects and converts tables.
5. **Cache survived code updates:** the cache key used the plugin version, but development rebuilds kept the same version. A `mdgate_version` option now flushes all caches when the version changes.
6. **Date-permalink `.md` resolution failed:** added a slug fallback that verifies the candidate permalink before serving.
7. **CPT search missed custom post types:** the search endpoint ran at `init` priority 1, before CPT registration. Moved to priority 100.
8. **Plugin Check findings:** removed BOMs from silence files, replaced `parse_url` with `wp_parse_url`, renamed the plugin to remove the restricted word, sanitized `REQUEST_URI`, added targeted nonce ignores, normalized line endings, and documented slow maintenance queries.
9. **Conflicting cache headers:** removed `Expires` and `Pragma` from Markdown responses.
10. **Linked images were lost:** anchors with only an image now produce `[![alt](src)](href)`.
11. **Commercial link on public pages:** the agent documentation link pointed to the author site. It now points to the WordPress.org plugin page. The “Visit plugin site” header now points to the plugin-specific GitHub repository.
12. **Master switch did not cover search or llms:** disabling Markdown delivery left `/.well-known/search` and `/llms.txt` public. Both now check the master switch.
13. **Path exclusions were partial:** excluded prefixes were ignored by search, `llms.txt`, the home listing, and export. All now use the same eligibility check.
14. **Search body was unbounded:** the `QUERY` body is now read with a 4 KB cap before the query is trimmed to 200 characters.
15. **Markdown could be served under an HTML content type:** responses now send `X-Content-Type-Options: nosniff` and stop if headers were already sent.


## 8. Plugin Check

Plugin Check 2.2.0 on the installed plugin:

```text
Success: Checks complete. No errors found.
```

PHP 7.4.33, 8.2.29, and 8.4.28 lint clean. `tests/run.php`: **26 tests, 0 failures**.


## 9. LocalWP site state

- `.md for Agents 0.2.1` is active.
- Only the default content remains: Hello World, Sample Page, Privacy Policy.
- Test plugins (Yoast SEO, Plugin Check) were removed.
- Test custom post type and test posts were removed.
- `show_on_front = posts`, `page_on_front = 0`.
- Settings are back to defaults: search on, `llms-full` off, post/page enabled, analytics on, retention 90 days.
- Analytics table was truncated.
- A temporary admin password was set during testing. Change it in Users > Profile.
- The plugin's test content is gone; the site is clean.


## 10. Known limitations

- No WP-CLI commands yet (`generate`, `flush`, `export`, `stats`).
- No REST analytics endpoints yet.
- No multisite network settings; the plugin is per-site.
- Search is WordPress keyword search, not vector search.
- Page caches that ignore `Vary` can still serve HTML to `Accept` requests; `.md` and `?output_format=md` are the reliable routes.
- Loopback rendering can fall back to post content on locked-down hosts.
- Export is capped at 500 items per run.
- `llms-full.txt` is generated on demand and can be heavy on large sites on the first request after cache expiry.
- Tested databases: MySQL 8.4 and SQLite. MariaDB was not tested.
- No screenshots, banner, or icon yet. These are optional directory assets.
- The Plugin URI points to https://github.com/harisleadgen/md-for-agents; the Author URI remains https://rankonaisearch.com/. Contributors, screenshots, and a donate link are optional readme notes.


## 11. Reproduce

```bash
# Converter tests
php tests/run.php

# Endpoints
curl -i https://site.example/hello-world.md
curl -i -H "Accept: text/markdown" https://site.example/hello-world/
curl -i "https://site.example/index.md"
curl -i "https://site.example/.well-known/search?q=hello"
curl -i https://site.example/llms.txt

# Plugin Check (installed plugin)
wp plugin check md-for-agents

# Build
powershell -ExecutionPolicy Bypass -File build/package.ps1
```


## 12. Recommendation

The plugin is ready for WordPress.org submission review. The core behavior, admin UI, export, analytics, security rules, update path, and uninstall path have all been exercised. The next stage is a staging install on a production theme or page builder, followed by WP-CLI, REST, and multisite improvements.
