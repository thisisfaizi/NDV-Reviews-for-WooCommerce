<?php
/**
 * Classic widget: recent reviews across the store.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Integrations\Widgets;

use RosetteReviews\Plugin;
use RosetteReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

/**
 * Sidebar/footer widget listing the most recent reviews store-wide.
 */
class RecentReviewsWidget extends \WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'rosette_reviews_recent_reviews',
			__( 'Rosette Reviews: Recent Reviews', 'rosette-reviews' ),
			array( 'description' => __( 'The latest reviews across your store.', 'rosette-reviews' ) )
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array<string,mixed> $args     Sidebar args.
	 * @param array<string,mixed> $instance Saved instance.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$limit = isset( $instance['limit'] ) ? (int) $instance['limit'] : 5;
		$items = Plugin::instance()->container()->get( 'widgets' )->recent( $limit );
		if ( empty( $items ) ) {
			return;
		}

		Plugin::instance()->container()->get( 'widgets' )->enqueue( 'stars' );

		echo wp_kses_post( $args['before_widget'] );
		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Recent reviews', 'rosette-reviews' );
		echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );

		echo '<ul class="rosette-reviews-recent-list">';
		foreach ( $items as $review ) {
			echo '<li class="rosette-reviews-recent-item">';
			echo wp_kses( Html::stars( $review['overall'] ? $review['overall'] : $review['rating'] ), \RosetteReviews\Display\Html::allowed_html() );
			echo '<div class="rosette-reviews-recent-text">' . esc_html( wp_trim_words( $review['content'], 14 ) ) . '</div>';
			echo '<div class="rosette-reviews-recent-author">&mdash; ' . esc_html( $review['author'] );
			/** This action is documented in templates/marquee.php (compact cards: the incentive disclosure prints here). */
			do_action( 'rosette_reviews_marquee_author_badges', $review );
			echo '</div>';
			echo '</li>';
		}
		echo '</ul>';

		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Settings form.
	 *
	 * @param array<string,mixed> $instance Saved instance.
	 * @return string
	 */
	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : '';
		$limit = isset( $instance['limit'] ) ? (int) $instance['limit'] : 5;
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'rosette-reviews' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Number of reviews:', 'rosette-reviews' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" type="number" value="<?php echo esc_attr( $limit ); ?>" />
		</p>
		<?php
		return '';
	}

	/**
	 * Save.
	 *
	 * @param array<string,mixed> $new_instance New values.
	 * @param array<string,mixed> $old_instance Old values.
	 * @return array<string,mixed>
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => sanitize_text_field( $new_instance['title'] ?? '' ),
			'limit' => absint( $new_instance['limit'] ?? 5 ),
		);
	}
}
