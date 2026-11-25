<?php
/**
 * Registers classic WP_Widget widgets for non-block themes.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Integrations;

use RosetteReviews\Support\Registerable;
use RosetteReviews\Integrations\Widgets\SummaryWidget;
use RosetteReviews\Integrations\Widgets\MarqueeWidget;
use RosetteReviews\Integrations\Widgets\RecentReviewsWidget;
use RosetteReviews\Integrations\Widgets\RatingBadgeWidget;
use RosetteReviews\Integrations\Widgets\TopRatedWidget;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the review widgets available in Appearance → Widgets / legacy sidebars,
 * each sharing the same renderer as its block and shortcode counterparts.
 */
class ClassicWidgets implements Registerable {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'widgets_init', array( $this, 'register_widgets' ) );
	}

	/**
	 * Register the widget classes.
	 *
	 * @return void
	 */
	public function register_widgets() {
		register_widget( SummaryWidget::class );
		register_widget( MarqueeWidget::class );
		register_widget( RecentReviewsWidget::class );
		register_widget( RatingBadgeWidget::class );
		register_widget( TopRatedWidget::class );
	}
}
