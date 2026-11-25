<?php
/**
 * Tokenized multi-product review-collection landing content.
 *
 * Override: copy to yourtheme/rosette-reviews/magic-landing.php
 *
 * Overrides should keep the action rosette_reviews_landing_form_fields (add-on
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
 * @package RosetteReviews
 */

use RosetteReviews\Forms\AntiSpam;

defined( 'ABSPATH' ) || exit;

if ( empty( $valid ) ) :
	?>
	<div class="rosette-reviews-collect-card rosette-reviews-collect-invalid">
		<h1><?php esc_html_e( 'This link has expired', 'rosette-reviews' ); ?></h1>
		<p><?php esc_html_e( 'Your review link is no longer valid. If you still have items to review, please request a fresh link or contact the store.', 'rosette-reviews' ); ?></p>
		<p><a class="rosette-reviews-collect-home" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'rosette-reviews' ); ?></a></p>
	</div>
	<?php
	return;
endif;

if ( empty( $products ) ) :
	?>
	<div class="rosette-reviews-collect-card">
		<h1><?php esc_html_e( 'All done — thank you', 'rosette-reviews' ); ?></h1>
		<p><?php esc_html_e( 'You have already reviewed everything from this order. We appreciate your feedback.', 'rosette-reviews' ); ?></p>
		<p><a class="rosette-reviews-collect-home" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'rosette-reviews' ); ?></a></p>
	</div>
	<?php
	return;
