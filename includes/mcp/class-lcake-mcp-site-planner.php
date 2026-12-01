<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-building knowledge for the MCP server: which sections a given kind of
 * website needs, which LC Addons Kit widget to use for each, and which extra
 * WordPress plugins the finished site depends on.
 *
 * Read-only. Nothing here installs or activates a plugin; it only reports what
 * is present and what the site owner should install to make the site work.
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Site_Planner {

	/**
	 * Extra functionality a site can need, how to detect it, and what to suggest.
	 *
	 * "detect" lists plugin directory slugs; any ACTIVE plugin in one of those
	 * directories satisfies the capability.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function capabilities() {
		return array(
			'contact_form' => array(
				'label'     => 'Contact / lead form',
				'why'       => 'Any site that wants enquiries needs a working form. Elementor cannot send mail by itself.',
				'detect'    => array( 'mveous-contact-form', 'contact-form-7', 'wpforms-lite', 'wpforms', 'fluentform', 'ninja-forms', 'forminator' ),
				'suggest'   => array( 'slug' => 'contact-form-7', 'name' => 'Contact Form 7 (or Fluent Forms / WPForms)' ),
				'how_to_use' => 'Create the form in the form plugin, then place it with the Elementor "shortcode" widget, e.g. [mveous_contact_form id="12"] or [contact-form-7 id="5"].',
			),
			'email_delivery' => array(
				'label'     => 'Reliable email delivery (SMTP)',
				'why'       => 'WordPress mail often lands in spam or never arrives; form notifications need SMTP.',
				'detect'    => array( 'wp-mail-smtp', 'fluent-smtp', 'post-smtp' ),
				'suggest'   => array( 'slug' => 'fluent-smtp', 'name' => 'FluentSMTP / WP Mail SMTP' ),
				'how_to_use' => 'Install, connect a mailbox or mail service, send a test email.',
			),
			'shop'         => array(
				'label'     => 'Online shop (WooCommerce)',
				'why'       => 'Selling products needs a store, cart and checkout.',
				'detect'    => array( 'woocommerce' ),
				'suggest'   => array( 'slug' => 'woocommerce', 'name' => 'WooCommerce' ),
				'how_to_use' => 'Install and run the setup wizard, add products, then link the Shop/Cart pages. Turn on include_products in the Advanced Search widget.',
			),
			'booking'      => array(
				'label'     => 'Bookings / appointments',
				'why'       => 'Salons, clinics, consultants and restaurants usually need online booking.',
				'detect'    => array( 'bookly-responsive-appointment-booking-tool', 'ameliabooking', 'simply-schedule-appointments', 'amelia' ),
				'suggest'   => array( 'slug' => 'bookly-responsive-appointment-booking-tool', 'name' => 'Bookly or Amelia' ),
				'how_to_use' => 'Configure services, then embed the booking form with the Elementor "shortcode" widget.',
			),
			'newsletter'   => array(
				'label'     => 'Newsletter sign-up',
				'why'       => 'Collects emails for launches and updates.',
				'detect'    => array( 'mailchimp-for-wp', 'fluent-crm', 'mailpoet', 'newsletter' ),
				'suggest'   => array( 'slug' => 'mailpoet', 'name' => 'MailPoet / Mailchimp for WP' ),
				'how_to_use' => 'Create a sign-up form and embed it with the Elementor "shortcode" widget.',
			),
			'seo'          => array(
				'label'     => 'SEO (titles, meta, sitemap)',
				'why'       => 'Lets the site rank: meta titles/descriptions, XML sitemap, social previews.',
				'detect'    => array( 'wordpress-seo', 'seo-by-rank-math', 'all-in-one-seo-pack', 'wp-seopress' ),
				'suggest'   => array( 'slug' => 'wordpress-seo', 'name' => 'Yoast SEO or Rank Math' ),
				'how_to_use' => 'Install, run its wizard, then fill the SEO title and description for this page.',
			),
			'analytics'    => array(
				'label'     => 'Analytics',
				'why'       => 'Shows visitors and which sections convert.',
				'detect'    => array( 'google-site-kit', 'google-analytics-for-wordpress', 'independent-analytics' ),
				'suggest'   => array( 'slug' => 'google-site-kit', 'name' => 'Site Kit by Google' ),
				'how_to_use' => 'Install and connect the Google account.',
			),
			'cache'        => array(
				'label'     => 'Caching / speed',
				'why'       => 'Faster pages for visitors; recommended before launch on a live host.',
				'detect'    => array( 'wp-rocket', 'litespeed-cache', 'w3-total-cache', 'wp-super-cache', 'wp-fastest-cache', 'sg-cachepress' ),
				'suggest'   => array( 'slug' => 'litespeed-cache', 'name' => 'LiteSpeed Cache / WP Super Cache' ),
				'how_to_use' => 'Install and enable page caching (skip on local development sites).',
			),
			'security'     => array(
				'label'     => 'Security',
				'why'       => 'Login protection and firewall for a live site.',
				'detect'    => array( 'wordfence', 'solid-security', 'better-wp-security', 'all-in-one-wp-security-and-firewall' ),
				'suggest'   => array( 'slug' => 'wordfence', 'name' => 'Wordfence / Solid Security' ),
				'how_to_use' => 'Install and enable the firewall and login limits (live sites).',
			),
		);
	}

	/**
	 * Section plans per kind of website. Widget names are short (no
	 * "lcake-pro-kit-" prefix) for plugin widgets; entries marked core:* are
	 * Elementor widgets used only where no LC Addons Kit widget fits.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function plans() {
		$heading_cta = 'core:heading + core:text-editor + core:button (no plugin widget exists for plain headings/buttons)';

		return array(
			'saas'       => array(
				'label'        => 'SaaS / product / app landing page',
				'capabilities' => array( 'contact_form', 'seo', 'analytics' ),
				'sections'     => array(
					array( 'id' => 'topbar', 'widgets' => array( 'notification-bar' ), 'note' => 'Announcement strip.' ),
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'One slide; needs a background image URL. Fallback: ' . $heading_cta . '.' ),
					array( 'id' => 'logos', 'widgets' => array( 'logo-carousel' ), 'note' => 'Only if real logo URLs exist; otherwise skip.' ),
					array( 'id' => 'features', 'widgets' => array( 'interactive-card' ), 'note' => 'With images; without images use core:icon-box x3.' ),
					array( 'id' => 'results', 'widgets' => array( 'progress-circle', 'chart' ), 'note' => 'Stats (circles) and growth data (chart).' ),
					array( 'id' => 'how-it-works', 'widgets' => array( 'timeline' ), 'note' => '3-5 steps.' ),
					array( 'id' => 'product', 'widgets' => array( 'advanced-tabs' ), 'note' => 'Feature groups.' ),
					array( 'id' => 'pricing', 'widgets' => array( 'pricing-grid', 'comparison-table' ), 'note' => 'Mark one plan featured.' ),
					array( 'id' => 'faq', 'widgets' => array( 'advanced-accordion' ), 'note' => '4-6 questions.' ),
					array( 'id' => 'cta', 'widgets' => array( 'evergreen-countdown' ), 'note' => 'Optional urgency; closing call to action: ' . $heading_cta . '.' ),
				),
			),
			'business'   => array(
				'label'        => 'Local business / service company',
				'capabilities' => array( 'contact_form', 'email_delivery', 'seo', 'analytics' ),
				'sections'     => array(
					array( 'id' => 'topbar', 'widgets' => array( 'notification-bar' ), 'note' => 'Opening hours or offer.' ),
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'Needs image URL.' ),
					array( 'id' => 'services', 'widgets' => array( 'interactive-card', 'interactive-links' ), 'note' => 'Cards with images, or an animated link list.' ),
					array( 'id' => 'about', 'widgets' => array( 'unfold', 'timeline' ), 'note' => 'Story text and company history.' ),
					array( 'id' => 'results', 'widgets' => array( 'progress-circle' ), 'note' => 'Satisfaction / years / projects.' ),
					array( 'id' => 'testimonials', 'widgets' => array( 'google-reviews', 'stacked-cards' ), 'note' => 'google-reviews only if an API key exists; else core:testimonial.' ),
					array( 'id' => 'pricing', 'widgets' => array( 'pricing-grid' ), 'note' => 'If prices are public.' ),
					array( 'id' => 'faq', 'widgets' => array( 'advanced-accordion' ), 'note' => '' ),
					array( 'id' => 'contact', 'widgets' => array( 'google-maps', 'whatsapp-chat' ), 'note' => 'Map needs an API key. Form: core:shortcode with the form plugin shortcode.' ),
				),
			),
			'restaurant' => array(
				'label'        => 'Restaurant / cafe',
				'capabilities' => array( 'booking', 'contact_form', 'seo', 'analytics' ),
				'sections'     => array(
					array( 'id' => 'topbar', 'widgets' => array( 'notification-bar' ), 'note' => 'Hours / special.' ),
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'Food photo URL.' ),
					array( 'id' => 'menu', 'widgets' => array( 'price-menu' ), 'note' => 'show_images false when no photos.' ),
					array( 'id' => 'gallery', 'widgets' => array( 'masonry-gallery' ), 'note' => 'Needs photos.' ),
					array( 'id' => 'reviews', 'widgets' => array( 'yelp-reviews', 'google-reviews' ), 'note' => 'Need API keys; else core:testimonial.' ),
					array( 'id' => 'offer', 'widgets' => array( 'coupon' ), 'note' => 'Optional promo.' ),
					array( 'id' => 'visit', 'widgets' => array( 'google-maps', 'whatsapp-chat' ), 'note' => 'Reservations: core:shortcode with booking plugin.' ),
				),
			),
			'portfolio'  => array(
				'label'        => 'Portfolio / agency / studio',
				'capabilities' => array( 'contact_form', 'seo', 'analytics' ),
				'sections'     => array(
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'Needs image URL.' ),
					array( 'id' => 'work', 'widgets' => array( 'masonry-gallery', 'image-hover', 'interactive-card' ), 'note' => 'Needs project images.' ),
					array( 'id' => 'services', 'widgets' => array( 'interactive-links' ), 'note' => 'Big animated service list.' ),
					array( 'id' => 'process', 'widgets' => array( 'timeline' ), 'note' => '' ),
					array( 'id' => 'clients', 'widgets' => array( 'logo-carousel' ), 'note' => 'Needs logo URLs.' ),
					array( 'id' => 'contact', 'widgets' => array( 'whatsapp-chat' ), 'note' => 'Form via core:shortcode.' ),
				),
			),
			'blog'       => array(
				'label'        => 'Blog / magazine / news',
				'capabilities' => array( 'seo', 'newsletter', 'analytics', 'cache' ),
				'sections'     => array(
					array( 'id' => 'search', 'widgets' => array( 'advanced-search' ), 'note' => '' ),
					array( 'id' => 'featured', 'widgets' => array( 'post-carousel' ), 'note' => 'Needs published posts.' ),
					array( 'id' => 'latest', 'widgets' => array( 'blog-posts' ), 'note' => 'Needs published posts.' ),
					array( 'id' => 'sidebar', 'widgets' => array( 'post-list' ), 'note' => '' ),
					array( 'id' => 'article', 'widgets' => array( 'table-of-contents', 'related-posts' ), 'note' => 'Only in single-article layouts.' ),
				),
			),
			'shop'       => array(
				'label'        => 'Online shop / product launch',
				'capabilities' => array( 'shop', 'email_delivery', 'seo', 'analytics', 'cache' ),
				'sections'     => array(
					array( 'id' => 'topbar', 'widgets' => array( 'notification-bar' ), 'note' => 'Shipping / sale message.' ),
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'Product image URL.' ),
					array( 'id' => 'search', 'widgets' => array( 'advanced-search' ), 'note' => 'include_products true when WooCommerce is active.' ),
					array( 'id' => 'showcase', 'widgets' => array( 'image-hover', 'image-hotspot' ), 'note' => 'Needs product images.' ),
					array( 'id' => 'offer', 'widgets' => array( 'coupon', 'evergreen-countdown' ), 'note' => 'Promo code + deadline.' ),
					array( 'id' => 'reviews', 'widgets' => array( 'stacked-cards' ), 'note' => 'Customer quotes.' ),
					array( 'id' => 'faq', 'widgets' => array( 'advanced-accordion' ), 'note' => 'Shipping / returns.' ),
				),
			),
			'event'      => array(
				'label'        => 'Event / webinar / course',
				'capabilities' => array( 'contact_form', 'newsletter', 'email_delivery', 'analytics' ),
				'sections'     => array(
					array( 'id' => 'topbar', 'widgets' => array( 'notification-bar', 'evergreen-countdown' ), 'note' => 'Fixed mode with end_date for the event date.' ),
					array( 'id' => 'hero', 'widgets' => array( 'advanced-slider' ), 'note' => 'Needs image URL.' ),
					array( 'id' => 'agenda', 'widgets' => array( 'timeline' ), 'note' => 'Schedule.' ),
					array( 'id' => 'speakers', 'widgets' => array( 'interactive-card' ), 'note' => 'Needs photos.' ),
					array( 'id' => 'tickets', 'widgets' => array( 'pricing-grid' ), 'note' => '' ),
					array( 'id' => 'faq', 'widgets' => array( 'advanced-accordion' ), 'note' => '' ),
					array( 'id' => 'venue', 'widgets' => array( 'google-maps' ), 'note' => 'Needs API key.' ),
				),
			),
		);
	}

	/**
	 * @param string $site_type Free text; matched loosely against plan ids/labels.
	 * @return string Plan id, defaulting to "business".
	 */
	public static function resolve_plan_id( $site_type ) {
		$site_type = strtolower( trim( (string) $site_type ) );
		if ( '' === $site_type ) {
			return 'business';
		}

		$aliases = array(
			'saas'       => array( 'saas', 'software', 'app', 'startup', 'product', 'analytics', 'platform', 'tool' ),
			'restaurant' => array( 'restaurant', 'cafe', 'coffee', 'food', 'bar', 'bakery', 'menu' ),
			'portfolio'  => array( 'portfolio', 'agency', 'studio', 'freelance', 'designer', 'photograph' ),
			'blog'       => array( 'blog', 'magazine', 'news', 'article' ),
			'shop'       => array( 'shop', 'store', 'ecommerce', 'e-commerce', 'woocommerce', 'sell', 'product launch' ),
			'event'      => array( 'event', 'webinar', 'conference', 'course', 'workshop', 'summit' ),
			'business'   => array( 'business', 'service', 'company', 'clinic', 'salon', 'lawyer', 'local', 'consult', 'repair', 'gym' ),
		);

		// Most specific kinds first so "coffee shop" resolves to restaurant, not shop.
		foreach ( array( 'restaurant', 'blog', 'event', 'portfolio', 'shop', 'saas', 'business' ) as $id ) {
			foreach ( $aliases[ $id ] as $needle ) {
				if ( false !== strpos( $site_type, $needle ) ) {
					return $id;
				}
			}
		}

		return 'business';
	}

	/**
	 * Reports which capabilities are covered by active plugins.
	 *
	 * @param string[] $capability_ids Capability ids to check; empty = all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function check_capabilities( array $capability_ids = array() ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all       = self::capabilities();
		$installed = get_plugins();
		$active    = (array) get_option( 'active_plugins', array() );
		$ids       = empty( $capability_ids ) ? array_keys( $all ) : array_values( array_intersect( array_keys( $all ), $capability_ids ) );
		$report    = array();

		foreach ( $ids as $id ) {
			$cap      = $all[ $id ];
			$found    = '';
			$inactive = '';

			foreach ( $installed as $file => $data ) {
				$dir = strtok( $file, '/' );
				if ( ! in_array( $dir, $cap['detect'], true ) ) {
					continue;
				}

				if ( in_array( $file, $active, true ) || ( function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) ) ) {
					$found = $data['Name'];
					break;
				}

				$inactive = $data['Name'];
			}

			if ( '' !== $found ) {
				$status = 'active';
			} elseif ( '' !== $inactive ) {
				$status = 'installed_inactive';
			} else {
				$status = 'missing';
			}

			$row = array(
				'capability' => $id,
				'label'      => $cap['label'],
				'status'     => $status,
				'plugin'     => '' !== $found ? $found : $inactive,
				'why'        => $cap['why'],
				'how_to_use' => $cap['how_to_use'],
			);

			if ( 'active' !== $status ) {
				$row['recommended'] = $cap['suggest']['name'];
				$row['action_url']  = 'installed_inactive' === $status
					? admin_url( 'plugins.php' )
					: admin_url( 'plugin-install.php?s=' . rawurlencode( $cap['suggest']['slug'] ) . '&tab=search&type=term' );
				$row['action']      = 'installed_inactive' === $status ? 'Activate it on the Plugins page.' : 'Install and activate it (the site owner must do this; the MCP server never installs plugins).';
			}

			$report[] = $row;
		}

		return $report;
	}

	/**
	 * Checks what the plugin widgets in a plan need beyond the plugin itself.
	 *
	 * @param string[] $widget_keys Short plugin widget names.
	 * @return array<int, array<string, string>>
	 */
	public static function widget_needs( array $widget_keys ) {
		$guides = LCAKE_Mcp_Widget_Guide::plugin_guides();
		$out    = array();

		foreach ( array_unique( $widget_keys ) as $key ) {
			if ( empty( $guides[ $key ]['needs'] ) ) {
				continue;
			}

			$needs = $guides[ $key ]['needs'];
			if ( in_array( 'posts', $needs, true ) ) {
				$counts = wp_count_posts( 'post' );
				if ( isset( $counts->publish ) && (int) $counts->publish > 0 ) {
					$needs = array_values( array_diff( $needs, array( 'posts' ) ) );
				}
			}

			if ( empty( $needs ) ) {
				continue;
			}

			$out[] = array(
				'widget' => LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . $key,
				'needs'  => implode( ', ', $needs ),
				'note'   => (string) $guides[ $key ]['tips'],
			);
		}

		return $out;
	}
}
