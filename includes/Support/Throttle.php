<?php
/**
 * Concurrency-safe rate limits for public endpoints.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed-window counters kept as rows in the options table and changed only with
 * single SQL statements, so two PHP workers can never both pass a limit that has
 * one slot left.
 *
 * Transients can't do this: they read, then write, and with a persistent object
 * cache (Redis, Memcached) they never reach the database at all. These rows are
 * never read through get_option(), so no cache layer can serve a stale count.
 * They are not autoloaded.
 *
 * Rows are named `ndv_reviews_hits_{window end}_{hash}`. The window end is a
 * 10-digit Unix time, so ended windows sort below the current time and are
 * deleted with one range query whenever a new window starts. Keys are hashed
 * with the site's salt, so no IP address or other raw value is stored.
 */
class Throttle {

	/**
	 * Counter row prefix.
	 */
	const PREFIX = 'ndv_reviews_hits_';

	/**
	 * Count one use of $key in the current window, if the limit allows it.
	 *
	 * The row is created at 0 with INSERT IGNORE, then incremented by an UPDATE
	 * whose WHERE clause includes the limit. MySQL locks the row for the UPDATE,
	 * so concurrent requests are serialised and exactly $limit of them match.
	 *
	 * @param string $key    Bucket name (any length; it is hashed).
	 * @param int    $limit  Uses allowed per window.
	 * @param int    $window Window length in seconds (aligned to the Unix epoch).
	 * @return bool True when this use is allowed (and was counted).
	 */
	public static function hit( $key, $limit, $window ) {
		global $wpdb;

		$limit  = (int) $limit;
		$window = max( 1, (int) $window );
		if ( $limit < 1 ) {
			return false;
		}
		$now  = time();
		$end  = ( (int) floor( $now / $window ) + 1 ) * $window;
		$name = self::PREFIX . sprintf( '%010d', $end ) . '_' . substr( hash_hmac( 'sha256', (string) $key, wp_salt( 'nonce' ) ), 0, 32 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic counter; the options API can't do INSERT IGNORE.
		$created = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')", $name ) );
		if ( 1 === (int) $created ) {
			// A new window started: delete rows of windows that have ended.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- housekeeping of our own rows.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s LIMIT 1000", $wpdb->esc_like( self::PREFIX ) . '%', self::PREFIX . sprintf( '%010d', $now ) ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic conditional increment.
		$counted = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $name, $limit ) );

		return 1 === (int) $counted;
	}
}
