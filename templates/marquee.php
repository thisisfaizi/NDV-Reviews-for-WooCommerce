<?php
/**
 * Reviews marquee (Magic UI-style infinite scroll), vanilla CSS/JS.
 *
 * Override: copy to yourtheme/ndv-reviews/marquee.php
 *
 * Overrides should keep the action ndv_reviews_marquee_author_badges: the
 * incentive disclosure pill renders there.
 *
 * @var array<int,array<string,mixed>> $items  Review view-models.
 * @var array<string,mixed>            $args   Display args.
 * @var int                            $repeat Number of times to repeat the set.
 *
 * @package NdvReviews
 */

use NdvReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

$ndv_reviews_vertical = ( 'vertical' === $args['direction'] );
$ndv_reviews_classes  = array( 'ndv-reviews-marquee' );
$ndv_reviews_classes[] = $ndv_reviews_vertical ? 'ndv-reviews-marquee-vertical' : 'ndv-reviews-marquee-horizontal';
if ( ! empty( $args['reverse'] ) ) {
	$ndv_reviews_classes[] = 'ndv-reviews-marquee-reverse';
}
if ( ! empty( $args['pause'] ) ) {
	$ndv_reviews_classes[] = 'ndv-reviews-marquee-pause';
}

$ndv_reviews_style = sprintf(
	'--ndv-reviews-duration:%ds;--ndv-reviews-gap:%dpx;',
	max( 5, (int) $args['speed'] ),
	max( 0, (int) $args['gap'] )
);
?>
<div class="<?php echo esc_attr( implode( ' ', $ndv_reviews_classes ) ); ?>" style="<?php echo esc_attr( $ndv_reviews_style ); ?>" role="region" aria-label="<?php esc_attr_e( 'Customer reviews', 'ndv-reviews' ); ?>">
	<div class="ndv-reviews-marquee-track">
		<?php for ( $ndv_reviews_r = 0; $ndv_reviews_r < $repeat; $ndv_reviews_r++ ) : ?>
			<div class="ndv-reviews-marquee-group" <?php echo $ndv_reviews_r > 0 ? 'aria-hidden="true"' : ''; ?>>
				<?php foreach ( $items as $ndv_reviews_review ) : ?>
					<figure class="ndv-reviews-marquee-card">
						<figcaption class="ndv-reviews-marquee-head">
							<?php echo wp_kses( Html::avatar( $ndv_reviews_review['author'], 'ndv-reviews-marquee-avatar' ), \NdvReviews\Display\Html::allowed_html() ); ?>
							<span class="ndv-reviews-marquee-name">
								<?php echo esc_html( $ndv_reviews_review['author'] ); ?>
								<?php
								if ( ! empty( $ndv_reviews_review['verified'] ) ) :
									/** This filter is documented in templates/review-item.php */
									$ndv_reviews_verified_text = (string) apply_filters( 'ndv_reviews_verified_badge_text', __( 'Verified buyer', 'ndv-reviews' ), $ndv_reviews_review );
									?>
									<span class="ndv-reviews-marquee-verified" title="<?php echo esc_attr( $ndv_reviews_verified_text ); ?>"><span aria-hidden="true">&#10003;</span><span class="screen-reader-text"><?php echo esc_html( $ndv_reviews_verified_text ); ?></span></span>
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
								do_action( 'ndv_reviews_marquee_author_badges', $ndv_reviews_review );
								?>
							</span>
						</figcaption>
						<div class="ndv-reviews-marquee-stars">
							<?php echo wp_kses( Html::stars( $ndv_reviews_review['overall'] ? $ndv_reviews_review['overall'] : $ndv_reviews_review['rating'] ), \NdvReviews\Display\Html::allowed_html() ); ?>
						</div>
						<blockquote class="ndv-reviews-marquee-body"><?php echo esc_html( wp_trim_words( $ndv_reviews_review['content'], 28 ) ); ?></blockquote>
					</figure>
				<?php endforeach; ?>
			</div>
		<?php endfor; ?>
	</div>
</div>
