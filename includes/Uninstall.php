<?php
/**
 * Uninstall registry and runner (RR-00 F2).
 *
 * WordPress runs uninstall.php on its own: the main plugin file, its constants
 * and the autoloader are not loaded. This file therefore stays dependency-free
 * at load time (only the ABSPATH guard), uses no class but Installer, and its
 * registry is plain literals with no filters (no listener is loaded anyway).
 *
 * @package RosetteReviews
 */

namespace RosetteReviews;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the plugin stores outside its own tables, and the routine that
 * removes it when the merchant opted in to data removal.
 */
final class Uninstall {

	/**
	 * Stored data by kind. Every feature that stores something appends here.
	 *
	 * - options:            option names, exact.
	 * - option_prefixes:    per-id option names, swept with LIKE 'prefix%'.
	 * - transients:         transient names, exact.
	 * - transient_prefixes: per-key transients, swept with LIKE.
	 * - comment_meta:       keys removed from the reviews that survive uninstall
	 *                       (WooCommerce native reviews keep their own `rating`).
	 * - comment_meta_prefixes: per-id comment meta keys, swept with LIKE 'prefix%'.
	 * - post_meta:          keys on reviewable posts (aggregates of non-products).
	 * - order_meta:         keys on orders, HPOS table and legacy postmeta.
	 * - user_meta:          keys on users.
	 * - scheduler_hooks:    Action Scheduler hooks to cancel.
	 *
	 * @return array<string,string[]>
	 */
	public static function registry() {
		return array(
			'options'               => array(
				'rosette_reviews_settings',
				'rosette_reviews_consent_enabled_at',
				'rosette_reviews_ml_strings_hash',
				'rosette_reviews_db_version',
				'rosette_reviews_unsubscribed',
				'rosette_reviews_rewrite_flushed',
				'rosette_reviews_upgrade_lock',
				'rosette_reviews_upgrade_error',
				'rosette_reviews_media_resweep_cursor',
				'rosette_reviews_backfill_purchase_done', // RR-23.
				'rosette_reviews_backfill_purchase_cursor',
				'rosette_reviews_health', // RR-24.
				'rosette_reviews_legacy_migrated', // 2026-10-16 rename (Support\LegacyMigration).
				'rosette_reviews_legacy_lock',
				'rosette_reviews_legacy_attempts',
				'rosette_reviews_legacy_leftovers',
				// Classic widget instances (WP_Widget stores them as widget_{id_base}).
				'widget_rosette_reviews_marquee',
				'widget_rosette_reviews_rating_badge',
				'widget_rosette_reviews_recent_reviews',
				'widget_rosette_reviews_summary',
				'widget_rosette_reviews_top_rated',
			),
			'option_prefixes'       => array(
				'rosette_reviews_invite_lock_', // RR-22.
			),
			'transients'            => array(
				'rosette_reviews_activated',
				'rosette_reviews_upgrade_backoff',
				'rosette_reviews_recover_checked',
				'rosette_reviews_tp_import',
				'rosette_reviews_risk_counts', // RR-21.
				'rosette_reviews_health_sales', // RR-24.
				'rosette_reviews_health_sales_partial',
				'rosette_reviews_report_mails', // RR-14 Reports::MAIL_COUNTER.
				'rosette_reviews_captcha_unreachable', // RR-13 AntiSpam::UNREACHABLE.
			),
			'transient_prefixes'    => array(
				'rosette_reviews_rl_',
				'rosette_reviews_request_stats_',
				'rosette_reviews_order_action_notice_',
				'rosette_reviews_edit_saved_', // RR-22.
				'rosette_reviews_recovery_notice_',
				'rosette_reviews_edit_mail_', // PendingEdits once-per-review mail guard.
				'rosette_reviews_edit_draft_', // MyAccountReviews draft.
				'rosette_reviews_sq_', // ReviewQuery search cache.
			),
			'comment_meta'          => array(
				'_rosette_reviews_risk',
				'_rosette_reviews_risk_reasons',
				'_rosette_reviews_risk_held',
				'_rosette_reviews_token_id',
				'_rosette_reviews_recovery_status',
				'_rosette_reviews_recovery_note',
				'_rosette_reviews_recovery_resolved_at',
				'_rosette_reviews_recovery_invited_at',
				'_rosette_reviews_purchased_at',
				'_rosette_reviews_overall_rating',
				'_rosette_reviews_source',
				'_rosette_reviews_verified',
				'_rosette_reviews_title',
				'_rosette_reviews_recommend',
				'_rosette_reviews_helpful_up',
				'_rosette_reviews_tag',
				'_rosette_reviews_order_id',
				'_rosette_reviews_consent',
				'_rosette_reviews_import_hash',
				'_rosette_reviews_pooled_from',
				'_rosette_reviews_incentive_offered',
				'_rosette_reviews_answers',
				'_rosette_reviews_report_count',
				'_rosette_reviews_report_held',
				'_rosette_reviews_report_held_n',
				'_rosette_reviews_pending_edit',
				'_rosette_reviews_edited_at',
				'_rosette_reviews_edit_discarded',
				'_rosette_reviews_published_once',
			),
			'comment_meta_prefixes' => array(
				'_rosette_reviews_ans_',
			),
			'post_meta'             => array(
				'_rosette_reviews_average_rating',
				'_rosette_reviews_review_count',
				'_rosette_reviews_rating_count',
			),
			'order_meta'            => array(
				'_rosette_reviews_review_consent',
				'_rosette_reviews_review_consent_at',
				'_rosette_reviews_review_consent_text',
				'_rosette_reviews_review_consent_via',
				'_wc_other/rosette-reviews/review-email-consent',
			),
			'user_meta'             => array(
				'rosette_reviews_setup_dismissed',
				'rosette_reviews_health_notice_dismissed',
				'rosette_reviews_transparency_notice_dismissed',
				'_wc_other/rosette-reviews/review-email-consent',
			),
			'scheduler_hooks'       => array(
				'rosette_reviews_review_field_reindex',
				'rosette_reviews_send_request',
				'rosette_reviews_requests_recover',
				'rosette_reviews_media_cleanup',
				'rosette_reviews_backfill_purchase_dates', // RR-23.
				'rosette_reviews_health_recompute', // RR-24.
				'rosette_reviews_health_recent_sales',
			),
		);
	}

