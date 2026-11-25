<?php
/**
 * One-time move of an install's data from the pre-2026-10-16 internal names
 * (`ndv_reviews_*`, `ndvr_*`, `_ndvr_*`, `ndv-reviews`) to `rosette_reviews_*`.
 *
 * The plugin and its Pro add-on were renamed in full before their first
 * release (owner decision, no aliases). Sites that already ran the old build
 * keep their data: tables, options, meta, Action Scheduler jobs and the Pro
 * reviewer role are renamed in place. Runs before the plugin boots and before
 * Installer::maybe_upgrade() (plugins_loaded priority 1, and on activation),
 * so the Installer finds the migrated schema version and never creates empty
 * new tables beside the old ones. Every step only touches rows still under an
 * old name, so a run that stops half-way finishes on the next request.
 *
 * Not migrated (documented): shortcodes, blocks and Elementor widgets saved in
 * page content, and links in emails sent before the update.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy-name migration.
 */
final class LegacyMigration {

	/**
	 * Set once the migration has finished (or found nothing to move).
	 */
	const DONE_OPTION = 'rosette_reviews_legacy_migrated';

	/**
	 * Raw-SQL lock row (INSERT IGNORE is atomic; add_option() is not).
	 */
	const LOCK_OPTION = 'rosette_reviews_legacy_lock';

	/**
	 * A lock older than this was left by a request that died.
	 */
	const LOCK_TTL = 600;

	/**
	 * Locked runs so far. A run that dies part-way (a timeout on a big store)
	 * leaves old names behind and the next request resumes; after MAX_ATTEMPTS
	 * the migration stops retrying and records what is left.
	 */
	const ATTEMPTS_OPTION = 'rosette_reviews_legacy_attempts';

	/**
	 * Old names still present when the migration gave up (for support).
	 */
	const LEFTOVERS_OPTION = 'rosette_reviews_legacy_leftovers';

	/**
	 * Locked runs before giving up.
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Old → new name prefixes, longest first.
	 *
	 * @var array<string,string>
	 */
	const OPTION_PREFIXES = array(
		'ndv_reviews_' => 'rosette_reviews_',
		'ndvr_'        => 'rosette_reviews_',
	);

	/**
	 * Old → new meta-key prefixes.
	 *
	 * @var array<string,string>
	 */
	const META_PREFIXES = array(
		'_ndvr_'                 => '_rosette_reviews_',
		'ndvr_'                  => 'rosette_reviews_',
		'ndv_reviews_'           => 'rosette_reviews_',
		'_wc_other/ndv-reviews/' => '_wc_other/rosette-reviews/',
	);

	/**
	 * Old → new Action Scheduler group slugs.
	 *
	 * @var array<string,string>
	 */
	const GROUPS = array(
		'ndv-reviews'     => 'rosette-reviews',
		'ndv-reviews-pro' => 'rosette-reviews-pro',
	);

	/**
	 * Run the migration if it hasn't finished on this site.
	 *
	 * @return void
	 */
	public static function maybe_run() {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		if ( ! self::has_legacy_data() ) {
			update_option( self::DONE_OPTION, gmdate( 'Y-m-d H:i:s' ), true );
			return;
		}
		$token = self::acquire_lock();
		if ( '' === $token ) {
			return;
		}
		$attempts = (int) get_option( self::ATTEMPTS_OPTION, 0 ) + 1;
		update_option( self::ATTEMPTS_OPTION, $attempts, false );

		self::run();
		self::flush_caches();

		// Done only once nothing is left under an old name (every step's target
		// is probed), so a run cut short resumes on the next request. A table
		// kept on purpose (its new copy already held data) would never clear:
		// after MAX_ATTEMPTS, stop and record what is left.
		$left = self::legacy_locations();
		if ( $left && $attempts < self::MAX_ATTEMPTS ) {
			self::release_lock();
			return;
		}
		if ( $left ) {
			update_option( self::LEFTOVERS_OPTION, $left, false );
		}
		update_option( self::DONE_OPTION, gmdate( 'Y-m-d H:i:s' ), true );
		self::release_lock();

		/**
		 * Fires once an install's data has been moved to the rosette_reviews names.
		 */
		do_action( 'rosette_reviews_legacy_migrated' );
	}

	/**
	 * Whether anything still uses an old name.
	 *
	 * @return bool
	 */
	public static function has_legacy_data() {
		return array() !== self::legacy_locations();
	}

