<?php
/**
 * My Account → Reviews (RR-15).
 *
 * Override: copy to yourtheme/rosette-reviews/myaccount-reviews.php
 *
 * @var array<int,array{product:\WC_Product,ordered:int,url:string}> $waiting Products to review.
 * @var array<int,array<string,mixed>>                             $mine    The customer's reviews:
 *      view (view-model), comment (WP_Comment), published (bool), edit_url ('' when closed),
 *      closed_on (timestamp the window closed, 0 when not shown).
 * @var bool                                                       $more    The list shows the newest 50 only.
 *
 * @package RosetteReviews
 */

use RosetteReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

$rosette_reviews_date = (string) get_option( 'date_format' );
?>
<div class="rosette-reviews-account-reviews">
	<section class="rosette-reviews-account-section" aria-labelledby="rosette-reviews-account-waiting">
		<h2 id="rosette-reviews-account-waiting"><?php esc_html_e( 'Waiting for your review', 'rosette-reviews' ); ?></h2>
		<?php if ( empty( $waiting ) ) : ?>
			<p class="rosette-reviews-account-empty"><?php esc_html_e( 'Nothing waiting. Thank you for your reviews.', 'rosette-reviews' ); ?></p>
		<?php else : ?>
			<ul class="rosette-reviews-account-list">
				<?php foreach ( $waiting as $rosette_reviews_item ) : ?>
					<?php $rosette_reviews_product = $rosette_reviews_item['product']; ?>
					<li class="rosette-reviews-account-item">
						<span class="rosette-reviews-account-thumb" aria-hidden="true"><?php echo wp_kses_post( $rosette_reviews_product->get_image( 'woocommerce_gallery_thumbnail' ) ); ?></span>
						<span class="rosette-reviews-account-main">
							<a class="rosette-reviews-account-product" href="<?php echo esc_url( get_permalink( $rosette_reviews_product->get_id() ) ); ?>"><?php echo esc_html( $rosette_reviews_product->get_name() ); ?></a>
							<?php if ( $rosette_reviews_item['ordered'] ) : ?>
								<span class="rosette-reviews-account-meta">
									<?php
									/* translators: %s: order date. */
									echo esc_html( sprintf( __( 'Ordered %s', 'rosette-reviews' ), wp_date( $rosette_reviews_date, (int) $rosette_reviews_item['ordered'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</span>
						<a class="button rosette-reviews-account-action" href="<?php echo esc_url( $rosette_reviews_item['url'] ); ?>">
							<?php esc_html_e( 'Write a review', 'rosette-reviews' ); ?><span class="screen-reader-text"> <?php echo esc_html( $rosette_reviews_product->get_name() ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="rosette-reviews-account-section" aria-labelledby="rosette-reviews-account-mine">
		<h2 id="rosette-reviews-account-mine"><?php esc_html_e( 'Your reviews', 'rosette-reviews' ); ?></h2>
		<?php if ( empty( $mine ) ) : ?>
			<p class="rosette-reviews-account-empty"><?php esc_html_e( 'You haven\'t written a review yet.', 'rosette-reviews' ); ?></p>
		<?php else : ?>
			<ul class="rosette-reviews-account-list">
				<?php foreach ( $mine as $rosette_reviews_item ) : ?>
					<?php
					$rosette_reviews_view    = $rosette_reviews_item['view'];
					$rosette_reviews_comment = $rosette_reviews_item['comment'];
					$rosette_reviews_rating  = $rosette_reviews_view['overall'] > 0 ? $rosette_reviews_view['overall'] : $rosette_reviews_view['rating'];
					if ( ! $rosette_reviews_item['published'] ) {
						$rosette_reviews_status = __( 'Waiting for approval', 'rosette-reviews' );
					} elseif ( ! empty( $rosette_reviews_view['has_pending_edit'] ) ) {
						$rosette_reviews_status = __( 'Published. Your changes are waiting for approval.', 'rosette-reviews' );
					} else {
						$rosette_reviews_status = __( 'Published', 'rosette-reviews' );
					}
					$rosette_reviews_edited = '' !== (string) $rosette_reviews_view['edited_at'] ? strtotime( $rosette_reviews_view['edited_at'] . ' UTC' ) : false;
					?>
					<li class="rosette-reviews-account-item rosette-reviews-account-review">
						<span class="rosette-reviews-account-main">
							<a class="rosette-reviews-account-product" href="<?php echo esc_url( get_permalink( (int) $rosette_reviews_comment->comment_post_ID ) ); ?>"><?php echo esc_html( get_the_title( (int) $rosette_reviews_comment->comment_post_ID ) ); ?></a>
							<?php echo wp_kses( Html::stars( $rosette_reviews_rating ), \RosetteReviews\Display\Html::allowed_html() ); ?>
							<?php if ( '' !== (string) $rosette_reviews_view['title'] ) : ?>
								<strong class="rosette-reviews-account-title"><?php echo esc_html( $rosette_reviews_view['title'] ); ?></strong>
							<?php endif; ?>
							<span class="rosette-reviews-account-meta">
								<time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $rosette_reviews_comment->comment_date_gmt . ' UTC' ) ) ); ?>"><?php echo esc_html( wp_date( $rosette_reviews_date, (int) strtotime( $rosette_reviews_comment->comment_date_gmt . ' UTC' ) ) ); ?></time>
								· <span class="rosette-reviews-account-status"><?php echo esc_html( $rosette_reviews_status ); ?></span>
								<?php if ( $rosette_reviews_edited ) : ?>
									·
									<?php
									/* translators: %s: date the edit was applied. */
									echo esc_html( sprintf( __( 'Edited %s', 'rosette-reviews' ), wp_date( $rosette_reviews_date, $rosette_reviews_edited ) ) );
									?>
								<?php endif; ?>
							</span>
							<?php if ( $rosette_reviews_item['closed_on'] ) : ?>
								<span class="rosette-reviews-account-meta">
									<?php
									/* translators: %s: date editing closed. */
									echo esc_html( sprintf( __( 'Editing closed on %s.', 'rosette-reviews' ), wp_date( $rosette_reviews_date, (int) $rosette_reviews_item['closed_on'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</span>
						<?php if ( '' !== $rosette_reviews_item['edit_url'] ) : ?>
							<a class="button rosette-reviews-account-action" href="<?php echo esc_url( $rosette_reviews_item['edit_url'] ); ?>">
								<?php esc_html_e( 'Edit', 'rosette-reviews' ); ?><span class="screen-reader-text"> <?php echo esc_html( get_the_title( (int) $rosette_reviews_comment->comment_post_ID ) ); ?></span>
							</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $more ) ) : ?>
				<p class="rosette-reviews-account-meta"><?php esc_html_e( 'Your 50 newest reviews are shown.', 'rosette-reviews' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
