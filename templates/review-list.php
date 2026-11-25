<?php
/**
 * Review list + pagination (also used as the AJAX fragment).
 *
 * Override: copy to yourtheme/ndv-reviews/review-list.php
 *
 * @var array<string,mixed> $result     Paginated result from ReviewQuery.
 * @var string              $vote_nonce Helpful-vote nonce.
 * @var bool                $filtered   Optional. True when filters produced the result.
 *
 * @package NdvReviews
 */

use NdvReviews\Support\View;

defined( 'ABSPATH' ) || exit;

if ( empty( $result['items'] ) ) {
	// "Filtered" = the shopper narrowed the list (AJAX); otherwise there are
	// simply no reviews. $filtered is optional so theme overrides keep working.
	if ( ! empty( $filtered ) ) {
		echo '<p class="ndv-reviews-no-reviews">' . esc_html__( 'No reviews match these filters.', 'ndv-reviews' ) . '</p>';
	} else {
		echo '<p class="ndv-reviews-no-reviews">' . esc_html__( 'No reviews yet.', 'ndv-reviews' ) . '</p>';
	}
	return;
}
?>
<ol class="ndv-reviews-review-list">
	<?php
	foreach ( $result['items'] as $ndv_reviews_review ) {
		$ndv_reviews_item_html = View::render(
			'review-item.php',
			array(
				'review'     => $ndv_reviews_review,
				'vote_nonce' => $vote_nonce,
			)
		);
		echo wp_kses( $ndv_reviews_item_html, \NdvReviews\Display\Html::allowed_html() );
	}
	?>
</ol>

<?php if ( ! empty( $result['pages'] ) && $result['pages'] > 1 ) : ?>
	<?php
	// Windowed pager: always show first/last, a run around the current page, and
	// "…" for gaps — avoids rendering one <button> per page (e.g. 50 buttons for
	// a 50-page product).
	$ndv_reviews_total   = (int) $result['pages'];
	$ndv_reviews_current = (int) $result['page'];
	$ndv_reviews_around  = 2; // pages shown on each side of the current page.

	$ndv_reviews_pages_to_show = array( 1, $ndv_reviews_total );
	for ( $ndv_reviews_p = max( 1, $ndv_reviews_current - $ndv_reviews_around ); $ndv_reviews_p <= min( $ndv_reviews_total, $ndv_reviews_current + $ndv_reviews_around ); $ndv_reviews_p++ ) {
		$ndv_reviews_pages_to_show[] = $ndv_reviews_p;
	}
	$ndv_reviews_pages_to_show = array_values( array_unique( $ndv_reviews_pages_to_show ) );
	sort( $ndv_reviews_pages_to_show, SORT_NUMERIC );
	?>
	<nav class="ndv-reviews-pagination" aria-label="<?php esc_attr_e( 'Reviews pages', 'ndv-reviews' ); ?>">
		<?php if ( $ndv_reviews_current > 1 ) : ?>
			<button type="button" class="ndv-reviews-page ndv-reviews-page-prev" data-page="<?php echo esc_attr( $ndv_reviews_current - 1 ); ?>">
				<?php esc_html_e( 'Prev', 'ndv-reviews' ); ?>
			</button>
		<?php endif; ?>
		<?php
		$ndv_reviews_prev_shown = 0;
		foreach ( $ndv_reviews_pages_to_show as $ndv_reviews_p ) :
			if ( $ndv_reviews_prev_shown && $ndv_reviews_p - $ndv_reviews_prev_shown > 1 ) :
				?>
				<span class="ndv-reviews-page-ellipsis" aria-hidden="true">&hellip;</span>
				<?php
			endif;
			$ndv_reviews_prev_shown = $ndv_reviews_p;
			?>
			<button type="button" class="ndv-reviews-page<?php echo $ndv_reviews_current === $ndv_reviews_p ? ' is-current' : ''; ?>" data-page="<?php echo esc_attr( $ndv_reviews_p ); ?>"<?php echo $ndv_reviews_current === $ndv_reviews_p ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( number_format_i18n( $ndv_reviews_p ) ); ?>
			</button>
		<?php endforeach; ?>
		<?php if ( $ndv_reviews_current < $ndv_reviews_total ) : ?>
			<button type="button" class="ndv-reviews-page ndv-reviews-page-next" data-page="<?php echo esc_attr( $ndv_reviews_current + 1 ); ?>">
				<?php esc_html_e( 'Next', 'ndv-reviews' ); ?>
			</button>
		<?php endif; ?>
	</nav>
<?php endif; ?>
