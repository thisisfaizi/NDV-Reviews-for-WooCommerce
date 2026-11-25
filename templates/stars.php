<?php
/**
 * Aggregate star rating + count.
 *
 * Override: copy to yourtheme/rosette-reviews/stars.php
 *
 * @var float $average Average rating.
 * @var int   $count   Review count.
 *
 * @package RosetteReviews
 */

use RosetteReviews\Display\Html;

defined( 'ABSPATH' ) || exit;
?>
<span class="rosette-reviews-stars-inline">
	<?php echo wp_kses( Html::stars( $average ), \RosetteReviews\Display\Html::allowed_html() ); ?>
	<span class="rosette-reviews-stars-count">
		<?php
		if ( $count > 0 ) {
			/* translators: %s: number of reviews. */
			echo esc_html( sprintf( _n( '(%s review)', '(%s reviews)', $count, 'rosette-reviews' ), number_format_i18n( $count ) ) );
		} else {
			esc_html_e( '(No reviews yet)', 'rosette-reviews' );
		}
		?>
	</span>
</span>
