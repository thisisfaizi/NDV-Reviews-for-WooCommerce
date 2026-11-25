<?php
/**
 * Review summary box.
 *
 * Override: copy to yourtheme/rosette-reviews/summary.php
 *
 * @var array<string,mixed> $summary    Summary data from Display\Summary.
 * @var bool                $filterable Optional. Render the distribution rows as star-filter buttons
 *                                      (only where a filterable list follows, e.g. the reviews tab).
 * @var string              $form_id    Optional. Id of the review form on this page; adds a
 *                                      "Write a review" control pointing at it.
 *
 * @package RosetteReviews
 */

use RosetteReviews\Display\Html;

defined( 'ABSPATH' ) || exit;

if ( empty( $summary ) ) {
	return;
}

$rosette_reviews_total      = (int) $summary['count'];
$rosette_reviews_filterable = ! empty( $filterable );
$rosette_reviews_form_id    = ! empty( $form_id ) ? (string) $form_id : '';

if ( ! $rosette_reviews_total ) :
	?>
	<div class="rosette-reviews-summary rosette-reviews-summary-empty">
		<p class="rosette-reviews-summary-empty-text"><?php esc_html_e( 'No reviews yet.', 'rosette-reviews' ); ?></p>
		<?php if ( '' !== $rosette_reviews_form_id ) : ?>
			<a class="rosette-reviews-write-review" href="#<?php echo esc_attr( $rosette_reviews_form_id ); ?>" data-rosette-reviews-write-review><?php esc_html_e( 'Write the first review', 'rosette-reviews' ); ?></a>
		<?php endif; ?>
	</div>
	<?php
	return;
endif;
?>
<div class="rosette-reviews-summary">
	<h3 class="rosette-reviews-eyebrow rosette-reviews-summary-eyebrow"><?php esc_html_e( 'Customer reviews', 'rosette-reviews' ); ?></h3>
	<div class="rosette-reviews-summary-overall">
		<div class="rosette-reviews-summary-average"><?php echo esc_html( number_format_i18n( $summary['average'], 1 ) ); ?></div>
		<?php
		// Html::stars returns pre-escaped markup.
		echo wp_kses( Html::stars( $summary['average'] ), \RosetteReviews\Display\Html::allowed_html() );
		?>
		<div class="rosette-reviews-summary-count">
			<?php
			/* translators: %s: number of reviews. */
			echo esc_html( sprintf( _n( 'Based on %s review', 'Based on %s reviews', $rosette_reviews_total, 'rosette-reviews' ), number_format_i18n( $rosette_reviews_total ) ) );
			?>
		</div>
		<?php if ( ! empty( $summary['verified'] ) ) : ?>
			<div class="rosette-reviews-summary-verified">
				<?php
				$rosette_reviews_verified = (int) $summary['verified'];
				/* translators: %s: number of reviews from verified buyers. */
				echo esc_html( sprintf( _n( '%s from a verified buyer', '%s from verified buyers', $rosette_reviews_verified, 'rosette-reviews' ), number_format_i18n( $rosette_reviews_verified ) ) );
				?>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $summary['recommend'] ) ) : ?>
			<div class="rosette-reviews-summary-recommend">
				<?php
				/* translators: %d: percentage of reviewers who recommend. */
				echo esc_html( sprintf( __( '%d%% would recommend', 'rosette-reviews' ), (int) $summary['recommend'] ) );
				?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $rosette_reviews_form_id ) : ?>
			<a class="rosette-reviews-write-review" href="#<?php echo esc_attr( $rosette_reviews_form_id ); ?>" data-rosette-reviews-write-review><?php esc_html_e( 'Write a review', 'rosette-reviews' ); ?></a>
		<?php endif; ?>
	</div>

	<div class="rosette-reviews-summary-bars"<?php echo $rosette_reviews_filterable ? ' role="group" aria-label="' . esc_attr__( 'Rating distribution. Select a row to show only those reviews.', 'rosette-reviews' ) . '"' : ''; ?>>
		<?php for ( $rosette_reviews_star = 5; $rosette_reviews_star >= 1; $rosette_reviews_star-- ) : ?>
			<?php
			$rosette_reviews_n     = isset( $summary['distribution'][ $rosette_reviews_star ] ) ? (int) $summary['distribution'][ $rosette_reviews_star ] : 0;
			$rosette_reviews_pct   = $rosette_reviews_total > 0 ? (int) round( ( $rosette_reviews_n / $rosette_reviews_total ) * 100 ) : 0;
			/* translators: %d: star count. */
			$rosette_reviews_label = sprintf( _n( '%d star', '%d stars', $rosette_reviews_star, 'rosette-reviews' ), $rosette_reviews_star );
			/* translators: 1: star label e.g. "5 stars", 2: review count, 3: percentage. */
			$rosette_reviews_aria  = sprintf( __( '%1$s: %2$s reviews, %3$s%%', 'rosette-reviews' ), $rosette_reviews_label, number_format_i18n( $rosette_reviews_n ), number_format_i18n( $rosette_reviews_pct ) );
			$rosette_reviews_tag   = ( $rosette_reviews_filterable && $rosette_reviews_n > 0 ) ? 'button' : 'div';
			?>
			<<?php echo esc_html( $rosette_reviews_tag ); ?> class="rosette-reviews-bar-row"<?php echo 'button' === $rosette_reviews_tag ? ' type="button" data-filter="star" data-value="' . esc_attr( $rosette_reviews_star ) . '" aria-pressed="false" aria-label="' . esc_attr( $rosette_reviews_aria ) . '"' : ''; ?> title="<?php echo esc_attr( $rosette_reviews_aria ); ?>">
				<span class="rosette-reviews-bar-label"><?php echo esc_html( $rosette_reviews_label ); ?></span>
				<span class="rosette-reviews-bar-track" aria-hidden="true"><span class="rosette-reviews-bar-fill" style="width:<?php echo esc_attr( $rosette_reviews_pct ); ?>%"></span></span>
				<span class="rosette-reviews-bar-count"><?php echo esc_html( number_format_i18n( $rosette_reviews_pct ) ); ?>%</span>
			</<?php echo esc_html( $rosette_reviews_tag ); ?>>
		<?php endfor; ?>
	</div>

	<?php if ( ! empty( $summary['criteria'] ) ) : ?>
		<div class="rosette-reviews-summary-criteria">
			<h4><?php esc_html_e( 'Rating breakdown', 'rosette-reviews' ); ?></h4>
			<?php foreach ( $summary['criteria'] as $rosette_reviews_criterion ) : ?>
				<div class="rosette-reviews-criterion-row">
					<span class="rosette-reviews-criterion-name"><?php echo esc_html( $rosette_reviews_criterion['name'] ); ?></span>
					<span class="rosette-reviews-bar-track" aria-hidden="true"><span class="rosette-reviews-bar-fill" style="width:<?php echo esc_attr( ( $rosette_reviews_criterion['average'] / 5 ) * 100 ); ?>%"></span></span>
					<?php /* translators: %s: average score out of 5. */ ?>
					<span class="rosette-reviews-criterion-score" aria-label="<?php echo esc_attr( sprintf( __( '%s out of 5', 'rosette-reviews' ), number_format_i18n( $rosette_reviews_criterion['average'], 1 ) ) ); ?>"><?php echo esc_html( number_format_i18n( $rosette_reviews_criterion['average'], 1 ) ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
