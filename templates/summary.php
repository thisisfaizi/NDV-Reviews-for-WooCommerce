<?php
/**
 * Review summary box.
 *
 * Override: copy to yourtheme/ndv-reviews/summary.php
 *
 * @var array<string,mixed> $summary    Summary data from Display\Summary.
 * @var bool                $filterable Optional. Render the distribution rows as star-filter buttons
 *                                      (only where a filterable list follows, e.g. the reviews tab).
 * @var string              $form_id    Optional. Id of the review form on this page; adds a
 *                                      "Write a review" control pointing at it.
 *
 * @package NdvReviews
 */

use NdvReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

if ( empty( $summary ) ) {
	return;
}

$ndv_reviews_total      = (int) $summary['count'];
$ndv_reviews_filterable = ! empty( $filterable );
$ndv_reviews_form_id    = ! empty( $form_id ) ? (string) $form_id : '';

if ( ! $ndv_reviews_total ) :
	?>
	<div class="ndv-reviews-summary ndv-reviews-summary-empty">
		<p class="ndv-reviews-summary-empty-text"><?php esc_html_e( 'No reviews yet.', 'ndv-reviews' ); ?></p>
		<?php if ( '' !== $ndv_reviews_form_id ) : ?>
			<a class="ndv-reviews-write-review" href="#<?php echo esc_attr( $ndv_reviews_form_id ); ?>" data-ndv-reviews-write-review><?php esc_html_e( 'Write the first review', 'ndv-reviews' ); ?></a>
		<?php endif; ?>
	</div>
	<?php
	return;
endif;
?>
<div class="ndv-reviews-summary">
	<h3 class="ndv-reviews-eyebrow ndv-reviews-summary-eyebrow"><?php esc_html_e( 'Customer reviews', 'ndv-reviews' ); ?></h3>
	<div class="ndv-reviews-summary-overall">
		<div class="ndv-reviews-summary-average"><?php echo esc_html( number_format_i18n( $summary['average'], 1 ) ); ?></div>
		<?php
		// Html::stars returns pre-escaped markup.
		echo wp_kses( Html::stars( $summary['average'] ), \NdvReviews\Display\Html::allowed_html() );
		?>
		<div class="ndv-reviews-summary-count">
			<?php
			/* translators: %s: number of reviews. */
			echo esc_html( sprintf( _n( 'Based on %s review', 'Based on %s reviews', $ndv_reviews_total, 'ndv-reviews' ), number_format_i18n( $ndv_reviews_total ) ) );
			?>
		</div>
		<?php if ( ! empty( $summary['verified'] ) ) : ?>
			<div class="ndv-reviews-summary-verified">
				<?php
				$ndv_reviews_verified = (int) $summary['verified'];
				/* translators: %s: number of reviews from verified buyers. */
				echo esc_html( sprintf( _n( '%s from a verified buyer', '%s from verified buyers', $ndv_reviews_verified, 'ndv-reviews' ), number_format_i18n( $ndv_reviews_verified ) ) );
				?>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $summary['recommend'] ) ) : ?>
			<div class="ndv-reviews-summary-recommend">
				<?php
				/* translators: %d: percentage of reviewers who recommend. */
				echo esc_html( sprintf( __( '%d%% would recommend', 'ndv-reviews' ), (int) $summary['recommend'] ) );
				?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $ndv_reviews_form_id ) : ?>
			<a class="ndv-reviews-write-review" href="#<?php echo esc_attr( $ndv_reviews_form_id ); ?>" data-ndv-reviews-write-review><?php esc_html_e( 'Write a review', 'ndv-reviews' ); ?></a>
		<?php endif; ?>
	</div>

	<div class="ndv-reviews-summary-bars"<?php echo $ndv_reviews_filterable ? ' role="group" aria-label="' . esc_attr__( 'Rating distribution. Select a row to show only those reviews.', 'ndv-reviews' ) . '"' : ''; ?>>
		<?php for ( $ndv_reviews_star = 5; $ndv_reviews_star >= 1; $ndv_reviews_star-- ) : ?>
			<?php
			$ndv_reviews_n     = isset( $summary['distribution'][ $ndv_reviews_star ] ) ? (int) $summary['distribution'][ $ndv_reviews_star ] : 0;
			$ndv_reviews_pct   = $ndv_reviews_total > 0 ? (int) round( ( $ndv_reviews_n / $ndv_reviews_total ) * 100 ) : 0;
			/* translators: %d: star count. */
			$ndv_reviews_label = sprintf( _n( '%d star', '%d stars', $ndv_reviews_star, 'ndv-reviews' ), $ndv_reviews_star );
			/* translators: 1: star label e.g. "5 stars", 2: review count, 3: percentage. */
			$ndv_reviews_aria  = sprintf( __( '%1$s: %2$s reviews, %3$s%%', 'ndv-reviews' ), $ndv_reviews_label, number_format_i18n( $ndv_reviews_n ), number_format_i18n( $ndv_reviews_pct ) );
			$ndv_reviews_tag   = ( $ndv_reviews_filterable && $ndv_reviews_n > 0 ) ? 'button' : 'div';
			?>
			<<?php echo esc_html( $ndv_reviews_tag ); ?> class="ndv-reviews-bar-row"<?php echo 'button' === $ndv_reviews_tag ? ' type="button" data-filter="star" data-value="' . esc_attr( $ndv_reviews_star ) . '" aria-pressed="false" aria-label="' . esc_attr( $ndv_reviews_aria ) . '"' : ''; ?> title="<?php echo esc_attr( $ndv_reviews_aria ); ?>">
				<span class="ndv-reviews-bar-label"><?php echo esc_html( $ndv_reviews_label ); ?></span>
				<span class="ndv-reviews-bar-track" aria-hidden="true"><span class="ndv-reviews-bar-fill" style="width:<?php echo esc_attr( $ndv_reviews_pct ); ?>%"></span></span>
				<span class="ndv-reviews-bar-count"><?php echo esc_html( number_format_i18n( $ndv_reviews_pct ) ); ?>%</span>
			</<?php echo esc_html( $ndv_reviews_tag ); ?>>
		<?php endfor; ?>
	</div>

	<?php if ( ! empty( $summary['criteria'] ) ) : ?>
		<div class="ndv-reviews-summary-criteria">
			<h4><?php esc_html_e( 'Rating breakdown', 'ndv-reviews' ); ?></h4>
			<?php foreach ( $summary['criteria'] as $ndv_reviews_criterion ) : ?>
				<div class="ndv-reviews-criterion-row">
					<span class="ndv-reviews-criterion-name"><?php echo esc_html( $ndv_reviews_criterion['name'] ); ?></span>
					<span class="ndv-reviews-bar-track" aria-hidden="true"><span class="ndv-reviews-bar-fill" style="width:<?php echo esc_attr( ( $ndv_reviews_criterion['average'] / 5 ) * 100 ); ?>%"></span></span>
					<?php /* translators: %s: average score out of 5. */ ?>
					<span class="ndv-reviews-criterion-score" aria-label="<?php echo esc_attr( sprintf( __( '%s out of 5', 'ndv-reviews' ), number_format_i18n( $ndv_reviews_criterion['average'], 1 ) ) ); ?>"><?php echo esc_html( number_format_i18n( $ndv_reviews_criterion['average'], 1 ) ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
