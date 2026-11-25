<?php
/**
 * Edit form for a customer's own review (RR-15; RR-22 reuses it).
 *
 * Override: copy to yourtheme/ndv-reviews/review-edit-form.php. Keep the
 * field names, the nonce and the action `ndv_reviews_review_edit_form_fields`.
 *
 * @var int                              $review_id  Review.
 * @var int                              $product_id Product the review is on.
 * @var array<string,mixed>              $values     Prefill (pending revision, else live): content, title,
 *                                                   criteria, rating, answers, remove_media, pending.
 * @var array<int,object>                $criteria   Criteria it can be scored on ([] for a plain rating).
 * @var bool                             $plain      One overall rating instead of criteria.
 * @var array<int,array<string,mixed>>   $media      Current photos/videos (id, url, thumb, type).
 * @var array<int,array<string,mixed>>   $questions  Active review questions.
 * @var string                           $action     Form action URL.
 * @var string                           $cancel_url Cancel link.
 * @var string                           $nonce      Nonce action.
 * @var string                           $save_field Name of the submit field.
 *
 * @package NdvReviews
 */

use NdvReviews\Forms\AntiSpam;
use NdvReviews\Forms\FieldRenderer;
use NdvReviews\Reviews\ReviewLength;

defined( 'ABSPATH' ) || exit;

