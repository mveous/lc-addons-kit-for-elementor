<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads an HTML design and (a) reports what it contains and (b) converts it
 * into a native, editable Elementor element tree.
 *
 * Only a static parse: nothing in the HTML is executed or fetched, scripts and
 * styles are read as text, and external entities are disabled. The conversion
 * is deliberately conservative: it maps what it can read reliably (headings,
 * text, buttons, images, layout, spacing, colours, simple FAQ and pricing
 * patterns to LC Addons Kit widgets) and reports everything it could not
 * translate instead of guessing.
 *
 * @since 0.10.0
 */
class LCAKE_Mcp_Html_Engine {

	const MAX_BYTES = 600000;

	/** @var DOMDocument */
	private $dom;

	/** @var array selector => declarations */
	private $rules = array();

	/** @var array[] Two-part descendant rules: [ ancestor, target, declarations ]. */
	private $desc_rules = array();

	/** @var array css custom properties */
	private $vars = array();

	/** @var string[] */
	private $report = array();

	/** @var array id => true */
	private $used_ids = array();

	/** @var array hash => cleaned svg markup */
	private $svg_assets = array();

	/** @var array[] places where a form must be inserted */
	private $form_slots = array();

	/** @var array counters */
	private $stats = array( 'lc' => 0, 'core' => 0, 'containers' => 0 );

