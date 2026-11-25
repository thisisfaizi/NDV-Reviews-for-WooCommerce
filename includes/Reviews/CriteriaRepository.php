<?php
/**
 * Criteria repository (CRUD + seeding).
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Reviews;

use RosetteReviews\Support\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes rating criteria. No limit by default; a site can set one
 * with the `rosette_reviews_max_criteria` filter. Which criteria apply to a
 * product can be narrowed with `rosette_reviews_criterion_applies`.
 */
class CriteriaRepository {

	/**
	 * Active criterion rows for this request (raw rows, so translated names
	 * are rebuilt on every read). Cleared by every write.
	 *
	 * @var array<int,object>|null
	 */
	private static $active_rows = null;

	/**
	 * Built active criteria per locale (names come from the criteria_name
	 * filter, so a locale switch gets its own list).
	 *
	 * @var array<string,Criteria[]>
	 */
	private static $built = array();

	/**
	 * Every criterion row (any status), for this request.
	 *
	 * @var array<int,object>|null
	 */
	private static $all_rows = null;

	/**
	 * Forget every cached read (after any write, a category change or a
	 * blog switch).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$active_rows = null;
		self::$built       = array();
		self::$all_rows    = null;
	}

	/**
	 * Clear the caches when the site changes (once per request, from
	 * Plugin::boot()).
	 *
	 * @return void
	 */
	public static function listen() {
		add_action( 'switch_blog', array( __CLASS__, 'flush' ) );
	}

	/**
	 * The maximum number of active criteria. No limit unless a site sets one.
	 *
	 * @return int
	 */
	public function max_active() {
		/**
		 * Filter the maximum number of active criteria, for a site that wants
		 * to keep its review form short. No limit by default.
		 *
		 * @param int $max Maximum active criteria (default PHP_INT_MAX).
		 */
		return max( 0, (int) apply_filters( 'rosette_reviews_max_criteria', PHP_INT_MAX ) );
	}

	/**
	 * Get active criteria, by position.
	 *
	 * With no product (null or 0): every active criterion. With a product:
	 * those that apply to its review pool (`rosette_reviews_criterion_applies`),
	 * then the `rosette_reviews_active_criteria` filter, capped at the limit.
	 *
	 * @param int|null $product_id Product id (resolved to its review pool).
	 * @return Criteria[]
	 */
	public function get_active( $product_id = null ) {
		$all = $this->built_active();

		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			// Respect a site-set limit at read time too.
			return array_slice( $all, 0, $this->max_active() );
		}

		$pool    = Pool::resolve_id( $product_id );
		$applies = array();
		foreach ( $all as $criterion ) {
			if ( self::applies( $criterion, $pool ) ) {
				$applies[] = $criterion;
			}
		}

		/**
		 * Filter the criteria a product's reviews are rated on.
		 *
		 * @param Criteria[] $criteria   The active criteria that apply, by position.
		 * @param int        $product_id The review pool id.
		 */
		$criteria = apply_filters( 'rosette_reviews_active_criteria', $applies, $pool );
		$criteria = is_array( $criteria ) ? array_values( array_filter( $criteria, array( __CLASS__, 'is_criteria' ) ) ) : $applies;