	/**
	 * Every place a step of run() moves data from that still holds an old
	 * name: options, tables, each meta table, Action Scheduler and roles.
	 *
	 * @return string[] Location labels; empty when nothing is left.
	 */
	public static function legacy_locations() {
		global $wpdb;

		$left = array();
		$like = static function ( $prefix ) use ( $wpdb ) {
			return $wpdb->esc_like( $prefix ) . '%';
		};

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time migration probe on core/Woo/Action Scheduler tables (escaped names); nothing to cache.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s LIMIT 1", $like( 'ndv_reviews_' ), $like( 'ndvr_' ), $like( 'widget_ndvr_' ) ) ) ) {
			$left[] = 'options';
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like( $wpdb->prefix . 'ndvr_' ) ) ) ) {
			$left[] = 'tables';
		}

		$meta = array( $wpdb->commentmeta, $wpdb->postmeta, $wpdb->usermeta, $wpdb->termmeta );
		$hpos = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
			$meta[] = $hpos;
		}
		$old = array_keys( self::META_PREFIXES );
		foreach ( $meta as $meta_table ) {
			$escaped = esc_sql( $meta_table );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM `{$escaped}` WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s LIMIT 1", $like( $old[0] ), $like( $old[1] ), $like( $old[2] ), $like( $old[3] ) ) ) ) {
				$left[] = $meta_table;
			}
		}

		$actions_raw = $wpdb->prefix . 'actionscheduler_actions';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions_raw ) ) ) ) {
			$actions = esc_sql( $actions_raw );
			$groups  = esc_sql( $wpdb->prefix . 'actionscheduler_groups' );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT action_id FROM `{$actions}` WHERE hook LIKE %s LIMIT 1", $like( 'ndvr_' ) ) ) ) {
				$left[] = 'scheduled actions';
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM `{$groups}` WHERE slug = %s OR slug = %s LIMIT 1", 'ndv-reviews', 'ndv-reviews-pro' ) ) ) {
				$left[] = 'scheduled action groups';
			}
		}

		$roles = get_option( $wpdb->get_blog_prefix() . 'user_roles' );
		if ( is_array( $roles ) && false !== strpos( (string) wp_json_encode( $roles ), '"ndvr_' ) ) {
			$left[] = 'roles';
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT umeta_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 1", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"ndvr_' ) . '%' ) ) ) {
			$left[] = 'user capabilities';
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		return $left;
	}

	/**
	 * All steps, in dependency order. Each is idempotent.
	 *
	 * @return void
	 */
	private static function run() {
		self::tables();
		self::options();
		self::widgets();
		self::meta();
		self::scheduler();
		self::roles();
	}

	/**
	 * Rename `{prefix}ndvr_*` tables to `{prefix}rosette_reviews_*`. A new table
	 * that already exists and is empty (created by a run that skipped the
	 * migration) is replaced; one holding data is left alone.
	 *
	 * @return void
	 */
	private static function tables() {
		global $wpdb;

		$old_prefix = $wpdb->prefix . 'ndvr_';
		$new_prefix = $wpdb->prefix . 'rosette_reviews_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_prefix ) . '%' ) );

		foreach ( $tables as $old ) {
			$new = esc_sql( $new_prefix . substr( (string) $old, strlen( $old_prefix ) ) );
			$old = esc_sql( (string) $old );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names built from $wpdb->prefix and escaped; identifiers can't be placeholders on WP 6.0.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new ) ) );
			if ( $exists ) {
				if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new}`" ) > 0 ) {
					continue;
				}
				$wpdb->query( "DROP TABLE `{$new}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- an empty table the migration replaces.
			}
			$wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- the one-time rename.
			// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Rename options (old data wins over a default the new code may have
	 * written) and drop old transients, which are only caches.
	 *
	 * @return void
	 */
	private static function options() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time migration on the options table.
		foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $kind ) {
			foreach ( array_keys( self::OPTION_PREFIXES ) as $old ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $old ) . '%' ) );
			}
		}

		foreach ( self::OPTION_PREFIXES as $old => $new ) {
			$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $old ) . '%' ) );
			foreach ( $names as $name ) {
				$target = $new . substr( (string) $name, strlen( $old ) );
				$wpdb->delete( $wpdb->options, array( 'option_name' => $target ) );
				$wpdb->update( $wpdb->options, array( 'option_name' => $target ), array( 'option_name' => (string) $name ) );
			}
		}
		// The review-health snapshot stores admin links built from the old page
		// slugs; it is derived data, rebuilt by its next recompute.
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'rosette_reviews_health' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Classic widget settings (`widget_ndvr_*`) and the instance ids saved in
	 * `sidebars_widgets` (`ndvr_marquee-2`).
	 *
	 * @return void
	 */
	private static function widgets() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'widget_ndvr_' ) . '%' ) );
		foreach ( $names as $name ) {
			$target = 'widget_rosette_reviews_' . substr( (string) $name, strlen( 'widget_ndvr_' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-time migration.
			$wpdb->delete( $wpdb->options, array( 'option_name' => $target ) );
			$wpdb->update( $wpdb->options, array( 'option_name' => $target ), array( 'option_name' => (string) $name ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
		}

		wp_cache_delete( 'sidebars_widgets', 'options' );
		$sidebars = get_option( 'sidebars_widgets' );
		if ( ! is_array( $sidebars ) ) {
			return;
		}
		$changed = false;
		foreach ( $sidebars as $sidebar => $ids ) {
			if ( ! is_array( $ids ) ) {
				continue;
			}
			foreach ( $ids as $i => $id ) {
				if ( is_string( $id ) && 0 === strpos( $id, 'ndvr_' ) ) {
					$sidebars[ $sidebar ][ $i ] = 'rosette_reviews_' . substr( $id, 5 );
					$changed                    = true;
				}
			}
		}
		if ( $changed ) {
			update_option( 'sidebars_widgets', $sidebars );
		}
	}

	/**
	 * Rename meta keys on comments, posts, users, terms and orders (HPOS and
	 * legacy post-based), including the block-checkout consent field.
	 *
	 * @return void
	 */
	private static function meta() {
		global $wpdb;

		$tables = array( $wpdb->commentmeta, $wpdb->postmeta, $wpdb->usermeta, $wpdb->termmeta );
		$hpos   = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration probe.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
			$tables[] = $hpos;
		}

		foreach ( $tables as $meta_table ) {
			$table = esc_sql( $meta_table );
			foreach ( self::META_PREFIXES as $old => $new ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core/Woo meta table name, escaped; one-time migration.
				$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET meta_key = CONCAT( %s, SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s", $new, strlen( $old ) + 1, $wpdb->esc_like( $old ) . '%' ) );
			}
		}
	}

	/**
	 * Action Scheduler: hooks named `ndvr_*` and the `ndv-reviews` groups, so
	 * pending jobs still run and as_has_scheduled_action() still finds them.
	 *
	 * @return void
	 */
	private static function scheduler() {
		global $wpdb;

		$actions = esc_sql( $wpdb->prefix . 'actionscheduler_actions' );
		$groups  = esc_sql( $wpdb->prefix . 'actionscheduler_groups' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Action Scheduler's own tables (escaped); one-time migration.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE `{$actions}` SET hook = CONCAT( %s, SUBSTRING( hook, 6 ) ) WHERE hook LIKE %s", 'rosette_reviews_', $wpdb->esc_like( 'ndvr_' ) . '%' ) );

		foreach ( self::GROUPS as $old => $new ) {
			$old_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM `{$groups}` WHERE slug = %s", $old ) );
			if ( ! $old_id ) {
				continue;
			}
			$new_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM `{$groups}` WHERE slug = %s", $new ) );
			if ( $new_id ) {
				$wpdb->update( $actions, array( 'group_id' => $new_id ), array( 'group_id' => $old_id ), array( '%d' ), array( '%d' ) );
				$wpdb->delete( $groups, array( 'group_id' => $old_id ), array( '%d' ) );
			} else {
				$wpdb->update( $groups, array( 'slug' => $new ), array( 'group_id' => $old_id ), array( '%s' ), array( '%d' ) );
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The Pro reviewer role and capability (`ndvr_review_manager`,
	 * `ndvr_manage_reviews`) in the roles option and on each user, so Review
	 * Managers keep access (Pro's migrated roles version would not re-add them).
	 *
	 * @return void
	 */
	private static function roles() {
		global $wpdb;

		$rename = static function ( array $items ) {
			$out = array();
			foreach ( $items as $key => $value ) {
				$key         = is_string( $key ) && 0 === strpos( $key, 'ndvr_' ) ? 'rosette_reviews_' . substr( $key, 5 ) : $key;
				$out[ $key ] = $value;
			}
			return $out;
		};

		$option = $wpdb->get_blog_prefix() . 'user_roles';
		$roles  = get_option( $option );
		if ( is_array( $roles ) ) {
			$roles = $rename( $roles );
			foreach ( $roles as $slug => $role ) {
				if ( isset( $role['capabilities'] ) && is_array( $role['capabilities'] ) ) {
					$roles[ $slug ]['capabilities'] = $rename( $role['capabilities'] );
				}
			}
			update_option( $option, $roles );
		}

		$caps_key = $wpdb->get_blog_prefix() . 'capabilities';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time migration.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s", $caps_key, '%' . $wpdb->esc_like( 'ndvr_' ) . '%' ) );
		foreach ( $rows as $row ) {
			$caps = maybe_unserialize( $row->meta_value );
			if ( is_array( $caps ) ) {
				update_user_meta( (int) $row->user_id, $caps_key, $rename( $caps ) );
			}
		}
	}

	/**
	 * Take the lock: an INSERT IGNORE wins for exactly one request; a lock
	 * older than LOCK_TTL is taken over.
	 *
	 * @return string Token, or '' when another request holds it.
	 */
	private static function acquire_lock() {
		global $wpdb;

		$token = time() . '|' . wp_generate_password( 12, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the lock must bypass the options cache.
		$won = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK_OPTION, $token ) );
		if ( ! $won ) {
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
			if ( (int) $held > time() - self::LOCK_TTL ) {
				return '';
			}
			$won = $wpdb->update(
				$wpdb->options,
				array( 'option_value' => $token ),
				array(
					'option_name'  => self::LOCK_OPTION,
					'option_value' => $held,
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		return $won ? $token : '';
	}

	/**
	 * Release the lock.
	 *
	 * @return void
	 */
	private static function release_lock() {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- lock row.
	}

	/**
	 * Raw SQL bypassed the object cache: drop what it may hold.
	 *
	 * @return void
	 */
	private static function flush_caches() {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
	}
}
