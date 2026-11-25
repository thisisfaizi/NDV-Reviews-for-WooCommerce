<?php
/**
 * Edit form for a customer's own review (RR-15; RR-22 reuses it).
 *
 * Override: copy to yourtheme/rosette-reviews/review-edit-form.php. Keep the
 * field names, the nonce and the action `rosette_reviews_review_edit_form_fields`.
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
 * @package RosetteReviews
 */

use RosetteReviews\Forms\AntiSpam;
use RosetteReviews\Forms\FieldRenderer;
use RosetteReviews\Reviews\ReviewLength;

defined( 'ABSPATH' ) || exit;

$rosette_reviews_p        = 'rosette-reviews-edit-' . (int) $review_id;
$rosette_reviews_min      = ReviewLength::min(
	array(
		'source'     => (string) get_comment_meta( (int) $review_id, '_rosette_reviews_source', true ),
		'product_id' => (int) $product_id,
	)
);
$rosette_reviews_star_set = static function ( $name, $legend, $current, $id_base ) {
	?>
	<fieldset class="rosette-reviews-criterion">
		<legend class="rosette-reviews-criterion-label"><?php echo esc_html( $legend ); ?></legend>
		<div class="rosette-reviews-stars">
			<?php for ( $rosette_reviews_star = 5; $rosette_reviews_star >= 1; $rosette_reviews_star-- ) : ?>
				<?php $rosette_reviews_fid = $id_base . '-s' . $rosette_reviews_star; ?>
				<input class="rosette-reviews-star-input" type="radio" id="<?php echo esc_attr( $rosette_reviews_fid ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $rosette_reviews_star ); ?>" <?php checked( (int) round( (float) $current ), $rosette_reviews_star ); ?> />
				<label class="rosette-reviews-star-label" for="<?php echo esc_attr( $rosette_reviews_fid ); ?>">
					<span class="screen-reader-text">
						<?php
						/* translators: %d: number of stars. */
						echo esc_html( sprintf( _n( '%d star', '%d stars', $rosette_reviews_star, 'rosette-reviews' ), $rosette_reviews_star ) );
						?>
					</span>
				</label>
			<?php endfor; ?>
		</div>
	</fieldset>
	<?php
};
?>
<form class="rosette-reviews-edit-form rosette-reviews-fields" method="post" action="<?php echo esc_url( $action ); ?>">
	<?php wp_nonce_field( $nonce ); ?>
	<input type="hidden" name="review_id" value="<?php echo esc_attr( (string) (int) $review_id ); ?>" />
	<?php if ( ! empty( $values['pending'] ) ) : ?>
		<p class="rosette-reviews-edit-note"><?php esc_html_e( 'You\'re changing the edit that is waiting for approval.', 'rosette-reviews' ); ?></p>
	<?php endif; ?>

	<div class="rosette-reviews-criteria-group">
		<?php if ( $plain ) : ?>
			<?php $rosette_reviews_star_set( 'rosette_reviews_rating', __( 'Your rating', 'rosette-reviews' ), (int) $values['rating'], $rosette_reviews_p . '-rating' ); ?>
		<?php else : ?>
			<?php foreach ( $criteria as $rosette_reviews_cid => $rosette_reviews_criterion ) : ?>
				<?php $rosette_reviews_star_set( 'rosette_reviews_criteria[' . (int) $rosette_reviews_cid . ']', (string) $rosette_reviews_criterion->name, isset( $values['criteria'][ $rosette_reviews_cid ] ) ? (float) $values['criteria'][ $rosette_reviews_cid ] : 0, $rosette_reviews_p . '-c' . (int) $rosette_reviews_cid ); ?>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<p class="rosette-reviews-field">
		<label for="<?php echo esc_attr( $rosette_reviews_p . '-title' ); ?>"><?php esc_html_e( 'Review title (optional)', 'rosette-reviews' ); ?></label>
		<input id="<?php echo esc_attr( $rosette_reviews_p . '-title' ); ?>" name="rosette_reviews_title" type="text" maxlength="150" value="<?php echo esc_attr( (string) $values['title'] ); ?>" />
	</p>

	<p class="rosette-reviews-field">
		<label for="<?php echo esc_attr( $rosette_reviews_p . '-content' ); ?>"><?php esc_html_e( 'Your review', 'rosette-reviews' ); ?> <span class="required">*</span></label>
		<textarea id="<?php echo esc_attr( $rosette_reviews_p . '-content' ); ?>" name="rosette_reviews_content" rows="6" required<?php ReviewLength::print_textarea_attrs( $rosette_reviews_p . '-length', $rosette_reviews_min ); ?>><?php echo esc_textarea( (string) $values['content'] ); ?></textarea>
		<?php echo wp_kses( ReviewLength::after_textarea( $rosette_reviews_p . '-length', $rosette_reviews_min ), \RosetteReviews\Display\Html::allowed_html() ); ?>
	</p>

	<?php echo wp_kses( FieldRenderer::render( $questions, $rosette_reviews_p . '-', (array) $values['answers'] ), \RosetteReviews\Display\Html::allowed_html() ); ?>

	<?php if ( ! empty( $media ) ) : ?>
		<fieldset class="rosette-reviews-field rosette-reviews-edit-media">
			<legend><?php esc_html_e( 'Your photos', 'rosette-reviews' ); ?></legend>
			<?php foreach ( $media as $rosette_reviews_i => $rosette_reviews_m ) : ?>
				<?php $rosette_reviews_mid = $rosette_reviews_p . '-m' . (int) $rosette_reviews_m['id']; ?>
				<span class="rosette-reviews-edit-photo">
					<?php if ( 'image' === $rosette_reviews_m['type'] && '' !== (string) $rosette_reviews_m['thumb'] ) : ?>
						<img src="<?php echo esc_url( $rosette_reviews_m['thumb'] ); ?>" alt="" width="72" height="72" />
					<?php endif; ?>
					<input type="checkbox" id="<?php echo esc_attr( $rosette_reviews_mid ); ?>" name="rosette_reviews_remove_media[]" value="<?php echo esc_attr( (string) (int) $rosette_reviews_m['id'] ); ?>" <?php checked( in_array( (int) $rosette_reviews_m['id'], array_map( 'intval', (array) $values['remove_media'] ), true ) ); ?> />
					<label for="<?php echo esc_attr( $rosette_reviews_mid ); ?>">
						<?php
						echo esc_html(
							'image' === $rosette_reviews_m['type']
								/* translators: %d: photo number. */
								? sprintf( __( 'Remove photo %d', 'rosette-reviews' ), (int) $rosette_reviews_i + 1 )
								/* translators: %d: video number. */
								: sprintf( __( 'Remove video %d', 'rosette-reviews' ), (int) $rosette_reviews_i + 1 )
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
		'rosette_reviews_review_edit_form_fields',
		array(
			'review_id'  => (int) $review_id,
			'product_id' => (int) $product_id,
			'values'     => $values,
		)
	);
	?>

	<p class="rosette-reviews-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;">
		<label for="<?php echo esc_attr( $rosette_reviews_p . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'rosette-reviews' ); ?></label>
		<input type="text" id="<?php echo esc_attr( $rosette_reviews_p . '-hp' ); ?>" name="<?php echo esc_attr( AntiSpam::HONEYPOT ); ?>" tabindex="-1" autocomplete="off" />
	</p>

	<p class="rosette-reviews-edit-actions">
		<button type="submit" class="button" name="<?php echo esc_attr( $save_field ); ?>" value="1"><?php esc_html_e( 'Save changes', 'rosette-reviews' ); ?></button>
		<a class="rosette-reviews-edit-cancel" href="<?php echo esc_url( $cancel_url ); ?>"><?php esc_html_e( 'Cancel', 'rosette-reviews' ); ?></a>
	</p>
</form>
