import { describe, expect, it } from 'vitest';
import { convertHtml, extractHtmlMetadata } from '../src/convert.js';

const html = `<!doctype html>
<html>
<head>
  <title>Example article</title>
  <meta name="description" content="A short description.">
  <meta property="og:image" content="https://example.com/cover.jpg">
  <script type="application/ld+json">{"@context":"https://schema.org","@type":"Article"}</script>
</head>
<body>
  <header class="site-header">Site header</header>
  <nav>Navigation</nav>
  <main>
    <h1>Example article</h1>
    <p>This is <strong>bold</strong> and <em>italic</em>.</p>
    <table>
      <thead><tr><th>Name</th><th>Value</th></tr></thead>
      <tbody><tr><td>One</td><td>1</td></tr></tbody>
    </table>
    <pre><code class="language-js">console.log("hello");</code></pre>
  </main>
  <aside>Sidebar</aside>
  <footer class="site-footer">Footer</footer>
</body>
</html>`;

describe('convertHtml', () => {
  it('extracts metadata and strips page chrome', () => {
    const metadata = extractHtmlMetadata(html);
    expect(metadata.title).toBe('Example article');
    expect(metadata.description).toBe('A short description.');
    expect(metadata.image).toBe('https://example.com/cover.jpg');
    expect(metadata.jsonLd).toHaveLength(1);

    const result = convertHtml(html, { url: 'https://example.com/article/' });

    expect(result.markdown).toContain('title: "Example article"');
    expect(result.markdown).toContain('description: "A short description."');
    expect(result.markdown).toContain('image: "https://example.com/cover.jpg"');
    expect(result.markdown).toContain('url: "https://example.com/article/"');
    expect(result.markdown).toContain('# Example article');
    expect(result.markdown).toContain('**bold**');
    expect(result.markdown).toContain('*italic*');
    expect(result.markdown).toContain('| Name | Value |');
    expect(result.markdown).toContain('```js');
    expect(result.markdown).toContain('```json');
    expect(result.markdown).not.toContain('Site header');
    expect(result.markdown).not.toContain('Navigation');
    expect(result.markdown).not.toContain('Sidebar');
    expect(result.markdown).not.toContain('Footer');
  });

  it('truncates input over the byte limit', () => {
    const result = convertHtml('<main><p>Hello</p></main>', { maxBytes: 5 });
    expect(result.flags).toContain('input_truncated');
  });
});
