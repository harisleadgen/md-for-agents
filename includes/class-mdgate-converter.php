<?php
/**
 * HTML to Markdown converter.
 *
 * Dependency-free: uses DOMDocument only, so it can be unit-tested outside
 * WordPress and reused by the CLI.
 *
 * @package mdgate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts rendered HTML into a Markdown document.
 */
class MDGATE_Converter {

	/**
	 * Elements that start a new Markdown block.
	 *
	 * @var string[]
	 */
	const BLOCK_TAGS = array(
		'address',
		'article',
		'blockquote',
		'body',
		'caption',
		'dd',
		'details',
		'dialog',
		'div',
		'dl',
		'dt',
		'fieldset',
		'figcaption',
		'figure',
		'footer',
		'form',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'header',
		'hgroup',
		'hr',
		'html',
		'li',
		'main',
		'nav',
		'ol',
		'p',
		'pre',
		'section',
		'summary',
		'table',
		'tbody',
		'td',
		'tfoot',
		'th',
		'thead',
		'tr',
		'ul',
	);

	/**
	 * Elements removed before conversion.
	 *
	 * @var string[]
	 */
	const STRIP_TAGS = array(
		'aside',
		'audio',
		'button',
		'canvas',
		'dialog',
		'embed',
		'form',
		'iframe',
		'link',
		'meta',
		'nav',
		'noscript',
		'object',
		'option',
		'optgroup',
		'select',
		'script',
		'source',
		'style',
		'svg',
		'template',
		'textarea',
		'track',
		'video',
	);

	/**
	 * WordPress-specific classes that are never content.
	 *
	 * @var string[]
	 */
	const WP_CLASSES = array(
		'breadcrumb',
		'breadcrumbs',
		'comment-list',
		'comment-respond',
		'comments-area',
		'entry-footer',
		'entry-meta',
		'jp-relatedposts',
		'navigation',
		'pagination',
		'post-meta',
		'post-navigation',
		'related-posts',
		'screen-reader-text',
		'sharedaddy',
		'sidebar',
		'site-footer',
		'site-header',
		'skip-link',
		'widget-area',
		'wp-block-breadcrumbs',
		'wp-block-comments',
		'wp-block-latest-posts',
		'wp-block-navigation',
		'wp-block-post-author',
		'wp-block-post-date',
		'wp-block-post-navigation-link',
		'wp-block-post-terms',
		'wp-block-query-title',
	);

	/**
	 * ARIA roles that are never content.
	 *
	 * @var string[]
	 */
	const ROLES = array(
		'banner',
		'complementary',
		'contentinfo',
		'dialog',
		'menu',
		'menubar',
		'navigation',
		'search',
	);

	/**
	 * Conversion options.
	 *
	 * @var array
	 */
	private $args = array();

	/**
	 * Content-limit flags.
	 *
	 * @var string[]
	 */
	private $flags = array();

	/**
	 * Base URL used to resolve relative links.
	 *
	 * @var string
	 */
	private $base_url = '';

	/**
	 * Meta tag values.
	 *
	 * @var array
	 */
	private $meta = array();

	/**
	 * JSON-LD blocks.
	 *
	 * @var string[]
	 */
	private $jsonld = array();

	/**
	 * Parsed document.
	 *
	 * @var DOMDocument|null
	 */
	private $dom;

	/**
	 * XPath helper.
	 *
	 * @var DOMXPath|null
	 */
	private $xpath;

	/**
	 * Convert HTML to Markdown.
	 *
	 * @param string $html Rendered HTML.
	 * @param array  $args Options: url, title, description, image, include_title,
	 *                     strict_frontmatter, preserve_jsonld, max_bytes, agent.
	 * @return array
	 */
	public static function convert( $html, $args = array() ) {
		$converter = new self( $args );
		return $converter->run( (string) $html );
	}

	/**
	 * Constructor.
	 *
	 * @param array $args Options.
	 */
	private function __construct( $args ) {
		$this->args = array_merge(
			array(
				'url'                 => '',
				'title'               => '',
				'description'         => '',
				'image'               => '',
				'include_title'       => true,
				'strict_frontmatter'  => false,
				'preserve_jsonld'     => true,
				'max_bytes'           => 6291456,
				'agent'               => array(),
				'home'                => false,
			),
			is_array( $args ) ? $args : array()
		);

		$this->base_url = (string) $this->args['url'];
	}

