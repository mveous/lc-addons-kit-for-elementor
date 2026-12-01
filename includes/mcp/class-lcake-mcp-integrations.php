<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integration layer: finds the form plugins on the site, lists and creates
 * forms where the plugin allows it, builds safe shortcodes, and sanitises the
 * SVG and CSS the AI wants to place on a page.
 *
 * @since 0.11.0
 */
class LCAKE_Mcp_Integrations {

	/* ------------------------------------------------------------------ */
	/* Form plugins                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array[] id => [ label, slug, active, can_create, shortcode ]
	 */
	public static function form_plugins() {
		return array(
			'mveous'    => array( 'label' => 'Mveous Contact Form', 'slug' => 'mveous-contact-form', 'active' => class_exists( 'Mveous_CF_Form' ), 'can_create' => true, 'shortcode' => '[mveous_contact_form id="%d"]' ),
			'cf7'       => array( 'label' => 'Contact Form 7', 'slug' => 'contact-form-7', 'active' => class_exists( 'WPCF7_ContactForm' ), 'can_create' => true, 'shortcode' => '[contact-form-7 id="%d"]' ),
			'wpforms'   => array( 'label' => 'WPForms', 'slug' => 'wpforms-lite', 'active' => function_exists( 'wpforms' ), 'can_create' => false, 'shortcode' => '[wpforms id="%d"]' ),
			'fluent'    => array( 'label' => 'Fluent Forms', 'slug' => 'fluentform', 'active' => defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ), 'can_create' => false, 'shortcode' => '[fluentform id="%d"]' ),
			'ninja'     => array( 'label' => 'Ninja Forms', 'slug' => 'ninja-forms', 'active' => class_exists( 'Ninja_Forms' ), 'can_create' => false, 'shortcode' => '[ninja_form id=%d]' ),
			'forminator' => array( 'label' => 'Forminator', 'slug' => 'forminator', 'active' => class_exists( 'Forminator' ), 'can_create' => false, 'shortcode' => '[forminator_form id="%d"]' ),
		);
	}

	/**
	 * Which form plugins are active / installed but off / missing.
	 *
	 * @return array[]
	 */
	public static function form_plugin_status() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$dirs = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			$dirs[ dirname( $file ) ] = true;
		}

		$out = array();
		foreach ( self::form_plugins() as $id => $p ) {
			$status = $p['active'] ? 'active' : ( isset( $dirs[ $p['slug'] ] ) ? 'installed_inactive' : 'missing' );
			$out[]  = array(
				'plugin'     => $id,
				'label'      => $p['label'],
				'status'     => $status,
				'can_create_forms_with_ai' => $p['can_create'] && 'active' === $status,
			);
		}

		return $out;
	}

	/**
	 * Forms that already exist, across active form plugins.
	 *
	 * @return array[]
	 */
	public static function list_forms() {
		global $wpdb;
		$out = array();

		foreach ( self::form_plugins() as $id => $p ) {
			if ( ! $p['active'] ) {
				continue;
			}

			$rows = array();
			switch ( $id ) {
				case 'mveous':
					$table = mveous_cf_get_table( 'forms' );
					foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM %i WHERE status = 'publish' ORDER BY id DESC LIMIT 50", $table ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only list of another plugin's forms; no WP API exists for it.
						$rows[] = array( (int) $r['id'], $r['title'] );
					}
					break;
				case 'cf7':
				case 'wpforms':
				case 'forminator':
					$type = array( 'cf7' => 'wpcf7_contact_form', 'wpforms' => 'wpforms', 'forminator' => 'forminator_forms' )[ $id ];
					foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 50 ) ) as $post ) {
						$rows[] = array( $post->ID, $post->post_title );
					}
					break;
				case 'fluent':
					$table = $wpdb->prefix . 'fluentform_forms';
					if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the form plugin's table exists before reading it.
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i ORDER BY id DESC LIMIT 50', $table ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only list of another plugin's forms; no WP API exists for it.
							$rows[] = array( (int) $r['id'], $r['title'] );
						}
					}
					break;
				case 'ninja':
					$table = $wpdb->prefix . 'nf3_forms';
					if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the form plugin's table exists before reading it.
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i ORDER BY id DESC LIMIT 50', $table ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only list of another plugin's forms; no WP API exists for it.
							$rows[] = array( (int) $r['id'], $r['title'] );
						}
					}
					break;
			}

			foreach ( $rows as $row ) {
				$out[] = array(
					'plugin'    => $id,
					'label'     => $p['label'],
					'form_id'   => $row[0],
					'title'     => $row[1],
					'shortcode' => sprintf( $p['shortcode'], $row[0] ),
				);
			}
		}

		return $out;
	}

	/**
	 * Shortcode for a form after checking it exists.
	 *
	 * @param string $plugin
	 * @param int    $form_id
	 * @return string|WP_Error
	 */
	public static function shortcode_for( $plugin, $form_id ) {
		foreach ( self::list_forms() as $form ) {
			if ( $form['plugin'] === $plugin && (int) $form['form_id'] === (int) $form_id ) {
				return $form['shortcode'];
			}
		}

		return new WP_Error( 'lcake_not_found', __( 'That form was not found. Use list-forms for valid form ids.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
	}

	/**
	 * Accepts only a plain shortcode whose tag is registered, with simple
	 * quoted attributes, so no script or nested content can be smuggled in.
	 *
	 * @param string $shortcode
	 * @return string|WP_Error
	 */
	public static function safe_shortcode( $shortcode ) {
		$shortcode = trim( (string) $shortcode );

		if ( ! preg_match( '/^\[([a-z0-9_-]+)((?:\s+[a-z0-9_-]+=(?:"[^"\]\[<>]*"|\d+))*)\]$/i', $shortcode, $m ) ) {
			return new WP_Error( 'invalid_input', __( 'That is not a plain shortcode like [name id="5"].', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( ! shortcode_exists( $m[1] ) ) {
			/* translators: %s: shortcode tag. */
			return new WP_Error( 'invalid_input', sprintf( __( 'The shortcode "%s" is not registered. Is its plugin active?', 'lc-addons-kit-for-elementor' ), $m[1] ), array( 'status' => 400 ) );
		}

		return $shortcode;
	}

	/**
	 * Creates a simple form in a plugin that allows it.
	 *
	 * @param string $plugin    mveous|cf7
	 * @param string $title
	 * @param array  $fields    Each: type (name,email,phone,text,textarea,select,checkbox), label, required, options.
	 * @param string $recipient Where notifications go.
	 * @return array|WP_Error [ form_id, shortcode ]
	 */
	public static function create_form( $plugin, $title, array $fields, $recipient ) {
		$plugins = self::form_plugins();

		if ( ! isset( $plugins[ $plugin ] ) || ! $plugins[ $plugin ]['active'] ) {
			return new WP_Error( 'lcake_not_found', __( 'That form plugin is not active.', 'lc-addons-kit-for-elementor' ), array( 'status' => 409 ) );
		}
		if ( ! $plugins[ $plugin ]['can_create'] ) {
			/* translators: %s: form plugin name. */
			return new WP_Error( 'not_supported', sprintf( __( '%s forms cannot be created by AI. Ask the user to create the form in the plugin, then use list-forms and insert-form.', 'lc-addons-kit-for-elementor' ), $plugins[ $plugin ]['label'] ), array( 'status' => 409 ) );
		}
		if ( ! is_email( $recipient ) ) {
			return new WP_Error( 'invalid_input', __( 'recipient_email must be a valid email address (ask the user where messages should go).', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( empty( $fields ) ) {
			$fields = array(
				array( 'type' => 'name', 'label' => 'Name', 'required' => true ),
				array( 'type' => 'email', 'label' => 'Email', 'required' => true ),
				array( 'type' => 'textarea', 'label' => 'Message', 'required' => true ),
			);
		}

		return 'mveous' === $plugin ? self::create_mveous( $title, $fields, $recipient ) : self::create_cf7( $title, $fields, $recipient );
	}

	private static function create_mveous( $title, array $fields, $recipient ) {
		$map  = array( 'name' => 'name', 'email' => 'email', 'phone' => 'phone', 'tel' => 'phone', 'text' => 'subject', 'subject' => 'subject', 'textarea' => 'message', 'message' => 'message', 'select' => 'select', 'checkbox' => 'checkbox' );
		$out  = array();
		$used = array();

		foreach ( $fields as $i => $f ) {
			$type = $map[ strtolower( (string) ( $f['type'] ?? 'text' ) ) ] ?? 'subject';
			$id   = 'field_' . $type . ( isset( $used[ $type ] ) ? '_' . $i : '' );
			$used[ $type ] = true;
			$field = array(
				'id'          => $id,
				'type'        => $type,
				'label'       => sanitize_text_field( $f['label'] ?? ucfirst( $type ) ),
				'placeholder' => '',
				'required'    => ! empty( $f['required'] ),
			);
			if ( 'select' === $type && ! empty( $f['options'] ) ) {
				$field['options'] = array_map(
					static function ( $o ) {
						return array( 'label' => sanitize_text_field( $o ), 'value' => sanitize_title( $o ) );
					},
					(array) $f['options']
				);
			}
			$out[] = $field;
		}

		$id = Mveous_CF_Form::create(
			array(
				'title'    => $title,
				'fields'   => $out,
				'settings' => array( 'notification_to' => array( $recipient ) ),
			)
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return is_wp_error( $id ) ? $id : new WP_Error( 'lcake_create_failed', __( 'The form plugin could not create the form.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		return array( 'plugin' => 'mveous', 'form_id' => (int) $id, 'shortcode' => '[mveous_contact_form id="' . (int) $id . '"]' );
	}

	private static function create_cf7( $title, array $fields, $recipient ) {
		$markup = '';
		$body   = '';

		foreach ( $fields as $i => $f ) {
			$type  = strtolower( (string) ( $f['type'] ?? 'text' ) );
			$label = sanitize_text_field( $f['label'] ?? ucfirst( $type ) );
			$name  = 'field-' . ( $i + 1 ) . '-' . sanitize_key( $label );
			$req   = ! empty( $f['required'] ) ? '*' : '';
			$tag   = array( 'email' => 'email', 'phone' => 'tel', 'tel' => 'tel', 'textarea' => 'textarea', 'message' => 'textarea', 'checkbox' => 'checkbox', 'select' => 'select' )[ $type ] ?? 'text';
			$extra = 'select' === $tag || 'checkbox' === $tag ? ' ' . implode( ' ', array_map( static function ( $o ) {
				return '"' . str_replace( '"', '', sanitize_text_field( $o ) ) . '"';
			}, (array) ( $f['options'] ?? array( 'Yes' ) ) ) ) : '';
			$markup .= '<label>' . esc_html( $label ) . "\n    [" . $tag . $req . ' ' . $name . $extra . "]</label>\n\n";
			$body   .= $label . ': [' . $name . "]\n";
		}
		$markup .= '[submit "Send"]';

		$id = wp_insert_post( array( 'post_type' => 'wpcf7_contact_form', 'post_title' => sanitize_text_field( $title ), 'post_status' => 'publish' ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		update_post_meta( $id, '_form', $markup );
		update_post_meta( $id, '_mail', array( 'active' => true, 'subject' => '[_site_title] New message', 'sender' => '[_site_title] <wordpress@' . $host . '>', 'recipient' => $recipient, 'body' => $body, 'additional_headers' => '', 'attachments' => '', 'use_html' => false, 'exclude_blank' => false ) );
		update_post_meta( $id, '_messages', array() );
		update_post_meta( $id, '_additional_settings', '' );
		update_post_meta( $id, '_locale', get_locale() );

		return array( 'plugin' => 'cf7', 'form_id' => (int) $id, 'shortcode' => '[contact-form-7 id="' . (int) $id . '"]' );
	}

	/* ------------------------------------------------------------------ */
	/* Needs: which plugin could provide a capability                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Options the AI should put to the user for one need.
	 *
	 * @param string $need
	 * @return array
	 */
	public static function options_for( $need ) {
		$need = sanitize_key( $need );

		if ( 'contact_form' === $need || 'form' === $need ) {
			$plugins = self::form_plugin_status();
			$active  = array_values( wp_list_filter( $plugins, array( 'status' => 'active' ) ) );

			return array(
				'need'           => 'contact_form',
				'installed'      => $active,
				'others'         => array_values( wp_list_filter( $plugins, array( 'status' => 'active' ), 'NOT' ) ),
				'existing_forms' => self::list_forms(),
				'question'       => $active
					? 'Which form should the site use? Pick an existing form, or I can create a new one (tell me the fields and the email address that should receive messages).'
					: 'No form plugin is active. Which would you like to use? Mveous Contact Form and Contact Form 7 can be set up by me; the others you create yourself. Then tell me the email address that should receive messages.',
			);
		}

		$cap = LCAKE_Mcp_Site_Planner::capabilities();
		$map = array( 'newsletter' => 'newsletter', 'booking' => 'booking', 'shop' => 'shop', 'seo' => 'seo', 'analytics' => 'analytics', 'email_delivery' => 'email_delivery', 'cache' => 'cache', 'security' => 'security' );
		if ( ! isset( $map[ $need ] ) || ! isset( $cap[ $map[ $need ] ] ) ) {
			return array( 'need' => $need, 'error' => 'Unknown need. Use one of: contact_form, ' . implode( ', ', array_keys( $map ) ) . '.' );
		}

		$check = LCAKE_Mcp_Site_Planner::check_capabilities( array( $map[ $need ] ) );
		$row   = $check[0];

		return array(
			'need'       => $need,
			'status'     => $row['status'],
			'detail'     => $row,
			'question'   => 'active' === $row['status']
				? 'It is already set up. Should I connect it to the page (for example by placing its shortcode)? If so, give me the form/list name or shortcode.'
				: sprintf( 'This site has no %s yet. Should I plan around %s? You install it (%s), then give me its shortcode or ids so I can place it.', $cap[ $map[ $need ] ]['label'], $cap[ $map[ $need ] ]['suggest']['name'], $row['action'] ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* SVG                                                                 */
	/* ------------------------------------------------------------------ */

	const SVG_ELEMENTS = array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'use', 'title', 'desc', 'text', 'tspan', 'symbol' );

	const SVG_ATTRS = array(
		'id', 'class', 'd', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-opacity', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'fill-opacity', 'opacity', 'transform', 'viewbox', 'width', 'height', 'x', 'y', 'cx', 'cy', 'r', 'rx', 'ry', 'x1', 'y1', 'x2', 'y2', 'fx', 'fy', 'points', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'fill-rule', 'clip-rule', 'clip-path', 'mask', 'xmlns', 'xmlns:xlink', 'preserveaspectratio', 'font-size', 'font-family', 'font-weight', 'text-anchor', 'dx', 'dy', 'role', 'aria-label', 'aria-hidden', 'focusable',
	);

	/**
	 * Returns a cleaned SVG string, or a WP_Error if it cannot be made safe.
	 *
	 * @param string $markup
	 * @return string|WP_Error
	 */
	public static function sanitize_svg( $markup ) {
		$markup = trim( (string) $markup );

		if ( '' === $markup || strlen( $markup ) > 200000 ) {
			return new WP_Error( 'invalid_input', __( 'SVG is empty or larger than 200 KB.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( preg_match( '/<!DOCTYPE|<!ENTITY|<\?php/i', $markup ) ) {
			return new WP_Error( 'invalid_input', __( 'SVG with a DOCTYPE or entities is not allowed.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$ok       = $dom->loadXML( $markup, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return new WP_Error( 'invalid_input', __( 'That is not a valid standalone <svg> element.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		self::clean_svg_node( $dom->documentElement );

		$root = $dom->documentElement;
		if ( ! $root->hasAttribute( 'xmlns' ) ) {
			$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
		}

		return $dom->saveXML( $root );
	}

	private static function clean_svg_node( DOMElement $el ) {
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			if ( $child instanceof DOMElement ) {
				if ( ! in_array( strtolower( $child->localName ), self::SVG_ELEMENTS, true ) ) {
					$el->removeChild( $child );
					continue;
				}
				self::clean_svg_node( $child );
			} elseif ( ! $child instanceof DOMText ) {
				$el->removeChild( $child ); // comments, processing instructions, CDATA.
			}
		}

		foreach ( iterator_to_array( $el->attributes ) as $attr ) {
			$name  = strtolower( $attr->nodeName );
			$value = $attr->value;

			if ( in_array( $name, array( 'href', 'xlink:href' ), true ) ) {
				if ( 'use' !== strtolower( $el->localName ) || 0 !== strpos( trim( $value ), '#' ) ) {
					$el->removeAttribute( $attr->nodeName );
				}
				continue;
			}
			if ( 'style' === $name ) {
				$el->setAttribute( 'style', preg_replace( '/url\([^)]*\)|expression\([^)]*\)|javascript:|@import/i', '', $value ) );
				continue;
			}
			if ( ! in_array( $name, self::SVG_ATTRS, true ) || preg_match( '/javascript:|data:|<|on\w+\s*=/i', $value ) ) {
				$el->removeAttribute( $attr->nodeName );
				continue;
			}
			if ( preg_match( '/url\(\s*[\'"]?\s*(?!#)/i', $value ) ) {
				$el->removeAttribute( $attr->nodeName ); // url() may only point at #ids.
			}
		}
	}

	/**
	 * Saves a cleaned SVG under uploads and returns its URL.
	 *
	 * @param string $markup
	 * @return array|WP_Error [ url, path ]
	 */
	public static function save_svg( $markup ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'Your role cannot add files to the site.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$clean = self::sanitize_svg( $markup );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'lcake_upload', $upload['error'], array( 'status' => 500 ) );
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'lc-ai-svg';
		wp_mkdir_p( $dir );
		$name = substr( sha1( $clean ), 0, 16 ) . '.svg';

		if ( false === file_put_contents( $dir . '/' . $name, $clean ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error( 'lcake_upload', __( 'Could not write the SVG file.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		return array( 'url' => trailingslashit( $upload['baseurl'] ) . 'lc-ai-svg/' . $name, 'bytes' => strlen( $clean ) );
	}

	/* ------------------------------------------------------------------ */
	/* CSS                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string $css
	 * @return string|WP_Error
	 */
	public static function sanitize_css( $css ) {
		$css = trim( (string) $css );

		if ( '' === $css || strlen( $css ) > 20000 ) {
			return new WP_Error( 'invalid_input', __( 'CSS is empty or larger than 20 KB.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( preg_match( '/<|@import|expression\s*\(|javascript:|behavior\s*:|-moz-binding|url\(\s*[\'"]?\s*(?!https?:|\/|#|data:image\/(?:png|jpe?g|gif|webp|svg\+xml))/i', $css ) ) {
			return new WP_Error( 'invalid_input', __( 'That CSS contains something not allowed (tags, @import, scripts, or unsafe url()).', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( substr_count( $css, '{' ) !== substr_count( $css, '}' ) ) {
			return new WP_Error( 'invalid_input', __( 'CSS braces do not match.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		return $css;
	}
}
