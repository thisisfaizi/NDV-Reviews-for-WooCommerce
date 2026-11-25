<?php
/**
 * Tokenized multi-product review-collection landing content.
 *
 * Override: copy to yourtheme/ndv-reviews/magic-landing.php
 *
 * Overrides should keep the action ndv_reviews_landing_form_fields (add-on
 * fields such as a video upload render there).
 *
 * @var bool                  $valid       Whether the token resolved.
 * @var string                $token       Raw token (re-submitted with each review).
 * @var int[]                 $products    Pending product ids.
 * @var array                 $criteria    Active criteria objects (all products).
 * @var array                 $criteria_by_product Product id => the criteria for its categories (RR-20).
 * @var string                $nonce       AJAX nonce.
 * @var string                $ajax_url    admin-ajax URL.
 * @var string                $ajax_action AJAX action name.
 * @var string                $default_author Name shown with the review unless changed.
 * @var bool                  $is_test     Admin test link (submissions are refused).
 * @var array                 $review_fields Active review questions (RR-11).
 * @var string                $review_source magic_link|list_link (RR-12 minimum length).
 *
 * @package NdvReviews
 */

use NdvReviews\Forms\AntiSpam;

defined( 'ABSPATH' ) || exit;

if ( empty( $valid ) ) :
	?>
	<div class="ndv-reviews-collect-card ndv-reviews-collect-invalid">
		<h1><?php esc_html_e( 'This link has expired', 'ndv-reviews' ); ?></h1>
		<p><?php esc_html_e( 'Your review link is no longer valid. If you still have items to review, please request a fresh link or contact the store.', 'ndv-reviews' ); ?></p>
		<p><a class="ndv-reviews-collect-home" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'ndv-reviews' ); ?></a></p>
	</div>
	<?php
	return;
endif;

if ( empty( $products ) ) :
	?>
	<div class="ndv-reviews-collect-card">
		<h1><?php esc_html_e( 'All done — thank you', 'ndv-reviews' ); ?></h1>
		<p><?php esc_html_e( 'You have already reviewed everything from this order. We appreciate your feedback.', 'ndv-reviews' ); ?></p>
		<p><a class="ndv-reviews-collect-home" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'ndv-reviews' ); ?></a></p>
	</div>
	<?php
	return;
