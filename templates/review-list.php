<?php
/**
 * Review list + pagination (also used as the AJAX fragment).
 *
 * Override: copy to yourtheme/rosette-reviews/review-list.php
 *
 * @var array<string,mixed> $result     Paginated result from ReviewQuery.
 * @var string              $vote_nonce Helpful-vote nonce.
 * @var bool                $filtered   Optional. True when filters produced the result.
 *
 * @package RosetteReviews
 */

use RosetteReviews\Support\View;

defined( 'ABSPATH' ) || exit;

if ( empty( $result['items'] ) ) {
	// "Filtered" = the shopper narrowed the list (AJAX); otherwise there are
	// simply no reviews. $filtered is optional so theme overrides keep working.
	if ( ! empty( $filtered ) ) {
		echo '<p class="rosette-reviews-no-reviews">' . esc_html__( 'No reviews match these filters.', 'rosette-reviews' ) . '</p>';
	} else {
		echo '<p class="rosette-reviews-no-reviews">' . esc_html__( 'No reviews yet.', 'rosette-reviews' ) . '</p>';
	}
	return;
}
?>
<ol class="rosette-reviews-review-list">
	<?php
	foreach ( $result['items'] as $rosette_reviews_review ) {
		$rosette_reviews_item_html = View::render(
			'review-item.php',
			array(
				'review'     => $rosette_reviews_review,
				'vote_nonce' => $vote_nonce,
			)
		);
		echo wp_kses( $rosette_reviews_item_html, \RosetteReviews\Display\Html::allowed_html() );
	}
	?>
</ol>

<?php if ( ! empty( $result['pages'] ) && $result['pages'] > 1 ) : ?>
	<?php
	// Windowed pager: always show first/last, a run around the current page, and
	// "…" for gaps — avoids rendering one <button> per page (e.g. 50 buttons for
	// a 50-page product).
	$rosette_reviews_total   = (int) $result['pages'];
	$rosette_reviews_current = (int) $result['page'];
	$rosette_reviews_around  = 2; // pages shown on each side of the current page.

	$rosette_reviews_pages_to_show = array( 1, $rosette_reviews_total );
	for ( $rosette_reviews_p = max( 1, $rosette_reviews_current - $rosette_reviews_around ); $rosette_reviews_p <= min( $rosette_reviews_total, $rosette_reviews_current + $rosette_reviews_around ); $rosette_reviews_p++ ) {
		$rosette_reviews_pages_to_show[] = $rosette_reviews_p;
	}
	$rosette_reviews_pages_to_show = array_values( array_unique( $rosette_reviews_pages_to_show ) );
	sort( $rosette_reviews_pages_to_show, SORT_NUMERIC );
	?>
	<nav class="rosette-reviews-pagination" aria-label="<?php esc_attr_e( 'Reviews pages', 'rosette-reviews' ); ?>">
		<?php if ( $rosette_reviews_current > 1 ) : ?>
			<button type="button" class="rosette-reviews-page rosette-reviews-page-prev" data-page="<?php echo esc_attr( $rosette_reviews_current - 1 ); ?>">
				<?php esc_html_e( 'Prev', 'rosette-reviews' ); ?>
			</button>
		<?php endif; ?>
		<?php
		$rosette_reviews_prev_shown = 0;
		foreach ( $rosette_reviews_pages_to_show as $rosette_reviews_p ) :
			if ( $rosette_reviews_prev_shown && $rosette_reviews_p - $rosette_reviews_prev_shown > 1 ) :
				?>
				<span class="rosette-reviews-page-ellipsis" aria-hidden="true">&hellip;</span>
				<?php
			endif;
			$rosette_reviews_prev_shown = $rosette_reviews_p;
			?>
			<button type="button" class="rosette-reviews-page<?php echo $rosette_reviews_current === $rosette_reviews_p ? ' is-current' : ''; ?>" data-page="<?php echo esc_attr( $rosette_reviews_p ); ?>"<?php echo $rosette_reviews_current === $rosette_reviews_p ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( number_format_i18n( $rosette_reviews_p ) ); ?>
			</button>
		<?php endforeach; ?>
		<?php if ( $rosette_reviews_current < $rosette_reviews_total ) : ?>
			<button type="button" class="rosette-reviews-page rosette-reviews-page-next" data-page="<?php echo esc_attr( $rosette_reviews_current + 1 ); ?>">
				<?php esc_html_e( 'Next', 'rosette-reviews' ); ?>
			</button>
		<?php endif; ?>
	</nav>
<?php endif; ?>
