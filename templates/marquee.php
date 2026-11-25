<?php
/**
 * Reviews marquee (Magic UI-style infinite scroll), vanilla CSS/JS.
 *
 * Override: copy to yourtheme/rosette-reviews/marquee.php
 *
 * Overrides should keep the action rosette_reviews_marquee_author_badges: the
 * incentive disclosure pill renders there.
 *
 * @var array<int,array<string,mixed>> $items  Review view-models.
 * @var array<string,mixed>            $args   Display args.
 * @var int                            $repeat Number of times to repeat the set.
 *
 * @package RosetteReviews
 */

use RosetteReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

$rosette_reviews_vertical = ( 'vertical' === $args['direction'] );
$rosette_reviews_classes  = array( 'rosette-reviews-marquee' );
$rosette_reviews_classes[] = $rosette_reviews_vertical ? 'rosette-reviews-marquee-vertical' : 'rosette-reviews-marquee-horizontal';
if ( ! empty( $args['reverse'] ) ) {
	$rosette_reviews_classes[] = 'rosette-reviews-marquee-reverse';
}
if ( ! empty( $args['pause'] ) ) {
	$rosette_reviews_classes[] = 'rosette-reviews-marquee-pause';
}

$rosette_reviews_style = sprintf(
	'--rosette-reviews-duration:%ds;--rosette-reviews-gap:%dpx;',
	max( 5, (int) $args['speed'] ),
	max( 0, (int) $args['gap'] )
);
?>
<div class="<?php echo esc_attr( implode( ' ', $rosette_reviews_classes ) ); ?>" style="<?php echo esc_attr( $rosette_reviews_style ); ?>" role="region" aria-label="<?php esc_attr_e( 'Customer reviews', 'rosette-reviews' ); ?>">
	<div class="rosette-reviews-marquee-track">
		<?php for ( $rosette_reviews_r = 0; $rosette_reviews_r < $repeat; $rosette_reviews_r++ ) : ?>
			<div class="rosette-reviews-marquee-group" <?php echo $rosette_reviews_r > 0 ? 'aria-hidden="true"' : ''; ?>>
				<?php foreach ( $items as $rosette_reviews_review ) : ?>
					<figure class="rosette-reviews-marquee-card">
						<figcaption class="rosette-reviews-marquee-head">
							<?php echo wp_kses( Html::avatar( $rosette_reviews_review['author'], 'rosette-reviews-marquee-avatar' ), \RosetteReviews\Display\Html::allowed_html() ); ?>
							<span class="rosette-reviews-marquee-name">
								<?php echo esc_html( $rosette_reviews_review['author'] ); ?>
								<?php
								if ( ! empty( $rosette_reviews_review['verified'] ) ) :
									/** This filter is documented in templates/review-item.php */
									$rosette_reviews_verified_text = (string) apply_filters( 'rosette_reviews_verified_badge_text', __( 'Verified buyer', 'rosette-reviews' ), $rosette_reviews_review );
									?>
									<span class="rosette-reviews-marquee-verified" title="<?php echo esc_attr( $rosette_reviews_verified_text ); ?>"><span aria-hidden="true">&#10003;</span><span class="screen-reader-text"><?php echo esc_html( $rosette_reviews_verified_text ); ?></span></span>
								<?php endif; ?>
								<?php
								/**
								 * Fires inside a marquee card's name line, after the verified mark
								 * (small inline pills such as the incentive disclosure). Separate
								 * from review_author_badges so full-card listeners stay out of the
								 * compact marquee.
								 *
								 * @param array<string,mixed> $review Review view-model.
								 */
								do_action( 'rosette_reviews_marquee_author_badges', $rosette_reviews_review );
								?>
							</span>
						</figcaption>
						<div class="rosette-reviews-marquee-stars">
							<?php echo wp_kses( Html::stars( $rosette_reviews_review['overall'] ? $rosette_reviews_review['overall'] : $rosette_reviews_review['rating'] ), \RosetteReviews\Display\Html::allowed_html() ); ?>
						</div>
						<blockquote class="rosette-reviews-marquee-body"><?php echo esc_html( wp_trim_words( $rosette_reviews_review['content'], 28 ) ); ?></blockquote>
					</figure>
				<?php endforeach; ?>
			</div>
		<?php endfor; ?>
	</div>
</div>
