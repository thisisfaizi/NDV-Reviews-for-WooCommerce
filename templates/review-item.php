<?php
/**
 * A single review item.
 *
 * Override: copy to yourtheme/ndv-reviews/review-item.php
 *
 * Overrides should keep these hooks so features keep working (RR-00 F5):
 * - action ndv_reviews_review_author_badges (disclosure pills render here)
 * - action ndv_reviews_review_meta_after
 * - filter ndv_reviews_review_title_html
 * - filter ndv_reviews_review_body_html
 * - action ndv_reviews_review_body_after
 * - action ndv_reviews_review_foot_end
 * - action ndv_reviews_review_item_after
 *
 * @var array<string,mixed> $review     Review view-model from ReviewQuery.
 * @var string              $vote_nonce Nonce for the helpful-vote action.
 *
 * @package NdvReviews
 */

use NdvReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

if ( empty( $review ) ) {
	return;
}
?>
<li class="ndv-reviews-review" id="ndv-reviews-review-<?php echo esc_attr( $review['id'] ); ?>">
	<div class="ndv-reviews-review-head">
		<?php echo wp_kses( Html::avatar( $review['author'] ), \NdvReviews\Display\Html::allowed_html() ); ?>
		<div class="ndv-reviews-review-byline">
			<div class="ndv-reviews-review-author">
				<span class="ndv-reviews-review-name"><?php echo esc_html( $review['author'] ); ?></span>
				<?php
				/**
				 * Filter: show/hide the "Verified Buyer" badge.
				 * Default: true when the review has _ndv_reviews_verified = 1.
				 * Add-ons hook this to respect their own card settings.
				 *
				 * @param bool                $show   Whether to show the badge.
				 * @param array<string,mixed> $review Review view-model.
				 */
				if ( apply_filters( 'ndv_reviews_show_verified_badge', ! empty( $review['verified'] ), $review ) ) :
					/**
					 * Filter the verified badge text (also used on marquee cards).
					 *
					 * @param string              $text   Default "Verified buyer".
					 * @param array<string,mixed> $review Review view-model (may be empty).
					 */
					$ndv_reviews_verified_text = (string) apply_filters( 'ndv_reviews_verified_badge_text', __( 'Verified buyer', 'ndv-reviews' ), $review );
					?>
					<span class="ndv-reviews-verified-badge"><?php echo esc_html( $ndv_reviews_verified_text ); ?></span>
				<?php endif; ?>
				<?php
				/**
				 * Fires inside the author line, after the verified badge — for
				 * small inline badges (e.g. a "Top reviewer" badge).
				 *
				 * @param array<string,mixed> $review Review view-model.
				 */
				do_action( 'ndv_reviews_review_author_badges', $review );
				?>
			</div>
			<div class="ndv-reviews-review-meta">
				<?php
				/**
				 * Filter: show/hide the overall star rating in the card header.
				 *
				 * @param bool                $show   Default true.
				 * @param array<string,mixed> $review Review view-model.
				 */
				if ( apply_filters( 'ndv_reviews_show_overall_stars', true, $review ) ) :
					echo wp_kses( Html::stars( $review['overall'] ? $review['overall'] : $review['rating'] ), \NdvReviews\Display\Html::allowed_html() );
				endif;

				/**
				 * Filter: show/hide the review date.
				 *
				 * @param bool                $show   Default true.
				 * @param array<string,mixed> $review Review view-model.
				 */
				if ( apply_filters( 'ndv_reviews_show_review_date', true, $review ) ) :
					?>
					<time class="ndv-reviews-review-date" datetime="<?php echo esc_attr( mysql2date( 'c', $review['date'], false ) ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $review['date'] ) ); ?></time>
				<?php endif; ?>
				<?php
				/**
				 * Fires at the end of the meta line, after the date (for example "Edited").
				 *
				 * @param array<string,mixed> $review Review view-model.
				 */
				do_action( 'ndv_reviews_review_meta_after', $review );
				?>
			</div>
		</div>
	</div>

	<?php
	if ( ! empty( $review['title'] ) ) :
		/**
		 * Filter the escaped review title HTML (for example search highlighting).
		 * The result is passed through wp_kses_post().
		 *
		 * @param string              $html   Escaped title.
		 * @param array<string,mixed> $review Review view-model.
		 */
		$ndv_reviews_title_html = (string) apply_filters( 'ndv_reviews_review_title_html', esc_html( $review['title'] ), $review );
		?>
		<h4 class="ndv-reviews-review-title"><?php echo wp_kses_post( $ndv_reviews_title_html ); ?></h4>
	<?php endif; ?>

	<?php
	/**
	 * Filter the sanitized review body HTML (for example search highlighting).
	 * The result is passed through wp_kses_post().
	 *
	 * @param string              $html   Body HTML.
	 * @param array<string,mixed> $review Review view-model.
	 */
	$ndv_reviews_body_html = (string) apply_filters( 'ndv_reviews_review_body_html', wp_kses_post( wpautop( $review['content'] ) ), $review );
	?>
	<div class="ndv-reviews-review-body"><?php echo wp_kses_post( $ndv_reviews_body_html ); ?></div>

	<?php
	/**
	 * Fires after the review body, before the criteria list.
	 *
	 * @param array<string,mixed> $review Review view-model.
	 */
	do_action( 'ndv_reviews_review_body_after', $review );
	?>

	<?php
	/**
	 * Filter: show/hide the criteria pill list (Quality / Value / Service etc.).
	 *
	 * @param bool                $show   Default: true when criteria data exists.
	 * @param array<string,mixed> $review Review view-model.
	 */
	if ( apply_filters( 'ndv_reviews_show_criteria', ! empty( $review['criteria'] ), $review ) ) :
	?>
		<ul class="ndv-reviews-review-criteria">
			<?php foreach ( $review['criteria'] as $ndv_reviews_c ) : ?>
				<li class="ndv-reviews-review-criterion">
					<span class="ndv-reviews-criterion-name"><?php echo esc_html( $ndv_reviews_c['name'] ); ?></span>
					<?php echo wp_kses( Html::stars( $ndv_reviews_c['rating'] ), \NdvReviews\Display\Html::allowed_html() ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $review['media'] ) ) : ?>
		<div class="ndv-reviews-review-media">
			<?php foreach ( $review['media'] as $ndv_reviews_m ) : ?>
				<a class="ndv-reviews-review-photo" href="<?php echo esc_url( $ndv_reviews_m['url'] ); ?>" target="_blank" rel="noopener" data-elementor-open-lightbox="no">
					<img src="<?php echo esc_url( $ndv_reviews_m['thumb'] ); ?>" alt="<?php esc_attr_e( 'Customer photo', 'ndv-reviews' ); ?>" loading="lazy" />
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="ndv-reviews-review-foot">
		<?php
		/**
		 * Filter: show/hide the "Recommends / Does not recommend" badge.
		 *
		 * @param bool                $show   Default: true when recommend value is 'yes' or 'no'.
		 * @param array<string,mixed> $review Review view-model.
		 */
		$ndv_reviews_has_recommend = in_array( $review['recommend'] ?? '', array( 'yes', 'no' ), true );
		if ( apply_filters( 'ndv_reviews_show_recommend', $ndv_reviews_has_recommend, $review ) ) :
			if ( 'yes' === $review['recommend'] ) :
		?>
				<span class="ndv-reviews-recommend ndv-reviews-recommend-yes"><?php esc_html_e( 'Recommends this product', 'ndv-reviews' ); ?></span>
			<?php elseif ( 'no' === $review['recommend'] ) : ?>
				<span class="ndv-reviews-recommend ndv-reviews-recommend-no"><?php esc_html_e( 'Does not recommend', 'ndv-reviews' ); ?></span>
		<?php
			endif;
		endif;

		/**
		 * Filter: show/hide the "Helpful" vote button.
		 *
		 * @param bool                $show   Default true.
		 * @param array<string,mixed> $review Review view-model.
		 */
		if ( apply_filters( 'ndv_reviews_show_helpful_button', true, $review ) ) :
		?>
			<button type="button" class="ndv-reviews-helpful" data-comment-id="<?php echo esc_attr( $review['id'] ); ?>" data-nonce="<?php echo esc_attr( $vote_nonce ); ?>">
				<svg class="ndv-reviews-helpful-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 10v11H3V10h4z"/><path d="M7 10l4-8a3 3 0 0 1 3 3v4h5.5a2 2 0 0 1 2 2.3l-1.4 8A2 2 0 0 1 18.1 21H7"/></svg>
				<?php esc_html_e( 'Helpful', 'ndv-reviews' ); ?>
				<span class="ndv-reviews-helpful-count">(<?php echo esc_html( number_format_i18n( $review['helpful_up'] ) ); ?>)</span>
			</button>
		<?php endif; ?>
		<?php
		/**
		 * Fires at the end of the review footer (for example a "Report" link).
		 *
		 * @param array<string,mixed> $review Review view-model.
		 */
		do_action( 'ndv_reviews_review_foot_end', $review );
		?>
	</div>

	<?php
	/**
	 * Fires after a review item's content (add-ons render video, replies, etc.).
	 *
	 * @param array<string,mixed> $review Review view-model.
	 */
	do_action( 'ndv_reviews_review_item_after', $review );
	?>
</li>
