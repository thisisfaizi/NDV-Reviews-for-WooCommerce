<?php
/**
 * Elementor widget: review summary.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Integrations\Elementor\Widgets;

use NdvReviews\Plugin;
use NdvReviews\Integrations\Elementor\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a product's review summary (average, distribution, criteria bars).
 */
class SummaryWidget extends \Elementor\Widget_Base {

	use WidgetStyleTrait;

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'ndv-reviews-summary';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Review Summary', 'ndv-reviews' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-review';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'ndv-reviews' );
	}

	/**
	 * Stylesheets Elementor must load wherever this widget appears (including
	 * cached element output, where render() does not run).
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'ndv-reviews-display' );
	}

	/**
	 * Scripts Elementor must load wherever this widget appears.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array();
	}

	/**
	 * Output depends on live review data and carries per-visitor nonces, so it
	 * must never be served from Elementor's element cache.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Content', 'ndv-reviews' ) ) );
		$this->add_control(
			'product_id',
			array(
				'label'   => __( 'Product ID (0 = current)', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
			)
		);
		$this->add_control(
			'hide_heading',
			array(
				'label'        => __( 'Hide "Customer reviews" heading', 'ndv-reviews' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'selectors'    => array( '{{WRAPPER}} .ndv-reviews-summary-eyebrow' => 'display: none;' ),
			)
		);
		$this->add_control(
			'hide_bars',
			array(
				'label'        => __( 'Hide star bars', 'ndv-reviews' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'selectors'    => array( '{{WRAPPER}} .ndv-reviews-summary-bars' => 'display: none;' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style_heading',
			array(
				'label' => __( 'Heading', 'ndv-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_color_control( 'heading_color', __( 'Heading color', 'ndv-reviews' ), '.ndv-reviews-summary-eyebrow' );
		$this->add_typography_control( 'heading_typography', '.ndv-reviews-summary-eyebrow' );
		$this->end_controls_section();

		$this->start_controls_section(
			'style_stars',
			array(
				'label' => __( 'Stars & count', 'ndv-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_color_control( 'summary_stars_color', __( 'Stars color', 'ndv-reviews' ), array( '.ndv-reviews-summary-overall .ndv-reviews-star-full', '.ndv-reviews-summary-overall .ndv-reviews-star-half::after' ) );
		$this->add_color_control( 'summary_stars_empty_color', __( 'Empty stars color', 'ndv-reviews' ), array( '.ndv-reviews-summary-overall .ndv-reviews-star-empty', '.ndv-reviews-summary-overall .ndv-reviews-star-half' ) );
		$this->add_responsive_control(
			'summary_stars_size',
			array(
				'label'      => __( 'Stars size', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array( 'min' => 10, 'max' => 48 ),
					'em' => array( 'min' => 0.6, 'max' => 3, 'step' => 0.1 ),
				),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-summary-overall .ndv-reviews-stars-display' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_color_control( 'count_color', __( '"Based on N reviews" color', 'ndv-reviews' ), '.ndv-reviews-summary-count' );
		$this->add_typography_control( 'count_typography', '.ndv-reviews-summary-count' );
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Style', 'ndv-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_color_control( 'average_color', __( 'Overall number color', 'ndv-reviews' ), '.ndv-reviews-summary-average' );
		$this->add_typography_control( 'average_typography', '.ndv-reviews-summary-average' );
		$this->add_color_control( 'bar_fill_color', __( 'Bar fill color', 'ndv-reviews' ), '.ndv-reviews-bar-fill', 'background' );
		$this->add_color_control( 'bar_track_color', __( 'Bar track color', 'ndv-reviews' ), '.ndv-reviews-bar-track', 'background' );
		$this->add_color_control( 'criterion_label_color', __( 'Criteria label color', 'ndv-reviews' ), '.ndv-reviews-criterion-name' );
		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'box_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .ndv-reviews-summary',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'box_border',
				'selector' => '{{WRAPPER}} .ndv-reviews-summary',
			)
		);
		$this->add_control(
			'box_radius',
			array(
				'label'      => __( 'Border radius', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-summary' => 'border-radius: {{SIZE}}{{UNIT}}; overflow: hidden;' ),
			)
		);
		$this->add_responsive_control(
			'box_padding',
			array(
				'label'      => __( 'Padding', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-summary' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'box_shadow',
				'selector' => '{{WRAPPER}} .ndv-reviews-summary',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$product  = ! empty( $settings['product_id'] ) ? (int) $settings['product_id'] : Module::current_product_id();
		echo wp_kses( ( empty( $settings['product_id'] ) ? Module::sample_note() : '' ) . Plugin::instance()->container()->get( 'widgets' )->summary( $product ), \NdvReviews\Display\Html::allowed_html() );
	}
}