		return array_slice( $criteria, 0, $this->max_active() );
	}

	/**
	 * Whether a criterion applies to a product's reviews (every one does,
	 * unless a filter narrows it). ROSETTE_REVIEWS_API 17.
	 *
	 * @param Criteria $criterion  Criterion.
	 * @param int      $product_id Product or review pool id.
	 * @return bool
	 */
	public static function applies( Criteria $criterion, $product_id ) {
		/**
		 * Filter whether a criterion applies to a product.
		 *
		 * @param bool     $applies    Default true.
		 * @param Criteria $criterion  Criterion.
		 * @param int      $product_id Product or review pool id.
		 */
		return (bool) apply_filters( 'rosette_reviews_criterion_applies', true, $criterion, absint( $product_id ) );
	}

	/**
	 * Whether a criterion applies to every product. At least one active
	 * criterion must, so every product has a star rating. ROSETTE_REVIEWS_API 17.
	 *
	 * @param Criteria $criterion Criterion.
	 * @return bool
	 */
	public static function covers_all( Criteria $criterion ) {
		/**
		 * Filter whether a criterion applies to every product.
		 *
		 * @param bool     $covers_all Default true.
		 * @param Criteria $criterion  Criterion.
		 */
		return (bool) apply_filters( 'rosette_reviews_criterion_covers_all', true, $criterion );
	}

	/**
	 * Whether a value is a Criteria object (filter output guard).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_criteria( $value ) {
		return $value instanceof Criteria;
	}

	/**
	 * The active criteria as objects, built once per locale.
	 *
	 * @return Criteria[]
	 */
	private function built_active() {
		$key = (string) determine_locale();
		if ( ! isset( self::$built[ $key ] ) ) {
			self::$built[ $key ] = array();
			foreach ( $this->active_rows() as $row ) {
				self::$built[ $key ][] = Criteria::from_row( $row );
			}
		}

		return self::$built[ $key ];
	}

	/**
	 * The active rows, read once per request.
	 *
	 * @return array<int,object>
	 */
	private function active_rows() {
		if ( null === self::$active_rows ) {
			global $wpdb;
			$table = esc_sql( Db::table( 'criteria' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::$active_rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}` WHERE status = 'active' ORDER BY position ASC, id ASC" );
		}

		return self::$active_rows;
	}

	/**
	 * Fire `criteria_saved` after any change through this repository.
	 *
	 * @param int    $id     Criterion id.
	 * @param string $change added|toggled|deleted, or an add-on's own word (e.g. scoped).
	 * @return void
	 */
	public static function saved( $id, $change ) {
		/**
		 * Fires after a criterion is added, toggled or deleted (add-ons fire it
		 * for their own changes too).
		 *
		 * @param int    $id     Criterion id.
		 * @param string $change added|toggled|deleted, or an add-on's word.
		 */
		do_action( 'rosette_reviews_criteria_saved', absint( $id ), (string) $change );
	}

	/**
	 * Get all criteria (any status).
	 *
	 * @return Criteria[]
	 */
	public function get_all() {
		if ( null === self::$all_rows ) {
			global $wpdb;
			$table = esc_sql( Db::table( 'criteria' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::$all_rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY position ASC, id ASC" );
		}

		$out = array();
		foreach ( self::$all_rows as $row ) {
			$out[] = Criteria::from_row( $row );
		}

		return $out;
	}

	/**
	 * Get a single criterion by id.
	 *
	 * @param int $id Criterion id.
	 * @return Criteria|null
	 */
	public function find( $id ) {
		global $wpdb;

		$table = esc_sql( Db::table( 'criteria' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ) );

		return $row ? Criteria::from_row( $row ) : null;
	}

	/**
	 * Count active criteria.
	 *
	 * @return int
	 */
	public function count_active() {
		global $wpdb;

		$table = esc_sql( Db::table( 'criteria' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'active'" );
	}

	/**
	 * Insert a criterion. Refuses to add an active one beyond the cap.
	 *
	 * @param array<string,mixed> $data name, status, position.
	 * @return int|\WP_Error New id, or WP_Error on cap/validation failure.
	 */
	public function insert( array $data ) {
		global $wpdb;

		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'rosette_reviews_criteria_name', __( 'Criterion name is required.', 'rosette-reviews' ) );
		}

		$status = ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active';

		if ( 'active' === $status && $this->count_active() >= $this->max_active() ) {
			return new \WP_Error(
				'rosette_reviews_criteria_cap',
				/* translators: %d: maximum number of active criteria. */
				sprintf( __( 'This site allows up to %d active criteria.', 'rosette-reviews' ), $this->max_active() )
			);
		}

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Db::table( 'criteria' ),
			array(
				'name'     => $name,
				'slug'     => $this->unique_slug( $name ),
				'position' => isset( $data['position'] ) ? (int) $data['position'] : $this->count_active(),
				'status'   => $status,
			),
			array( '%s', '%s', '%d', '%s' )
		);

		self::flush();
		if ( ! $inserted ) {
			return new \WP_Error( 'rosette_reviews_criteria_db', __( 'Could not save the criterion.', 'rosette-reviews' ) );
		}
		$new_id = (int) $wpdb->insert_id;
		self::saved( $new_id, 'added' );

		return $new_id;
	}

	/**
	 * Update a criterion.
	 *
	 * @param int                 $id   Criterion id.
	 * @param array<string,mixed> $data Fields to update.
	 * @return bool|\WP_Error
	 */
	public function update( $id, array $data ) {
		global $wpdb;

		$existing = $this->find( $id );
		if ( ! $existing ) {
			return new \WP_Error( 'rosette_reviews_criteria_missing', __( 'Criterion not found.', 'rosette-reviews' ) );
		}

		$fields = array();
		$format = array();

		if ( isset( $data['name'] ) ) {
			$name = sanitize_text_field( $data['name'] );
			if ( '' === $name ) {
				return new \WP_Error( 'rosette_reviews_criteria_name', __( 'Criterion name is required.', 'rosette-reviews' ) );
			}
			$fields['name'] = $name;
			$format[]       = '%s';
		}

		if ( isset( $data['status'] ) ) {
			$status = ( 'inactive' === $data['status'] ) ? 'inactive' : 'active';
			if ( 'inactive' === $status && 'active' === $existing->status && $this->is_last_active( $existing ) ) {
				return $this->last_active_error();
			}
			// Re-activating must respect a site-set limit.
			if ( 'active' === $status && 'active' !== $existing->status && $this->count_active() >= $this->max_active() ) {
				return new \WP_Error(
					'rosette_reviews_criteria_cap',
					/* translators: %d: maximum number of active criteria. */
					sprintf( __( 'This site allows up to %d active criteria.', 'rosette-reviews' ), $this->max_active() )
				);
			}
			$fields['status'] = $status;
			$format[]         = '%s';
		}

		if ( isset( $data['position'] ) ) {
			$fields['position'] = (int) $data['position'];
			$format[]           = '%d';
		}

		if ( empty( $fields ) ) {
			return true;
		}

		$updated = $wpdb->update( Db::table( 'criteria' ), $fields, array( 'id' => $id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush();
		if ( false === $updated ) {
			return false;
		}
		if ( isset( $fields['status'] ) && 'inactive' === $fields['status'] && self::covers_all( $existing ) && 0 === $this->active_global_count() ) {
			// Two deactivations at once: undo this one.
			$wpdb->update( Db::table( 'criteria' ), array( 'status' => 'active' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::flush();
			return $this->last_active_error();
		}
		if ( isset( $fields['status'] ) && $fields['status'] !== $existing->status ) {
			self::saved( (int) $id, 'toggled' );
		}

		return true;
	}

	/**
	 * Delete a criterion and its recorded scores, then recompute the overall
	 * rating of every review that had a score for it (and those products).
	 *
	 * A review whose only score was this criterion keeps its last integer
	 * `rating` (RatingCache falls back to it), so it never becomes unrated.
	 *
	 * @param int $id Criterion id.
	 * @return bool|\WP_Error False if nothing was deleted; WP_Error when it is the last active criterion.
	 */
	public function delete( $id ) {
		global $wpdb;

		$id       = absint( $id );
		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}
		if ( 'active' === $existing->status && $this->is_last_active( $existing ) ) {
			return $this->last_active_error();
		}

		$scores = esc_sql( Db::table( 'review_criteria' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$comment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT comment_id FROM `{$scores}` WHERE criteria_id = %d", $id ) );

		$wpdb->delete( $scores, array( 'criteria_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( Db::table( 'criteria' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::flush();

		$ratings  = new RatingCache();
		$products = array();
		foreach ( (array) $comment_ids as $comment_id ) {
			$comment = get_comment( (int) $comment_id );
			if ( ! $comment ) {
				continue;
			}
			$ratings->recalc_review( (int) $comment_id );
			$products[ (int) $comment->comment_post_ID ] = true;
		}
		foreach ( array_keys( $products ) as $product_id ) {
			$ratings->recalc_product( $product_id );
		}

		if ( $deleted ) {
			self::saved( $id, 'deleted' );
		}

		return (bool) $deleted;
	}

	/**
	 * Whether a criterion is the only active one left that applies to every
	 * product (removing it would leave some products with no rating field, so
	 * their submissions would fail). Narrower criteria can always go.
	 *
	 * @param Criteria $criterion Criterion.
	 * @return bool
	 */
	public function is_last_active( Criteria $criterion ) {
		if ( 'active' !== $criterion->status || ! self::covers_all( $criterion ) ) {
			return false;
		}
		return $this->active_global_count() <= 1;
	}

	/**
	 * Active criteria that apply to every product, counted fresh (write paths).
	 *
	 * @return int
	 */
	public function active_global_count() {
		global $wpdb;
		$table = esc_sql( Db::table( 'criteria' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}` WHERE status = 'active'" );
		$n    = 0;
		foreach ( $rows as $row ) {
			if ( self::covers_all( Criteria::from_row( $row ) ) ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * Error returned when an action would leave no active criterion.
	 *
	 * @return \WP_Error
	 */
	private function last_active_error() {
		return new \WP_Error(
			'rosette_reviews_criteria_last_active',
			__( 'At least one criterion must stay active: reviews need a star rating. Add or activate another criterion first.', 'rosette-reviews' )
		);
	}

	/**
	 * Seed default criteria on first install if none exist.
	 *
	 * @return void
	 */
	public function seed_defaults() {
		if ( ! empty( $this->get_all() ) ) {
			return;
		}

		$defaults = array(
			__( 'Quality', 'rosette-reviews' ),
			__( 'Value', 'rosette-reviews' ),
			__( 'Service', 'rosette-reviews' ),
		);

		$position = 0;
		foreach ( $defaults as $name ) {
			$this->insert(
				array(
					'name'     => $name,
					'status'   => 'active',
					'position' => $position++,
				)
			);
		}
	}

	/**
	 * Generate a unique slug for a criterion name.
	 *
	 * @param string $name Criterion name.
	 * @return string
	 */
	private function unique_slug( $name ) {
		global $wpdb;

		$base  = sanitize_title( $name );
		$base  = '' !== $base ? $base : 'criterion';
		$slug  = $base;
		$table = esc_sql( Db::table( 'criteria' ) );
		$i     = 2;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		while ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE slug = %s", $slug ) ) > 0 ) {
			$slug = $base . '-' . $i;
			++$i;
		}

		return $slug;
	}
}
