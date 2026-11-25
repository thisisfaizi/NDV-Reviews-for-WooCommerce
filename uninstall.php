<?php
/**
 * Uninstall handler.
 *
 * Respects the "remove data on uninstall" setting (default: keep data).
 * WordPress loads only this file: the main plugin file, its constants and the
 * autoloader are not available, and WooCommerce may or may not be active. The
 * two classes used here are dependency-free at load time (RR-00 F2).
 *
 * QA: define ROSETTE_REVIEWS_UNINSTALL_DRY_RUN to true before including this file to get
 * the list of what would be removed (returned from the include) without
 * changing anything, whatever the setting.
 *
 * @package RosetteReviews
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$rosette_reviews_dry_run  = defined( 'ROSETTE_REVIEWS_UNINSTALL_DRY_RUN' ) && ROSETTE_REVIEWS_UNINSTALL_DRY_RUN;
$rosette_reviews_settings = get_option( 'rosette_reviews_settings', array() );

if ( ! $rosette_reviews_dry_run && empty( $rosette_reviews_settings['remove_data_on_uninstall'] ) ) {
	return array();
}

if ( ! defined( 'ROSETTE_REVIEWS_TABLE_PREFIX' ) ) {
	define( 'ROSETTE_REVIEWS_TABLE_PREFIX', 'rosette_reviews_' );
}

require_once __DIR__ . '/includes/Installer.php';
require_once __DIR__ . '/includes/Uninstall.php';

return \RosetteReviews\Uninstall::run( $rosette_reviews_dry_run );