endif;
?>
<div class="ndv-reviews-collect" data-ajax-url="<?php echo esc_url( $ajax_url ); ?>" data-action="<?php echo esc_attr( $ajax_action ); ?>" data-msg-thanks="<?php esc_attr_e( 'Thank you.', 'ndv-reviews' ); ?>" data-msg-error="<?php esc_attr_e( 'Something went wrong.', 'ndv-reviews' ); ?>" data-msg-network="<?php esc_attr_e( 'Network error. Please try again.', 'ndv-reviews' ); ?>">
	<header class="ndv-reviews-collect-header">
		<h1><?php esc_html_e( 'Share your feedback', 'ndv-reviews' ); ?></h1>
		<p><?php esc_html_e( 'Tell other shoppers what you think. Each item has its own short form.', 'ndv-reviews' ); ?></p>
		<?php if ( ! empty( $is_test ) ) : ?>
			<p class="ndv-reviews-collect-test" role="note"><?php esc_html_e( 'This page was opened from a test email. It shows what the customer sees; reviews cannot be submitted from it.', 'ndv-reviews' ); ?></p>
		<?php endif; ?>
	</header>

	<?php foreach ( $products as $ndv_reviews_pid ) : ?>
		<?php
		$ndv_reviews_product = wc_get_product( $ndv_reviews_pid );
		if ( ! $ndv_reviews_product ) {
			continue;
		}
		$ndv_reviews_img = wp_get_attachment_image_url( $ndv_reviews_product->get_image_id(), 'thumbnail' );
		?>
		<form class="ndv-reviews-collect-card ndv-reviews-collect-form" data-product="<?php echo esc_attr( $ndv_reviews_pid ); ?>">
			<div class="ndv-reviews-collect-product">
				<?php if ( $ndv_reviews_img ) : ?>
					<img src="<?php echo esc_url( $ndv_reviews_img ); ?>" alt="" class="ndv-reviews-collect-thumb" />
				<?php endif; ?>
				<span class="ndv-reviews-collect-name"><?php echo esc_html( $ndv_reviews_product->get_name() ); ?></span>
			</div>

			<div class="ndv-reviews-fields">
				<?php
				// RR-20: each product rates on the criteria for its own categories.
				$ndv_reviews_criteria = isset( $criteria_by_product[ $ndv_reviews_pid ] ) ? $criteria_by_product[ $ndv_reviews_pid ] : $criteria;
				?>
				<?php if ( ! empty( $ndv_reviews_criteria ) ) : ?>
					<div class="ndv-reviews-criteria-group">
						<?php foreach ( $ndv_reviews_criteria as $ndv_reviews_c ) : ?>
							<fieldset class="ndv-reviews-criterion">
								<legend class="ndv-reviews-criterion-label"><?php echo esc_html( $ndv_reviews_c->name ); ?></legend>
								<div class="ndv-reviews-stars" role="radiogroup" aria-label="<?php echo esc_attr( $ndv_reviews_c->name ); ?>">
									<?php for ( $ndv_reviews_s = 5; $ndv_reviews_s >= 1; $ndv_reviews_s-- ) : ?>
										<?php $ndv_reviews_fid = 'p' . (int) $ndv_reviews_pid . '-c' . (int) $ndv_reviews_c->id . '-s' . $ndv_reviews_s; ?>
										<input class="ndv-reviews-star-input" type="radio" id="<?php echo esc_attr( $ndv_reviews_fid ); ?>" name="ndv_reviews_criteria[<?php echo esc_attr( $ndv_reviews_c->id ); ?>]" value="<?php echo esc_attr( $ndv_reviews_s ); ?>" />
										<label class="ndv-reviews-star-label" for="<?php echo esc_attr( $ndv_reviews_fid ); ?>"><span class="screen-reader-text"><?php echo esc_html( $ndv_reviews_s ); ?></span></label>
									<?php endfor; ?>
								</div>
							</fieldset>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<p class="ndv-reviews-field">
					<label><?php esc_html_e( 'Name shown with your review', 'ndv-reviews' ); ?>
						<input type="text" name="author" maxlength="60" autocomplete="name" value="<?php echo esc_attr( isset( $default_author ) ? $default_author : '' ); ?>" />
					</label>
				</p>

				<p class="ndv-reviews-field">
					<label><?php esc_html_e( 'Review title (optional)', 'ndv-reviews' ); ?>
						<input type="text" name="ndv_reviews_title" maxlength="150" />
					</label>
				</p>

				<p class="ndv-reviews-field">
					<label for="<?php echo esc_attr( 'p' . (int) $ndv_reviews_pid . '-comment' ); ?>"><?php esc_html_e( 'Your review', 'ndv-reviews' ); ?> <span class="required">*</span></label>
						<?php
						$ndv_reviews_min = \NdvReviews\Reviews\ReviewLength::min(
							array(
								'source'     => isset( $review_source ) ? (string) $review_source : 'magic_link',
								'product_id' => (int) $ndv_reviews_pid,
							)
						);
						?>
						<textarea id="<?php echo esc_attr( 'p' . (int) $ndv_reviews_pid . '-comment' ); ?>" name="comment" rows="5" required<?php \NdvReviews\Reviews\ReviewLength::print_textarea_attrs( 'p' . (int) $ndv_reviews_pid . '-length', $ndv_reviews_min ); ?>></textarea>
						<?php echo wp_kses( \NdvReviews\Reviews\ReviewLength::after_textarea( 'p' . (int) $ndv_reviews_pid . '-length', $ndv_reviews_min ), \NdvReviews\Display\Html::allowed_html() ); ?>
				</p>

				<?php
				// One <form> per product: ids p{product}-f{field}-o{n} stay unique.
				if ( ! empty( $review_fields ) ) {
					echo wp_kses( \NdvReviews\Forms\FieldRenderer::render( (array) $review_fields, 'p' . (int) $ndv_reviews_pid . '-' ), \NdvReviews\Display\Html::allowed_html() );
				}
				?>

				<fieldset class="ndv-reviews-field ndv-reviews-field-recommend">
					<legend><?php esc_html_e( 'Would you recommend this product?', 'ndv-reviews' ); ?></legend>
					<label><input type="radio" name="ndv_reviews_recommend" value="yes" /> <?php esc_html_e( 'Yes', 'ndv-reviews' ); ?></label>
					<label><input type="radio" name="ndv_reviews_recommend" value="neutral" checked="checked" /> <?php esc_html_e( 'Neutral', 'ndv-reviews' ); ?></label>
					<label><input type="radio" name="ndv_reviews_recommend" value="no" /> <?php esc_html_e( 'No', 'ndv-reviews' ); ?></label>
				</fieldset>

				<?php if ( $settings->get( 'photo_uploads' ) ) : ?>
					<p class="ndv-reviews-field">
						<label><?php esc_html_e( 'Add photos (optional)', 'ndv-reviews' ); ?>
							<input type="file" name="ndv_reviews_photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple="multiple" />
						</label>
					</p>
				<?php endif; ?>

				<?php
				/**
				 * Fires in each product's landing form, after the photo field and
				 * before consent (RR-00b E7). Each product has its own <form>, so
				 * field names need no prefix, but element ids must include the
				 * product id. File inputs are sent (the form posts FormData).
				 *
				 * @param int   $product_id Product id.
				 * @param array $criteria   This product's criteria (RR-20).
				 */
				do_action( 'ndv_reviews_landing_form_fields', (int) $ndv_reviews_pid, $ndv_reviews_criteria );
				?>

				<p class="ndv-reviews-field ndv-reviews-field-consent">
					<label><input type="checkbox" name="ndv_reviews_consent" value="1" required /> <?php esc_html_e( 'I consent to my review being stored and published.', 'ndv-reviews' ); ?></label>
				</p>

				<p class="ndv-reviews-hp" aria-hidden="true" style="position:absolute;left:-9999px;">
					<input type="text" name="<?php echo esc_attr( AntiSpam::HONEYPOT ); ?>" tabindex="-1" autocomplete="off" />
				</p>

				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>" />
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $ndv_reviews_pid ); ?>" />
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>" />

				<div class="ndv-reviews-collect-actions">
					<button type="submit" class="ndv-reviews-collect-submit"><?php esc_html_e( 'Submit review', 'ndv-reviews' ); ?></button>
					<span class="ndv-reviews-form-message" role="status" aria-live="polite"></span>
				</div>
			</div>
		</form>
	<?php endforeach; ?>
</div>
