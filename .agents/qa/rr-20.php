<?php
/**
 * RR-20 (1.0.1): free's generic criterion contract. Free has no category
 * scoping (that is Pro's, tested in Pro's rr-20s.php / rr-20p.php); it only
 * offers `rosette_reviews_criterion_applies` and
 * `rosette_reviews_criterion_covers_all` (ROSETTE_REVIEWS_API 17).
 *
 *     php -d memory_limit=512M boot.php run <free>/.agents/qa/rr-20.php 1   (QA site, D:/.devcache/qa-site)
 *     wp eval-file <free>/.agents/qa/rr-20.php --user=<admin> [--skip-plugins=rosette-reviews-pro]
 *
 * Needs free with ROSETTE_REVIEWS_API 17 and WooCommerce. Any add-on callbacks on
 * the criterion hooks (Pro's CategoryScope) are set aside for the run, so it
 * passes with Pro active or not.
 *
 * @package RosetteReviews
 */

// phpcs:disable WordPress.PHP.DevelopmentFunctions, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- QA script, never shipped.

use RosetteReviews\Installer;
use RosetteReviews\Reviews\Criteria;
use RosetteReviews\Reviews\CriteriaRepository;

defined( 'ABSPATH' ) || exit;

/**
 * The harness.
 */
final class ROSETTE_REVIEWS_QA_RR20 {

	/**
	 * Hooks an add-on may use; set aside for the run.
	 */
	const HOOKS = array(
		'rosette_reviews_criterion_applies',
		'rosette_reviews_criterion_covers_all',
		'rosette_reviews_active_criteria',
		'rosette_reviews_max_criteria',
	);

	/**
	 * Counts.
	 *
	 * @var int[]
	 */
	private $count = array(
		'pass' => 0,
		'fail' => 0,
	);

	/**
	 * Fixtures.
	 *
	 * @var array<string,mixed>
	 */
	private $fx = array(
		'comments' => array(),
		'products' => array(),
		'criteria' => array(),
	);

	/**
	 * Criteria rows before the run (statuses restored at the end).
	 *
	 * @var array<int,object>
	 */
	private $saved_criteria = array();

	/**
	 * Callbacks set aside (hook => WP_Hook).
	 *
	 * @var array<string,mixed>
	 */
	private $stashed = array();