$ndv_reviews_p        = 'ndv-reviews-edit-' . (int) $review_id;
$ndv_reviews_min      = ReviewLength::min(
	array(
		'source'     => (string) get_comment_meta( (int) $review_id, '_ndv_reviews_source', true ),
		'product_id' => (int) $product_id,
	)
);
$ndv_reviews_star_set = static function ( $name, $legend, $current, $id_base ) {
	?>
	<fieldset class="ndv-reviews-criterion">
		<legend class="ndv-reviews-criterion-label"><?php echo esc_html( $legend ); ?></legend>
		<div class="ndv-reviews-stars">
			<?php for ( $ndv_reviews_star = 5; $ndv_reviews_star >= 1; $ndv_reviews_star-- ) : ?>
				<?php $ndv_reviews_fid = $id_base . '-s' . $ndv_reviews_star; ?>
				<input class="ndv-reviews-star-input" type="radio" id="<?php echo esc_attr( $ndv_reviews_fid ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $ndv_reviews_star ); ?>" <?php checked( (int) round( (float) $current ), $ndv_reviews_star ); ?> />
				<label class="ndv-reviews-star-label" for="<?php echo esc_attr( $ndv_reviews_fid ); ?>">
					<span class="screen-reader-text">
						<?php
						/* translators: %d: number of stars. */
						echo esc_html( sprintf( _n( '%d star', '%d stars', $ndv_reviews_star, 'ndv-reviews' ), $ndv_reviews_star ) );
						?>
					</span>
				</label>
			<?php endfor; ?>
		</div>
	</fieldset>
	<?php
};
?>
<form class="ndv-reviews-edit-form ndv-reviews-fields" method="post" action="<?php echo esc_url( $action ); ?>">
	<?php wp_nonce_field( $nonce ); ?>
	<input type="hidden" name="review_id" value="<?php echo esc_attr( (string) (int) $review_id ); ?>" />
	<?php if ( ! empty( $values['pending'] ) ) : ?>
		<p class="ndv-reviews-edit-note"><?php esc_html_e( 'You\'re changing the edit that is waiting for approval.', 'ndv-reviews' ); ?></p>
	<?php endif; ?>

	<div class="ndv-reviews-criteria-group">
		<?php if ( $plain ) : ?>
			<?php $ndv_reviews_star_set( 'ndv_reviews_rating', __( 'Your rating', 'ndv-reviews' ), (int) $values['rating'], $ndv_reviews_p . '-rating' ); ?>
		<?php else : ?>
			<?php foreach ( $criteria as $ndv_reviews_cid => $ndv_reviews_criterion ) : ?>
				<?php $ndv_reviews_star_set( 'ndv_reviews_criteria[' . (int) $ndv_reviews_cid . ']', (string) $ndv_reviews_criterion->name, isset( $values['criteria'][ $ndv_reviews_cid ] ) ? (float) $values['criteria'][ $ndv_reviews_cid ] : 0, $ndv_reviews_p . '-c' . (int) $ndv_reviews_cid ); ?>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<p class="ndv-reviews-field">
		<label for="<?php echo esc_attr( $ndv_reviews_p . '-title' ); ?>"><?php esc_html_e( 'Review title (optional)', 'ndv-reviews' ); ?></label>
		<input id="<?php echo esc_attr( $ndv_reviews_p . '-title' ); ?>" name="ndv_reviews_title" type="text" maxlength="150" value="<?php echo esc_attr( (string) $values['title'] ); ?>" />
	</p>

	<p class="ndv-reviews-field">
		<label for="<?php echo esc_attr( $ndv_reviews_p . '-content' ); ?>"><?php esc_html_e( 'Your review', 'ndv-reviews' ); ?> <span class="required">*</span></label>
		<textarea id="<?php echo esc_attr( $ndv_reviews_p . '-content' ); ?>" name="ndv_reviews_content" rows="6" required<?php ReviewLength::print_textarea_attrs( $ndv_reviews_p . '-length', $ndv_reviews_min ); ?>><?php echo esc_textarea( (string) $values['content'] ); ?></textarea>
		<?php echo wp_kses( ReviewLength::after_textarea( $ndv_reviews_p . '-length', $ndv_reviews_min ), \NdvReviews\Display\Html::allowed_html() ); ?>
	</p>

	<?php echo wp_kses( FieldRenderer::render( $questions, $ndv_reviews_p . '-', (array) $values['answers'] ), \NdvReviews\Display\Html::allowed_html() ); ?>

	<?php if ( ! empty( $media ) ) : ?>
		<fieldset class="ndv-reviews-field ndv-reviews-edit-media">
			<legend><?php esc_html_e( 'Your photos', 'ndv-reviews' ); ?></legend>
			<?php foreach ( $media as $ndv_reviews_i => $ndv_reviews_m ) : ?>
				<?php $ndv_reviews_mid = $ndv_reviews_p . '-m' . (int) $ndv_reviews_m['id']; ?>
				<span class="ndv-reviews-edit-photo">
					<?php if ( 'image' === $ndv_reviews_m['type'] && '' !== (string) $ndv_reviews_m['thumb'] ) : ?>
						<img src="<?php echo esc_url( $ndv_reviews_m['thumb'] ); ?>" alt="" width="72" height="72" />
					<?php endif; ?>
					<input type="checkbox" id="<?php echo esc_attr( $ndv_reviews_mid ); ?>" name="ndv_reviews_remove_media[]" value="<?php echo esc_attr( (string) (int) $ndv_reviews_m['id'] ); ?>" <?php checked( in_array( (int) $ndv_reviews_m['id'], array_map( 'intval', (array) $values['remove_media'] ), true ) ); ?> />
					<label for="<?php echo esc_attr( $ndv_reviews_mid ); ?>">
						<?php
						echo esc_html(
							'image' === $ndv_reviews_m['type']
								/* translators: %d: photo number. */
								? sprintf( __( 'Remove photo %d', 'ndv-reviews' ), (int) $ndv_reviews_i + 1 )
								/* translators: %d: video number. */
								: sprintf( __( 'Remove video %d', 'ndv-reviews' ), (int) $ndv_reviews_i + 1 )
						);
						?>
					</label>
				</span>
			<?php endforeach; ?>
		</fieldset>
	<?php endif; ?>

	<?php
	/**
	 * Fires inside the customer edit form, before the buttons.
	 *
	 * @param array<string,mixed> $review review_id, product_id and the prefill values.
	 */
	do_action(
		'ndv_reviews_review_edit_form_fields',
		array(
			'review_id'  => (int) $review_id,
			'product_id' => (int) $product_id,
			'values'     => $values,
		)
	);
	?>

	<p class="ndv-reviews-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;">
		<label for="<?php echo esc_attr( $ndv_reviews_p . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'ndv-reviews' ); ?></label>
		<input type="text" id="<?php echo esc_attr( $ndv_reviews_p . '-hp' ); ?>" name="<?php echo esc_attr( AntiSpam::HONEYPOT ); ?>" tabindex="-1" autocomplete="off" />
	</p>

	<p class="ndv-reviews-edit-actions">
		<button type="submit" class="button" name="<?php echo esc_attr( $save_field ); ?>" value="1"><?php esc_html_e( 'Save changes', 'ndv-reviews' ); ?></button>
		<a class="ndv-reviews-edit-cancel" href="<?php echo esc_url( $cancel_url ); ?>"><?php esc_html_e( 'Cancel', 'ndv-reviews' ); ?></a>
	</p>
</form>
