<?php
/**
 * Data Table Widget
 *
 * @package LC_Elementor_Addons_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data Table Widget.
 *
 * Elementor widget that displays a Data Table.
 */
class LCAKE_Kit_Data_Table extends \Elementor\Widget_Base {

	public function get_name() {
		return 'lcake-kit-data-table';
	}

	public function get_categories() {
		return array( 'lcake-page-kit' );
	}

	public function get_keywords() {
		return array( 'table', 'rows', 'columns' );
	}

	public function get_title() {
		return esc_html__( 'Data Table', 'lc-addons-kit-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-table lcake-mveous-badge';
	}

	public function get_style_depends() {
		return array( 'lcake-kit-data-table-css' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => esc_html__( 'Content', 'lc-addons-kit-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		LCAKE_Kit_Utils::add_table_columns_rows_controls(
			$this,
			array(
				array( 'column_label' => esc_html__( 'Plan', 'lc-addons-kit-for-elementor' ) ),
				array( 'column_label' => esc_html__( 'Price', 'lc-addons-kit-for-elementor' ) ),
				array( 'column_label' => esc_html__( 'Storage', 'lc-addons-kit-for-elementor' ) ),
			),
			array(
				array( 'row_cells' => esc_html__( 'Basic, $10/mo, 10GB', 'lc-addons-kit-for-elementor' ) ),
				array( 'row_cells' => esc_html__( 'Pro, $25/mo, 100GB', 'lc-addons-kit-for-elementor' ) ),
				array( 'row_cells' => esc_html__( 'Enterprise, $50/mo, 1TB', 'lc-addons-kit-for-elementor' ) ),
			),
			esc_html__( 'Basic, $10, 10GB', 'lc-addons-kit-for-elementor' )
		);

		$this->add_control(
			'striped',
			array(
				'label'   => esc_html__( 'Striped Rows', 'lc-addons-kit-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Style', 'lc-addons-kit-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'header_bg',
			array(
				'label'     => esc_html__( 'Header Background', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#3b82f6',
				'selectors' => array( '{{WRAPPER}} .lcake-data-table thead th' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'header_color',
			array(
				'label'     => esc_html__( 'Header Text Color', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .lcake-data-table thead th' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'stripe_color',
			array(
				'label'     => esc_html__( 'Stripe Color', 'lc-addons-kit-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f9fafb',
				'selectors' => array( '{{WRAPPER}} .lcake-data-table.is-striped tbody tr:nth-child(even)' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$columns  = $settings['columns'] ?? array();
		$rows     = $settings['rows'] ?? array();

		if ( empty( $columns ) || empty( $rows ) ) {
			return;
		}
		?>
		<div class="lcake-data-table-wrapper">
			<table class="lcake-data-table<?php echo 'yes' === $settings['striped'] ? ' is-striped' : ''; ?>">
				<thead>
					<tr>
						<?php foreach ( $columns as $col ) : ?>
							<th><?php echo esc_html( $col['column_label'] ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $rows as $row ) :
						$cells = LCAKE_Kit_Utils::split_table_row_cells( $row );
						?>
						<tr>
							<?php foreach ( $columns as $index => $col ) : ?>
								<td><?php echo isset( $cells[ $index ] ) ? esc_html( $cells[ $index ] ) : ''; ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
