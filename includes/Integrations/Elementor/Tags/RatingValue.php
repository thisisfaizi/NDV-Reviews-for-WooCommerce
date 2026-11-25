<?php
/**
 * Elementor dynamic tag: product rating value.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Integrations\Elementor\Tags;

use RosetteReviews\Integrations\Elementor\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the current/loop product's average rating (reads the cached aggregate via AggregateStore, pool-aware — no
 * per-card query, so it is safe inside Loop Grids).
 */
class RatingValue extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Tag name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rosette-reviews-rating-value';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product Rating Value', 'rosette-reviews' );
	}

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'rosette-reviews';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY, \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	/**
	 * Render the value.
	 *
	 * @return void
	 */
	public function render() {
		$product_id = Module::current_product_id();
		$agg        = \RosetteReviews\Reviews\AggregateStore::get( \RosetteReviews\Reviews\Pool::resolve_id( $product_id ) );
		$value      = (float) $agg['average'];
		// A plain number ("4.5"), never a localized one ("4,50"): the tag also
		// feeds NUMBER controls (Star Rating, Counter), which parse it as a float.
		$plain = $value > 0 ? rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ) : '0';
		echo esc_html( $plain );
	}
}
