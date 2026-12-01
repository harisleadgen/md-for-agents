=== .md for Agents ===
Tags: markdown, ai, llms, agents, seo
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 0.2.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve clean Markdown to AI agents at .md URLs, with agent search, llms.txt, analytics and export.

== Description ==

The .md for Agents plugin makes your WordPress content readable by AI agents. Browsers get the normal site; agents get clean Markdown with the metadata they need.

= What it adds =

* A `.md` URL for every enabled public post type. For example, `/hello-world.md`.
* `Accept: text/markdown` negotiation on the normal URL.
* `?output_format=md` for hosts and page caches that need a separate URL.
* YAML front matter with title, description and image.
* JSON-LD preserved as a fenced block at the end of the document.
* A public search endpoint at `/.well-known/search` that returns Markdown results.
* `agent:*` discovery tags in the page head.
* `/llms.txt` and an optional `/llms-full.txt`.
* Aggregated analytics: requests, outcomes, token estimates, top pages and agents.
* A one-click export of up to 500 posts as a zip of `.md` files, with `manifest.json` and optional `llms.txt`.
* A per-post opt-out.

= How it works =

1. An agent requests Markdown.
2. The plugin checks that the content is public and enabled.
3. It serves a cached copy, or renders the page, strips the theme chrome and converts the content.
4. It sends Markdown with the correct headers and records the request.

When you save a post, its cached Markdown is invalidated; the next request rebuilds it.

= Output =

Each document starts with front matter when metadata exists:

<pre>
---
title: Hello World
description: A short summary.
image: https://example.com/cover.jpg
---

# Hello World

...
</pre>

JSON-LD from the page is appended in a `json` code block.

= Headers =

The Markdown response sets `Content-Type: text/markdown; charset=utf-8`, adds `Vary: Accept`, and sends a `Content-Signal` value when the site does not already set one. It removes headers that describe the original HTML body, such as `ETag`, `Last-Modified` and `Content-Length`.

= What it does not do =

* It does not convert CSS, PHP or JavaScript. It converts the rendered HTML those produce.
* It does not send data to an external service.
* It does not guarantee that a particular AI crawler will use the Markdown.
* Search is keyword-based, not vector search.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip from **Plugins → Add New → Upload Plugin**.
2. Activate the plugin.
3. Open **.md for Agents** in the admin menu.
4. Open any published post and append `.md` to its URL.
5. Optional: choose post types, access methods and analytics in **Settings**.

== Frequently Asked Questions ==

= Does it modify my content? =

No. It reads public content and creates a separate Markdown response. Posts, blocks and templates are not changed.

= Does it work with page builders? =

The default rendering method fetches the public page, so theme and builder output is included. If the server blocks the loopback request, the plugin falls back to post content and marks the result as a fallback.

= Will it slow down my site? =

Markdown is cached in post meta. The page is rendered only on a cache miss or after an edit. Analytics uses one aggregated database write per Markdown request.

= Does it send data anywhere? =

No. There are no API keys, accounts, telemetry or third-party services. The loopback request goes to the site's own public URL.

= How do I exclude a page? =

Edit the post and check **Disable Markdown for this content** in the .md for Agents box. You can also exclude path prefixes in Settings.

= Why does an agent still receive HTML? =

A page cache or CDN may answer before WordPress runs. Use the `.md` URL or the `?output_format=md` URL. They are separate URLs, but some caches ignore query strings, so `.md` is the reliable route. The plugin advertises both in the page head and the `Link` header.

= Is the search endpoint public? =

Yes, it is meant for agents. It is rate-limited, cached for one hour, and can be disabled in Settings.

= Does it support multisite? =

The plugin works per site. Network-wide settings are planned for a later release. Uninstall removes data for each site when **Delete data on uninstall** is enabled.

= What data is stored? =

Analytics stores the page URL, user agent, outcome, flags and token estimates, aggregated by day. It does not store IP addresses, cookies, query strings with credentials, or page content.

= How do I get support? =

Use the WordPress.org support forum for this plugin.

== Changelog ==

= 0.2.1 =
* Renamed the plugin to .md for Agents. Slug and text domain are now `md-for-agents`.
* Flushes cached Markdown when the new version loads.
* Added the final compliance and security audit fixes.

= 0.2.0 =
* Added Markdown for the blog home page: `/index.md`, `Accept: text/markdown` and `?output_format=md`.
* Flush cached Markdown when the plugin version changes.
* Hardened settings, query and meta-box input handling.
* Fixed linked-image conversion.
* Removed conflicting `Expires` and `Pragma` headers from Markdown responses.

= 0.1.0 =
* Initial release.
* Markdown endpoints: `.md`, `?output_format=md`, and `Accept: text/markdown`.
* Front matter, JSON-LD, chrome stripping and 6 MiB limit.
* Agent search endpoint and discovery metadata.
* `llms.txt` and `llms-full.txt`.
* Aggregated analytics and admin dashboard.
* Markdown zip export.
* Per-post opt-out.

== Upgrade Notice ==

= 0.2.1 =
Renamed to .md for Agents and refreshed cached Markdown.

= 0.2.0 =
Adds blog home page Markdown and automatic cache refresh after updates.

= 0.1.0 =
Initial release.

== Privacy ==

The .md for Agents plugin stores aggregated analytics in a custom database table: day, page URL, user agent, outcome, content-limit flags, request count and token estimates. It does not store IP addresses, cookies, post content or credentials. The default retention is 90 days and can be changed in Settings.

The public search endpoint receives the query text and returns public content. Queries are cached for one hour. A short-lived rate-limit counter uses a salted hash of the visitor IP address and expires after one minute.

No data is sent to third parties.

== External services ==

None.
