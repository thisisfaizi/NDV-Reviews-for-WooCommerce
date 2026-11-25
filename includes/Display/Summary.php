<?php
/**
 * Review summary statistics for a product.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Display;

use RosetteReviews\Support\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Computes aggregate review stats (average, distribution, per-criterion
 * averages, recommend %, verified count) for the summary box and graphs.
 */
class Summary {

	/**
	 * Build the summary data for a product.
	 *
	 * @param int $product_id Product id.
	 * @return array<string,mixed>
	 */
	public function for_product( $product_id ) {
		$product_id = \RosetteReviews\Reviews\Pool::resolve_id( absint( $product_id ) );

		$agg          = \RosetteReviews\Reviews\AggregateStore::get( $product_id );
		$distribution = $agg['counts'];
		$total        = $agg['count'] > 0 ? (int) $agg['count'] : array_sum( $distribution );
		$average      = (float) $agg['average'];

		return array(
			'average'      => round( $average, 2 ),
			'count'        => $total,
			'distribution' => $distribution,
			'recommend'    => $this->recommend_percent( $product_id ),
			'verified'     => $this->verified_count( $product_id ),
			'criteria'     => $this->criteria_averages( $product_id ),
		);
	}

	/**
	 * Percentage of approved reviews recommending the product.
	 *
	 * @param int $product_id Product id.
	 * @return int 0-100.
	 */
	private function recommend_percent( $product_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM( CASE WHEN cm.meta_value = 'yes' THEN 1 ELSE 0 END ) AS yes_count,
					COUNT(*) AS total
				FROM {$wpdb->commentmeta} cm
				INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
				WHERE cm.meta_key = '_rosette_reviews_recommend'
				AND c.comment_post_ID = %d
				AND c.comment_approved = '1'",
				$product_id
			)
		);

		$total = $row ? (int) $row->total : 0;
		if ( ! $total ) {
			return 0;
		}

		return (int) round( ( (int) $row->yes_count / $total ) * 100 );
	}

	/**
	 * Count of approved verified-buyer reviews.
	 *
	 * @param int $product_id Product id.
	 * @return int
	 */
	private function verified_count( $product_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				FROM {$wpdb->commentmeta} cm
				INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
				WHERE cm.meta_key = '_rosette_reviews_verified'
				AND cm.meta_value = '1'
				AND c.comment_post_ID = %d
				AND c.comment_approved = '1'",
				$product_id
			)
		);
	}

	/**
	 * Average score per criterion across approved reviews.
	 *
	 * @param int $product_id Product id.
	 * @return array<int,array{name:string,average:float}>
	 */
	private function criteria_averages( $product_id ) {
		global $wpdb;

		$rc       = esc_sql( Db::table( 'review_criteria' ) );
		$criteria = esc_sql( Db::table( 'criteria' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from Db::table(), escaped above; the product id is placeholdered.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rc.criteria_id AS id, cr.name AS name, AVG( rc.rating ) AS average, cr.position AS position
				FROM {$rc} rc
				INNER JOIN {$wpdb->comments} c ON c.comment_ID = rc.comment_id
				INNER JOIN {$criteria} cr ON cr.id = rc.criteria_id
				WHERE c.comment_post_ID = %d
				AND c.comment_approved = '1'
				GROUP BY rc.criteria_id, cr.name, cr.position
				ORDER BY cr.position ASC",
				$product_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// A criterion that doesn't apply to this product (an add-on can narrow
		// them) is left out, even if old reviews hold a score for it.
		$criteria = array();
		if ( has_filter( 'rosette_reviews_criterion_applies' ) ) {
			foreach ( \RosetteReviews\Plugin::instance()->container()->get( 'criteria' )->get_all() as $criterion ) {
				$criteria[ (int) $criterion->id ] = $criterion;
			}
		}

		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( isset( $criteria[ (int) $row->id ] ) && ! \RosetteReviews\Reviews\CriteriaRepository::applies( $criteria[ (int) $row->id ], (int) $product_id ) ) {
				continue;
			}
			$out[] = array(
				'name'    => (string) $row->name,
				'average' => round( (float) $row->average, 2 ),
			);
		}

		return $out;
	}
}