	/**
	 * Run the conversion.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	private function run( $html ) {
		$input_bytes = strlen( $html );
		$max_bytes   = (int) $this->args['max_bytes'];

		if ( $max_bytes > 0 && $input_bytes > $max_bytes ) {
			$html = substr( $html, 0, $max_bytes );
			$this->flags[] = 'input_truncated';
		}

		$this->dom = $this->load_dom( $html );
		if ( ! $this->dom ) {
			$this->flags[] = 'parse_error';
			return $this->result( '', array(), '', $input_bytes );
		}

		$this->xpath  = new DOMXPath( $this->dom );
		$this->meta   = $this->read_meta();
		$this->jsonld = $this->args['preserve_jsonld'] ? $this->read_jsonld() : array();

		$this->prune();

		$root   = $this->content_root();
		$blocks = $this->render_blocks( $root );
		$body   = trim( implode( "\n\n", $blocks ) );

		if ( $body === '' ) {
			$this->flags[] = 'empty_content';
		}

		$frontmatter = $this->build_frontmatter();

		if ( $this->args['include_title'] && $body !== '' && ! preg_match( '/^#\s/m', $body ) ) {
			$title = isset( $frontmatter['data']['title'] ) ? $frontmatter['data']['title'] : '';
			if ( '' === $title ) {
				$title = (string) $this->args['title'];
			}
			if ( '' !== $title ) {
				$body = '# ' . $this->one_line( $title ) . "\n\n" . $body;
			}
		}

		$markdown = $this->assemble( $frontmatter['yaml'], $body );

		return $this->result( $markdown, $frontmatter['data'], $body, $input_bytes );
	}

	/**
	 * Build the result array.
	 *
	 * @param string $markdown Markdown document.
	 * @param array  $frontmatter Front matter data.
	 * @param string $body Body Markdown.
	 * @param int    $input_bytes Input size.
	 * @return array
	 */
	private function result( $markdown, $frontmatter, $body, $input_bytes ) {
		return array(
			'markdown'      => $markdown,
			'frontmatter'   => $frontmatter,
			'jsonld'        => $this->jsonld,
			'flags'         => array_values( array_unique( $this->flags ) ),
			'body'          => $body,
			'input_bytes'   => $input_bytes,
			'output_bytes'  => strlen( $markdown ),
		);
	}

