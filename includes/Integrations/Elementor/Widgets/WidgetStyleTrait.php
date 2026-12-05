<?php
/**
 * Shared Style-tab control helpers for the free Elementor widgets.
 *
 * A small add_align_control() pattern (small, reusable
 * control registration) — these widgets extend \Elementor\Widget_Base directly,
 * so a trait is used instead of a shared base class.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Integrations\Elementor\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a color control and a typography group control, both wired via
 * Elementor `selectors` (scoped {{WRAPPER}} CSS) — no render-method changes.
 */
trait WidgetStyleTrait {

	/**
	 * Add a color control.
	 *
	 * @param string          $key      Control key.
	 * @param string          $label    Control label.
	 * @param string|string[] $selector One CSS selector, or several to share the
	 *                                  same control (each gets its own
	 *                                  {{WRAPPER}} prefix), without {{WRAPPER}}.
	 * @param string          $prop     CSS property to set (default 'color').
	 * @return void
	 */
	protected function add_color_control( $key, $label, $selector, $prop = 'color' ) {
		$selectors = array_map(
			static function ( $s ) {
				return trim( $s );
			},
			(array) $selector
		);
		$css_selector = implode(
			', ',
			array_map(
				static function ( $s ) {
					return '{{WRAPPER}} ' . $s;
				},
				$selectors
			)
		);

		$this->add_control(
			$key,
			array(
				'label'     => $label,
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$css_selector => $prop . ': {{VALUE}};',
				),
			)
		);
	}

	/**
	 * Add a typography group control.
	 *
	 * @param string $key      Control key prefix.
	 * @param string $selector CSS selector (without {{WRAPPER}}).
	 * @return void
	 */
	protected function add_typography_control( $key, $selector ) {
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => $key,
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);
	}

	/**
	 * A Style-tab section for one of the plugin's buttons: Normal / Hover / Active
	 * colours, typography and corner radius.
	 *
	 * Every selector ends in :not(#ndv-reviews-x) so it carries the same ID weight as
	 * the plugin's own button rules (display.css theme shield) and wins over them.
	 *
	 * @param string      $key    Control key prefix (unique per widget).
	 * @param string      $label  Section label.
	 * @param string      $class  Button class without the dot, e.g. 'ndv-reviews-page'.
	 * @param string|null $active    Class that marks the selected button ('is-current'), or null for no Active tab.
	 * @param array       $condition Elementor condition for the whole section.
	 * @return void
	 */
	protected function add_button_style_section( $key, $label, $class, $active = 'is-current', array $condition = array() ) {
		$shield = ':not(#ndv-reviews-x)';
		$states = array(
			'normal' => array( __( 'Normal', 'ndv-reviews' ), '.' . $class . $shield ),
			'hover'  => array( __( 'Hover', 'ndv-reviews' ), '.' . $class . ':hover' . $shield ),
		);
		if ( $active ) {
			$states['active'] = array( __( 'Active', 'ndv-reviews' ), '.' . $class . '.' . $active . $shield );
		}

		$this->start_controls_section(
			$key . '_style',
			array(
				'label'     => $label,
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => $condition,
			)
		);
		$this->add_typography_control( $key . '_typography', '.' . $class . $shield );
		$this->start_controls_tabs( $key . '_tabs' );
		foreach ( $states as $state => $info ) {
			$this->start_controls_tab( $key . '_tab_' . $state, array( 'label' => $info[0] ) );
			$this->add_color_control( $key . '_' . $state . '_color', __( 'Text color', 'ndv-reviews' ), $info[1] );
			$this->add_color_control( $key . '_' . $state . '_bg', __( 'Background color', 'ndv-reviews' ), $info[1], 'background-color' );
			$this->add_color_control( $key . '_' . $state . '_border', __( 'Border color', 'ndv-reviews' ), $info[1], 'border-color' );
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->add_control(
			$key . '_radius',
			array(
				'label'      => __( 'Border radius', 'ndv-reviews' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'separator'  => 'before',
				'selectors'  => array( '{{WRAPPER}} .' . $class . $shield => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}
}
