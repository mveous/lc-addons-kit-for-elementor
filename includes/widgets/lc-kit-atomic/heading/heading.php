<?php
/**
 * Heading (Atomic) Widget
 *
 * @package LC_Elementor_Addons_Kit
 */

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Inline_Editing_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Link_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Select_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control;
use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\Elements\Base\Has_Template;
use Elementor\Modules\AtomicWidgets\Elements\Base\Html_Tag_Computer;
use Elementor\Modules\AtomicWidgets\PropTypes\Attributes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Color_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Escaped_Html_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Link_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Size_Prop_Type;
use Elementor\Modules\AtomicWidgets\Styles\Style_Definition;
use Elementor\Modules\AtomicWidgets\Styles\Style_Variant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atomic version of the LC Heading widget.
 *
 * Content/behaviour lives in the props schema; all visual styling is done with
 * Elementor's atomic style props (Style tab), seeded by define_base_styles().
 */
class LCAKE_Atomic_Heading extends Atomic_Widget_Base {
	use Has_Template;

	public static $widget_description = 'Display a heading with customizable tag, link and styles.';

	public static function get_element_type(): string {
		return 'lcake-e-heading';
	}

	public function get_title() {
		return esc_html__( 'LC Heading (Atomic)', 'lc-addons-kit-for-elementor' );
	}

	public function get_keywords() {
		return array( 'lc', 'atomic', 'heading', 'title', 'text', 'h1', 'h2', 'h3' );
	}

	public function get_icon() {
		return 'eicon-e-heading lcake-mveous-badge';
	}

	public function get_categories(): array {
		return array( 'lcake-page-kit' );
	}

	public static function get_computed_html_tag( array $settings ): string {
		return Html_Tag_Computer::compute( $settings, 'h2' );
	}

	protected static function define_props_schema(): array {
		return array(
			'classes'    => Classes_Prop_Type::make()->default( array() ),
			'tag'        => String_Prop_Type::make()
				->enum( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ) )
				->default( 'h2' )
				->description( 'The HTML tag of the heading element.' ),
			'title'      => Escaped_Html_Prop_Type::make()
				->default( __( 'Build Beautiful Experiences', 'lc-addons-kit-for-elementor' ) )
				->description( 'The text content of the heading.' ),
			'link'       => Link_Prop_Type::make(),
			'attributes' => Attributes_Prop_Type::make(),
		);
	}

	protected function define_atomic_controls(): array {
		$tags = array();
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ) as $tag ) {
			$tags[] = array(
				'value' => $tag,
				'label' => strtoupper( $tag ),
			);
		}

		return array(
			Section::make()
				->set_label( __( 'Content', 'lc-addons-kit-for-elementor' ) )
				->set_id( 'content' )
				->set_items(
					array(
						Inline_Editing_Control::bind_to( 'title' )
							->set_placeholder( __( 'Enter your heading', 'lc-addons-kit-for-elementor' ) )
							->set_label( __( 'Heading Text', 'lc-addons-kit-for-elementor' ) ),
					)
				),
			Section::make()
				->set_label( __( 'Settings', 'lc-addons-kit-for-elementor' ) )
				->set_id( 'settings' )
				->set_items(
					array(
						Select_Control::bind_to( 'tag' )
							->set_options( $tags )
							->set_label( __( 'HTML Tag', 'lc-addons-kit-for-elementor' ) ),
						Link_Control::bind_to( 'link' )
							->set_placeholder( __( 'Type or paste your URL', 'lc-addons-kit-for-elementor' ) )
							->set_label( __( 'Link', 'lc-addons-kit-for-elementor' ) ),
						Text_Control::bind_to( '_cssid' )
							->set_label( __( 'ID', 'lc-addons-kit-for-elementor' ) )
							->set_meta( $this->get_css_id_control_meta() ),
					)
				),
		);
	}

	protected function define_base_styles(): array {
		$size = function ( $value, $unit = 'px' ) {
			return Size_Prop_Type::generate(
				array(
					'size' => $value,
					'unit' => $unit,
				)
			);
		};

		return array(
			'base'      => Style_Definition::make()
				->add_variant(
					Style_Variant::make()
						->add_prop( 'margin', $size( 0 ) )
						->add_prop( 'font-size', $size( 48 ) )
						->add_prop( 'font-weight', String_Prop_Type::generate( '800' ) )
						->add_prop( 'line-height', $size( 1.2, 'em' ) )
						->add_prop( 'letter-spacing', $size( -0.02, 'em' ) )
						->add_prop( 'color', Color_Prop_Type::generate( '#111827' ) )
						->add_prop( 'text-align', String_Prop_Type::generate( 'center' ) )
				)
				->add_variant(
					Style_Variant::make()
						->set_breakpoint( 'tablet' )
						->add_prop( 'font-size', $size( 36 ) )
				)
				->add_variant(
					Style_Variant::make()
						->set_breakpoint( 'mobile' )
						->add_prop( 'font-size', $size( 28 ) )
				),
			'link-base' => Style_Definition::make()
				->add_variant(
					Style_Variant::make()
						->add_prop( 'all', 'unset' )
						->add_prop( 'cursor', 'pointer' )
				),
		);
	}

	protected function get_templates(): array {
		return array(
			'lcake/elements/heading' => __DIR__ . '/heading.html.twig',
		);
	}
}
