<?php
/**
 * Elementor dynamic tag: product review count.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Integrations\Elementor\Tags;

use RosetteReviews\Integrations\Elementor\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the current/loop product's review count (cached meta — loop-safe).
 */
class ReviewCount extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Tag name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rosette-reviews-review-count';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product Review Count', 'rosette-reviews' );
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
		// A plain integer, without thousands separators: NUMBER controls parse it.
		echo esc_html( (string) (int) $agg['count'] );
	}
}