	/**
	 * Run.
	 *
	 * @return bool
	 */
	public function run() {
		if ( ! defined( 'ROSETTE_REVIEWS_API' ) || ROSETTE_REVIEWS_API < 17 || ! method_exists( CriteriaRepository::class, 'covers_all' ) ) {
			$this->line( 'ABORT: free with ROSETTE_REVIEWS_API 17 must be active.' );
			return false;
		}
		ob_start();
		$this->setup();
		try {
			$this->no_callback();
			$this->applies();
			$this->covers_all();
			$this->removed();
		} catch ( \Throwable $e ) {
			$this->ok( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
		}
		$this->teardown();
		$out = (string) ob_get_clean();
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$this->line( sprintf( 'RESULT: %s (%d passed, %d failed)', $this->count['fail'] ? 'FAIL' : 'PASS', $this->count['pass'], $this->count['fail'] ) );

		return 0 === $this->count['fail'];
	}

	/**
	 * Container.
	 *
	 * @return object
	 */
	private function c() {
		return \RosetteReviews\Plugin::instance()->container();
	}

	/**
	 * Criteria repository.
	 *
	 * @return CriteriaRepository
	 */
	private function repo() {
		return $this->c()->get( 'criteria' );
	}

	/**
	 * Fixtures.
	 *
	 * @return void
	 */
	private function setup() {
		global $wpdb, $wp_filter;
		$this->saved_criteria = (array) $wpdb->get_results( 'SELECT id, status FROM ' . $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'criteria' );
		foreach ( self::HOOKS as $hook ) {
			if ( isset( $wp_filter[ $hook ] ) ) {
				$this->stashed[ $hook ] = $wp_filter[ $hook ];
				unset( $wp_filter[ $hook ] );
			}
		}
		CriteriaRepository::flush();

		$this->fx['in']  = $this->product( 'RR20 In' );
		$this->fx['out'] = $this->product( 'RR20 Out' );
		$this->fx['x']   = (int) $this->repo()->insert( array( 'name' => 'RR20 Narrow' ) );
		$this->fx['y']   = (int) $this->repo()->insert( array( 'name' => 'RR20 Wide' ) );
		$this->fx['criteria'][] = $this->fx['x'];
		$this->fx['criteria'][] = $this->fx['y'];
	}

	/**
	 * Undo everything.
	 *
	 * @return void
	 */
	private function teardown() {
		global $wpdb, $wp_filter;
		remove_filter( 'rosette_reviews_criterion_applies', array( $this, 'narrow' ), 10 );
		remove_filter( 'rosette_reviews_criterion_covers_all', array( $this, 'only_wide' ), 10 );
		foreach ( $this->fx['comments'] as $id ) {
			wp_delete_comment( $id, true );
		}
		foreach ( array_unique( $this->fx['products'] ) as $pid ) {
			wp_delete_post( $pid, true );
		}
		foreach ( $this->fx['criteria'] as $cid ) {
			$wpdb->delete( $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'review_criteria', array( 'criteria_id' => $cid ) );
			$wpdb->delete( $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'criteria', array( 'id' => $cid ) );
		}
		$this->restore_statuses();
		foreach ( $this->stashed as $hook => $callbacks ) {
			$wp_filter[ $hook ] = $callbacks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring what setup() set aside.
		}
		CriteriaRepository::flush();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Put every pre-existing criterion back to its saved status.
	 *
	 * @return void
	 */
	private function restore_statuses() {
		global $wpdb;
		foreach ( $this->saved_criteria as $row ) {
			$wpdb->update(
				$wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'criteria',
				array( 'status' => $row->status ),
				array( 'id' => (int) $row->id )
			);
		}
		CriteriaRepository::flush();
	}

	// ------------------------------------------------------------- checks

	/**
	 * (a) Without a criterion_applies callback every active criterion applies
	 * to every product.
	 *
	 * @return void
	 */
	private function no_callback() {
		$all = $this->ids( $this->repo()->get_active() );
		$in  = $this->ids( $this->repo()->get_active( $this->fx['in'] ) );
		$out = $this->ids( $this->repo()->get_active( $this->fx['out'] ) );
		$this->ok( ! has_filter( 'rosette_reviews_criterion_applies' ) && $all && $all === $in && $all === $out && in_array( $this->fx['x'], $all, true ), '(a) with no criterion_applies callback, get_active( $product ) equals get_active() for every product, in order' );

		$applies = true;
		$covers  = true;
		foreach ( $this->repo()->get_active() as $c ) {
			$applies = $applies && CriteriaRepository::applies( $c, $this->fx['out'] );
			$covers  = $covers && CriteriaRepository::covers_all( $c );
		}
		$this->ok( $applies && $covers && count( $all ) === $this->repo()->active_global_count(), '(a) applies() and covers_all() default to true; active_global_count() counts every active criterion' );
		$this->ok( $all === $this->form_ids( $this->product_form( $this->fx['out'] ) ), '(a) the review form rates on every active criterion, in order' );

		// Free's own m3: no add-on narrows criteria, so the summary reads no criteria table.
		CriteriaRepository::flush();
		$q   = 0;
		$spy = static function ( $sql ) use ( &$q ) {
			if ( false !== strpos( $sql, 'rosette_reviews_criteria' ) && false === strpos( $sql, 'review_criteria' ) ) {
				++$q;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		$this->c()->get( 'summary' )->for_product( $this->fx['out'] );
		remove_filter( 'query', $spy );
		$this->ok( 0 === $q, '(a) with no criterion_applies callback the summary reads no criteria table (m3)' );
	}

	/**
	 * (b) A criterion_applies callback narrows a product's criteria
	 * everywhere: get_active, the form, valid_scores and the summary.
	 *
	 * @return void
	 */
	private function applies() {
		$x = $this->fx['x'];
		$y = $this->fx['y'];
		foreach ( array( 'in', 'out' ) as $which ) {
			$this->fx[ 'review_' . $which ] = $this->review( $this->fx[ $which ], array( $x => 4, $y => 2 ) );
		}
		$before = wp_list_pluck( $this->c()->get( 'summary' )->for_product( $this->fx['out'] )['criteria'], 'name' );

		add_filter( 'rosette_reviews_criterion_applies', array( $this, 'narrow' ), 10, 3 );
		CriteriaRepository::flush();
		$out = $this->ids( $this->repo()->get_active( $this->fx['out'] ) );
		$in  = $this->ids( $this->repo()->get_active( $this->fx['in'] ) );
		$all = $this->ids( $this->repo()->get_active() );
		$this->ok( ! in_array( $x, $out, true ) && in_array( $y, $out, true ) && in_array( $x, $in, true ) && in_array( $x, $all, true ) && array_values( array_diff( $all, array( $x ) ) ) === $out, '(b) a criterion_applies callback leaves Narrow out of get_active( Out ) only (In and get_active() keep it; the rest keep their order)' );

		$form_out = $this->form_ids( $this->product_form( $this->fx['out'] ) );
		$form_in  = $this->form_ids( $this->product_form( $this->fx['in'] ) );
		$this->ok( $out === $form_out && ! in_array( $x, $form_out, true ) && in_array( $x, $form_in, true ), '(b) the review form for Out has no Narrow field; In still has it' );

		$reviews = $this->c()->get( 'reviews' );
		$v_out   = $reviews->valid_scores( array( $x => '4', $y => '5' ), $this->fx['out'] );
		$v_in    = $reviews->valid_scores( array( $x => '4', $y => '5' ), $this->fx['in'] );
		$v_only  = $reviews->valid_scores( array( $x => '4' ), $this->fx['out'] );
		$this->ok( array( $y => 5.0 ) === $v_out && array( $x => 4.0, $y => 5.0 ) === $v_in && array() === $v_only, '(b) valid_scores() drops a Narrow score on Out (only Narrow: nothing left), keeps it on In' );

		$sum_out = wp_list_pluck( $this->c()->get( 'summary' )->for_product( $this->fx['out'] )['criteria'], 'name' );
		$sum_in  = wp_list_pluck( $this->c()->get( 'summary' )->for_product( $this->fx['in'] )['criteria'], 'name' );
		$this->ok( in_array( 'RR20 Narrow', $before, true ) && ! in_array( 'RR20 Narrow', $sum_out, true ) && in_array( 'RR20 Wide', $sum_out, true ) && in_array( 'RR20 Narrow', $sum_in, true ), '(b) the Out summary leaves out Narrow although a review holds a score for it (it showed before the callback); In shows it' );

		remove_filter( 'rosette_reviews_criterion_applies', array( $this, 'narrow' ), 10 );
		CriteriaRepository::flush();
		$this->ok( in_array( $x, $this->ids( $this->repo()->get_active( $this->fx['out'] ) ), true ), '(b) with the callback removed, Out gets Narrow again' );
	}

	/**
	 * Test criterion_applies callback: Narrow doesn't apply to Out.
	 *
	 * @param bool     $applies    So far.
	 * @param Criteria $criterion  Criterion.
	 * @param int      $product_id Pool id.
	 * @return bool
	 */
	public function narrow( $applies, $criterion, $product_id ) {
		return $applies && ! ( (int) $criterion->id === $this->fx['x'] && (int) $product_id === $this->fx['out'] );
	}

	/**
	 * Test criterion_covers_all callback: only Wide covers every product.
	 *
	 * @param bool     $covers    So far.
	 * @param Criteria $criterion Criterion.
	 * @return bool
	 */
	public function only_wide( $covers, $criterion ) {
		return $covers && (int) $criterion->id === $this->fx['y'];
	}

	/**
	 * (c) The last active criterion that covers every product can't be
	 * deactivated or deleted.
	 *
	 * @return void
	 */
	private function covers_all() {
		global $wpdb;
		$repo = $this->repo();
		$x    = $this->fx['x'];
		$y    = $this->fx['y'];

		add_filter( 'rosette_reviews_criterion_covers_all', array( $this, 'only_wide' ), 10, 2 );
		CriteriaRepository::flush();
		$count = $repo->active_global_count();
		$last  = $repo->is_last_active( $repo->find( $y ) );
		$off   = $repo->update( $y, array( 'status' => 'inactive' ) );
		$del   = $repo->delete( $y );
		$still = $repo->find( $y );
		$this->ok( 1 === $count && $last && is_wp_error( $off ) && 'rosette_reviews_criteria_last_active' === $off->get_error_code() && is_wp_error( $del ) && 'rosette_reviews_criteria_last_active' === $del->get_error_code() && $still && 'active' === $still->status, '(c) when covers_all is false for every other active criterion, deactivating or deleting the last one (Wide) is refused with rosette_reviews_criteria_last_active' );
		$narrow_off = $repo->update( $x, array( 'status' => 'inactive' ) );
		$narrow_on  = $repo->update( $x, array( 'status' => 'active' ) );
		$this->ok( true === $narrow_off && true === $narrow_on && ! $repo->is_last_active( $repo->find( $x ) ), '(c) a criterion that doesn\'t cover every product (Narrow) can still be deactivated' );
		remove_filter( 'rosette_reviews_criterion_covers_all', array( $this, 'only_wide' ), 10 );
		CriteriaRepository::flush();

		// Without the callback: refused only when it's the last active criterion.
		$off = $repo->update( $y, array( 'status' => 'inactive' ) );
		$on  = $repo->update( $y, array( 'status' => 'active' ) );
		$this->ok( true === $off && true === $on && ! $repo->is_last_active( $repo->find( $y ) ), '(c) with the callback removed, Wide can be deactivated while other criteria are active' );

		$table = $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'criteria';
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'inactive' WHERE id <> %d", $y ) );
		CriteriaRepository::flush();
		$last = $repo->is_last_active( $repo->find( $y ) );
		$off  = $repo->update( $y, array( 'status' => 'inactive' ) );
		$del  = $repo->delete( $y );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'active' WHERE id = %d", $x ) );
		$this->restore_statuses();
		$this->ok( $last && is_wp_error( $off ) && 'rosette_reviews_criteria_last_active' === $off->get_error_code() && is_wp_error( $del ) && 'rosette_reviews_criteria_last_active' === $del->get_error_code() && 'active' === $repo->find( $y )->status, '(c) … and refused when it is the only active criterion left' );
	}

	/**
	 * (d) Free has no scoping code left.
	 *
	 * @return void
	 */
	private function removed() {
		$methods = array( 'has_scoped', 'canonical_terms', 'scoping_ready', 'is_scoped', 'applies_to', 'pool_terms', 'set_scope', 'scope_label' );
		$found   = array_values(
			array_filter(
				$methods,
				static function ( $m ) {
					return method_exists( CriteriaRepository::class, $m );
				}
			)
		);
		$this->ok( ! $found && ! defined( CriteriaRepository::class . '::SCOPE_CATEGORY' ), '(d) CriteriaRepository has no SCOPE_CATEGORY or scoping methods' . ( $found ? ' [found: ' . implode( ', ', $found ) . ']' : '' ) );

		// Built from a real row (this site's table may still hold the old columns).
		$c     = $this->repo()->find( $this->fx['y'] );
		$props = array_values(
			array_filter(
				array( 'scope', 'scope_id', 'scope_ids' ),
				static function ( $p ) use ( $c ) {
					return property_exists( $c, $p ) || property_exists( Criteria::class, $p );
				}
			)
		);
		$this->ok( $c instanceof Criteria && ! $props, '(d) a Criteria object has no scope, scope_id or scope_ids property' . ( $props ? ' [found: ' . implode( ', ', $props ) . ']' : '' ) );

		$ml = $this->c()->get( 'multilingual' );
		$this->ok( ! has_filter( 'rosette_reviews_criteria_term_ids' ) && is_object( $ml ) && ! method_exists( $ml, 'default_language_terms' ), '(d) no rosette_reviews_criteria_term_ids filter and no Multilingual::default_language_terms()' );

		$schema = new \ReflectionMethod( Installer::class, 'schema' );
		$schema->setAccessible( true );
		$sql = '';
		foreach ( (array) $schema->invoke( null, 'wp_rosette_reviews_', '' ) as $statement ) {
			if ( false !== strpos( $statement, 'CREATE TABLE wp_rosette_reviews_criteria ' ) ) {
				$sql = $statement;
			}
		}
		$req = new \ReflectionMethod( Installer::class, 'required_columns' );
		$req->setAccessible( true );
		$cols = $req->invoke( null );
		$this->ok( '' !== $sql && false === strpos( $sql, 'scope' ) && ! isset( $cols[ Installer::V_CRITERIA_SCOPE ] ) && 8 === Installer::V_CRITERIA_SCOPE, '(d) a fresh install\'s criteria table has no scope columns; V_CRITERIA_SCOPE (8) requires none' );
	}

	// --------------------------------------------------------------- helpers

	/**
	 * A published product.
	 *
	 * @param string $title Title.
	 * @return int
	 */
	private function product( $title ) {
		$p = new \WC_Product_Simple();
		$p->set_name( $title );
		$p->set_status( 'publish' );
		$p->set_reviews_allowed( true );
		$id                     = (int) $p->save();
		$this->fx['products'][] = $id;

		return $id;
	}

	/**
	 * An approved review with criterion scores (stored directly).
	 *
	 * @param int             $product Product.
	 * @param array<int,int>  $scores  criteria id => stars.
	 * @return int
	 */
	private function review( $product, array $scores ) {
		global $wpdb;
		$id = (int) wp_insert_comment(
			array(
				'comment_post_ID'      => $product,
				'comment_type'         => 'review',
				'comment_content'      => 'RR-20 contract review.',
				'comment_author'       => 'RR20',
				'comment_author_email' => 'rr20@example.invalid',
				'comment_approved'     => 1,
			)
		);
		$this->fx['comments'][] = $id;
		foreach ( $scores as $cid => $stars ) {
			$wpdb->insert(
				$wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'review_criteria',
				array(
					'comment_id'  => $id,
					'criteria_id' => (int) $cid,
					'rating'      => (int) $stars,
				)
			);
		}

		return $id;
	}

	/**
	 * Criterion ids.
	 *
	 * @param array $criteria Criteria.
	 * @return int[]
	 */
	private function ids( array $criteria ) {
		return array_map(
			static function ( $c ) {
				return (int) $c->id;
			},
			$criteria
		);
	}

	/**
	 * The criteria ids a form's markup rates on, in order.
	 *
	 * @param string $html Markup.
	 * @return int[]
	 */
	private function form_ids( $html ) {
		preg_match_all( '/name="rosette_reviews_criteria\[(\d+)\]"\s+value="5"/', (string) $html, $m );

		return array_map( 'intval', array_values( array_unique( $m[1] ) ) );
	}

	/**
	 * The product form's fields for a product.
	 *
	 * @param int $product Product.
	 * @return string
	 */
	private function product_form( $product ) {
		$GLOBALS['post'] = get_post( $product ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the form reads the global post.
		setup_postdata( $GLOBALS['post'] );
		$m = new \ReflectionMethod( $this->c()->get( 'review_form' ), 'render_fields' );
		$m->setAccessible( true );
		$html = (string) $m->invoke( $this->c()->get( 'review_form' ) );
		wp_reset_postdata();

		return $html;
	}

	/**
	 * Assert.
	 *
	 * @param bool   $cond Condition.
	 * @param string $msg  Message.
	 * @return void
	 */
	private function ok( $cond, $msg ) {
		++$this->count[ $cond ? 'pass' : 'fail' ];
		$this->line( ( $cond ? 'PASS: ' : 'FAIL: ' ) . $msg );
	}

	/**
	 * Print.
	 *
	 * @param string $msg Message.
	 * @return void
	 */
	private function line( $msg ) {
		echo $msg . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

( new ROSETTE_REVIEWS_QA_RR20() )->run();
