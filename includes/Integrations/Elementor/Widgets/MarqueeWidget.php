<?php
/**
 * Elementor widget: reviews marquee.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Integrations\Elementor\Widgets;

use NdvReviews\Integrations\Elementor\Module;
use NdvReviews\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the reviews marquee with source + display controls.
 */
class MarqueeWidget extends \Elementor\Widget_Base {

	use WidgetStyleTrait;

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'ndv-reviews-marquee';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Reviews Marquee', 'ndv-reviews' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-slider-push';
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
		return array( 'ndv-reviews-display', 'ndv-reviews-marquee' );
	}

	/**
	 * Scripts Elementor must load wherever this widget appears.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( 'ndv-reviews-marquee' );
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
			'source',
			array(
				'label'   => __( 'Source', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'all',
				'options' => array(
					'all'      => __( 'All products', 'ndv-reviews' ),
					'category' => __( 'Category', 'ndv-reviews' ),
					'current'  => __( 'Current product', 'ndv-reviews' ),
					'product'  => __( 'Specific product', 'ndv-reviews' ),
				),
			)
		);
		$this->add_control(
			'product_id',
			array(
				'label'     => __( 'Product ID', 'ndv-reviews' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 1,
				'condition' => array( 'source' => 'product' ),
			)
		);
		$this->add_control(
			'category',
			array(
				'label'     => __( 'Category (slug or ID)', 'ndv-reviews' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'condition' => array( 'source' => 'category' ),
			)
		);
		$this->add_control(
			'rows',
			array(
				'label'   => __( 'Rows', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '1',
				'options' => array(
					'1' => __( 'Single row', 'ndv-reviews' ),
					'2' => __( 'Two rows (crisscross)', 'ndv-reviews' ),
				),
			)
		);
		$this->add_control(
			'min_rating',
			array(
				'label'   => __( 'Minimum rating', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'min'     => 0,
				'max'     => 5,
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Number of reviews', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 20,
			)
		);
		$this->add_control(
			'speed',
			array(
				'label'   => __( 'Speed (seconds)', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 40,
			)
		);
		$this->add_control(
			'direction',
			array(
				'label'   => __( 'Direction', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'  => __( 'Left', 'ndv-reviews' ),
					'right' => __( 'Right', 'ndv-reviews' ),
					'up'    => __( 'Up (vertical)', 'ndv-reviews' ),
					'down'  => __( 'Down (vertical)', 'ndv-reviews' ),
				),
			)
		);
		$this->add_control(
			'gap',
			array(
				'label'   => __( 'Gap (px)', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 16,
				'min'     => 0,
				'max'     => 60,
			)
		);
		$this->add_control(
			'pause',
			array(
				'label'   => __( 'Pause on hover', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);
		$this->add_control(
			'pause_button',
			array(
				'label'       => __( 'Show pause button', 'ndv-reviews' ),
				'type'        => \Elementor\Controls_Manager::SWITCHER,
				'default'     => 'yes',
				'description' => __( 'Lets visitors stop the motion (accessibility guideline WCAG 2.2.2). Hover and keyboard focus still pause it when hidden.', 'ndv-reviews' ),
			)
		);
		$this->add_responsive_control(
			'pause_btn_align',
			array(
				'label'     => __( 'Pause button alignment', 'ndv-reviews' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => __( 'Left', 'ndv-reviews' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Center', 'ndv-reviews' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => __( 'Right', 'ndv-reviews' ), 'icon' => 'eicon-text-align-right' ),
				),
				'condition' => array( 'pause_button' => 'yes' ),
				'selectors' => array( '{{WRAPPER}} .ndv-reviews-marquee-wrap' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'verified',
			array(
				'label'   => __( 'Verified buyers only', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => '',
			)
		);
		$this->add_control(
			'with_media',
			array(
				'label'   => __( 'With photos only', 'ndv-reviews' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => '',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Style', 'ndv-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .ndv-reviews-marquee-card',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .ndv-reviews-marquee-card',
			)
		);
		$this->add_control(
			'card_radius',
			array(
				'label'      => __( 'Card border radius', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-marquee-card' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => __( 'Card padding', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-marquee-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .ndv-reviews-marquee-card',
			)
		);
		$this->add_responsive_control(
			'card_width',
			array(
				'label'      => __( 'Card width', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 180, 'max' => 480 ) ),
				'selectors'  => array( '{{WRAPPER}} .ndv-reviews-marquee-card' => 'width: min({{SIZE}}{{UNIT}}, 85vw);' ),
			)
		);
		$this->add_color_control( 'name_color', __( 'Reviewer name color', 'ndv-reviews' ), '.ndv-reviews-marquee-name' );
		$this->add_typography_control( 'name_typography', '.ndv-reviews-marquee-name' );
		$this->add_color_control( 'verified_color', __( 'Verified badge color', 'ndv-reviews' ), '.ndv-reviews-marquee-verified' );
		$this->add_color_control( 'stars_color', __( 'Stars color', 'ndv-reviews' ), array( '.ndv-reviews-marquee-stars .ndv-reviews-star-full', '.ndv-reviews-marquee-stars .ndv-reviews-star-half::after' ) );
		$this->add_color_control( 'stars_empty_color', __( 'Empty stars color', 'ndv-reviews' ), array( '.ndv-reviews-marquee-stars .ndv-reviews-star-empty', '.ndv-reviews-marquee-stars .ndv-reviews-star-half' ) );
		$this->add_color_control( 'body_color', __( 'Review text color', 'ndv-reviews' ), '.ndv-reviews-marquee-body' );
		$this->add_typography_control( 'body_typography', '.ndv-reviews-marquee-body' );
		$this->end_controls_section();

		$this->add_button_style_section( 'pause_btn', __( 'Pause button', 'ndv-reviews' ), 'ndv-reviews-marquee-toggle', null, array( 'pause_button' => 'yes' ) );
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$allowed_dir = array( 'left', 'right', 'up', 'down' );
		$direction   = in_array( $settings['direction'] ?? 'left', $allowed_dir, true ) ? $settings['direction'] : 'left';
		$source      = in_array( $settings['source'] ?? 'all', array( 'all', 'category', 'current', 'product' ), true ) ? $settings['source'] : 'all';
		$product_id  = 0;
		if ( 'current' === $source ) {
			$product_id = Module::current_product_id();
		} elseif ( 'product' === $source ) {
			$product_id = (int) self::number( $settings, 'product_id', 0 );
		}
		$category    = isset( $settings['category'] ) ? (string) $settings['category'] : '';
		$category    = is_numeric( $category ) ? (int) $category : sanitize_title( $category );

		$html = Plugin::instance()->container()->get( 'widgets' )->marquee(
			array(
				'source'       => in_array( $source, array( 'current', 'product' ), true ) ? 'product' : $source,
				'product_id'   => $product_id,
				'pause_button' => 'yes' === ( $settings['pause_button'] ?? 'yes' ),
				'category'   => $category,
				'min_rating' => self::number( $settings, 'min_rating', 0 ),
				'limit'      => (int) self::number( $settings, 'limit', 20 ),
				'speed'      => (int) self::number( $settings, 'speed', 40 ),
				'gap'        => (int) self::number( $settings, 'gap', 16 ),
				'direction'  => $direction,
				'pause'      => 'yes' === ( $settings['pause'] ?? 'yes' ),
				'verified'   => ! empty( $settings['verified'] ),
				'with_media' => ! empty( $settings['with_media'] ),
				'rows'       => isset( $settings['rows'] ) ? (int) $settings['rows'] : 1,
			)
		);
		if ( 'current' === $source && '' !== $html ) {
			$html = Module::sample_note() . $html;
		}
		if ( '' === $html && Module::is_edit_mode() ) {
			$html = '<p class="ndv-reviews-editor-note">' . esc_html__( 'No reviews match these marquee settings yet. Try a lower minimum rating, or turn off "Verified buyers only" and "With photos only". Visitors see nothing until reviews match.', 'ndv-reviews' ) . '</p>';
		}
		echo wp_kses( $html, \NdvReviews\Display\Html::allowed_html() );
	}

	/**
	 * A NUMBER control's value, or the default when the field was cleared.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param string              $key      Control key.
	 * @param float               $fallback Default value.
	 * @return float
	 */
	private static function number( array $settings, $key, $fallback ) {
		if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] || ! is_numeric( $settings[ $key ] ) ) {
			return (float) $fallback;
		}
		return (float) $settings[ $key ];
	}
}