	/**
	 * @param string $html
	 * @return LCAKE_Mcp_Html_Engine|WP_Error
	 */
	public static function from_html( $html ) {
		$html = (string) $html;

		if ( '' === trim( $html ) ) {
			return new WP_Error( 'invalid_input', __( 'html is empty.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( strlen( $html ) > self::MAX_BYTES ) {
			return new WP_Error( 'invalid_input', __( 'html is larger than 600 KB. Send one page at a time.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		$engine      = new self();
		$engine->dom = new DOMDocument();
		$previous    = libxml_use_internal_errors( true );
		$engine->dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$engine->read_css();

		return $engine;
	}

	/* ------------------------------------------------------------------ */
	/* CSS                                                                 */
	/* ------------------------------------------------------------------ */

	private function read_css() {
		$css = '';
		foreach ( $this->dom->getElementsByTagName( 'style' ) as $style ) {
			$css .= "\n" . $style->textContent;
		}

		$css = preg_replace( '#/\*.*?\*/#s', '', $css );

		if ( preg_match_all( '/--([\w-]+)\s*:\s*([^;}]+)/', $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $v ) {
				$this->vars[ $v[1] ] = trim( $v[2] );
			}
		}

		// Drop @media/@supports/@keyframes blocks (breakpoints are reported separately).
		$flat = $css;
		for ( $i = 0; $i < 4; $i++ ) {
			$flat = preg_replace( '/@(?:media|supports|keyframes|font-face)[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/s', '', $flat );
		}

		if ( preg_match_all( '/([^{}@]+)\{([^{}]*)\}/', $flat, $rules, PREG_SET_ORDER ) ) {
			foreach ( $rules as $rule ) {
				$decls = $this->parse_declarations( $rule[2] );
				foreach ( explode( ',', $rule[1] ) as $selector ) {
					$selector = trim( preg_replace( '/\s*>\s*/', ' ', $selector ) );
					$simple   = '(?:[a-z][a-z0-9]*)?(?:[.#][\w-]+)*';
					if ( '' !== $selector && preg_match( '/^' . $simple . '$/i', $selector ) ) {
						$this->rules[ $selector ] = array_merge( $this->rules[ $selector ] ?? array(), $decls );
					} elseif ( preg_match( '/^(' . $simple . ')\s+(' . $simple . ')$/i', $selector, $pair ) && '' !== $pair[1] && '' !== $pair[2] ) {
						$this->desc_rules[] = array( $pair[1], $pair[2], $decls );
					}
				}
			}
		}
	}

	/**
	 * @param string $text
	 * @return array
	 */
	private function parse_declarations( $text ) {
		$out = array();
		foreach ( explode( ';', $text ) as $pair ) {
			$pos = strpos( $pair, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name  = strtolower( trim( substr( $pair, 0, $pos ) ) );
			$value = trim( substr( $pair, $pos + 1 ) );
			if ( '' === $name || '' === $value || 0 === strpos( $name, '--' ) ) {
				continue;
			}
			$out[ $name ] = preg_replace_callback(
				'/var\(\s*--([\w-]+)\s*(?:,[^)]*)?\)/',
				function ( $m ) {
					return $this->vars[ $m[1] ] ?? $m[0];
				},
				$value
			);
		}

		return $out;
	}

	/**
	 * Computed (cascade-lite) style of one element: tag, classes, id, inline.
	 *
	 * @param DOMElement $el
	 * @return array
	 */
	private function style_of( DOMElement $el ) {
		$tag   = strtolower( $el->tagName );
		$style = $this->rules[ $tag ] ?? array();

		foreach ( preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ) as $class ) {
			if ( '' === $class ) {
				continue;
			}
			$style = array_merge( $style, $this->rules[ '.' . $class ] ?? array(), $this->rules[ $tag . '.' . $class ] ?? array() );
		}

		if ( $el->getAttribute( 'id' ) ) {
			$style = array_merge( $style, $this->rules[ '#' . $el->getAttribute( 'id' ) ] ?? array() );
		}

		foreach ( $this->desc_rules as $rule ) {
			if ( $this->matches( $el, $rule[1] ) && $this->has_ancestor( $el, $rule[0] ) ) {
				$style = array_merge( $style, $rule[2] );
			}
		}

		if ( $el->getAttribute( 'style' ) ) {
			$style = array_merge( $style, $this->parse_declarations( $el->getAttribute( 'style' ) ) );
		}

		return $style;
	}

	/**
	 * Whether an element matches a simple selector (tag, .class, #id, combos).
	 *
	 * @param DOMElement $el
	 * @param string     $selector
	 * @return bool
	 */
	private function matches( DOMElement $el, $selector ) {
		if ( ! preg_match( '/^([a-z][a-z0-9]*)?((?:[.#][\w-]+)*)$/i', $selector, $m ) ) {
			return false;
		}
		if ( '' !== $m[1] && strtolower( $m[1] ) !== strtolower( $el->tagName ) ) {
			return false;
		}
		$classes = preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) );
		if ( preg_match_all( '/([.#])([\w-]+)/', $m[2], $parts, PREG_SET_ORDER ) ) {
			foreach ( $parts as $part ) {
				if ( '.' === $part[1] && ! in_array( $part[2], $classes, true ) ) {
					return false;
				}
				if ( '#' === $part[1] && $el->getAttribute( 'id' ) !== $part[2] ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * @param DOMElement $el
	 * @param string     $selector
	 * @return bool
	 */
	private function has_ancestor( DOMElement $el, $selector ) {
		for ( $p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode ) {
			if ( $this->matches( $p, $selector ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Own style plus the inheritable text properties (color, text-align,
	 * font-size) from the nearest ancestor that sets them.
	 *
	 * @param DOMElement $el
	 * @return array
	 */
	private function text_style_of( DOMElement $el ) {
		$style = $this->style_of( $el );

		foreach ( array( 'color', 'text-align' ) as $prop ) {
			if ( isset( $style[ $prop ] ) ) {
				continue;
			}
			for ( $p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode ) {
				$ps = $this->style_of( $p );
				if ( isset( $ps[ $prop ] ) ) {
					$style[ $prop ] = $ps[ $prop ];
					break;
				}
			}
		}

		return $style;
	}

	private function color( $value ) {
		$value = strtolower( trim( (string) $value ) );

		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:[\s,\/]+([\d.]+%?))?\s*\)$/', $value, $m ) ) {
			$hex = sprintf( '#%02x%02x%02x', min( 255, $m[1] ), min( 255, $m[2] ), min( 255, $m[3] ) );
			if ( isset( $m[4] ) && '1' !== $m[4] && '100%' !== $m[4] ) {
				$alpha = false !== strpos( $m[4], '%' ) ? (float) $m[4] / 100 : (float) $m[4];
				$hex  .= sprintf( '%02x', (int) round( max( 0, min( 1, $alpha ) ) * 255 ) );
			}
			return $hex;
		}

		$named = array( 'white' => '#ffffff', 'black' => '#000000', 'transparent' => '' );
		return $named[ $value ] ?? '';
	}

	private function px( $value ) {
		if ( preg_match( '/^(-?[\d.]+)\s*(px|rem|em)?$/', trim( (string) $value ), $m ) ) {
			return (float) $m[1] * ( ( isset( $m[2] ) && in_array( $m[2], array( 'rem', 'em' ), true ) ) ? 16 : 1 );
		}

		return null;
	}

	/**
	 * @param string $value css shorthand
	 * @return array|null Elementor dimensions.
	 */
	private function box( $value ) {
		$parts = preg_split( '/\s+/', trim( (string) $value ) );
		$nums  = array();
		foreach ( $parts as $p ) {
			$n = $this->px( 'auto' === $p ? '0' : $p );
			if ( null === $n ) {
				return null;
			}
			$nums[] = $n;
		}
		if ( empty( $nums ) || count( $nums ) > 4 ) {
			return null;
		}
		$t = $nums[0];
		$r = $nums[1] ?? $t;
		$b = $nums[2] ?? $t;
		$l = $nums[3] ?? $r;

		return array( 'unit' => 'px', 'top' => (string) $t, 'right' => (string) $r, 'bottom' => (string) $b, 'left' => (string) $l, 'isLinked' => ( $t === $r && $r === $b && $b === $l ) );
	}

	/* ------------------------------------------------------------------ */
	/* Analysis                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array
	 */
	public function analyze() {
		$css    = '';
		foreach ( $this->dom->getElementsByTagName( 'style' ) as $style ) {
			$css .= $style->textContent;
		}

		preg_match_all( '/#[0-9a-fA-F]{3,8}\b|rgba?\([^)]+\)/', $css, $c );
		$colors = array_count_values( array_map( 'strtolower', $c[0] ) );
		arsort( $colors );

		preg_match_all( '/font-family\s*:\s*([^;}]+)/i', $css, $f );
		$fonts = array_count_values( array_map( 'trim', $f[1] ) );
		arsort( $fonts );

		preg_match_all( '/@media[^{]*\(\s*(?:max|min)-width\s*:\s*(\d+)px/i', $css, $bp );

		$links = array();
		foreach ( $this->dom->getElementsByTagName( 'link' ) as $link ) {
			$href = $link->getAttribute( 'href' );
			if ( false !== strpos( $href, 'fonts.googleapis.com' ) ) {
				$links[] = $href;
			}
		}

		$scripts   = array();
		$libraries = array();
		$inline    = 0;
		foreach ( $this->dom->getElementsByTagName( 'script' ) as $script ) {
			if ( $script->getAttribute( 'src' ) ) {
				$libraries[] = $script->getAttribute( 'src' );
			} else {
				$inline++;
				$scripts[] = $script->textContent;
			}
		}
		$js = implode( "\n", $scripts );

		$interactions = array();
		$checks       = array(
			'scroll animations'      => '/IntersectionObserver|scroll/i',
			'timers / counters'      => '/setInterval|setTimeout|requestAnimationFrame/i',
			'click handlers'         => '/addEventListener\(\s*[\'"]click|onclick/i',
			'form handling'          => '/addEventListener\(\s*[\'"]submit|onsubmit|fetch\(|XMLHttpRequest/i',
			'menu toggle'            => '/classList\.toggle|menu/i',
			'slider / carousel'      => '/slider|carousel|swiper|slick/i',
		);
		foreach ( $checks as $label => $pattern ) {
			if ( $js && preg_match( $pattern, $js ) ) {
				$interactions[] = $label;
			}
		}

		$body = $this->dom->getElementsByTagName( 'body' )->item( 0 );
		$sections = array();
		$images   = array();

		if ( $body ) {
			foreach ( $this->top_sections( $body ) as $section ) {
				$sections[] = $this->describe_section( $section );
			}
			foreach ( $body->getElementsByTagName( 'img' ) as $img ) {
				$images[] = array( 'src' => $img->getAttribute( 'src' ), 'alt' => $img->getAttribute( 'alt' ) );
			}
		}

		return array(
			'title'          => ( $t = $this->dom->getElementsByTagName( 'title' )->item( 0 ) ) ? trim( $t->textContent ) : '',
			'sections'       => $sections,
			'colors'         => array_slice( array_keys( $colors ), 0, 10 ),
			'css_variables'  => $this->vars,
			'fonts'          => array_slice( array_keys( $fonts ), 0, 4 ),
			'google_fonts'   => $links,
			'breakpoints'    => array_values( array_unique( array_map( 'intval', $bp[1] ) ) ),
			'images'         => array_slice( $images, 0, 40 ),
			'javascript'     => array(
				'inline_scripts' => $inline,
				'libraries'      => $libraries,
				'interactions'   => $interactions,
				'suggested_replacements' => $this->js_replacements( $js ),
				'note'           => $interactions || $libraries ? 'JavaScript behaviour is not converted. Use LC Addons Kit widgets for sliders, accordions, tabs, counters and popups instead of copying scripts.' : 'No JavaScript behaviour found.',
			),
		);
	}

	/**
	 * What to use instead of copying a script.
	 *
	 * @param string $js
	 * @return array[]
	 */
	private function js_replacements( $js ) {
		$map = array(
			array( '/IntersectionObserver|scroll/i', 'scroll animations', 'Elementor entrance animation (Advanced, Motion Effects) on the element' ),
			array( '/setInterval|setTimeout|countdown|deadline/i', 'timer or counter', 'lcake-kit-funfact for numbers; lcake-kit-countdown-timer for a countdown' ),
			array( '/slider|carousel|swiper|slick/i', 'slider or carousel', 'lcake_kit_testimonial for quote sliders, lcake-kit-filterable-gallery for images, lcake-kit-post-grid for posts' ),
			array( '/\btabs?\b|data-tab/i', 'tabs', 'lcake-kit-tab' ),
			array( '/accordion|collapse|faq/i', 'accordion', 'lcake-kit-faq or lcake-kit-accordion' ),
			array( '/modal|popup|lightbox/i', 'popup or lightbox', 'the LC gallery (lcake-kit-filterable-gallery) for a lightbox' ),
			array( '/classList\.toggle|hamburger|menu/i', 'mobile menu', 'the theme header or an Elementor menu; do not rebuild it from widgets' ),
			array( '/addEventListener\(\s*["\']submit|onsubmit|fetch\(|XMLHttpRequest/i', 'form submission', 'a form plugin: call get-integration-options for contact_form and ask the user' ),
		);

		$out = array();
		if ( '' === $js ) {
			return $out;
		}
		foreach ( $map as $row ) {
			if ( preg_match( $row[0], $js ) ) {
				$out[] = array( 'behaviour' => $row[1], 'use_instead' => $row[2] );
			}
		}

		return $out;
	}

	/**
	 * Top-level content blocks: children of body, descending through a single wrapper.
	 *
	 * @param DOMElement $parent
	 * @return DOMElement[]
	 */
	private function top_sections( DOMElement $parent ) {
		$kids = $this->element_children( $parent, array( 'script', 'style', 'link', 'meta', 'noscript' ) );

		if ( 1 === count( $kids ) && in_array( strtolower( $kids[0]->tagName ), array( 'div', 'main', 'article' ), true ) ) {
			$inner = $this->element_children( $kids[0], array( 'script', 'style', 'link', 'meta', 'noscript' ) );
			// A plain wrapper is unwrapped; a wrapper that is itself a row/grid or has a background IS the section (a header bar, for example).
			$wrap_style = $this->style_of( $kids[0] );
			$is_layout  = in_array( strtolower( $wrap_style['display'] ?? '' ), array( 'flex', 'inline-flex', 'grid' ), true ) || ! empty( $wrap_style['background-color'] ) || ! empty( $wrap_style['background'] );
			if ( count( $inner ) > 1 && ! $is_layout ) {
				return $inner;
			}
		}

		return $kids;
	}

	/**
	 * @param DOMElement $el
	 * @param string[]   $skip
	 * @return DOMElement[]
	 */
	private function element_children( DOMElement $el, array $skip = array() ) {
		$out = array();
		foreach ( $el->childNodes as $node ) {
			if ( $node instanceof DOMElement && ! in_array( strtolower( $node->tagName ), $skip, true ) ) {
				$out[] = $node;
			}
		}

		return $out;
	}

	/**
	 * @param DOMElement $el
	 * @return array
	 */
	private function describe_section( DOMElement $el ) {
		$text    = trim( preg_replace( '/\s+/', ' ', $el->textContent ) );
		$heading = '';
		foreach ( array( 'h1', 'h2', 'h3' ) as $tag ) {
			$h = $el->getElementsByTagName( $tag )->item( 0 );
			if ( $h ) {
				$heading = trim( $h->textContent );
				break;
			}
		}

		$hint = trim( $el->tagName . ' ' . $el->getAttribute( 'id' ) . ' ' . $el->getAttribute( 'class' ) . ' ' . $heading );
		$cand = array();
		foreach ( LCAKE_Mcp_Widget_Knowledge::search( preg_replace( '/[-_]+/', ' ', $hint ), 'lc-addons-kit', 3 ) as $r ) {
			if ( $r['coverage'] >= 0.34 ) {
				$cand[] = array( 'widget_type' => $r['widget_type'], 'why' => 'matched ' . implode( ', ', $r['matched'] ) );
			}
		}

		$style = $this->style_of( $el );

		return array(
			'tag'              => strtolower( $el->tagName ),
			'id'               => $el->getAttribute( 'id' ),
			'class'            => $el->getAttribute( 'class' ),
			'heading'          => $heading,
			'text_sample'      => mb_substr( $text, 0, 120 ),
			'background'       => $this->color( $style['background-color'] ?? ( $style['background'] ?? '' ) ),
			'counts'           => array(
				'headings' => $el->getElementsByTagName( 'h1' )->length + $el->getElementsByTagName( 'h2' )->length + $el->getElementsByTagName( 'h3' )->length,
				'buttons'  => $el->getElementsByTagName( 'button' )->length + $el->getElementsByTagName( 'a' )->length,
				'images'   => $el->getElementsByTagName( 'img' )->length,
				'forms'    => $el->getElementsByTagName( 'form' )->length,
				'lists'    => $el->getElementsByTagName( 'ul' )->length + $el->getElementsByTagName( 'ol' )->length,
			),
			'lc_candidates'    => $cand,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Conversion                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array{elements: array, report: string[], stats: array}
	 */
	public function convert() {
		$body   = $this->dom->getElementsByTagName( 'body' )->item( 0 );
		$out    = array();
		$header = array();
		$footer = array();

		if ( $body ) {
			foreach ( $this->top_sections( $body ) as $section ) {
				$role = $this->site_role( $section );
				$node = $this->container_from( $section, false );
				if ( ! $node ) {
					continue;
				}
				// The site header and footer are NOT page content: they go to LC Kit's Header / Footer builder.
				if ( 'header' === $role ) {
					$header[] = $node;
				} elseif ( 'footer' === $role ) {
					$footer[] = $node;
				} else {
					$out[] = $node;
				}
			}
		}

		return array(
			'header'   => $header,
			'footer'   => $footer,
			'elements' => $out,
			'report'   => array_values( array_unique( $this->report ) ),
			'stats'    => $this->stats,
			'svg_assets' => $this->svg_assets,
			'form_slots' => $this->form_slots,
		);
	}

	/**
	 * The LC Addons Kit widget (and its settings) that replaces an Elementor core widget.
	 *
	 * @param string $type     Core widget name.
	 * @param array  $settings Core settings.
	 * @return array|null [ lc widget type, lc settings ].
	 */
	private function lc_equivalent( $type, array $settings ) {
		if ( 'heading' === $type ) {
			$s = array(
				'lcake_heading_text'      => $settings['title'] ?? '',
				'lcake_heading_tag'       => $settings['header_size'] ?? 'h2',
				'lcake_heading_alignment' => in_array( $settings['align'] ?? '', array( 'left', 'center', 'right' ), true ) ? $settings['align'] : 'left',
			);
			if ( ! empty( $settings['title_color'] ) ) {
				$s['lcake_heading_color'] = $settings['title_color'];
			}
			if ( ! empty( $settings['typography_typography'] ) ) {
				$s['lcake_heading_typography_typography'] = 'custom';
				foreach ( array( 'font_size', 'font_weight' ) as $k ) {
					if ( isset( $settings[ 'typography_' . $k ] ) ) {
						$s[ 'lcake_heading_typography_' . $k ] = $settings[ 'typography_' . $k ];
					}
				}
			}

			return array( 'lcake-kit-heading', $s );
		}

		if ( 'button' === $type ) {
			$s = array(
				'lcake_button_text'  => $settings['text'] ?? '',
				'lcake_button_link'  => $settings['link'] ?? array( 'url' => '#' ),
				'lcake_button_align' => in_array( $settings['align'] ?? '', array( 'center', 'right' ), true ) ? $settings['align'] : 'left',
			);
			if ( ! empty( $settings['background_color'] ) ) {
				$s['lcake_btn_bg_color_background'] = 'classic';
				$s['lcake_btn_bg_color_color']      = $settings['background_color'];
			}
			if ( ! empty( $settings['button_text_color'] ) ) {
				$s['lcake_btn_text_color'] = $settings['button_text_color'];
			}
			if ( ! empty( $settings['text_padding'] ) ) {
				$s['lcake_btn_padding'] = $settings['text_padding'];
			}
			if ( ! empty( $settings['border_radius'] ) ) {
				$s['lcake_btn_border_radius'] = $settings['border_radius'];
			}

			return array( 'lcake-kit-button', $s );
		}

		return null;
	}

	/**
	 * Is this top-level block the site header or footer?
	 *
	 * @param DOMElement $el
	 * @return string 'header', 'footer' or ''.
	 */
	private function site_role( DOMElement $el ) {
		$tag  = strtolower( $el->tagName );
		$hint = strtolower( $el->getAttribute( 'id' ) . ' ' . $el->getAttribute( 'class' ) );

		if ( 'header' === $tag || 'footer' === $tag ) {
			return $tag;
		}
		if ( 'nav' === $tag ) {
			return 'header';
		}
		if ( 'div' === $tag || 'section' === $tag ) {
			if ( preg_match( '/(^|[\s_-])(site[-_]?)?(footer|colophon)($|[\s_-])/', $hint ) ) {
				return 'footer';
			}
			if ( preg_match( '/(^|[\s_-])(site[-_]?)?(header|masthead|navbar|topbar)($|[\s_-])/', $hint ) ) {
				return 'header';
			}
		}

		return '';
	}

	/**
	 * A list of links becomes the LC Simple Menu widget instead of loose text.
	 *
	 * @param DOMElement $el  nav, ul or ol.
	 * @param string     $layout horizontal|vertical.
	 * @return array|null Widget node.
	 */
	private function menu_widget( DOMElement $el, $layout ) {
		$items = array();
		foreach ( $el->getElementsByTagName( 'a' ) as $a ) {
			$label = trim( preg_replace( '/\s+/', ' ', $a->textContent ) );
			if ( '' === $label ) {
				continue;
			}
			// A button-like link (call to action) is not a menu item.
			$class = strtolower( $a->getAttribute( 'class' ) );
			if ( preg_match( '/\b(btn|button|cta)\b/', $class ) ) {
				continue;
			}
			$href    = $a->getAttribute( 'href' );
			$items[] = array(
				'menu_text' => $label,
				'menu_link' => array( 'url' => $this->safe_url( $href ? $href : '#' ) ),
			);
		}
		if ( count( $items ) < 2 ) {
			return null;
		}

		return $this->widget( 'lcake-kit-simple-menu', array( 'menu_items' => $items, 'layout' => $layout ) );
	}

	/**
	 * @param DOMElement $el
	 * @return bool True when the element sits inside a footer.
	 */
	private function in_footer( DOMElement $el ) {
		for ( $n = $el->parentNode; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( 'footer' === strtolower( $n->tagName ) || 'footer' === $this->site_role( $n ) ) {
				return true;
			}
		}

		return false;
	}

	private function new_id() {
		do {
			$id = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
		} while ( isset( $this->used_ids[ $id ] ) );
		$this->used_ids[ $id ] = true;

		return $id;
	}

	/**
	 * @param string $type
	 * @param array  $settings
	 * @return array|null
	 */
	private function widget( $type, array $settings ) {
		// LC Addons Kit first: use the LC equivalent of an Elementor core widget whenever it is installed.
		$lc = $this->lc_equivalent( $type, $settings );
		if ( $lc ) {
			$lc_filtered = LCAKE_Mcp_Widget_Catalog::filter_settings( $lc[0], $lc[1] );
			if ( ! is_wp_error( $lc_filtered ) ) {
				$type     = $lc[0];
				$settings = $lc[1];
			}
		}

		$filtered = LCAKE_Mcp_Widget_Catalog::filter_settings( $type, $settings );
		if ( is_wp_error( $filtered ) ) {
			$this->report[] = sprintf( 'Skipped a %s widget: %s', $type, $filtered->get_error_message() );
			return null;
		}
		list( $clean, $warnings ) = $filtered;

		foreach ( $warnings as $w ) {
			$this->report[] = $w;
		}
		if ( 0 === strpos( $type, 'lcake-' ) ) {
			$this->stats['lc']++;
		} else {
			$this->stats['core']++;
		}

		return array( 'id' => $this->new_id(), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $clean, 'elements' => array() );
	}

	/**
	 * @param DOMElement $el
	 * @param bool       $nested
	 * @return array|null
	 */
	private function container_from( DOMElement $el, $nested ) {
		$tag = strtolower( $el->tagName );

		if ( in_array( $tag, array( 'script', 'style', 'link', 'meta', 'noscript', 'template' ), true ) ) {
			return null;
		}

		$style = $this->style_of( $el );
		$kids  = $this->element_children( $el, array( 'script', 'style', 'link', 'meta', 'noscript' ) );

		// A "pattern" section becomes one LC widget.
		$lc = $this->lc_pattern( $el, $kids );
		if ( $lc ) {
			$settings = $this->container_settings( $el, $style, $nested, true );
			$children = array( $lc );
			$heading  = $this->heading_before( $el );
			if ( $heading ) {
				array_unshift( $children, $heading );
			}
			$this->stats['containers']++;

			return array( 'id' => $this->new_id(), 'elType' => 'container', 'settings' => $settings, 'elements' => $children, 'isInner' => $nested );
		}

		$children = array();
		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$text = trim( $child->textContent );
				if ( '' !== $text && count( $kids ) > 0 ) {
					$w = $this->widget( 'text-editor', array( 'editor' => '<p>' . esc_html( $text ) . '</p>' ) );
					$w && $children[] = $w;
				}
				continue;
			}
			if ( ! $child instanceof DOMElement ) {
				continue;
			}
			$node = $this->convert_element( $child );
			if ( $node ) {
				$children[] = $node;
			}
		}

		// Leaf container with only text.
		if ( empty( $children ) && '' !== trim( $el->textContent ) ) {
			// Keep the text's own look (a logo or label: colour, size, weight).
			$ls = array( 'editor' => '<p>' . esc_html( trim( $el->textContent ) ) . '</p>' );
			$this->apply_text_style( $ls, $this->text_style_of( $el ), 'text_color' );
			$w = $this->widget( 'text-editor', $ls );
			$w && $children[] = $w;
		}

		if ( empty( $children ) && $nested ) {
			return null;
		}

		$settings        = $this->container_settings( $el, $style, $nested, false );
		$container_count = count( wp_list_filter( $children, array( 'elType' => 'container' ) ) );

		// Equal-width card rows: give each child a share of the row.
		// In a bar-style row (logo, menu, button) items keep their natural size instead of shrinking each other (a button text must not wrap).
		if ( 'row' === ( $settings['flex_direction'] ?? '' ) && count( $children ) >= 2 && $container_count < count( $children ) ) {
			foreach ( $children as &$c ) {
				if ( 'widget' === $c['elType'] ) {
					$c['settings']['_flex_size'] = 'none';
				}
			}
			unset( $c );
		}

		$all_containers = ! empty( $children ) && count( $children ) === $container_count;
		// Only rows made of cards/columns get equal shares. A header bar (logo, menu, button) keeps each item at its natural width.
		if ( 'row' === ( $settings['flex_direction'] ?? '' ) && $all_containers && count( $children ) >= 2 && count( $children ) <= 6 ) {
			$gap   = (float) ( $settings['flex_gap']['size'] ?? 0 );
			$inner = 1140 - (float) ( $settings['padding']['left'] ?? 0 ) - (float) ( $settings['padding']['right'] ?? 0 );
			$share = floor( ( ( 100 - ( $gap > 0 ? $gap / max( $inner, 300 ) * 100 * ( count( $children ) - 1 ) : 0 ) ) / count( $children ) - 0.5 ) * 10 ) / 10;
			foreach ( $children as &$c ) {
				if ( 'container' === $c['elType'] ) {
					$c['settings']['width'] = array( 'unit' => '%', 'size' => $share );
				} else {
					$c['settings']['_element_width']        = 'initial';
					$c['settings']['_element_custom_width'] = array( 'unit' => '%', 'size' => $share );
				}
			}
			unset( $c );
			$settings['flex_wrap'] = 'wrap';
		}

		$this->stats['containers']++;

		return array( 'id' => $this->new_id(), 'elType' => 'container', 'settings' => $settings, 'elements' => $children, 'isInner' => $nested );
	}

	/**
	 * @param DOMElement $el
	 * @param array      $style
	 * @param bool       $nested
	 * @param bool       $column Force column direction.
	 * @return array
	 */
	private function container_settings( DOMElement $el, array $style, $nested, $column ) {
		$settings = array( 'content_width' => $nested ? 'full' : 'boxed', 'flex_direction' => 'column' );
		$display  = strtolower( $style['display'] ?? '' );

		if ( ! $column ) {
			if ( 'flex' === $display || 'inline-flex' === $display ) {
				$dir                        = strtolower( $style['flex-direction'] ?? 'row' );
				$settings['flex_direction'] = 0 === strpos( $dir, 'column' ) ? 'column' : 'row';
			} elseif ( 'grid' === $display ) {
				$settings['flex_direction'] = 'row';
				$settings['flex_wrap']      = 'wrap';
			}
		}

		$bg = $this->color( $style['background-color'] ?? ( $style['background'] ?? '' ) );
		if ( $bg ) {
			$settings['background_background'] = 'classic';
			$settings['background_color']      = $bg;
		} else {
			$bg_value = (string) ( $style['background-image'] ?? ( $style['background'] ?? '' ) );
			$gradient = $this->gradient_settings( $bg_value );
			if ( $gradient ) {
				$settings = array_merge( $settings, $gradient );
			} elseif ( preg_match( '/url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', $bg_value, $img ) && ! preg_match( '/^data:/i', $img[1] ) ) {
				$settings['background_background'] = 'classic';
				$settings['background_image']      = array( 'url' => $this->safe_url( $img[1] ), 'id' => '' );
				$settings['background_size']       = 'cover';
				$settings['background_position']   = 'center center';
			} elseif ( '' !== $bg_value && 'none' !== $bg_value ) {
				$this->report[] = 'A background (' . mb_substr( $bg_value, 0, 40 ) . ') could not be converted. Check it in Elementor, Style, Background.';
			}
		}

		if ( ! empty( $style['padding'] ) && ( $box = $this->box( $style['padding'] ) ) ) {
			$settings['padding'] = $box;
		}
		if ( ! empty( $style['margin'] ) && ( $box = $this->box( $style['margin'] ) ) && ! $nested ) {
			$settings['margin'] = $box;
		}

		$gap = $this->px( $style['gap'] ?? ( $style['column-gap'] ?? '' ) );
		if ( null !== $gap ) {
			$settings['flex_gap'] = array( 'unit' => 'px', 'size' => $gap, 'column' => (string) $gap, 'row' => (string) $gap, 'isLinked' => true );
		}

		$max = $this->px( $style['max-width'] ?? '' );
		if ( null !== $max && $max > 300 ) {
			$settings['boxed_width'] = array( 'unit' => 'px', 'size' => $max );
		}

		$min = $this->px( $style['min-height'] ?? '' );
		if ( null !== $min ) {
			$settings['min_height'] = array( 'unit' => 'px', 'size' => $min );
		}

		$map = array( 'center' => 'center', 'flex-start' => 'flex-start', 'start' => 'flex-start', 'flex-end' => 'flex-end', 'end' => 'flex-end', 'space-between' => 'space-between', 'space-around' => 'space-around' );
		if ( isset( $style['justify-content'], $map[ $style['justify-content'] ] ) ) {
			$settings['flex_justify_content'] = $map[ $style['justify-content'] ];
		}
		if ( isset( $style['align-items'], $map[ $style['align-items'] ] ) ) {
			$settings['flex_align_items'] = $map[ $style['align-items'] ];
		}

		if ( ! $nested && $el->getAttribute( 'id' ) ) {
			$settings['_element_id'] = sanitize_html_class( $el->getAttribute( 'id' ) );
		}

		return $settings;
	}

	/**
	 * @param DOMElement $el
	 * @return array|null Element node (widget or container).
	 */
	private function convert_element( DOMElement $el ) {
		$tag   = strtolower( $el->tagName );
		$style = in_array( $tag, array( 'a', 'button' ), true ) ? $this->style_of( $el ) : $this->text_style_of( $el );
		$text  = trim( preg_replace( '/\s+/', ' ', $el->textContent ) );

		switch ( true ) {
			case in_array( $tag, array( 'script', 'style', 'link', 'meta', 'noscript', 'template' ), true ):
				return null;

			case 1 === preg_match( '/^h[1-6]$/', $tag ):
				if ( '' === $text ) {
					return null;
				}
				$s = array( 'title' => $text, 'header_size' => $tag );
				$this->apply_text_style( $s, $style, 'title_color' );
				return $this->widget( 'heading', $s );

			case 'p' === $tag || 'blockquote' === $tag || 'ul' === $tag || 'ol' === $tag || 'small' === $tag:
				// A list made only of links is a menu: use the LC Simple Menu widget.
				if ( ( 'ul' === $tag || 'ol' === $tag ) && $el->getElementsByTagName( 'a' )->length >= 2 && $el->getElementsByTagName( 'a' )->length === $el->getElementsByTagName( 'li' )->length ) {
					$menu = $this->menu_widget( $el, $this->in_footer( $el ) ? 'vertical' : 'horizontal' );
					if ( $menu ) {
						return $menu;
					}
				}
				if ( '' === $text ) {
					// No text, but maybe an icon or image inside (a <p> used as a wrapper).
					return $this->element_children( $el ) ? $this->container_from( $el, true ) : null;
				}
				$s = array( 'editor' => $this->safe_inner( $el, $tag ) );
				$this->apply_text_style( $s, $style, 'text_color' );
				return $this->widget( 'text-editor', $s );

			case 'i' === $tag && 1 === preg_match( '/\bfa[srlbd]?\b|\bfa-/', $el->getAttribute( 'class' ) ):
				return $this->icon_widget( $el );

			case 'span' === $tag || 'strong' === $tag || 'em' === $tag || 'b' === $tag || 'i' === $tag || 'label' === $tag:
				if ( '' === $text ) {
					return null;
				}
				$s = array( 'editor' => '<p>' . esc_html( $text ) . '</p>' );
				$this->apply_text_style( $s, $style, 'text_color' );
				return $this->widget( 'text-editor', $s );

			case 'a' === $tag || 'button' === $tag:
				if ( '' === $text && ! $el->getElementsByTagName( 'img' )->length ) {
					return null;
				}
				$href = $el->getAttribute( 'href' );
				$s    = array( 'text' => $text ? $text : 'Button', 'link' => array( 'url' => $this->safe_url( $href ? $href : '#' ), 'is_external' => '', 'nofollow' => '' ) );
				$bg   = $this->color( $style['background-color'] ?? ( $style['background'] ?? '' ) );
				$fg   = $this->color( $style['color'] ?? '' );

				// A link with no background, border or padding is a text link (menu item, footer link), not a button.
				if ( 'a' === $tag && ! $bg && empty( $style['border'] ) && empty( $style['padding'] ) && ! $el->getElementsByTagName( 'img' )->length && '' !== $text ) {
					$css  = ( $fg ? 'color:' . $fg . ';' : '' ) . 'text-decoration:' . ( false !== stripos( (string) ( $style['text-decoration'] ?? '' ), 'underline' ) ? 'underline' : 'none' ) . ';';
					$link = '<a href="' . esc_attr( $s['link']['url'] ) . '" style="' . esc_attr( $css ) . '">' . esc_html( $text ) . '</a>';
					$ts   = array( 'editor' => '<p>' . $link . '</p>' );
					if ( ! empty( $style['font-weight'] ) && (int) $style['font-weight'] >= 600 ) {
						$ts['editor'] = '<p><strong>' . $link . '</strong></p>';
					}
					return $this->widget( 'text-editor', $ts );
				}

				if ( ! empty( $style['border-radius'] ) && ( $rad = $this->box( $style['border-radius'] ) ) ) {
					$s['border_radius'] = $rad;
				}
				if ( ! empty( $style['padding'] ) && ( $pad = $this->box( $style['padding'] ) ) ) {
					$s['text_padding'] = $pad;
				}
				if ( $bg ) {
					$s['background_color'] = $bg;
				}
				if ( $fg ) {
					$s['button_text_color'] = $fg;
				}
				$inherit = $this->text_style_of( $el );
				if ( in_array( strtolower( $inherit['text-align'] ?? '' ), array( 'center', 'right' ), true ) ) {
					$s['align'] = strtolower( $inherit['text-align'] );
				}
				return $this->widget( 'button', $s );

			case 'img' === $tag:
				$src = $el->getAttribute( 'src' );
				if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
					$this->report[] = 'An image with a missing or inline (data:) source was skipped; add it from the media library.';
					return null;
				}
				return $this->widget( 'image', array( 'image' => array( 'url' => $this->safe_url( $src ), 'id' => '' ), 'image_size' => 'full' ) );

			case 'hr' === $tag:
				return $this->widget( 'divider', array() );

			case 'br' === $tag:
				return null;

			case 'form' === $tag:
				return $this->form_slot( $el );

			case 'input' === $tag || 'textarea' === $tag || 'select' === $tag:
				$this->report[] = 'A form field outside a <form> was skipped.';
				return null;

			case 'svg' === $tag:
				return $this->svg_widget( $el );

			case 'iframe' === $tag:
				return $this->iframe_widget( $el );

			case 'video' === $tag:
				$src = $el->getAttribute( 'src' );
				if ( '' === $src && ( $source = $el->getElementsByTagName( 'source' )->item( 0 ) ) ) {
					$src = $source->getAttribute( 'src' );
				}
				if ( '' === $src ) {
					return null;
				}
				return $this->widget( 'video', array( 'video_type' => 'hosted', 'hosted_url' => array( 'url' => $this->safe_url( $src ), 'id' => '' ) ) );

			case 'canvas' === $tag || 'audio' === $tag:
				$this->report[] = sprintf( 'A <%s> element was not converted (it needs script or media the AI cannot copy). Replace it with a widget.', $tag );
				return null;

			case 'details' === $tag:
				return null; // Handled by lc_pattern at the parent.

			default:
				// Layout wrapper (div, section, header, footer, nav, article, li, figure, ...).
				$kids = $this->element_children( $el, array( 'script', 'style', 'link', 'meta', 'noscript' ) );

				if ( 'nav' === $tag && $el->getElementsByTagName( 'a' )->length ) {
					$menu = $this->menu_widget( $el, $this->in_footer( $el ) ? 'vertical' : 'horizontal' );
					if ( $menu ) {
						return $menu;
					}
				}

				// Collapse a pass-through wrapper that adds no layout or styling.
				if ( 1 === count( $kids ) && empty( $style ) ) {
					$only = $kids[0];
					$t    = strtolower( $only->tagName );
					if ( in_array( $t, array( 'div', 'section', 'article' ), true ) ) {
						return $this->container_from( $only, true );
					}
				}

				return $this->container_from( $el, true );
		}
	}

	/**
	 * @param array  $settings
	 * @param array  $style
	 * @param string $color_key
	 */
	private function apply_text_style( array &$settings, array $style, $color_key ) {
		$color = $this->color( $style['color'] ?? '' );
		if ( ! $color && 'title_color' === $color_key ) {
			// Headings default to Elementor's accent blue; a plain HTML heading uses the body colour.
			$color = $this->color( $this->rules['body']['color'] ?? '' );
			$color = $color ? $color : '#111827';
		}
		if ( $color ) {
			$settings[ $color_key ] = $color;
		}

		$align = strtolower( $style['text-align'] ?? '' );
		if ( in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
			$settings['align'] = $align;
		}

		$size   = $this->px( $style['font-size'] ?? '' );
		$weight = $style['font-weight'] ?? '';
		if ( null !== $size || '' !== $weight ) {
			$settings['typography_typography'] = 'custom';
			if ( null !== $size ) {
				$settings['typography_font_size'] = array( 'unit' => 'px', 'size' => $size );
			}
			if ( preg_match( '/^(bold|\d{3})$/', (string) $weight ) ) {
				$settings['typography_font_weight'] = 'bold' === $weight ? '700' : $weight;
			}
		}
	}

	/**
	 * Inner HTML limited to basic formatting tags.
	 *
	 * @param DOMElement $el
	 * @param string     $tag
	 * @return string
	 */
	private function safe_inner( DOMElement $el, $tag ) {
		$html = '';
		foreach ( $el->childNodes as $child ) {
			$html .= $this->dom->saveHTML( $child );
		}
		$html = wp_kses(
			$html,
			array(
				'a'      => array( 'href' => true ),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'br'     => array(),
				'ul'     => array(),
				'ol'     => array(),
				'li'     => array(),
				'span'   => array(),
				'p'      => array(),
			)
		);

		return in_array( $tag, array( 'ul', 'ol' ), true ) ? '<' . $tag . '>' . $html . '</' . $tag . '>' : ( 'p' === $tag || 'small' === $tag ? '<p>' . $html . '</p>' : '<blockquote>' . $html . '</blockquote>' );
	}

	/**
	 * Returns the first descendant element matching the earliest tag in $tags.
	 *
	 * @param DOMElement $node Element to search in.
	 * @param string[]   $tags Tag names in priority order.
	 * @return DOMElement|null
	 */
	private static function first_tag( $node, array $tags ) {
		foreach ( $tags as $tag ) {
			$found = $node->getElementsByTagName( $tag )->item( 0 );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	private function safe_url( $url ) {
		$url = trim( (string) $url );
		if ( preg_match( '#^(https?:|/|\#|mailto:|tel:)#i', $url ) ) {
			$clean = esc_url_raw( $url );
			return $clean ? $clean : $url;
		}

		return '#';
	}

	/* ------------------------------------------------------------------ */
	/* Gradients, svg, media, icons, forms                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string $css
	 * @return string[] Top-level comma separated arguments.
	 */
	private function split_args( $css ) {
		$out   = array();
		$depth = 0;
		$cur   = '';
		foreach ( str_split( $css ) as $ch ) {
			if ( '(' === $ch ) {
				$depth++;
			} elseif ( ')' === $ch ) {
				$depth--;
			}
			if ( ',' === $ch && 0 === $depth ) {
				$out[] = trim( $cur );
				$cur   = '';
				continue;
			}
			$cur .= $ch;
		}
		$out[] = trim( $cur );

		return $out;
	}

	/**
	 * linear-/radial-gradient() to Elementor gradient background settings.
	 *
	 * @param string $value
	 * @return array|null
	 */
	private function gradient_settings( $value ) {
		if ( ! preg_match( '/(linear|radial)-gradient\((.*)\)\s*$/is', trim( $value ), $m ) ) {
			return null;
		}

		$args  = $this->split_args( $m[2] );
		$angle = 180;
		$dirs  = array( 'to top' => 0, 'to right' => 90, 'to bottom' => 180, 'to left' => 270, 'to top right' => 45, 'to right top' => 45, 'to bottom right' => 135, 'to right bottom' => 135, 'to bottom left' => 225, 'to left bottom' => 225, 'to top left' => 315, 'to left top' => 315 );

		if ( $args && preg_match( '/^(-?[\d.]+)deg$/i', $args[0], $a ) ) {
			$angle = (float) $a[1];
			array_shift( $args );
		} elseif ( $args && isset( $dirs[ strtolower( $args[0] ) ] ) ) {
			$angle = $dirs[ strtolower( $args[0] ) ];
			array_shift( $args );
		} elseif ( $args && 'radial' === $m[1] && ! $this->color( preg_replace( '/\s+[\d.]+%?$/', '', $args[0] ) ) ) {
			array_shift( $args ); // Shape, size or position of a radial gradient.
		}

		$stops = array();
		foreach ( $args as $arg ) {
			if ( preg_match( '/^(.*?)(?:\s+(-?[\d.]+)%)?$/s', trim( $arg ), $sm ) ) {
				$c = $this->color( trim( $sm[1] ) );
				if ( $c ) {
					$stops[] = array( $c, isset( $sm[2] ) && '' !== $sm[2] ? (float) $sm[2] : null );
				}
			}
		}
		if ( count( $stops ) < 2 ) {
			return null;
		}
		if ( count( $stops ) > 2 ) {
			$this->report[] = 'A gradient with more than two colours was simplified to its first and last colour (Elementor containers take two; add the middle colours with add-custom-css).';
		}

		$first = $stops[0];
		$last  = $stops[ count( $stops ) - 1 ];

		return array(
			'background_background'     => 'gradient',
			'background_color'          => $first[0],
			'background_color_stop'     => array( 'unit' => '%', 'size' => $first[1] ?? 0 ),
			'background_color_b'        => $last[0],
			'background_color_b_stop'   => array( 'unit' => '%', 'size' => $last[1] ?? 100 ),
			'background_gradient_type'  => $m[1],
			'background_gradient_angle' => array( 'unit' => 'deg', 'size' => $angle ),
		);
	}

	/**
	 * Inline <svg> to an image widget pointing at a cleaned file. The file is
	 * written when the tree is saved (save-page svg_assets).
	 *
	 * @param DOMElement $el
	 * @return array|null
	 */
	private function svg_widget( DOMElement $el ) {
		// The HTML parser lowercases names, but SVG is case sensitive: put the camelCase ones back.
		$raw = $this->dom->saveXML( $el );
		foreach ( array( 'viewBox', 'preserveAspectRatio', 'gradientUnits', 'gradientTransform', 'patternUnits', 'textLength', 'clipPath', 'linearGradient', 'radialGradient' ) as $name ) {
			$raw = preg_replace( '/(<\/?|\s)' . strtolower( $name ) . '(?=[\s=>\/])/', '$1' . $name, $raw );
		}
		$clean = LCAKE_Mcp_Integrations::sanitize_svg( $raw );

		if ( is_wp_error( $clean ) ) {
			$this->report[] = 'An inline SVG could not be made safe or valid and was skipped: ' . $clean->get_error_message();
			return null;
		}

		$hash                      = substr( sha1( $clean ), 0, 16 );
		$this->svg_assets[ $hash ] = $clean;

		$settings = array( 'image' => array( 'url' => 'lcake-svg://' . $hash, 'id' => '' ), 'image_size' => 'full' );
		$width    = $this->px( $el->getAttribute( 'width' ) );
		if ( null !== $width && $width > 0 ) {
			$settings['width'] = array( 'unit' => 'px', 'size' => $width );
		}

		return $this->widget( 'image', $settings );
	}

	/**
	 * YouTube and Vimeo iframes to the video widget.
	 *
	 * @param DOMElement $el
	 * @return array|null
	 */
	private function iframe_widget( DOMElement $el ) {
		$src = html_entity_decode( $el->getAttribute( 'src' ) );

		if ( preg_match( '#(?:youtube\.com/embed/|youtube-nocookie\.com/embed/)([\w-]{6,})#i', $src, $m ) ) {
			return $this->widget( 'video', array( 'video_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=' . $m[1] ) );
		}
		if ( preg_match( '#player\.vimeo\.com/video/(\d+)#i', $src, $m ) ) {
			return $this->widget( 'video', array( 'video_type' => 'vimeo', 'vimeo_url' => 'https://vimeo.com/' . $m[1] ) );
		}
		if ( preg_match( '#google\.[a-z.]+/maps#i', $src ) ) {
			$this->report[] = 'A Google Maps embed was found. Ask the user: use the LC Google Maps widget (needs their API key) or skip the map.';
			return null;
		}

		$this->report[] = 'An iframe (' . mb_substr( $src, 0, 60 ) . ') was not converted. Ask the user what it should show.';
		return null;
	}

	/**
	 * Font Awesome icon element to an icon widget.
	 *
	 * @param DOMElement $el
	 * @return array|null
	 */
	private function icon_widget( DOMElement $el ) {
		$class = $el->getAttribute( 'class' );
		$rest  = preg_replace( '/\bfa-(?:solid|regular|brands|light|duotone|fw|lg|2x|3x)\b/', '', $class );
		if ( ! preg_match( '/\bfa-([a-z0-9-]+)\b/', $rest, $m ) ) {
			return null;
		}

		$library = 'fa-solid';
		$prefix  = 'fas';
		if ( preg_match( '/\b(far|fa-regular)\b/', $class ) ) {
			$library = 'fa-regular';
			$prefix  = 'far';
		} elseif ( preg_match( '/\b(fab|fa-brands)\b/', $class ) ) {
			$library = 'fa-brands';
			$prefix  = 'fab';
		}

		return $this->widget( 'icon', array( 'selected_icon' => array( 'value' => $prefix . ' fa-' . $m[1], 'library' => $library ) ) );
	}

	/**
	 * A form cannot be copied (it needs a form plugin to send mail), so it
	 * becomes an empty "form slot" container plus a record of what the form
	 * contained. The AI asks the user which form plugin to use, creates or
	 * picks the form, and places it with insert-form.
	 *
	 * @param DOMElement $form
	 * @return array
	 */
	private function form_slot( DOMElement $form ) {
		$fields = array();
		$types  = array();
		$submit = '';

		foreach ( $form->getElementsByTagName( '*' ) as $field ) {
			$tag = strtolower( $field->tagName );

			if ( 'button' === $tag || ( 'input' === $tag && in_array( strtolower( $field->getAttribute( 'type' ) ), array( 'submit', 'button' ), true ) ) ) {
				$submit = $submit ? $submit : trim( $field->textContent ? $field->textContent : $field->getAttribute( 'value' ) );
				continue;
			}
			if ( ! in_array( $tag, array( 'input', 'textarea', 'select' ), true ) ) {
				continue;
			}

			$type = 'input' === $tag ? strtolower( $field->getAttribute( 'type' ) ? $field->getAttribute( 'type' ) : 'text' ) : $tag;
			if ( 'hidden' === $type ) {
				continue;
			}

			$label = $field->getAttribute( 'placeholder' ) ? $field->getAttribute( 'placeholder' ) : ( $field->getAttribute( 'aria-label' ) ? $field->getAttribute( 'aria-label' ) : $field->getAttribute( 'name' ) );
			if ( $field->getAttribute( 'id' ) ) {
				foreach ( $form->getElementsByTagName( 'label' ) as $l ) {
					if ( $l->getAttribute( 'for' ) === $field->getAttribute( 'id' ) ) {
						$label = trim( $l->textContent );
					}
				}
			}

			$types[]  = $type;
			$fields[] = array( 'type' => $this->field_type( $type, $field->getAttribute( 'name' ) ), 'label' => $label ? $label : ucfirst( $type ), 'required' => $field->hasAttribute( 'required' ) );
		}

		$kind = 'contact';
		if ( in_array( 'password', $types, true ) ) {
			$kind = 'login';
		} elseif ( in_array( 'search', $types, true ) || false !== stripos( $form->getAttribute( 'role' ) . $form->getAttribute( 'class' ) . $form->getAttribute( 'action' ), 'search' ) ) {
			$kind = 'search';
		} elseif ( 1 === count( $fields ) && 'email' === $fields[0]['type'] ) {
			$kind = 'newsletter';
		}

		$id   = $this->new_id();
		$slot = array(
			'id'       => $id,
			'elType'   => 'container',
			'isInner'  => true,
			'settings' => array( 'content_width' => 'full', 'flex_direction' => 'column', '_css_classes' => 'lc-form-slot' ),
			'elements' => array(),
		);
		$this->stats['containers']++;

		$this->form_slots[] = array(
			'element_id'  => $id,
			'kind'        => $kind,
			'fields'      => $fields,
			'submit_text' => $submit ? $submit : 'Send',
		);
		$this->report[] = sprintf( 'A %s form became an empty slot (%s). Ask the user which form plugin to use, then create-form and insert-form.', $kind, $id );

		return $slot;
	}

	private function field_type( $type, $name ) {
		$hay = strtolower( $type . ' ' . $name );
		foreach ( array( 'email' => 'email', 'tel' => 'phone', 'phone' => 'phone', 'textarea' => 'textarea', 'message' => 'textarea', 'select' => 'select', 'checkbox' => 'checkbox', 'name' => 'name' ) as $needle => $out ) {
			if ( false !== strpos( $hay, $needle ) ) {
				return $out;
			}
		}

		return 'text';
	}

	/* ------------------------------------------------------------------ */
	/* LC widget patterns                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Recognises sections that map cleanly to an LC Addons Kit widget.
	 *
	 * @param DOMElement   $el
	 * @param DOMElement[] $kids
	 * @return array|null Widget node.
	 */
	private function lc_pattern( DOMElement $el, array $kids ) {
		$hint = strtolower( $el->getAttribute( 'id' ) . ' ' . $el->getAttribute( 'class' ) );

		// FAQ: <details><summary>Q</summary>A</details> list.
		$details = $el->getElementsByTagName( 'details' );
		if ( $details->length >= 2 ) {
			$items = array();
			foreach ( $details as $d ) {
				$summary = $d->getElementsByTagName( 'summary' )->item( 0 );
				if ( ! $summary ) {
					continue;
				}
				$q = trim( $summary->textContent );
				$a = trim( preg_replace( '/\s+/', ' ', str_replace( $summary->textContent, '', $d->textContent ) ) );
				if ( '' !== $q && '' !== $a ) {
					$items[] = array( 'title' => $q, 'content' => $a );
				}
			}
			if ( count( $items ) >= 2 ) {
				$w = LCAKE_Mcp_Widget_Guide::is_installed( LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . 'advanced-accordion' )
					? $this->widget( LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . 'advanced-accordion', array( 'allow_multiple_open' => false, 'default_active' => 0, 'items' => $items ) )
					: $this->widget( LCAKE_Mcp_Widget_Guide::FREE_PREFIX . 'faq', array( 'lc_faq_content_items' => $items ) );
				if ( $w ) {
					return $w;
				}
			}
		}

		// Pricing: 2-4 repeated cards with a price-looking line and a list.
		if ( ( false !== strpos( $hint, 'pric' ) || false !== strpos( $hint, 'plan' ) ) && LCAKE_Mcp_Widget_Guide::is_installed( LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . 'pricing-grid' ) ) {
			$cards = $this->repeated_cards( $el );
			if ( count( $cards ) >= 2 && count( $cards ) <= 4 ) {
				$plans = array();
				foreach ( $cards as $card ) {
					$title = self::first_tag( $card, array( 'h3', 'h4', 'h2' ) );
					if ( ! preg_match( '/[$€£₹]\s?\d[\d.,]*/u', $card->textContent, $price ) || ! $title ) {
						continue;
					}
					$features = array();
					foreach ( $card->getElementsByTagName( 'li' ) as $li ) {
						$features[] = trim( $li->textContent );
					}
					$link = self::first_tag( $card, array( 'a', 'button' ) );
					$plans[] = array(
						'title'       => trim( $title->textContent ),
						'price'       => trim( $price[0] ),
						'period'      => preg_match( '#/\s?(mo|month|yr|year)#i', $card->textContent, $per ) ? '/ ' . strtolower( $per[1] ) : '',
						'features'    => implode( "\n", $features ),
						'button_text' => $link ? trim( $link->textContent ) : 'Choose',
						'button_link' => array( 'url' => $link && $link->getAttribute( 'href' ) ? $this->safe_url( $link->getAttribute( 'href' ) ) : '#' ),
						'featured'    => false !== strpos( strtolower( $card->getAttribute( 'class' ) ), 'featur' ) || false !== strpos( strtolower( $card->getAttribute( 'class' ) ), 'popular' ),
					);
				}
				if ( count( $plans ) >= 2 ) {
					$w = $this->widget( LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . 'pricing-grid', array( 'columns' => count( $plans ), 'plans' => $plans ) );
					if ( $w ) {
						return $w;
					}
				}
			}
		}

		// Blog / news / archive listing: 3+ repeated cards, each with a heading and a link, become a LIVE LC Post Grid (archive pages must show real posts, not copied cards).
		if ( preg_match( '/blog|post|article|news|journal|archive|stories/', $hint ) ) {
			$cards = $this->repeated_cards( $el );
			if ( count( $cards ) >= 3 ) {
				$ok = 0;
				foreach ( $cards as $card ) {
					if ( self::first_tag( $card, array( 'h2', 'h3', 'h4' ) ) && self::first_tag( $card, array( 'a' ) ) ) {
						$ok++;
					}
				}
				if ( $ok === count( $cards ) ) {
					$w = $this->widget( 'lcake-kit-post-grid', array( 'post_type' => 'post', 'posts_per_page' => min( 12, count( $cards ) ) ) );
					if ( $w ) {
						$this->report[] = 'A posts listing was replaced by the live LC Post Grid (shows the site\'s real posts). Make sure the site has posts; use the same widget in an archive template.';
						return $w;
					}
				}
			}
		}

		return null;
	}

	/**
	 * Direct-or-nested children that repeat the same class (cards).
	 *
	 * @param DOMElement $el
	 * @return DOMElement[]
	 */
	private function repeated_cards( DOMElement $el ) {
		$groups = array();
		foreach ( $el->getElementsByTagName( '*' ) as $node ) {
			$class = (string) strtok( trim( $node->getAttribute( 'class' ) ), ' ' );
			if ( '' !== $class && in_array( strtolower( $node->tagName ), array( 'div', 'article', 'li', 'section' ), true ) ) {
				$groups[ $class ][] = $node;
			}
		}
		$best = array();
		foreach ( $groups as $nodes ) {
			if ( count( $nodes ) >= 2 && count( $nodes ) > count( $best ) && $nodes[0]->getElementsByTagName( '*' )->length > 3 ) {
				$best = $nodes;
			}
		}

		return $best;
	}

	/**
	 * Section heading (h2 + intro paragraph) that sits above a pattern.
	 *
	 * @param DOMElement $el
	 * @return array|null
	 */
	private function heading_before( DOMElement $el ) {
		$h = $el->getElementsByTagName( 'h2' )->item( 0 );
		if ( ! $h ) {
			return null;
		}
		$s = array( 'title' => trim( $h->textContent ), 'header_size' => 'h2', 'align' => 'center' );
		$this->apply_text_style( $s, $this->text_style_of( $h ), 'title_color' );

		return $this->widget( 'heading', $s );
	}
}
