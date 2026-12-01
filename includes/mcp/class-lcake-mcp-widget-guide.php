<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hand-written usage knowledge for every widget the MCP server can place.
 *
 * The scanner can tell an LLM *which settings* a widget has; it cannot tell it
 * *when* the widget is the right choice, *where* on a page it belongs, what it
 * needs from the site (images, API keys, WooCommerce, posts) or what a working
 * settings payload looks like. That is what this class provides, surfaced via
 * lc-addons-kit/list-widgets (short form), lc-addons-kit/get-widget-schema
 * (full form) and lc-addons-kit/get-build-guide.
 *
 * Keys are widget types without the "lcake-pro-kit-" prefix for plugin widgets,
 * and the plain Elementor widget name for core widgets.
 *
 * Needs tokens: "images" (Media/URL images), "api_key" (third-party API key),
 * "woocommerce", "posts" (existing posts to query), "none".
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Widget_Guide {

	const PLUGIN_PREFIX = 'lcake-pro-kit-';

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function plugin_guides() {
		return array(
			'notification-bar'    => array(
				'use_for' => 'Announcement / promo / cookie-style strip. Put it alone in a full-width container at the very top of the page.',
				'section' => 'top-bar',
				'needs'   => array(),
				'example' => array(
					'message'     => 'Free shipping on orders over $50',
					'position'    => 'top',
					'show_cta'    => true,
					'cta_text'    => 'Shop now',
					'cta_url'     => array( 'url' => '#products' ),
					'dismissible' => true,
					'bg_color'    => '#1e3a8a',
					'cta_color'   => '#93c5fd',
				),
				'tips'    => 'Has Style controls: bg_color, cta_color (see get-widget-schema include_style).',
			),
			'advanced-slider'     => array(
				'use_for' => 'Hero banner or image/content slideshow. Each slide = background image + heading + text + one button. Use ONE slide with arrows/dots off for a static hero.',
				'section' => 'hero',
				'needs'   => array( 'images' ),
				'example' => array(
					'slides'       => array(
						array(
							'image'       => array( 'url' => 'https://example.com/hero.jpg' ),
							'heading'     => 'Headline',
							'text'        => 'One supporting sentence.',
							'button_text' => 'Get started',
							'button_link' => array( 'url' => '#pricing' ),
						),
					),
					'show_arrows'  => false,
					'show_dots'    => false,
					'autoplay'     => false,
					'effect'       => 'fade',
				),
				'tips'    => 'Needs a real image URL for every slide. No image upload exists: use a URL already on the site (e.g. /wp-content/uploads/...) or a hosted image. Only one button per slide.',
			),
			'interactive-card'    => array(
				'use_for' => 'Image card whose title/description reveals on hover. Feature, service, team or category tiles (3-4 side by side in a row container).',
				'section' => 'features/services/team',
				'needs'   => array( 'images' ),
				'example' => array(
					'image'            => array( 'url' => 'https://example.com/card.jpg' ),
					'title'            => 'Service name',
					'description'      => 'Short description.',
					'link'             => array( 'url' => '#contact' ),
					'overlay_position' => 'bottom',
				),
				'tips'    => 'One widget = one card. Place several in a row container with _element_width "initial" and _element_custom_width ~31 (%) each.',
			),
			'stacked-cards'       => array(
				'use_for' => 'Swipeable deck of cards: testimonials, tips, product highlights in a small space.',
				'section' => 'testimonials/showcase',
				'needs'   => array( 'images' ),
				'example' => array(
					'cards'  => array( array( 'image' => array( 'url' => 'https://example.com/a.jpg' ), 'title' => 'Title', 'text' => 'Text' ) ),
					'height' => 420,
				),
				'tips'    => 'Cards need images. One widget holds all cards.',
			),
			'advanced-tabs'       => array(
				'use_for' => 'Tabbed content: product features by category, use cases, "for teams / for individuals".',
				'section' => 'product/features',
				'needs'   => array(),
				'example' => array(
					'items'          => array(
						array( 'icon' => array( 'value' => 'fas fa-plug', 'library' => 'fa-solid' ), 'title' => 'Tab one', 'content' => 'Panel text.' ),
					),
					'default_active' => 0,
				),
				'tips'    => 'Content is plain text/HTML per tab. For FAQ-style stacked questions use advanced-accordion instead.',
			),
			'advanced-accordion'  => array(
				'use_for' => 'FAQ section: question headings that expand to answers.',
				'section' => 'faq',
				'needs'   => array(),
				'example' => array(
					'allow_multiple_open' => false,
					'default_active'      => 0,
					'items'               => array( array( 'title' => 'Question?', 'content' => 'Answer.' ) ),
				),
				'tips'    => 'No Style controls: it uses the plugin accent colour (blue by default).',
			),
			'toggle'              => array(
				'use_for' => 'Switchable accordion OR tabs (mode "accordion" / "tabs") from one widget; use when the layout should be chosen per page.',
				'section' => 'faq/features',
				'needs'   => array(),
				'example' => array( 'mode' => 'accordion', 'items' => array( array( 'title' => 'Title', 'content' => 'Content' ) ) ),
				'tips'    => 'Prefer advanced-accordion for FAQ and advanced-tabs for tabs; use toggle only when you need the mode switch.',
			),
			'unfold'              => array(
				'use_for' => 'Long text clipped to a height with a "Read more" button: about text, terms, long descriptions.',
				'section' => 'about/content',
				'needs'   => array(),
				'example' => array( 'content' => '<p>Long text...</p>', 'collapsed_height' => 160, 'gradient_fade' => true, 'read_more_text' => 'Read more' ),
				'tips'    => '',
			),
			'timeline'            => array(
				'use_for' => 'Steps / process / company history / roadmap. "How it works" sections.',
				'section' => 'how-it-works/about',
				'needs'   => array(),
				'example' => array(
					'layout' => 'left',
					'items'  => array( array( 'date' => 'Step 1', 'title' => 'Title', 'content' => 'Text.' ) ),
				),
				'tips'    => 'layout "left" for narrow/simple, "alternate" for wide pages. No Style controls: uses plugin accent colour.',
			),
			'pricing-grid'        => array(
				'use_for' => 'Pricing plan cards (2-4 plans) with price, feature list and button.',
				'section' => 'pricing',
				'needs'   => array(),
				'example' => array(
					'columns' => 3,
					'plans'   => array(
						array( 'title' => 'Pro', 'price' => '$99', 'period' => '/ mo', 'features' => "Feature one\nFeature two", 'button_text' => 'Start', 'button_link' => array( 'url' => '#' ), 'featured' => true ),
					),
				),
				'tips'    => 'features is ONE string, one feature per line. Mark one plan featured. For a detailed matrix add comparison-table below it.',
			),
			'comparison-table'    => array(
				'use_for' => 'Feature-by-plan matrix. Place under pricing-grid for "compare plans".',
				'section' => 'pricing',
				'needs'   => array(),
				'example' => array(
					'columns' => array( array( 'title' => 'Basic', 'price' => '$9', 'highlighted' => false ), array( 'title' => 'Pro', 'price' => '$29', 'highlighted' => true ) ),
					'rows'    => array( array( 'label' => 'Projects', 'values' => '3,Unlimited' ) ),
				),
				'tips'    => 'rows[].values is ONE comma-separated string with one value per column; "Yes"/"No" render as tick/cross icons.',
			),
			'price-menu'          => array(
				'use_for' => 'Restaurant / cafe / salon menu: item, description, price (optionally image, badge).',
				'section' => 'menu/services',
				'needs'   => array(),
				'example' => array( 'columns' => 2, 'show_images' => false, 'items' => array( array( 'title' => 'Espresso', 'description' => 'Double shot', 'price' => '$3.50', 'badge' => 'Popular' ) ) ),
				'tips'    => 'Set show_images false when you have no images.',
			),
			'progress-circle'     => array(
				'use_for' => 'One circular percentage stat (skill, satisfaction, uptime). Use one widget per stat, 3 in a row.',
				'section' => 'stats/skills',
				'needs'   => array(),
				'example' => array( 'percentage' => 94, 'title' => 'Satisfaction', 'size' => 140, 'stroke_width' => 10 ),
				'tips'    => 'Animates on scroll. Whole numbers render best. For plain big numbers use the Elementor "counter" widget.',
			),
			'chart'               => array(
				'use_for' => 'Bar or line chart of simple data: growth, results, comparisons.',
				'section' => 'results/data',
				'needs'   => array(),
				'example' => array( 'chart_type' => 'bar', 'dataset_label' => 'Revenue', 'color' => '#3b82f6', 'height' => 320, 'data_points' => array( array( 'label' => 'Jan', 'value' => 120 ) ) ),
				'tips'    => 'One series per widget.',
			),
			'logo-carousel'       => array(
				'use_for' => 'Client / partner / "as seen in" logo strip.',
				'section' => 'social-proof',
				'needs'   => array( 'images' ),
				'example' => array( 'logos' => array( array( 'image' => array( 'url' => 'https://example.com/logo.png' ), 'name' => 'Brand' ) ), 'grayscale' => true, 'slides_per_view' => 5, 'autoplay' => true ),
				'tips'    => 'Skip this widget if there are no real logo image URLs.',
			),
			'masonry-gallery'     => array(
				'use_for' => 'Photo gallery with lightbox: portfolio, projects, venue photos.',
				'section' => 'gallery/portfolio',
				'needs'   => array( 'images' ),
				'example' => array( 'gallery_images' => array( array( 'url' => 'https://example.com/1.jpg', 'id' => null ) ), 'layout' => 'masonry', 'columns' => 3, 'gap' => 12, 'lightbox' => true ),
				'tips'    => '',
			),
			'image-hover'         => array(
				'use_for' => 'Single image that swaps to a second on hover (before/after, product alt view).',
				'section' => 'product/showcase',
				'needs'   => array( 'images' ),
				'example' => array( 'image_default' => array( 'url' => 'https://example.com/a.jpg' ), 'image_hover' => array( 'url' => 'https://example.com/b.jpg' ), 'transition' => 'fade' ),
				'tips'    => '',
			),
			'image-hotspot'       => array(
				'use_for' => 'Image with clickable pins explaining parts (product anatomy, floor plan).',
				'section' => 'product/showcase',
				'needs'   => array( 'images' ),
				'example' => array( 'image' => array( 'url' => 'https://example.com/product.jpg' ), 'trigger_type' => 'hover', 'hotspots' => array( array( 'position_x' => 40, 'position_y' => 55, 'title' => 'Feature', 'content' => 'Explanation' ) ) ),
				'tips'    => 'position_x / position_y are percentages of the image.',
			),
			'google-reviews'      => array(
				'use_for' => 'Live Google Business reviews as social proof.',
				'section' => 'testimonials',
				'needs'   => array( 'api_key' ),
				'example' => array( 'api_key' => 'YOUR_GOOGLE_PLACES_KEY', 'place_id' => 'ChIJ...', 'min_rating' => 4 ),
				'tips'    => 'Needs a Google Places API key AND the business Place ID. Without them it shows a "not configured" notice. If the user has no key, use the Elementor "testimonial" widget instead.',
			),
			'yelp-reviews'        => array(
				'use_for' => 'Live Yelp reviews as social proof (restaurants, local services).',
				'section' => 'testimonials',
				'needs'   => array( 'api_key' ),
				'example' => array( 'api_key' => 'YOUR_YELP_FUSION_KEY', 'business_id' => 'business-slug', 'min_rating' => 4 ),
				'tips'    => 'Needs a Yelp Fusion API key and business id. If unavailable use the Elementor "testimonial" widget.',
			),
			'google-maps'         => array(
				'use_for' => 'Interactive map with one or more markers: contact page, store locator.',
				'section' => 'contact/location',
				'needs'   => array( 'api_key' ),
				'example' => array( 'api_key' => 'YOUR_GOOGLE_MAPS_KEY', 'markers' => array( array( 'title' => 'Office', 'lat' => 40.7128, 'lng' => -74.006, 'description' => '1 Main St' ) ), 'zoom' => 14, 'height' => 380, 'style_preset' => 'standard', 'lazy_load' => true ),
				'tips'    => 'Needs a Google Maps JavaScript API key. Ask the user for it; never invent one.',
			),
			'coupon'              => array(
				'use_for' => 'Discount / promo code box with copy-to-clipboard button.',
				'section' => 'offer/cta',
				'needs'   => array(),
				'example' => array( 'title' => 'Launch offer', 'discount' => '20% OFF', 'code' => 'LAUNCH20', 'description' => 'Valid this month.', 'copy_button_text' => 'Copy code', 'copied_text' => 'Copied!' ),
				'tips'    => '',
			),
			'evergreen-countdown' => array(
				'use_for' => 'Urgency timer: per-visitor evergreen countdown or fixed end-date countdown for offers, webinars, launches.',
				'section' => 'offer/cta',
				'needs'   => array(),
				'example' => array( 'mode' => 'evergreen', 'duration_hours' => 48, 'reset_key' => 'launch', 'expired_text' => 'Offer ended' ),
				'tips'    => 'Fixed mode: end_date as "YYYY-MM-DD HH:MM".',
			),
			'whatsapp-chat'       => array(
				'use_for' => 'Floating WhatsApp contact button. Put in its own container anywhere; it floats.',
				'section' => 'floating',
				'needs'   => array(),
				'example' => array( 'phone_number' => '15551234567', 'prefilled_message' => 'Hi, I have a question', 'tooltip_text' => 'Chat with us', 'position' => 'bottom-right' ),
				'tips'    => 'Digits only, with country code, no + or spaces. Ask the user for the number.',
			),
			'circle-menu'         => array(
				'use_for' => 'Floating radial quick-action menu (call, mail, map, chat).',
				'section' => 'floating',
				'needs'   => array(),
				'example' => array( 'position' => 'bottom-right', 'trigger_mode' => 'click', 'arrangement' => 'quarter', 'items' => array( array( 'icon' => array( 'value' => 'fas fa-phone', 'library' => 'fa-solid' ), 'label' => 'Call', 'link' => array( 'url' => 'tel:+15551234567' ) ) ) ),
				'tips'    => '',
			),
			'interactive-links'   => array(
				'use_for' => 'Large animated link list: services index, portfolio index, big footer/menu links.',
				'section' => 'navigation/services',
				'needs'   => array(),
				'example' => array( 'layout' => 'vertical', 'hover_effect' => 'underline-draw', 'links' => array( array( 'text' => 'Branding', 'link' => array( 'url' => '#branding' ) ) ) ),
				'tips'    => '',
			),
			'table-of-contents'   => array(
				'use_for' => 'Auto table of contents built from the page headings. Only for LONG article/documentation pages, not landing pages.',
				'section' => 'sidebar/article',
				'needs'   => array(),
				'example' => array( 'title' => 'On this page', 'heading_levels' => array( 'h2', 'h3' ), 'smooth_scroll' => true, 'highlight_active' => true ),
				'tips'    => 'Requires real heading widgets (h2/h3) on the page.',
			),
			'advanced-search'     => array(
				'use_for' => 'Live AJAX search box over posts and pages (and WooCommerce products when active).',
				'section' => 'header/blog/shop',
				'needs'   => array(),
				'example' => array( 'placeholder' => 'Search...', 'include_products' => false ),
				'tips'    => 'Set include_products true only when WooCommerce is active (see check-requirements).',
			),
			'blog-posts'          => array(
				'use_for' => 'Grid/list/masonry of the site\'s posts with pagination: blog index, news, resources.',
				'section' => 'blog',
				'needs'   => array( 'posts' ),
				'example' => array( 'post_type' => 'post', 'posts_per_page' => 6, 'layout' => 'grid', 'columns' => 3, 'show_image' => true, 'show_excerpt' => true, 'pagination_mode' => 'none' ),
				'tips'    => 'Shows nothing if the site has no published posts.',
			),
			'post-carousel'       => array(
				'use_for' => 'Sliding carousel of latest posts ("From the blog" strip).',
				'section' => 'blog',
				'needs'   => array( 'posts' ),
				'example' => array( 'post_type' => 'post', 'posts_per_page' => 6, 'slides_per_view' => 3, 'autoplay' => false, 'show_arrows' => true ),
				'tips'    => 'Needs published posts.',
			),
			'post-list'           => array(
				'use_for' => 'Compact list of recent posts with thumbnails (sidebar, footer, "latest news").',
				'section' => 'blog/sidebar',
				'needs'   => array( 'posts' ),
				'example' => array( 'post_type' => 'post', 'posts_per_page' => 5, 'image_position' => 'left', 'show_excerpt' => false ),
				'tips'    => 'Needs published posts.',
			),
			'related-posts'       => array(
				'use_for' => 'Related posts under a single article (matches by category/tag of the current post).',
				'section' => 'article',
				'needs'   => array( 'posts' ),
				'example' => array( 'taxonomy' => 'category', 'posts_per_page' => 3, 'columns' => 3 ),
				'tips'    => 'Only meaningful inside a single-post template, not on a landing page.',
			),
		);
	}

	/**
	 * Short guidance for the Elementor core widgets exposed as fallback.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function core_guides() {
		return array(
			'heading'        => array( 'use_for' => 'Section titles, eyebrow labels, hero headline when no plugin widget fits. Set header_size (h1 once per page, then h2/h3), title_color, align and custom typography.', 'needs' => array() ),
			'text-editor'    => array( 'use_for' => 'Paragraphs / rich text (editor setting takes HTML). Section subtitles, footer text.', 'needs' => array() ),
			'button'         => array( 'use_for' => 'Standalone call-to-action buttons (text, link, background_color, button_text_color).', 'needs' => array() ),
			'image'          => array( 'use_for' => 'A single image (needs an image URL).', 'needs' => array( 'images' ) ),
			'icon-box'       => array( 'use_for' => 'Icon + title + description feature card (no images needed). Use selected_icon like {"value":"fas fa-bolt","library":"fa-solid"}.', 'needs' => array() ),
			'image-box'      => array( 'use_for' => 'Image + title + text card (team member, product).', 'needs' => array( 'images' ) ),
			'icon-list'      => array( 'use_for' => 'Checklist / contact details / footer link list with icons.', 'needs' => array() ),
			'counter'        => array( 'use_for' => 'Animated big number (12k+, $2.4B). Use when progress-circle (percent) does not fit.', 'needs' => array() ),
			'testimonial'    => array( 'use_for' => 'One customer quote with name/title (use when no Google/Yelp API key is available).', 'needs' => array() ),
			'social-icons'   => array( 'use_for' => 'Social network icon links, footer/contact.', 'needs' => array() ),
			'star-rating'    => array( 'use_for' => 'Star rating display, e.g. under a testimonial.', 'needs' => array() ),
			'divider'        => array( 'use_for' => 'Horizontal rule between blocks.', 'needs' => array() ),
			'spacer'         => array( 'use_for' => 'Vertical space; prefer container padding/gap instead.', 'needs' => array() ),
			'alert'          => array( 'use_for' => 'Inline notice box (info/warning).', 'needs' => array() ),
			'video'          => array( 'use_for' => 'YouTube/Vimeo/self-hosted video embed (needs a video URL).', 'needs' => array() ),
			'image-carousel' => array( 'use_for' => 'Plain image slider (needs images); prefer the plugin advanced-slider / masonry-gallery.', 'needs' => array( 'images' ) ),
			'tabs'           => array( 'use_for' => 'Basic tabs. Prefer plugin advanced-tabs.', 'needs' => array() ),
			'accordion'      => array( 'use_for' => 'Basic accordion. Prefer plugin advanced-accordion.', 'needs' => array() ),
			'toggle'         => array( 'use_for' => 'Basic toggle. Prefer plugin advanced-accordion.', 'needs' => array() ),
			'progress'       => array( 'use_for' => 'Horizontal progress bar. Prefer plugin progress-circle.', 'needs' => array() ),
			'icon'           => array( 'use_for' => 'A single decorative icon.', 'needs' => array() ),
			'html'           => array( 'use_for' => 'LAST RESORT raw HTML/CSS/JS. Do not use for content or layout that other widgets can express; never paste the whole design in here.', 'needs' => array() ),
			'shortcode'      => array( 'use_for' => 'Embeds a third-party plugin by shortcode: contact forms ([mveous_contact_form id="12"], [contact-form-7 id="5"], [wpforms id="3"]), booking, WooCommerce pages. Setting: shortcode.', 'needs' => array( 'plugin' ) ),
		);
	}

	const FREE_PREFIX = 'lcake-kit-';

	/**
	 * Usage knowledge for the free LC Addons Kit widgets (lcake-kit-*), keyed without the prefix.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function free_guides() {
		$g = static function ( $use_for, $needs = array() ) {
			return array( 'use_for' => $use_for, 'needs' => $needs );
		};

		return array(
			'heading'                    => $g( 'Headings and section titles (REPLACES Elementor heading). Settings: lcake_heading_text, lcake_heading_tag (h1-h6), lcake_heading_alignment, lcake_heading_color.' ),
			'button'                     => $g( 'Buttons and calls to action (REPLACES Elementor button). Settings: lcake_button_text, lcake_button_link, lcake_button_align, lcake_btn_text_color, lcake_btn_bg_color_background=classic + lcake_btn_bg_color_color.' ),
			'simple-menu'                => $g( 'Navigation menu for the header (horizontal/dropdown) and footer link lists (vertical). Setting menu_items: [{menu_text, menu_link:{url}}], layout.' ),
			'post-grid'                  => $g( 'LIVE grid of posts for blog, news, archive and category pages (post_type, posts_per_page). Use instead of copying post cards.', array( 'posts' ) ),
			'breadcrumbs'                => $g( 'Breadcrumb trail at the top of inner pages, archives and single posts.' ),
			'image-box'                  => $g( 'Image + title + text card (REPLACES Elementor image-box): team, product, service tiles.', array( 'images' ) ),
			'icon-box'                   => $g( 'Icon + title + description feature card (REPLACES Elementor icon-box).' ),
			'feature-list'               => $g( 'Checklist / feature bullets with icons (REPLACES Elementor icon-list).' ),
			'cta-box'                    => $g( 'Call-to-action banner: headline, text and button.' ),
			'testimonial'                => $g( 'Customer quote with name/photo (REPLACES Elementor testimonial).' ),
			'business-reviews'           => $g( 'Grid of customer reviews.' ),
			'team'                       => $g( 'Team member card with photo, role and social links.', array( 'images' ) ),
			'funfact'                    => $g( 'Animated number / statistic (REPLACES Elementor counter).' ),
			'progress-bar'               => $g( 'Horizontal skill/progress bar (REPLACES Elementor progress).' ),
			'pie-chart'                  => $g( 'Circular percentage chart.' ),
			'accordion'                  => $g( 'Accordion (REPLACES Elementor accordion/toggle).' ),
			'faq'                        => $g( 'FAQ list of questions and answers.' ),
			'tab'                        => $g( 'Tabs (REPLACES Elementor tabs).' ),
			'pricing-table'              => $g( 'Single pricing plan card; repeat 2-4 per row.' ),
			'social-icons'               => $g( 'Social network links (REPLACES Elementor social-icons).' ),
			'video'                      => $g( 'Video embed (REPLACES Elementor video).' ),
			'sticky-video'               => $g( 'Video that sticks to a corner while scrolling.' ),
			'image-comparison'           => $g( 'Before/after image slider.', array( 'images' ) ),
			'image-accordion'            => $g( 'Expanding image panels.', array( 'images' ) ),
			'filterable-gallery'         => $g( 'Filterable image gallery / portfolio (REPLACES image-carousel/gallery).', array( 'images' ) ),
			'flip-box'                   => $g( 'Card that flips on hover.' ),
			'countdown-timer'            => $g( 'Countdown to a date.' ),
			'content-ticker'             => $g( 'News/announcement ticker.' ),
			'fancy-text'                 => $g( 'Animated rotating text inside a headline.' ),
			'dual-color-header'          => $g( 'Two-colour section title.' ),
			'drop-caps'                  => $g( 'Paragraph with a drop cap (REPLACES text-editor for article intros).' ),
			'data-table'                 => $g( 'Simple data table.' ),
			'advanced-data-table'        => $g( 'Sortable/searchable data table.' ),
			'post-timeline'              => $g( 'Timeline of posts.', array( 'posts' ) ),
			'event-calendar'             => $g( 'Events calendar.' ),
			'business-hours'             => $g( 'Opening hours table.' ),
			'login-register'             => $g( 'Login / register form.' ),
			'contact-form-7'             => $g( 'Contact Form 7 form (needs the plugin and a form id).', array( 'plugin' ) ),
			'wp-forms'                   => $g( 'WPForms form (needs the plugin).', array( 'plugin' ) ),
			'fluent-form'                => $g( 'Fluent Forms form (needs the plugin).', array( 'plugin' ) ),
			'we-forms'                   => $g( 'weForms form (needs the plugin).', array( 'plugin' ) ),
			'gravity-forms'              => $g( 'Gravity Forms form (needs the plugin).', array( 'plugin' ) ),
			'ninja-forms'                => $g( 'Ninja Forms form (needs the plugin).', array( 'plugin' ) ),
			'mailchimp'                  => $g( 'Newsletter signup (needs Mailchimp API key).', array( 'api_key' ) ),
			'facebook-feed'              => $g( 'Facebook feed (needs access token).', array( 'api_key' ) ),
			'twitter-feed'               => $g( 'Twitter/X feed (needs API key).', array( 'api_key' ) ),
			'lottie'                     => $g( 'Lottie animation.' ),
			'svg-draw'                   => $g( 'Animated SVG line drawing.' ),
			'tooltip'                    => $g( 'Text with a hover tooltip.' ),
			'code-snippet'               => $g( 'Code block with highlighting.' ),
			'product-grid'               => $g( 'WooCommerce product grid.', array( 'woocommerce' ) ),
			'woo-product-carousel'       => $g( 'WooCommerce product carousel.', array( 'woocommerce' ) ),
		);
	}

	/**
	 * For every Elementor core widget, the LC Addons Kit widget(s) to use first.
	 *
	 * @return array<string, string>
	 */
	public static function core_to_lc() {
		return array(
			'heading'        => 'lcake-kit-heading (dual-color-header or fancy-text for styled titles)',
			'text-editor'    => 'lcake-kit-drop-caps for article text; plain paragraphs may stay text-editor (no LC equivalent)',
			'button'         => 'lcake-kit-button',
			'image'          => 'lcake-kit-image-box (image + text) or lcake-kit-filterable-gallery; core image only for a bare picture',
			'icon-box'       => 'lcake-kit-icon-box',
			'image-box'      => 'lcake-kit-image-box',
			'icon-list'      => 'lcake-kit-feature-list',
			'counter'        => 'lcake-kit-funfact',
			'testimonial'    => 'lcake_kit_testimonial or lcake-kit-business-reviews',
			'tabs'           => 'lcake-kit-tab',
			'accordion'      => 'lcake-kit-accordion or lcake-kit-faq',
			'toggle'         => 'lcake-kit-accordion',
			'social-icons'   => 'lcake-kit-social-icons',
			'progress'       => 'lcake-kit-progress-bar or lcake-kit-pie-chart',
			'video'          => 'lcake-kit-video',
			'image-carousel' => 'lcake-kit-filterable-gallery',
			'nav-menu'       => 'lcake-kit-simple-menu',
			'posts / loop grid' => 'lcake-kit-post-grid',
		);
	}

	/**
	 * Pro widget (short name, as used in the site plans) => the free widget
	 * to use instead when LC Addons Kit Pro is not installed (short name, or
	 * the full name when it is not "lcake-kit-*"). Empty means there is no
	 * free equivalent: the section's note explains the fallback.
	 *
	 * @var array<string, string>
	 */
	const FREE_FALLBACKS = array(
		'advanced-accordion'  => 'faq',
		'advanced-tabs'       => 'tab',
		'toggle'              => 'accordion',
		'pricing-grid'        => 'pricing-table',
		'comparison-table'    => 'data-table',
		'progress-circle'     => 'pie-chart',
		'chart'               => 'pie-chart',
		'timeline'            => 'feature-list',
		'interactive-links'   => 'feature-list',
		'price-menu'          => 'feature-list',
		'interactive-card'    => 'image-box',
		'image-hover'         => 'image-box',
		'stacked-cards'       => 'lcake_kit_testimonial',
		'google-reviews'      => 'lcake_kit_testimonial',
		'yelp-reviews'        => 'lcake_kit_testimonial',
		'evergreen-countdown' => 'countdown-timer',
		'coupon'              => 'cta-box',
		'masonry-gallery'     => 'filterable-gallery',
		'circle-menu'         => 'simple-menu',
		'blog-posts'          => 'post-grid',
		'post-carousel'       => 'post-grid',
		'post-list'           => 'post-grid',
		'notification-bar'    => '',
		'advanced-slider'     => '',
		'logo-carousel'       => '',
		'unfold'              => '',
		'google-maps'         => '',
		'whatsapp-chat'       => '',
		'image-hotspot'       => '',
		'advanced-search'     => '',
		'table-of-contents'   => '',
		'related-posts'       => '',
	);

	/**
	 * @param string $widget_type Full widget type.
	 * @return bool Whether Elementor has this widget on this site.
	 */
	public static function is_installed( $widget_type ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) || ! \Elementor\Plugin::$instance->widgets_manager ) {
			return false;
		}
		return null !== \Elementor\Plugin::$instance->widgets_manager->get_widget_types( (string) $widget_type );
	}

	/**
	 * The widget to use for one entry of a site plan: the Pro widget when it
	 * is installed, else its free equivalent, else null.
	 *
	 * @param string $key Short Pro widget name from LCAKE_Mcp_Site_Planner::plans().
	 * @return string|null Full widget type.
	 */
	public static function plan_widget( $key ) {
		$pro = self::PLUGIN_PREFIX . $key;
		if ( self::is_installed( $pro ) ) {
			return $pro;
		}
		$free = isset( self::FREE_FALLBACKS[ $key ] ) ? self::FREE_FALLBACKS[ $key ] : '';
		if ( '' === $free ) {
			return null;
		}
		$free = 0 === strpos( $free, 'lcake' ) ? $free : self::FREE_PREFIX . $free;
		return self::is_installed( $free ) ? $free : null;
	}

	/**
	 * @param string[] $keys Short Pro widget names.
	 * @return string[] Full widget types available on this site.
	 */
	public static function plan_widgets( array $keys ) {
		$out = array();
		foreach ( $keys as $key ) {
			$type = self::plan_widget( $key );
			if ( $type && ! in_array( $type, $out, true ) ) {
				$out[] = $type;
			}
		}
		return $out;
	}

	/**
	 * Turns a short widget name the AI typed ("faq") into a full type
	 * ("lcake-kit-faq") when that widget is installed.
	 *
	 * @param string $widget
	 * @return string
	 */
	public static function full_type( $widget ) {
		$widget = (string) $widget;
		if ( false !== strpos( $widget, '-kit-' ) ) {
			return $widget;
		}
		foreach ( array( self::FREE_PREFIX, self::PLUGIN_PREFIX ) as $prefix ) {
			if ( self::is_installed( $prefix . $widget ) ) {
				return $prefix . $widget;
			}
		}
		return $widget;
	}

	/**
	 * @param string $widget_type Full widget type, e.g. "lcake-pro-kit-timeline" or "heading".
	 * @return array<string, mixed>|null
	 */
	public static function get( $widget_type ) {
		$widget_type = (string) $widget_type;

		if ( 0 === strpos( $widget_type, self::FREE_PREFIX ) ) {
			$free = self::free_guides();
			return $free[ substr( $widget_type, strlen( self::FREE_PREFIX ) ) ] ?? null;
		}

		if ( 0 === strpos( $widget_type, self::PLUGIN_PREFIX ) ) {
			$key    = substr( $widget_type, strlen( self::PLUGIN_PREFIX ) );
			$guides = self::plugin_guides();
			return $guides[ $key ] ?? null;
		}

		$core  = self::core_guides();
		$guide = $core[ $widget_type ] ?? null;
		$lc    = self::core_to_lc();
		if ( $guide && isset( $lc[ $widget_type ] ) ) {
			$guide['use_for'] = 'ELEMENTOR CORE, LAST CHOICE. Use first: ' . $lc[ $widget_type ] . '. ' . $guide['use_for'];
		}

		return $guide;
	}

	/**
	 * One-line version for list-widgets.
	 *
	 * @param string $widget_type
	 * @return array{use_for: string, needs: string[]}
	 */
	public static function summary( $widget_type ) {
		$guide = self::get( $widget_type );
		if ( ! $guide ) {
			return array( 'use_for' => '', 'needs' => array() );
		}

		return array(
			'use_for' => (string) $guide['use_for'],
			'needs'   => array_values( (array) ( $guide['needs'] ?? array() ) ),
		);
	}
}