	/**
	 * Remove the plugin's data. Order matters: the review-id query reads
	 * `_rosette_reviews_*` meta and the review_media table, so it runs before anything is
	 * deleted, and the comment-meta sweep runs after the reviews are gone.
	 *
	 * @param bool $dry_run When true, nothing is changed; the log lists what would be.
	 * @return string[] Log lines, one per action.
	 */
	public static function run( $dry_run = false ) {
		global $wpdb;

		$log      = array();
		$registry = self::registry();
		wp_cache_delete( 'review_fields', 'rosette_reviews' );

		// 1. Capture the reviews this plugin created, and their uploads.
		$review_ids     = self::review_ids();
		$attachment_ids = self::attachment_ids( $review_ids );
		$log[]          = sprintf( 'reviews: %d', count( $review_ids ) );
		$log[]          = sprintf( 'attachments: %d', count( $attachment_ids ) );

		// 2. Delete them. wp_delete_comment( force ) also removes their meta.
		// The stale WooCommerce product aggregates are not recalculated: the
		// merchant chose to remove the plugin and its review data entirely.
		if ( ! $dry_run ) {
			foreach ( $review_ids as $review_id ) {
				wp_delete_comment( $review_id, true );
			}
			foreach ( $attachment_ids as $attachment_id ) {
				if ( 'attachment' === get_post_type( $attachment_id ) ) {
					wp_delete_attachment( $attachment_id, true );
				}
			}
		}

		// 3. Drop the tables: ours, plus any other table under our prefix (1.0.0
		// created a few more, and an add-on may keep its own there).
		$tables = Installer::table_names();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$extra  = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX ) . '%' ) );
		$tables = array_values( array_unique( array_merge( $tables, array_map( 'strval', $extra ) ) ) );
		foreach ( $tables as $name ) {
			$log[] = 'table: ' . $name;
			if ( ! $dry_run ) {
				// Table name is $wpdb->prefix + our prefix (a hardcoded list or SHOW TABLES); not user input.
				$table = esc_sql( $name );
				$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
		}

		// 4. Sweep the registry.
		foreach ( $registry['options'] as $option ) {
			$log[] = 'option: ' . $option;
			if ( ! $dry_run ) {
				delete_option( $option );
			}
		}
		foreach ( $registry['option_prefixes'] as $prefix ) {
			$log[] = 'option prefix: ' . $prefix;
			if ( ! $dry_run ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		foreach ( $registry['transients'] as $transient ) {
			$log[] = 'transient: ' . $transient;
			if ( ! $dry_run ) {
				delete_transient( $transient );
			}
		}
		foreach ( $registry['transient_prefixes'] as $prefix ) {
			$log[] = 'transient prefix: ' . $prefix;
			if ( ! $dry_run ) {
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
						$wpdb->esc_like( '_transient_' . $prefix ) . '%',
						$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
					)
				);
			}
		}
		foreach ( $registry['comment_meta'] as $key ) {
			$log[] = 'comment meta: ' . $key;
			if ( ! $dry_run ) {
				delete_metadata( 'comment', 0, $key, '', true );
			}
		}
		foreach ( $registry['comment_meta_prefixes'] as $prefix ) {
			$log[] = 'comment meta prefix: ' . $prefix;
			if ( ! $dry_run ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		foreach ( $registry['post_meta'] as $key ) {
			$log[] = 'post meta: ' . $key;
			if ( ! $dry_run ) {
				delete_post_meta_by_key( $key );
			}
		}
		if ( $registry['order_meta'] ) {
			$log[] = 'order meta: ' . implode( ', ', $registry['order_meta'] );
			if ( ! $dry_run ) {
				self::delete_order_meta( $registry['order_meta'] );
			}
		}
		foreach ( $registry['user_meta'] as $key ) {
			$log[] = 'user meta: ' . $key;
			if ( ! $dry_run ) {
				delete_metadata( 'user', 0, $key, '', true );
			}
		}
		if ( $registry['scheduler_hooks'] ) {
			$log[] = 'scheduler hooks: ' . implode( ', ', $registry['scheduler_hooks'] );
			if ( ! $dry_run ) {
				self::cancel_jobs( $registry['scheduler_hooks'] );
			}
		}

		return $log;
	}

	/**
	 * Reviews this plugin created.
	 *
	 * `_rosette_reviews_overall_rating`/`_rosette_reviews_source` alone are not enough: RatingCache and
	 * the WooCommerce backfill also write them onto the store's native reviews
	 * (source 'import', or 'erased' after a GDPR erasure), and those must
	 * survive. ReviewRepository::create() is the only writer of
	 * `_rosette_reviews_recommend`; reviews created outside it never carry
	 * 'import'/'erased'.
	 *
	 * @return int[]
	 */
	private static function review_ids() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			"SELECT DISTINCT comment_id FROM {$wpdb->commentmeta}
			WHERE meta_key = '_rosette_reviews_recommend'
			OR ( meta_key = '_rosette_reviews_source' AND meta_value NOT IN ( 'import', 'erased' ) )"
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Photos uploaded with the given reviews (read before the media table is
	 * dropped). Reviews a merchant wrote in the admin reference existing
	 * media-library items (`_rosette_reviews_admin_created`), so those are left alone, as
	 * is any attachment another surviving review still uses.
	 *
	 * @param int[] $review_ids Reviews being deleted.
	 * @return int[]
	 */
	private static function attachment_ids( array $review_ids ) {
		global $wpdb;

		if ( empty( $review_ids ) ) {
			return array();
		}

		$table = esc_sql( $wpdb->prefix . ROSETTE_REVIEWS_TABLE_PREFIX . 'review_media' );
		if ( ! self::table_exists( $table ) ) {
			return array();
		}

		$rows = $wpdb->get_results( "SELECT comment_id, attachment_id FROM `{$table}` WHERE attachment_id > 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prefix + literal.

		$deleting = array_flip( $review_ids );
		$drop     = array();
		$keep     = array();
		foreach ( (array) $rows as $row ) {
			$comment_id    = (int) $row->comment_id;
			$attachment_id = (int) $row->attachment_id;
			if ( ! isset( $deleting[ $comment_id ] ) || get_comment_meta( $comment_id, '_rosette_reviews_admin_created', true ) ) {
				$keep[ $attachment_id ] = true;
			} else {
				$drop[ $attachment_id ] = true;
			}
		}

		return array_keys( array_diff_key( $drop, $keep ) );
	}

	/**
	 * Delete order meta without WooCommerce APIs (it may not be loaded).
	 *
	 * @param string[] $keys Meta keys.
	 * @return void
	 */
	private static function delete_order_meta( array $keys ) {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		$hpos = esc_sql( $wpdb->prefix . 'wc_orders_meta' );
		if ( self::table_exists( $hpos ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table from prefix + literal; one %s per key.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$hpos}` WHERE meta_key IN ( {$placeholders} )", $keys ) );
		}

		// Legacy (posts) order storage, and the HPOS sync copy.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per key.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} )", $keys ) );
	}

	/**
	 * Cancel pending Action Scheduler jobs, with or without WooCommerce loaded.
	 *
	 * Hook only, never a group: with a group, Action Scheduler matches the
	 * empty args exactly and cancels nothing.
	 *
	 * @param string[] $hooks Hooks.
	 * @return void
	 */
	private static function cancel_jobs( array $hooks ) {
		global $wpdb;

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( $hooks as $hook ) {
				as_unschedule_all_actions( $hook );
			}
			return;
		}

		$table = esc_sql( $wpdb->prefix . 'actionscheduler_actions' );
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $hooks ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table from prefix + literal; one %s per hook.
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET status = 'canceled' WHERE status = 'pending' AND hook IN ( {$placeholders} )", $hooks ) );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Fully-qualified table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
