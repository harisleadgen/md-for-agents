<?php
/**
 * Standalone converter tests.
 *
 * Run: php tests/run.php
 *
 * @package mdgate
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Minimal polyfill for the standalone test runner.
	 *
	 * @param string $url URL.
	 * @param int    $component Component.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

require_once __DIR__ . '/../includes/class-mdgate-converter.php';
require_once __DIR__ . '/../includes/class-mdgate-endpoints.php';

$failures = 0;
$tests    = 0;

/**
 * Assert a value is true.
 *
 * @param bool   $condition Condition.
 * @param string $label Label.
 * @return void
 */
function mdgate_assert_true( $condition, $label ) {
	global $failures, $tests;
	$tests++;

	if ( $condition ) {
		echo "  ok   {$label}\n";
		return;
	}

	$failures++;
	echo "  FAIL {$label}\n";
}

/**
 * Assert two strings are equal.
 *
 * @param string $expected Expected.
 * @param string $actual Actual.
 * @param string $label Label.
 * @return void
 */
function mdgate_assert_equals( $expected, $actual, $label ) {
	global $failures, $tests;
	$tests++;

	if ( $expected === $actual ) {
		echo "  ok   {$label}\n";
		return;
	}

	$failures++;
	echo "  FAIL {$label}\n";
	echo "       expected: " . str_replace( "\n", '\\n', $expected ) . "\n";
	echo "       actual:   " . str_replace( "\n", '\\n', $actual ) . "\n";
}

/**
 * Assert a string contains a fragment.
 *
 * @param string $needle Needle.
 * @param string $haystack Haystack.
 * @param string $label Label.
 * @return void
 */
function mdgate_assert_contains( $needle, $haystack, $label ) {
	global $failures, $tests;
	$tests++;

	if ( false !== strpos( $haystack, $needle ) ) {
		echo "  ok   {$label}\n";
		return;
	}

	$failures++;
	echo "  FAIL {$label}\n";
	echo "       missing: " . str_replace( "\n", '\\n', $needle ) . "\n";
	echo "       actual:  " . str_replace( "\n", '\\n', $haystack ) . "\n";
}

echo "Converter tests\n";

$html = '<html><head><title>Fallback Title</title><meta name="description" content="A description"></head><body>'
	. '<header><nav><a href="/">Home</a></nav></header>'
	. '<main><h1>Hello World</h1><p>This is <strong>bold</strong> and <em>italic</em> with <a href="/docs">a link</a> and <code>inline()</code>.</p>'
	. '<img src="/img.png" alt="An image"></main>'
	. '<footer>Footer</footer></body></html>';

$result = MDGATE_Converter::convert(
	$html,
	array(
		'url'   => 'https://example.com/blog/post/',
		'title' => 'Post Title',
	)
);

mdgate_assert_contains( "---\ntitle: Post Title", $result['markdown'], 'front matter uses the post title fallback' );
mdgate_assert_contains( 'description: A description', $result['markdown'], 'front matter description' );
mdgate_assert_contains( "# Hello World\n\nThis is **bold** and *italic* with [a link](https://example.com/docs) and `inline()`.", $result['markdown'], 'headings, emphasis, links and inline code' );
mdgate_assert_contains( '![An image](https://example.com/img.png)', $result['markdown'], 'images are absolute' );
mdgate_assert_true( false === strpos( $result['markdown'], 'Footer' ), 'site footer is stripped' );
mdgate_assert_true( false === strpos( $result['markdown'], 'Home' ), 'navigation is stripped' );

$html = '<main><ul><li>One<ul><li>Nested</li></ul></li><li><input type="checkbox" checked> Done</li></ul>'
	. '<ol start="3"><li>Three</li><li>Four</li></ol></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( "- One\n  - Nested\n- [x] Done", $result['markdown'], 'nested lists and task lists' );
mdgate_assert_contains( "3. Three\n4. Four", $result['markdown'], 'ordered list start' );