	/**
	 * Load HTML into a DOMDocument.
	 *
	 * @param string $html HTML.
	 * @return DOMDocument|null
	 */
	private function load_dom( $html ) {
		if ( '' === trim( $html ) ) {
			return null;
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument( '1.0', 'UTF-8' );
		$loaded   = $dom->loadHTML(
			'<?xml encoding="utf-8" ?>' . $html,
			LIBXML_NONET | LIBXML_COMPACT
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return $loaded ? $dom : null;
	}

	/**
	 * Read meta tags and the document title.
	 *
	 * @return array
	 */
	private function read_meta() {
		$meta = array(
			'name'      => array(),
			'property'  => array(),
			'title_tag' => '',
		);

		foreach ( $this->xpath->query( '//meta' ) as $node ) {
			if ( ! $node instanceof DOMElement ) {
				continue;
			}

			$content = trim( $node->getAttribute( 'content' ) );
			if ( '' === $content ) {
				continue;
			}

			$name = strtolower( trim( $node->getAttribute( 'name' ) ) );
			$prop = strtolower( trim( $node->getAttribute( 'property' ) ) );

			if ( '' !== $name && ! isset( $meta['name'][ $name ] ) ) {
				$meta['name'][ $name ] = $content;
			}
			if ( '' !== $prop && ! isset( $meta['property'][ $prop ] ) ) {
				$meta['property'][ $prop ] = $content;
			}
		}

		$title_node = $this->xpath->query( '//title' )->item( 0 );
		if ( $title_node ) {
			$meta['title_tag'] = trim( $title_node->textContent );
		}

		return $meta;
	}

	/**
	 * Read JSON-LD scripts.
	 *
	 * @return string[]
	 */
	private function read_jsonld() {
		$out = array();

		foreach ( $this->xpath->query( '//script' ) as $script ) {
			if ( ! $script instanceof DOMElement ) {
				continue;
			}
			if ( 'application/ld+json' !== strtolower( trim( $script->getAttribute( 'type' ) ) ) ) {
				continue;
			}

			$text = trim( $script->textContent );
			if ( '' !== $text ) {
				$out[] = $text;
			}
		}

		return $out;
	}

	/**
	 * Remove non-content nodes.
	 *
	 * @return void
	 */
	private function prune() {
		$remove = array();

		foreach ( $this->xpath->query( '//*' ) as $el ) {
			if ( ! $el instanceof DOMElement ) {
				continue;
			}

			$name = strtolower( $el->nodeName );

			if ( in_array( $name, self::STRIP_TAGS, true ) ) {
				$remove[] = $el;
				continue;
			}

			if ( $el->hasAttribute( 'hidden' ) || 'true' === strtolower( $el->getAttribute( 'aria-hidden' ) ) ) {
				$remove[] = $el;
				continue;
			}

			$role = strtolower( $el->getAttribute( 'role' ) );
			if ( in_array( $role, self::ROLES, true ) ) {
				$remove[] = $el;
				continue;
			}

			if ( ( 'header' === $name || 'footer' === $name ) && ! $this->has_ancestor( $el, array( 'article', 'main' ) ) ) {
				$remove[] = $el;
				continue;
			}

			$id = strtolower( $el->getAttribute( 'id' ) );
			if ( in_array( $id, array( 'wpadminbar', 'comments', 'respond' ), true ) ) {
				$remove[] = $el;
				continue;
			}

			$class = strtolower( $el->getAttribute( 'class' ) );
			if ( '' !== $class ) {
				$tokens = preg_split( '/\s+/', $class );
				if ( array_intersect( $tokens, self::WP_CLASSES ) ) {
					$remove[] = $el;
					continue;
				}
			}
		}

		foreach ( $remove as $el ) {
			if ( $el->parentNode ) {
				$el->parentNode->removeChild( $el );
			}
		}
	}

	/**
	 * Does the element have one of the given ancestors?
	 *
	 * @param DOMElement $el Element.
	 * @param string[]   $names Tag names.
	 * @return bool
	 */
	private function has_ancestor( $el, $names ) {
		for ( $parent = $el->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
			if ( in_array( strtolower( $parent->nodeName ), $names, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Pick the main content container.
	 *
	 * @return DOMNode
	 */
	private function content_root() {
		$selectors = ! empty( $this->args['home'] )
			? array( '//main', '//body' )
			: array(
				'//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-post-content ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
				'//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]',
				'//article',
				'//main',
				'//body',
			);

		foreach ( $selectors as $query ) {
			$node = $this->xpath->query( $query )->item( 0 );
			if ( $node instanceof DOMElement && '' !== trim( $node->textContent ) ) {
				return $node;
			}
		}

		return $this->dom->documentElement;
	}

	/**
	 * Render child nodes into blocks.
	 *
	 * @param DOMNode $node Parent node.
	 * @return string[]
	 */
	private function render_blocks( $node ) {
		$blocks = array();
		$inline = '';

		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$text = $this->clean_text( $child->nodeValue );
				if ( '' !== $text ) {
					$inline .= $this->escape_text( $text );
				}
				continue;
			}

			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			$name = strtolower( $child->nodeName );

			if ( in_array( $name, self::STRIP_TAGS, true ) ) {
				continue;
			}

			if ( 'br' === $name ) {
				$inline .= "\\\n";
				continue;
			}

			if ( $this->is_block( $name ) ) {
				$this->flush_inline( $blocks, $inline );
				$block = $this->render_block( $child );
				if ( '' !== $block ) {
					$blocks[] = $block;
				}
			} else {
				$inline .= $this->render_inline( $child );
			}
		}

		$this->flush_inline( $blocks, $inline );

		return $blocks;
	}

	/**
	 * Flush the inline buffer into a block.
	 *
	 * @param string[] $blocks Blocks.
	 * @param string   $inline Inline buffer.
	 * @return void
	 */
	private function flush_inline( &$blocks, &$inline ) {
		$text   = $this->normalize_inline( $inline );
		$inline = '';

		if ( '' !== $text ) {
			$blocks[] = $this->protect_line_starts( $text );
		}
	}

	/**
	 * Render one block element.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_block( $el ) {
		$name = strtolower( $el->nodeName );

		if ( preg_match( '/^h([1-6])$/', $name, $matches ) ) {
			$text = $this->one_line( $this->inline_children( $el ) );
			return '' === $text ? '' : str_repeat( '#', (int) $matches[1] ) . ' ' . $text;
		}

		switch ( $name ) {
			case 'p':
				return $this->inline_children( $el );

			case 'hr':
				return '---';

			case 'pre':
				return $this->render_pre( $el );

			case 'blockquote':
				$inner = trim( implode( "\n\n", $this->render_blocks( $el ) ) );
				return '' === $inner ? '' : $this->prefix_lines( $inner, '> ' );

			case 'ul':
			case 'ol':
				return $this->render_list( $el );

			case 'table':
				return $this->render_table( $el );

			case 'dl':
				return $this->render_dl( $el );

			case 'figure':
				return $this->render_figure( $el );

			case 'details':
				return $this->render_details( $el );

			case 'summary':
				$text = $this->inline_children( $el );
				return '' === $text ? '' : '**' . $text . '**';

			case 'figcaption':
				$text = $this->inline_children( $el );
				return '' === $text ? '' : '*' . $text . '*';

			case 'li':
				return '- ' . $this->inline_children( $el );

			default:
				return trim( implode( "\n\n", $this->render_blocks( $el ) ) );
		}
	}

	/**
	 * Render inline children.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function inline_children( $el ) {
		$out = '';

		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$out .= $this->escape_text( $this->clean_text( $child->nodeValue ) );
			} elseif ( $child instanceof DOMElement ) {
				$out .= $this->render_inline( $child );
			}
		}

		return $this->normalize_inline( $out );
	}

	/**
	 * Render an inline node.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function render_inline( $node ) {
		if ( $node instanceof DOMText ) {
			return $this->escape_text( $this->clean_text( $node->nodeValue ) );
		}

		if ( ! $node instanceof DOMElement ) {
			return '';
		}

		$name = strtolower( $node->nodeName );

		if ( in_array( $name, self::STRIP_TAGS, true ) ) {
			return '';
		}

		switch ( $name ) {
			case 'br':
				return "\\\n";

			case 'strong':
			case 'b':
				return $this->wrap( $this->inline_children( $node ), '**' );

			case 'em':
			case 'i':
				return $this->wrap( $this->inline_children( $node ), '*' );

			case 'del':
			case 's':
			case 'strike':
				return $this->wrap( $this->inline_children( $node ), '~~' );

			case 'code':
			case 'kbd':
				return $this->inline_code( $node->textContent );

			case 'a':
				return $this->render_link( $node );

			case 'img':
				return $this->render_image( $node );

			case 'sup':
			case 'sub':
				$content = $this->inline_children( $node );
				return '' === $content ? '' : '<' . $name . '>' . $content . '</' . $name . '>';

			case 'mark':
				$content = $this->inline_children( $node );
				return '' === $content ? '' : '<mark>' . $content . '</mark>';

			case 'q':
				$content = $this->inline_children( $node );
				return '' === $content ? '' : '"' . $content . '"';

			case 'input':
				return '';

			default:
				if ( $this->is_block( $name ) ) {
					return trim( implode( ' ', $this->render_blocks( $node ) ) );
				}
				return $this->inline_children( $node );
		}
	}

	/**
	 * Render a pre/code block.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_pre( $el ) {
		$code = null;
		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof DOMElement && 'code' === strtolower( $child->nodeName ) ) {
				$code = $child;
				break;
			}
		}

		$source = $code ? $code : $el;
		$text   = $this->pre_text( $source );
		$text   = preg_replace( '/^\n/', '', $text );
		$text   = rtrim( $text );

		if ( '' === $text ) {
			return '';
		}

		$class = $code ? $code->getAttribute( 'class' ) : $el->getAttribute( 'class' );
		$lang  = '';
		if ( preg_match( '/(?:language|lang)-([a-z0-9_+-]+)/i', $class, $matches ) ) {
			$lang = strtolower( $matches[1] );
		}

		$fence = $this->fence_for( $text );

		return $fence . $lang . "\n" . $text . "\n" . $fence;
	}

	/**
	 * Read text from a pre element, preserving whitespace.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function pre_text( $node ) {
		$out = '';

		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$out .= $child->nodeValue;
			} elseif ( $child instanceof DOMElement ) {
				$out .= 'br' === strtolower( $child->nodeName ) ? "\n" : $this->pre_text( $child );
			}
		}

		return $out;
	}

	/**
	 * Render an inline code span.
	 *
	 * @param string $text Code.
	 * @return string
	 */
	private function inline_code( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );

		if ( '' === $text ) {
			return '';
		}

		$max = 0;
		if ( preg_match_all( '/`+/', $text, $matches ) ) {
			foreach ( $matches[0] as $run ) {
				$max = max( $max, strlen( $run ) );
			}
		}

		$fence = str_repeat( '`', $max + 1 );
		$pad   = ( '`' === $text[0] || '`' === substr( $text, -1 ) ) ? ' ' : '';

		return $fence . $pad . $text . $pad . $fence;
	}

	/**
	 * Render a link.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_link( $el ) {
		$href = trim( $el->getAttribute( 'href' ) );
		$text = $this->inline_children( $el );

		if ( '' === $href || preg_match( '/^\s*javascript:/i', $href ) ) {
			return $text;
		}

		if ( '' === $text ) {
			$images = $el->getElementsByTagName( 'img' );
			if ( ! $images->length ) {
				return '';
			}
			$text = $this->render_image( $images->item( 0 ) );
		}

		$href = $this->resolve_url( $href );

		if ( '' === $href ) {
			return $text;
		}

		$title = trim( $el->getAttribute( 'title' ) );
		$dest  = $this->escape_destination( $href );

		if ( '' !== $title ) {
			$dest .= ' "' . str_replace( '"', '\\"', $title ) . '"';
		}

		return '[' . $text . '](' . $dest . ')';
	}

	/**
	 * Render an image.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_image( $el ) {
		$src = $el->getAttribute( 'src' );

		if ( '' === $src ) {
			$src = $el->getAttribute( 'data-src' );
		}
		if ( '' === $src ) {
			$src = $el->getAttribute( 'data-lazy-src' );
		}
		if ( '' === $src && '' !== $el->getAttribute( 'srcset' ) ) {
			$parts = preg_split( '/\s+/', trim( $el->getAttribute( 'srcset' ) ) );
			$src   = $parts[0];
		}

		if ( '' === $src ) {
			return '';
		}

		$src = $this->resolve_url( $src );

		if ( '' === $src ) {
			return '';
		}

		$alt   = str_replace( array( '[', ']' ), array( '\[', '\]' ), $this->one_line( $el->getAttribute( 'alt' ) ) );
		$title = trim( $el->getAttribute( 'title' ) );
		$out   = '![' . $alt . '](' . $this->escape_destination( $src );

		if ( '' !== $title ) {
			$out .= ' "' . str_replace( '"', '\\"', $title ) . '"';
		}

		return $out . ')';
	}

	/**
	 * Render a list.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_list( $el ) {
		$ordered = 'ol' === strtolower( $el->nodeName );
		$number  = (int) $el->getAttribute( 'start' );
		if ( $number < 1 ) {
			$number = 1;
		}

		$items = array();

		foreach ( $el->childNodes as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			$name = strtolower( $child->nodeName );

			if ( 'li' === $name ) {
				$items[] = $this->render_list_item( $child, $ordered, $number );
				if ( $ordered ) {
					$number++;
				}
			} elseif ( 'ul' === $name || 'ol' === $name ) {
				$nested = $this->render_list( $child );
				if ( $items ) {
					$items[ count( $items ) - 1 ] .= "\n" . $this->indent( $nested, '  ' );
				}
			}
		}

		return implode( "\n", $items );
	}

	/**
	 * Render a list item.
	 *
	 * @param DOMElement $el Element.
	 * @param bool       $ordered Ordered list.
	 * @param int        $number Item number.
	 * @return string
	 */
	private function render_list_item( $el, $ordered, $number ) {
		$task = null;
		foreach ( $el->getElementsByTagName( 'input' ) as $input ) {
			if ( 'checkbox' === strtolower( $input->getAttribute( 'type' ) ) ) {
				$task = $input->hasAttribute( 'checked' ) ? 'x' : ' ';
				break;
			}
		}

		$blocks = $this->render_blocks( $el );
		$first  = $blocks ? array_shift( $blocks ) : '';
		$marker = $ordered ? $number . '. ' : '- ';

		if ( preg_match( '/^#{1,6}\s+/', $first ) ) {
			$first = preg_replace( '/^#{1,6}\s+/', '', $first );
		}

		if ( null !== $task ) {
			$first = '[' . $task . '] ' . $first;
		}

		$indent = str_repeat( ' ', strlen( $marker ) );
		$out    = rtrim( $marker . $first );

		foreach ( $blocks as $block ) {
			$out .= "\n" . $this->indent( $block, $indent );
		}

		return $out;
	}

	/**
	 * Render a table as GFM.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_table( $el ) {
		$rows = array();

		foreach ( $el->getElementsByTagName( 'tr' ) as $tr ) {
			$cells    = array();
			$is_head  = $tr->parentNode instanceof DOMElement && 'thead' === strtolower( $tr->parentNode->nodeName );

			foreach ( $tr->childNodes as $cell ) {
				if ( ! $cell instanceof DOMElement ) {
					continue;
				}

				$name = strtolower( $cell->nodeName );
				if ( 'td' !== $name && 'th' !== $name ) {
					continue;
				}

				$content = $this->inline_children( $cell );
				if ( '' === $content ) {
					$content = trim( implode( ' ', $this->render_blocks( $cell ) ) );
				}

				$content = str_replace( array( "\r", "\n", '|' ), array( '', ' ', '\\|' ), $content );
				$span    = max( 1, (int) $cell->getAttribute( 'colspan' ) );

				$cells[] = trim( $content );
				for ( $i = 1; $i < $span; $i++ ) {
					$cells[] = '';
				}

				if ( 'th' === $name ) {
					$is_head = true;
				}
			}

			if ( $cells ) {
				$rows[] = array(
					'cells' => $cells,
					'head'  => $is_head,
				);
			}
		}

		if ( ! $rows ) {
			return '';
		}

		$cols = 0;
		foreach ( $rows as $row ) {
			$cols = max( $cols, count( $row['cells'] ) );
		}

		if ( $cols < 2 ) {
			return trim( implode( ' — ', $rows[0]['cells'] ) );
		}

		$header = array_shift( $rows );
		$out    = '| ' . implode( ' | ', array_pad( $header['cells'], $cols, '' ) ) . ' |' . "\n";
		$out   .= '| ' . implode( ' | ', array_fill( 0, $cols, '---' ) ) . ' |' . "\n";

		foreach ( $rows as $row ) {
			$out .= '| ' . implode( ' | ', array_pad( $row['cells'], $cols, '' ) ) . ' |' . "\n";
		}

		return rtrim( $out );
	}

	/**
	 * Render a definition list.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_dl( $el ) {
		$out  = array();
		$term = '';

		foreach ( $el->childNodes as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			$name = strtolower( $child->nodeName );

			if ( 'dt' === $name ) {
				$term = $this->inline_children( $child );
			} elseif ( 'dd' === $name ) {
				$definition = trim( implode( "\n\n", $this->render_blocks( $child ) ) );
				$out[]      = ( '' !== $term ? '**' . $term . '**' : '' ) . "\n: " . $definition;
				$term       = '';
			}
		}

		return implode( "\n\n", $out );
	}

	/**
	 * Render a figure.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_figure( $el ) {
		$image   = '';
		$table   = '';
		$caption = '';

		foreach ( $el->childNodes as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			$name = strtolower( $child->nodeName );

			if ( 'img' === $name ) {
				$image = $this->render_image( $child );
			} elseif ( 'table' === $name ) {
				$table = $this->render_table( $child );
			} elseif ( 'figcaption' === $name ) {
				$caption = $this->inline_children( $child );
			}
		}

		if ( '' === $image && '' === $table ) {
			$images = $el->getElementsByTagName( 'img' );
			if ( $images->length ) {
				$image = $this->render_image( $images->item( 0 ) );
			}

			if ( '' === $image ) {
				$tables = $el->getElementsByTagName( 'table' );
				if ( $tables->length ) {
					$table = $this->render_table( $tables->item( 0 ) );
				}
			}
		}

		return trim( $image . $table . ( '' !== $caption ? "\n\n*" . $caption . '*' : '' ) );
	}

	/**
	 * Render a details element.
	 *
	 * @param DOMElement $el Element.
	 * @return string
	 */
	private function render_details( $el ) {
		$summary = '';
		$blocks  = array();
		$inline  = '';

		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof DOMElement && 'summary' === strtolower( $child->nodeName ) ) {
				$summary = $this->inline_children( $child );
				continue;
			}

			if ( $child instanceof DOMText ) {
				$inline .= $this->escape_text( $this->clean_text( $child->nodeValue ) );
				continue;
			}

			if ( $child instanceof DOMElement ) {
				if ( $this->is_block( strtolower( $child->nodeName ) ) ) {
					$this->flush_inline( $blocks, $inline );
					$block = $this->render_block( $child );
					if ( '' !== $block ) {
						$blocks[] = $block;
					}
				} else {
					$inline .= $this->render_inline( $child );
				}
			}
		}

		$this->flush_inline( $blocks, $inline );

		$content = trim( implode( "\n\n", $blocks ) );

		return trim(
			( '' !== $summary ? '**' . $summary . '**' : '' ) .
			( '' !== $content ? "\n\n" . $content : '' )
		);
	}

	/**
	 * Build YAML front matter.
	 *
	 * @return array
	 */
	private function build_frontmatter() {
		$strict = ! empty( $this->args['strict_frontmatter'] );

		$title = $this->meta_value( 'name', 'title' );
		if ( '' === $title ) {
			$title = $this->meta_value( 'property', 'og:title' );
		}
		if ( '' === $title && ! $strict ) {
			$title = (string) $this->args['title'];
		}
		if ( '' === $title && ! $strict ) {
			$title = $this->meta['title_tag'];
		}

		$description = $this->meta_value( 'name', 'description' );
		if ( '' === $description ) {
			$description = $this->meta_value( 'property', 'og:description' );
		}
		if ( '' === $description && ! $strict ) {
			$description = (string) $this->args['description'];
		}

		$image = $this->meta_value( 'property', 'og:image' );
		if ( '' === $image ) {
			$image = $this->meta_value( 'name', 'twitter:image' );
		}
		if ( '' === $image && ! $strict ) {
			$image = (string) $this->args['image'];
		}

		$data = array();
		$yaml = array();

		if ( '' !== $title ) {
			$data['title'] = $title;
			$yaml[]        = 'title: ' . $this->yaml_scalar( $title );
		}
		if ( '' !== $description ) {
			$data['description'] = $description;
			$yaml[]              = 'description: ' . $this->yaml_scalar( $description );
		}
		if ( '' !== $image ) {
			$data['image'] = $image;
			$yaml[]        = 'image: ' . $this->yaml_scalar( $image );
		}

		$agent = is_array( $this->args['agent'] ) ? $this->args['agent'] : array();
		if ( ! empty( $agent['endpoint'] ) ) {
			$yaml[] = 'agent:';
			if ( ! empty( $agent['instructions'] ) ) {
				$yaml[] = '  instructions: ' . $this->yaml_scalar( $agent['instructions'] );
			}
			$yaml[] = '  endpoint: ' . $this->yaml_scalar( $agent['endpoint'] );
			$yaml[] = '  method: ' . $this->yaml_scalar( isset( $agent['method'] ) ? $agent['method'] : 'GET' );
			if ( ! empty( $agent['documentation'] ) ) {
				$yaml[] = '  documentation: ' . $this->yaml_scalar( $agent['documentation'] );
			}
		}

		if ( ! $yaml ) {
			return array(
				'yaml' => '',
				'data' => $data,
			);
		}

		return array(
			'yaml' => "---\n" . implode( "\n", $yaml ) . "\n---",
			'data' => $data,
		);
	}

	/**
	 * Read a meta value.
	 *
	 * @param string $group name|property.
	 * @param string $key Key.
	 * @return string
	 */
	private function meta_value( $group, $key ) {
		return isset( $this->meta[ $group ][ $key ] ) ? $this->meta[ $group ][ $key ] : '';
	}

	/**
	 * Assemble the document.
	 *
	 * @param string $yaml Front matter.
	 * @param string $body Body.
	 * @return string
	 */
	private function assemble( $yaml, $body ) {
		$parts = array();

		if ( '' !== $yaml ) {
			$parts[] = $yaml;
		}
		if ( '' !== $body ) {
			$parts[] = $body;
		}

		if ( $this->jsonld ) {
			$json = implode( "\n", array_map( 'trim', $this->jsonld ) );
			if ( '' !== $json ) {
				$fence   = $this->fence_for( $json );
				$parts[] = $fence . "json\n" . $json . "\n" . $fence;
			}
		}

		return rtrim( implode( "\n\n", $parts ) ) . "\n";
	}

	/**
	 * YAML scalar.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function yaml_scalar( $value ) {
		$value = $this->one_line( $value );

		if ( '' === $value ) {
			return '';
		}

		if (
			preg_match( '/^[A-Za-z0-9][A-Za-z0-9 .,_()\-\/:&+!?\'"%]*$/u', $value ) &&
			false === strpos( $value, ': ' ) &&
			false === strpos( $value, ' #' )
		) {
			return $value;
		}

		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $value ) . '"';
	}

	/**
	 * Collapse whitespace in a text node.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function clean_text( $text ) {
		return preg_replace( '/\s+/u', ' ', (string) $text );
	}

	/**
	 * Normalize inline Markdown.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function normalize_inline( $text ) {
		$text = preg_replace( '/[ \t]+/u', ' ', $text );
		$text = preg_replace( '/ *\\\\\n */u', "\\\n", $text );
		$text = preg_replace( '/\n{3,}/u', "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Collapse a string to one line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function one_line( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Escape Markdown syntax in text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function escape_text( $text ) {
		$text = preg_replace( '/([\\\\`*_\[\]])/u', '\\\\$1', $text );
		$text = preg_replace( '/<(?=[a-zA-Z\/!?])/u', '&lt;', $text );

		return $text;
	}

	/**
	 * Escape line starts that would become block syntax.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function protect_line_starts( $text ) {
		$lines = explode( "\n", $text );

		foreach ( $lines as &$line ) {
			if ( preg_match( '/^(#{1,6}\s|>\s|[-+]\s|\d+\.\s)/', $line ) ) {
				$line = '\\' . $line;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Wrap content unless it is empty.
	 *
	 * @param string $content Content.
	 * @param string $marker Marker.
	 * @return string
	 */
	private function wrap( $content, $marker ) {
		$content = trim( $content );

		return '' === $content ? '' : $marker . $content . $marker;
	}

	/**
	 * Resolve a URL against the page URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function resolve_url( $url ) {
		$url = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		if ( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $url, $matches ) ) {
			$scheme = strtolower( $matches[1] );
			if ( ! in_array( $scheme, array( 'http', 'https', 'mailto', 'tel', 'sms', 'ftp' ), true ) ) {
				return '';
			}
		}

		if ( '#' === $url[0] ) {
			return $this->base_url . $url;
		}

		if ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:|//)#i', $url ) ) {
			if ( 0 === strpos( $url, '//' ) ) {
				$scheme = wp_parse_url( $this->base_url, PHP_URL_SCHEME );
				return ( $scheme ? $scheme : 'https' ) . ':' . $url;
			}
			return $url;
		}

		$base = wp_parse_url( $this->base_url );

		if ( ! is_array( $base ) || empty( $base['host'] ) ) {
			return $url;
		}

		$scheme = isset( $base['scheme'] ) ? $base['scheme'] : 'https';
		$host   = $base['host'];
		$port   = isset( $base['port'] ) ? ':' . $base['port'] : '';

		if ( '/' === $url[0] ) {
			return $scheme . '://' . $host . $port . $url;
		}

		if ( '?' === $url[0] ) {
			$path = isset( $base['path'] ) ? $base['path'] : '/';
			return $scheme . '://' . $host . $port . $path . $url;
		}

		$fragment = '';
		if ( false !== strpos( $url, '#' ) ) {
			$fragment = substr( $url, strpos( $url, '#' ) );
			$url      = substr( $url, 0, strpos( $url, '#' ) );
		}

		$query = '';
		if ( false !== strpos( $url, '?' ) ) {
			$query = substr( $url, strpos( $url, '?' ) );
			$url   = substr( $url, 0, strpos( $url, '?' ) );
		}

		$path = isset( $base['path'] ) ? $base['path'] : '/';
		$dir  = substr( $path, 0, (int) strrpos( $path, '/' ) + 1 );
		$full = $dir . $url;

		$parts = array();
		foreach ( explode( '/', $full ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				array_pop( $parts );
				continue;
			}
			$parts[] = $part;
		}

		return $scheme . '://' . $host . $port . '/' . implode( '/', $parts ) . $query . $fragment;
	}

	/**
	 * Escape a Markdown destination.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function escape_destination( $url ) {
		if ( preg_match( '/[\s<>]/', $url ) ) {
			return '<' . str_replace( '>', '%3E', $url ) . '>';
		}

		return str_replace( array( '(', ')' ), array( '%28', '%29' ), $url );
	}

	/**
	 * Fence long enough for the content.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function fence_for( $text ) {
		$max = 0;

		if ( preg_match_all( '/`+/', $text, $matches ) ) {
			foreach ( $matches[0] as $run ) {
				$max = max( $max, strlen( $run ) );
			}
		}

		return str_repeat( '`', max( 3, $max + 1 ) );
	}

	/**
	 * Prefix every line.
	 *
	 * @param string $text Text.
	 * @param string $prefix Prefix.
	 * @return string
	 */
	private function prefix_lines( $text, $prefix ) {
		$lines = explode( "\n", $text );

		foreach ( $lines as &$line ) {
			$line = '' === $line ? rtrim( $prefix ) : $prefix . $line;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Indent continuation lines.
	 *
	 * @param string $text Text.
	 * @param string $indent Indent.
	 * @return string
	 */
	private function indent( $text, $indent ) {
		$lines = explode( "\n", $text );

		foreach ( $lines as &$line ) {
			if ( '' !== $line ) {
				$line = $indent . $line;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Is a tag a block?
	 *
	 * @param string $name Tag name.
	 * @return bool
	 */
	private function is_block( $name ) {
		return in_array( strtolower( $name ), self::BLOCK_TAGS, true );
	}
}
