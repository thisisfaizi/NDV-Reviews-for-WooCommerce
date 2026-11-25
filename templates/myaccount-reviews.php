<?php
/**
 * My Account → Reviews (RR-15).
 *
 * Override: copy to yourtheme/ndv-reviews/myaccount-reviews.php
 *
 * @var array<int,array{product:\WC_Product,ordered:int,url:string}> $waiting Products to review.
 * @var array<int,array<string,mixed>>                             $mine    The customer's reviews:
 *      view (view-model), comment (WP_Comment), published (bool), edit_url ('' when closed),
 *      closed_on (timestamp the window closed, 0 when not shown).
 * @var bool                                                       $more    The list shows the newest 50 only.
 *
 * @package NdvReviews
 */

use NdvReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

$ndv_reviews_date = (string) get_option( 'date_format' );
?>
<div class="ndv-reviews-account-reviews">
	<section class="ndv-reviews-account-section" aria-labelledby="ndv-reviews-account-waiting">
		<h2 id="ndv-reviews-account-waiting"><?php esc_html_e( 'Waiting for your review', 'ndv-reviews' ); ?></h2>
		<?php if ( empty( $waiting ) ) : ?>
			<p class="ndv-reviews-account-empty"><?php esc_html_e( 'Nothing waiting. Thank you for your reviews.', 'ndv-reviews' ); ?></p>
		<?php else : ?>
			<ul class="ndv-reviews-account-list">
				<?php foreach ( $waiting as $ndv_reviews_item ) : ?>
					<?php $ndv_reviews_product = $ndv_reviews_item['product']; ?>
					<li class="ndv-reviews-account-item">
						<span class="ndv-reviews-account-thumb" aria-hidden="true"><?php echo wp_kses_post( $ndv_reviews_product->get_image( 'woocommerce_gallery_thumbnail' ) ); ?></span>
						<span class="ndv-reviews-account-main">
							<a class="ndv-reviews-account-product" href="<?php echo esc_url( get_permalink( $ndv_reviews_product->get_id() ) ); ?>"><?php echo esc_html( $ndv_reviews_product->get_name() ); ?></a>
							<?php if ( $ndv_reviews_item['ordered'] ) : ?>
								<span class="ndv-reviews-account-meta">
									<?php
									/* translators: %s: order date. */
									echo esc_html( sprintf( __( 'Ordered %s', 'ndv-reviews' ), wp_date( $ndv_reviews_date, (int) $ndv_reviews_item['ordered'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</span>
						<a class="button ndv-reviews-account-action" href="<?php echo esc_url( $ndv_reviews_item['url'] ); ?>">
							<?php esc_html_e( 'Write a review', 'ndv-reviews' ); ?><span class="screen-reader-text"> <?php echo esc_html( $ndv_reviews_product->get_name() ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="ndv-reviews-account-section" aria-labelledby="ndv-reviews-account-mine">
		<h2 id="ndv-reviews-account-mine"><?php esc_html_e( 'Your reviews', 'ndv-reviews' ); ?></h2>
		<?php if ( empty( $mine ) ) : ?>
			<p class="ndv-reviews-account-empty"><?php esc_html_e( 'You haven\'t written a review yet.', 'ndv-reviews' ); ?></p>
		<?php else : ?>
			<ul class="ndv-reviews-account-list">
				<?php foreach ( $mine as $ndv_reviews_item ) : ?>
					<?php
					$ndv_reviews_view    = $ndv_reviews_item['view'];
					$ndv_reviews_comment = $ndv_reviews_item['comment'];
					$ndv_reviews_rating  = $ndv_reviews_view['overall'] > 0 ? $ndv_reviews_view['overall'] : $ndv_reviews_view['rating'];
					if ( ! $ndv_reviews_item['published'] ) {
						$ndv_reviews_status = __( 'Waiting for approval', 'ndv-reviews' );
					} elseif ( ! empty( $ndv_reviews_view['has_pending_edit'] ) ) {
						$ndv_reviews_status = __( 'Published. Your changes are waiting for approval.', 'ndv-reviews' );
					} else {
						$ndv_reviews_status = __( 'Published', 'ndv-reviews' );
					}
					$ndv_reviews_edited = '' !== (string) $ndv_reviews_view['edited_at'] ? strtotime( $ndv_reviews_view['edited_at'] . ' UTC' ) : false;
					?>
					<li class="ndv-reviews-account-item ndv-reviews-account-review">
						<span class="ndv-reviews-account-main">
							<a class="ndv-reviews-account-product" href="<?php echo esc_url( get_permalink( (int) $ndv_reviews_comment->comment_post_ID ) ); ?>"><?php echo esc_html( get_the_title( (int) $ndv_reviews_comment->comment_post_ID ) ); ?></a>
							<?php echo wp_kses( Html::stars( $ndv_reviews_rating ), \NdvReviews\Display\Html::allowed_html() ); ?>
							<?php if ( '' !== (string) $ndv_reviews_view['title'] ) : ?>
								<strong class="ndv-reviews-account-title"><?php echo esc_html( $ndv_reviews_view['title'] ); ?></strong>
							<?php endif; ?>
							<span class="ndv-reviews-account-meta">
								<time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $ndv_reviews_comment->comment_date_gmt . ' UTC' ) ) ); ?>"><?php echo esc_html( wp_date( $ndv_reviews_date, (int) strtotime( $ndv_reviews_comment->comment_date_gmt . ' UTC' ) ) ); ?></time>
								· <span class="ndv-reviews-account-status"><?php echo esc_html( $ndv_reviews_status ); ?></span>
								<?php if ( $ndv_reviews_edited ) : ?>
									·
									<?php
									/* translators: %s: date the edit was applied. */
									echo esc_html( sprintf( __( 'Edited %s', 'ndv-reviews' ), wp_date( $ndv_reviews_date, $ndv_reviews_edited ) ) );
									?>
								<?php endif; ?>
							</span>
							<?php if ( $ndv_reviews_item['closed_on'] ) : ?>
								<span class="ndv-reviews-account-meta">
									<?php
									/* translators: %s: date editing closed. */
									echo esc_html( sprintf( __( 'Editing closed on %s.', 'ndv-reviews' ), wp_date( $ndv_reviews_date, (int) $ndv_reviews_item['closed_on'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</span>
						<?php if ( '' !== $ndv_reviews_item['edit_url'] ) : ?>
							<a class="button ndv-reviews-account-action" href="<?php echo esc_url( $ndv_reviews_item['edit_url'] ); ?>">
								<?php esc_html_e( 'Edit', 'ndv-reviews' ); ?><span class="screen-reader-text"> <?php echo esc_html( get_the_title( (int) $ndv_reviews_comment->comment_post_ID ) ); ?></span>
							</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $more ) ) : ?>
				<p class="ndv-reviews-account-meta"><?php esc_html_e( 'Your 50 newest reviews are shown.', 'ndv-reviews' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