$html = '<main><table><thead><tr><th>Name</th><th>Value</th></tr></thead>'
	. '<tbody><tr><td>A</td><td>1</td></tr><tr><td>B</td><td>2</td></tr></tbody></table></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( "| Name | Value |\n| --- | --- |\n| A | 1 |\n| B | 2 |", $result['markdown'], 'GFM tables' );

$html = '<main><pre><code class="language-php">echo "hi";</code></pre></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( "```php\necho \"hi\";\n```", $result['markdown'], 'fenced code with language' );

$html = '<main><script>alert(1)</script><style>.x{color:red}</style><nav>Menu</nav><p>Keep</p><aside>Ad</aside></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_equals( "Keep\n", $result['markdown'], 'scripts, styles, nav and aside are stripped' );

$html = '<html><head>'
	. '<meta property="og:title" content="OG Title">'
	. '<meta name="title" content="Meta Title">'
	. '<meta name="description" content="Meta Desc">'
	. '<meta property="og:description" content="OG Desc">'
	. '<meta property="og:image" content="https://example.com/cover.jpg">'
	. '</head><body><main><p>Body</p></main></body></html>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( 'title: Meta Title', $result['markdown'], 'meta name beats og:title' );
mdgate_assert_contains( 'description: Meta Desc', $result['markdown'], 'meta name beats og:description' );
mdgate_assert_contains( 'image: https://example.com/cover.jpg', $result['markdown'], 'og:image is preserved' );

$html = '<main><p>Body</p><script type="application/ld+json">{"@context":"https://schema.org","@type":"Article"}</script></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( "```json\n{\"@context\":\"https://schema.org\",\"@type\":\"Article\"}\n```", $result['markdown'], 'JSON-LD is preserved in a fenced block' );

$html = '<main><p><a href="../docs/page.html">Docs</a></p></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/blog/post/' ) );

mdgate_assert_contains( '[Docs](https://example.com/blog/docs/page.html)', $result['markdown'], 'relative links are resolved' );

$html = '<main><p>Unclosed <strong>bold <a href="/x">link</p></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( 'bold', $result['markdown'], 'malformed HTML does not throw' );

$html = '<main><p>' . str_repeat( 'a', 200 ) . '</p></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/', 'max_bytes' => 40 ) );

mdgate_assert_true( in_array( 'input_truncated', $result['flags'], true ), 'truncation is flagged' );

$html = '<html><head><title>Only Title</title></head><body><main><p>Body</p></main></body></html>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( 'title: Only Title', $result['markdown'], 'title tag fallback' );
mdgate_assert_contains( "# Only Title\n\nBody", $result['markdown'], 'H1 is added when missing' );

$html = '<main><a href="/target"><img src="/cover.jpg" alt="Cover"></a></main>';

$result = MDGATE_Converter::convert( $html, array( 'url' => 'https://example.com/' ) );

mdgate_assert_contains( '[![Cover](https://example.com/cover.jpg)](https://example.com/target)', $result['markdown'], 'linked images are preserved' );

mdgate_assert_true( MDGATE_Endpoints::accepts_markdown( 'text/markdown' ), 'plain text/markdown is accepted' );
mdgate_assert_true( MDGATE_Endpoints::accepts_markdown( 'text/html;q=0.5, text/markdown;q=0.9' ), 'markdown is accepted when preferred over HTML' );
mdgate_assert_true( ! MDGATE_Endpoints::accepts_markdown( 'text/html' ), 'HTML-only is rejected' );
mdgate_assert_true( ! MDGATE_Endpoints::accepts_markdown( '*/*' ), 'wildcard-only is rejected' );
mdgate_assert_true( ! MDGATE_Endpoints::accepts_markdown( 'text/html, text/markdown;q=0.5' ), 'lower-priority markdown is rejected' );

echo "\n{$tests} tests, {$failures} failures\n";

exit( $failures > 0 ? 1 : 0 );
