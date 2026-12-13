<?php
/**
 * Category List Widget
 *
 * @package LC_Elementor_Addons_Kit
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Category List Widget Class
 */
/**
 * Category List Widget.
 *
 * Elementor widget that displays a Category List.
 */
class LC_Header_Footer_Category_List extends \Elementor\Widget_Base {

	/**
	 * Get widget name
	 */
	public function get_name() {
		return 'lcake-kit-header-footer-category-list';
	}

	/**
	 * Get widget title
	 */
	public function get_keywords() {
		return array( 'category links', 'post categories', 'archive' );
	}

	public function get_title() {
		return esc_html__( 'Category List', 'lc-addons-kit-for-elementor' );
	}

	/**
	 * Get widget icon
	 */
	public function get_icon() {
		return 'eicon-post-list lcake-mveous-badge';
	}

	public function get_categories() {
		return array( 'lc-header-footer-kit' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => esc_html__( 'Content', 'lc-addons-kit-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_content_controls();
		$this->end_controls_section();

		$this->start_controls_section(
			'style_section',
			array(
				'label' => esc_html__( 'Style', 'lc-addons-kit-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_style_controls();
		$this->end_controls_section();
	}

	protected function render() {
		$this->render_widget( $this->get_settings_for_display() );
	}

	/**
	 * Add content controls
	 */
	protected function add_content_controls() {
		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'lc-addons-kit-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Categories', 'lc-addons-kit-for-elementor' ),
				'placeholder' => esc_html__( 'Enter title', 'lc-addons-kit-for-elementor' ),
			)
		);

		$this->add_control(
			'number_of_categories',
			array(
				'label'   => esc_html__( 'Number of Categories', 'lc-addons-kit-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 10,
				'min'     => 1,
				'max'     => 100,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'lc-addons-kit-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'name',
				'options' => array(
					'name'    => esc_html__( 'Name', 'lc-addons-kit-for-elementor' ),
					'count'   => esc_html__( 'Count', 'lc-addons-kit-for-elementor' ),
					'slug'    => esc_html__( 'Slug', 'lc-addons-kit-for-elementor' ),
					'term_id' => esc_html__( 'Term ID', 'lc-addons-kit-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Order', 'lc-addons-kit-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'ASC',
				'options' => array(
					'ASC'  => esc_html__( 'Ascending', 'lc-addons-kit-for-elementor' ),
					'DESC' => esc_html__( 'Descending', 'lc-addons-kit-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_count',
			array(
				'label'     => esc_html__( 'Show Post Count', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SWITCHER,
				'label_on'  => esc_html__( 'Show', 'lc-addons-kit-for-elementor' ),
				'label_off' => esc_html__( 'Hide', 'lc-addons-kit-for-elementor' ),
				'default'   => 'yes',
			)
		);
	}

	/**
	 * Add style controls
	 */
	protected function add_style_controls() {
		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Title Color', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .lc-category-list-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .lc-category-list-title',
			)
		);

		$this->add_control(
			'category_color',
			array(
				'label'     => esc_html__( 'Category Color', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .lc-category-item' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'category_hover_color',
			array(
				'label'     => esc_html__( 'Category Hover Color', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .lc-category-item:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'category_typography',
				'selector' => '{{WRAPPER}} .lc-category-item',
			)
		);

		$this->add_responsive_control(
			'category_spacing',
			array(
				'label'      => esc_html__( 'Category Spacing', 'lc-addons-kit-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .lc-category-item' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);
	}

	/**
	 * Render widget
	 */
	protected function render_widget( $settings ) {
		$title      = $settings['title'];
		$number     = $settings['number_of_categories'];
		$orderby    = $settings['orderby'];
		$order      = $settings['order'];
		$show_count = $settings['show_count'];

		$categories = get_categories(
			array(
				'number'     => $number,
				'orderby'    => $orderby,
				'order'      => $order,
				'hide_empty' => false,
			)
		);

		?>
		<div class="lc-category-list-widget">
			<?php if ( ! empty( $title ) ) : ?>
				<h3 class="lc-category-list-title"><?php echo esc_html( $title ); ?></h3>
			<?php endif; ?>

			<?php if ( ! empty( $categories ) ) : ?>
				<ul class="lc-category-list">
					<?php foreach ( $categories as $category ) : ?>
						<li class="lc-category-item">
							<?php echo esc_html( $category->name ); ?>
							<?php if ( 'yes' === $show_count ) : ?>
								<span class="lc-category-count">(<?php echo esc_html( $category->count ); ?>)</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="lc-category-list-empty"><?php echo esc_html__( 'No categories found.', 'lc-addons-kit-for-elementor' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
