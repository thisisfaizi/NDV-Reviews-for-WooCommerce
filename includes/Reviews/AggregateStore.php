<?php
/**
 * Aggregate-rating store (S2).
 *
 * @package NdvReviews
 */

namespace NdvReviews\Reviews;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for a post's aggregate rating. For WooCommerce
 * products it delegates to the native `_wc_*` meta (so existing behaviour and
 * schema stay byte-identical); for other post types it uses `_ndv_reviews_*` meta.
 * Every aggregate read and write in the plugin funnels through here.
 */
class AggregateStore {

	/**
	 * Read a post's aggregate.
	 *
	 * @param int $post_id Post id.
	 * @return array{average:float,count:int,counts:array<int,int>}
	 */
	public static function get( $post_id ) {
		$post_id = absint( $post_id );

		if ( self::is_product( $post_id ) ) {
			$counts = get_post_meta( $post_id, '_wc_rating_count', true );
			$data   = array(
				'average' => (float) get_post_meta( $post_id, '_wc_average_rating', true ),
				'count'   => (int) get_post_meta( $post_id, '_wc_review_count', true ),
				'counts'  => is_array( $counts ) ? array_map( 'intval', $counts ) : array(),
			);
		} else {
			$counts = get_post_meta( $post_id, '_ndv_reviews_rating_count', true );
			$data   = array(
				'average' => (float) get_post_meta( $post_id, '_ndv_reviews_average_rating', true ),
				'count'   => (int) get_post_meta( $post_id, '_ndv_reviews_review_count', true ),
				'counts'  => is_array( $counts ) ? array_map( 'intval', $counts ) : array(),
			);
		}

		$data['counts'] = array_replace(
			array(
				5 => 0,
				4 => 0,
				3 => 0,
				2 => 0,
				1 => 0,
			),
			$data['counts']
		);

		/**
		 * Filter a post's aggregate rating after it is read.
		 *
		 * @param array $data    {average,count,counts}.
		 * @param int   $post_id Post id.
		 */
		return (array) apply_filters( 'ndv_reviews_aggregate', $data, $post_id );
	}

	/**
	 * Write a post's aggregate.
	 *
	 * @param int                                                     $post_id Post id.
	 * @param array{average:float,count:int,counts:array<int,int>}    $data    Aggregate.
	 * @return void
	 */
	public static function set( $post_id, array $data ) {
		$post_id = absint( $post_id );
		$average = isset( $data['average'] ) ? round( (float) $data['average'], 2 ) : 0;
		$count   = isset( $data['count'] ) ? (int) $data['count'] : 0;
		$counts  = isset( $data['counts'] ) && is_array( $data['counts'] ) ? array_map( 'intval', $data['counts'] ) : array();

		if ( self::is_product( $post_id ) ) {
			update_post_meta( $post_id, '_wc_rating_count', $counts );
			update_post_meta( $post_id, '_wc_average_rating', $average );
			update_post_meta( $post_id, '_wc_review_count', $count );

			self::refresh_wc_product( $post_id );
		} else {
			update_post_meta( $post_id, '_ndv_reviews_rating_count', $counts );
			update_post_meta( $post_id, '_ndv_reviews_average_rating', $average );
			update_post_meta( $post_id, '_ndv_reviews_review_count', $count );
		}

		/**
		 * Fires after a post's aggregate was saved (RR-00b E6), after
		 * WooCommerce recomputed its own caches, so a listener's writes win.
		 *
		 * Listeners must not call AggregateStore::set() for the same post (that
		 * recurses). A product mirror should be written with the product setters
		 * and save(), so wc_product_meta_lookup ("Sort by average rating") stays
		 * in step.
		 *
		 * @param int                                                  $post_id Post id.
		 * @param array{average:float,count:int,counts:array<int,int>} $data    The saved aggregate.
		 */
		do_action(
			'ndv_reviews_aggregate_saved',
			$post_id,
			array(
				'average' => $average,
				'count'   => $count,
				'counts'  => $counts,
			)
		);
	}

	/**
	 * Let WooCommerce recompute and save its own rating caches for a product.
	 *
	 * This is what WC_Comments::clear_transients() did; WooCommerce 11.4
	 * deprecated it with no replacement, so the same three public helpers are
	 * called here. Works on every WooCommerce version this plugin supports.
	 *
	 * @param int $post_id Product id.
	 * @return void
	 */
	private static function refresh_wc_product( $post_id ) {
		if ( ! class_exists( '\WC_Comments' ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$product->set_rating_counts( \WC_Comments::get_rating_counts_for_product( $product ) );
		$product->set_average_rating( \WC_Comments::get_average_rating_for_product( $product ) );
		$product->set_review_count( \WC_Comments::get_review_count_for_product( $product ) );
		$product->save();
	}

	/**
	 * Whether a post is a WooCommerce product.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function is_product( $post_id ) {
		return 'product' === get_post_type( $post_id );
	}
}