endif;
?>
<div class="rosette-reviews-collect" data-ajax-url="<?php echo esc_url( $ajax_url ); ?>" data-action="<?php echo esc_attr( $ajax_action ); ?>" data-msg-thanks="<?php esc_attr_e( 'Thank you.', 'rosette-reviews' ); ?>" data-msg-error="<?php esc_attr_e( 'Something went wrong.', 'rosette-reviews' ); ?>" data-msg-network="<?php esc_attr_e( 'Network error. Please try again.', 'rosette-reviews' ); ?>">
	<header class="rosette-reviews-collect-header">
		<h1><?php esc_html_e( 'Share your feedback', 'rosette-reviews' ); ?></h1>
		<p><?php esc_html_e( 'Tell other shoppers what you think. Each item has its own short form.', 'rosette-reviews' ); ?></p>
		<?php if ( ! empty( $is_test ) ) : ?>
			<p class="rosette-reviews-collect-test" role="note"><?php esc_html_e( 'This page was opened from a test email. It shows what the customer sees; reviews cannot be submitted from it.', 'rosette-reviews' ); ?></p>
		<?php endif; ?>
	</header>

	<?php foreach ( $products as $rosette_reviews_pid ) : ?>
		<?php
		$rosette_reviews_product = wc_get_product( $rosette_reviews_pid );
		if ( ! $rosette_reviews_product ) {
			continue;
		}
		$rosette_reviews_img = wp_get_attachment_image_url( $rosette_reviews_product->get_image_id(), 'thumbnail' );
		?>
		<form class="rosette-reviews-collect-card rosette-reviews-collect-form" data-product="<?php echo esc_attr( $rosette_reviews_pid ); ?>">
			<div class="rosette-reviews-collect-product">
				<?php if ( $rosette_reviews_img ) : ?>
					<img src="<?php echo esc_url( $rosette_reviews_img ); ?>" alt="" class="rosette-reviews-collect-thumb" />
				<?php endif; ?>
				<span class="rosette-reviews-collect-name"><?php echo esc_html( $rosette_reviews_product->get_name() ); ?></span>
			</div>

			<div class="rosette-reviews-fields">
				<?php
				// RR-20: each product rates on the criteria for its own categories.
				$rosette_reviews_criteria = isset( $criteria_by_product[ $rosette_reviews_pid ] ) ? $criteria_by_product[ $rosette_reviews_pid ] : $criteria;
				?>
				<?php if ( ! empty( $rosette_reviews_criteria ) ) : ?>
					<div class="rosette-reviews-criteria-group">
						<?php foreach ( $rosette_reviews_criteria as $rosette_reviews_c ) : ?>
							<fieldset class="rosette-reviews-criterion">
								<legend class="rosette-reviews-criterion-label"><?php echo esc_html( $rosette_reviews_c->name ); ?></legend>
								<div class="rosette-reviews-stars" role="radiogroup" aria-label="<?php echo esc_attr( $rosette_reviews_c->name ); ?>">
									<?php for ( $rosette_reviews_s = 5; $rosette_reviews_s >= 1; $rosette_reviews_s-- ) : ?>
										<?php $rosette_reviews_fid = 'p' . (int) $rosette_reviews_pid . '-c' . (int) $rosette_reviews_c->id . '-s' . $rosette_reviews_s; ?>
										<input class="rosette-reviews-star-input" type="radio" id="<?php echo esc_attr( $rosette_reviews_fid ); ?>" name="rosette_reviews_criteria[<?php echo esc_attr( $rosette_reviews_c->id ); ?>]" value="<?php echo esc_attr( $rosette_reviews_s ); ?>" />
										<label class="rosette-reviews-star-label" for="<?php echo esc_attr( $rosette_reviews_fid ); ?>"><span class="screen-reader-text"><?php echo esc_html( $rosette_reviews_s ); ?></span></label>
									<?php endfor; ?>
								</div>
							</fieldset>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<p class="rosette-reviews-field">
					<label><?php esc_html_e( 'Name shown with your review', 'rosette-reviews' ); ?>
						<input type="text" name="author" maxlength="60" autocomplete="name" value="<?php echo esc_attr( isset( $default_author ) ? $default_author : '' ); ?>" />
					</label>
				</p>

				<p class="rosette-reviews-field">
					<label><?php esc_html_e( 'Review title (optional)', 'rosette-reviews' ); ?>
						<input type="text" name="rosette_reviews_title" maxlength="150" />
					</label>
				</p>

				<p class="rosette-reviews-field">
					<label for="<?php echo esc_attr( 'p' . (int) $rosette_reviews_pid . '-comment' ); ?>"><?php esc_html_e( 'Your review', 'rosette-reviews' ); ?> <span class="required">*</span></label>
						<?php
						$rosette_reviews_min = \RosetteReviews\Reviews\ReviewLength::min(
							array(
								'source'     => isset( $review_source ) ? (string) $review_source : 'magic_link',
								'product_id' => (int) $rosette_reviews_pid,
							)
						);
						?>
						<textarea id="<?php echo esc_attr( 'p' . (int) $rosette_reviews_pid . '-comment' ); ?>" name="comment" rows="5" required<?php \RosetteReviews\Reviews\ReviewLength::print_textarea_attrs( 'p' . (int) $rosette_reviews_pid . '-length', $rosette_reviews_min ); ?>></textarea>
						<?php echo wp_kses( \RosetteReviews\Reviews\ReviewLength::after_textarea( 'p' . (int) $rosette_reviews_pid . '-length', $rosette_reviews_min ), \RosetteReviews\Display\Html::allowed_html() ); ?>
				</p>

				<?php
				// One <form> per product: ids p{product}-f{field}-o{n} stay unique.
				if ( ! empty( $review_fields ) ) {
					echo wp_kses( \RosetteReviews\Forms\FieldRenderer::render( (array) $review_fields, 'p' . (int) $rosette_reviews_pid . '-' ), \RosetteReviews\Display\Html::allowed_html() );
				}
				?>

				<fieldset class="rosette-reviews-field rosette-reviews-field-recommend">
					<legend><?php esc_html_e( 'Would you recommend this product?', 'rosette-reviews' ); ?></legend>
					<label><input type="radio" name="rosette_reviews_recommend" value="yes" /> <?php esc_html_e( 'Yes', 'rosette-reviews' ); ?></label>
					<label><input type="radio" name="rosette_reviews_recommend" value="neutral" checked="checked" /> <?php esc_html_e( 'Neutral', 'rosette-reviews' ); ?></label>
					<label><input type="radio" name="rosette_reviews_recommend" value="no" /> <?php esc_html_e( 'No', 'rosette-reviews' ); ?></label>
				</fieldset>

				<?php if ( $settings->get( 'photo_uploads' ) ) : ?>
					<p class="rosette-reviews-field">
						<label><?php esc_html_e( 'Add photos (optional)', 'rosette-reviews' ); ?>
							<input type="file" name="rosette_reviews_photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple="multiple" />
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
				do_action( 'rosette_reviews_landing_form_fields', (int) $rosette_reviews_pid, $rosette_reviews_criteria );
				?>

				<p class="rosette-reviews-field rosette-reviews-field-consent">
					<label><input type="checkbox" name="rosette_reviews_consent" value="1" required /> <?php esc_html_e( 'I consent to my review being stored and published.', 'rosette-reviews' ); ?></label>
				</p>

				<p class="rosette-reviews-hp" aria-hidden="true" style="position:absolute;left:-9999px;">
					<input type="text" name="<?php echo esc_attr( AntiSpam::HONEYPOT ); ?>" tabindex="-1" autocomplete="off" />
				</p>

				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>" />
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $rosette_reviews_pid ); ?>" />
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>" />

				<div class="rosette-reviews-collect-actions">
					<button type="submit" class="rosette-reviews-collect-submit"><?php esc_html_e( 'Submit review', 'rosette-reviews' ); ?></button>
					<span class="rosette-reviews-form-message" role="status" aria-live="polite"></span>
				</div>
			</div>
		</form>
	<?php endforeach; ?>
</div>
