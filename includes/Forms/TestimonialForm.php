<?php
/**
 * Standalone testimonial / review form (no order required).
 *
 * @package NdvReviews
 */

namespace NdvReviews\Forms;

use NdvReviews\Support\Registerable;
use NdvReviews\Support\Settings;
use NdvReviews\Reviews\CriteriaRepository;
use NdvReviews\Reviews\PostTypes;
use NdvReviews\Reviews\ReviewRepository;

defined( 'ABSPATH' ) || exit;

/**
 * A shortcode/block form to collect a review or testimonial outside the normal
 * WooCommerce flow (for services, landing pages, etc.). Submissions enter the
 * same moderation queue flagged source=form.
 */
class TestimonialForm implements Registerable {

	const NONCE       = 'ndv_reviews_testimonial';
	const AJAX_ACTION = 'ndv_reviews_testimonial_submit';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Criteria repository.
	 *
	 * @var CriteriaRepository
	 */
	private $criteria;

	/**
	 * Review repository.
	 *
	 * @var ReviewRepository
	 */
	private $reviews;

	/**
	 * Anti-spam.
	 *
	 * @var AntiSpam
	 */
	private $antispam;

	/**
	 * Upload handler.
	 *
	 * @var Upload
	 */
	private $upload;

	/**
	 * Constructor.
	 *
	 * @param Settings           $settings Settings.
	 * @param CriteriaRepository $criteria Criteria repository.
	 * @param ReviewRepository   $reviews  Review repository.
	 * @param AntiSpam           $antispam Anti-spam.
	 * @param Upload             $upload   Upload handler.
	 */
	public function __construct( Settings $settings, CriteriaRepository $criteria, ReviewRepository $reviews, AntiSpam $antispam, Upload $upload ) {
		$this->settings = $settings;
		$this->criteria = $criteria;
		$this->reviews  = $reviews;
		$this->antispam = $antispam;
		$this->upload   = $upload;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'ndv-reviews-testimonial', array( $this, 'shortcode' ) );
		add_shortcode( 'ndv-reviews-form', array( $this, 'shortcode' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_submit' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'handle_submit' ) );
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product_id' => 0,
				'title'      => __( 'Leave a review', 'ndv-reviews' ),
			),
			$atts,
			'ndv-reviews-testimonial'
		);

		$product_id = absint( $atts['product_id'] );
		if ( ! $product_id ) {
			$product_id = (int) get_the_ID();
		}

		// Without an open, reviewable target every submission would be refused,
		// so show nothing to visitors and tell editors what is missing.
		if ( ! $this->accepts_reviews( $product_id ) ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="ndv-reviews-form-notice">' . esc_html__( 'Review form: set product_id to a published product (or reviewable post) with reviews open. This notice is shown to editors only.', 'ndv-reviews' ) . '</p>';
			}
			return '';
		}

		if ( ! $this->settings->get( 'allow_guest_reviews', true ) && ! is_user_logged_in() ) {
			return '<p class="must-log-in">' . sprintf(
				/* translators: %s: login URL */
				wp_kses( __( 'You must be <a href="%s">logged in</a> to post a review.', 'ndv-reviews' ), array( 'a' => array( 'href' => array() ) ) ),
				esc_url( wp_login_url( (string) get_permalink() ) )
			) . '</p>';
		}

		if ( ! wp_style_is( 'ndv-reviews-tokens', 'registered' ) ) {
			wp_register_style( 'ndv-reviews-tokens', NDV_REVIEWS_URL . 'assets/css/tokens.css', array(), NDV_REVIEWS_VERSION );
		}
		wp_enqueue_style( 'ndv-reviews-collect', NDV_REVIEWS_URL . 'assets/css/collect.css', array( 'ndv-reviews-tokens' ), NDV_REVIEWS_VERSION );
		wp_enqueue_style( 'ndv-reviews', NDV_REVIEWS_URL . 'assets/css/reviews.css', array( 'ndv-reviews-tokens' ), NDV_REVIEWS_VERSION );
		// The captcha provider's script loads before collect.js (RR-13). The
		// landing page enqueues collect.js too, but never a provider.
		$captcha = AntiSpam::register_script();
		wp_enqueue_script( 'ndv-reviews-collect', NDV_REVIEWS_URL . 'assets/js/collect.js', $captcha ? array( $captcha ) : array(), NDV_REVIEWS_VERSION, true );
		if ( $captcha ) {
			$collect = wp_scripts()->query( 'ndv-reviews-collect', 'registered' );
			if ( $collect && ! in_array( $captcha, $collect->deps, true ) ) {
				$collect->deps[] = $captcha;
			}
			wp_enqueue_script( $captcha );
		}

		return wp_kses( $this->render( $product_id, $atts['title'] ), \NdvReviews\Display\Html::allowed_html() );
	}

	/**
	 * Whether a post can receive a review through this form (same rules the
	 * submit handler enforces).
	 *
	 * @param int $product_id Post id.
	 * @return bool
	 */
	private function accepts_reviews( $product_id ) {
		return $product_id
			&& PostTypes::is_reviewable( $product_id )
			&& 'publish' === get_post_status( $product_id )
			&& comments_open( $product_id );
	}

	/**
	 * Render the form markup.
	 *
	 * @param int    $product_id Product id the review attaches to.
	 * @param string $title      Heading.
	 * @return string
	 */
	private function render( $product_id, $title ) {
		$criteria = $this->criteria->get_active( (int) $product_id );
		// Per-instance prefix so two forms on one page don't share element ids.
		$prefix = wp_unique_id( 'ndv-reviews-t' ) . '-';

		ob_start();
		?>
		<div class="ndv-reviews-collect" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-action="<?php echo esc_attr( self::AJAX_ACTION ); ?>" data-msg-thanks="<?php esc_attr_e( 'Thank you.', 'ndv-reviews' ); ?>" data-msg-error="<?php esc_attr_e( 'Something went wrong.', 'ndv-reviews' ); ?>" data-msg-network="<?php esc_attr_e( 'Network error. Please try again.', 'ndv-reviews' ); ?>"
		<?php
		$captcha = AntiSpam::active();
		if ( 'none' !== $captcha ) :
			?>
			data-captcha-provider="<?php echo esc_attr( $captcha ); ?>" data-captcha-key="<?php echo esc_attr( AntiSpam::site_key( $captcha ) ); ?>" data-captcha-message="<?php echo esc_attr( AntiSpam::wait_message() ); ?>"<?php endif; ?>
			<?php
			if ( 'recaptcha' === $captcha ) :
				?>
				data-recaptcha-key="<?php echo esc_attr( AntiSpam::site_key( 'recaptcha' ) ); ?>"<?php endif; ?>>
			<form class="ndv-reviews-collect-card ndv-reviews-collect-form" data-product="<?php echo esc_attr( $product_id ); ?>">
				<?php if ( $title ) : ?>
					<h3 class="ndv-reviews-collect-name"><?php echo esc_html( $title ); ?></h3>
				<?php endif; ?>
				<div class="ndv-reviews-fields">
					<?php if ( ! empty( $criteria ) ) : ?>
						<div class="ndv-reviews-criteria-group">
							<?php foreach ( $criteria as $c ) : ?>
								<fieldset class="ndv-reviews-criterion">
									<legend class="ndv-reviews-criterion-label"><?php echo esc_html( $c->name ); ?></legend>
									<div class="ndv-reviews-stars" role="radiogroup" aria-label="<?php echo esc_attr( $c->name ); ?>">
										<?php for ( $s = 5; $s >= 1; $s-- ) : ?>
											<?php $fid = $prefix . 'c' . (int) $c->id . '-s' . $s; ?>
											<input class="ndv-reviews-star-input" type="radio" id="<?php echo esc_attr( $fid ); ?>" name="ndv_reviews_criteria[<?php echo esc_attr( $c->id ); ?>]" value="<?php echo esc_attr( $s ); ?>" />
											<label class="ndv-reviews-star-label" for="<?php echo esc_attr( $fid ); ?>"><span class="screen-reader-text"><?php echo esc_html( $s ); ?></span></label>
										<?php endfor; ?>
									</div>
								</fieldset>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<p class="ndv-reviews-field"><label><?php esc_html_e( 'Your name', 'ndv-reviews' ); ?> <span class="required">*</span><input type="text" name="author" required /></label></p>
					<?php if ( ! is_user_logged_in() ) : // Signed in: the account email is used (see handle_submit()). ?>
					<p class="ndv-reviews-field"><label><?php esc_html_e( 'Your email', 'ndv-reviews' ); ?> <span class="required">*</span><input type="email" name="email" required /></label></p>
					<?php endif; ?>
					<p class="ndv-reviews-field"><label><?php esc_html_e( 'Review title (optional)', 'ndv-reviews' ); ?><input type="text" name="ndv_reviews_title" maxlength="150" /></label></p>
					<p class="ndv-reviews-field"><label for="<?php echo esc_attr( $prefix . 'comment' ); ?>"><?php esc_html_e( 'Your review', 'ndv-reviews' ); ?> <span class="required">*</span></label>
					<?php
					$ndv_reviews_min = \NdvReviews\Reviews\ReviewLength::min(
						array(
							'source'     => 'form',
							'product_id' => $product_id,
						)
					);
					?>
					<textarea id="<?php echo esc_attr( $prefix . 'comment' ); ?>" name="comment" rows="5" required<?php \NdvReviews\Reviews\ReviewLength::print_textarea_attrs( $prefix . 'length', $ndv_reviews_min ); ?>></textarea><?php echo wp_kses( \NdvReviews\Reviews\ReviewLength::after_textarea( $prefix . 'length', $ndv_reviews_min ), \NdvReviews\Display\Html::allowed_html() ); ?></p>

					<?php echo wp_kses( FieldRenderer::render( \NdvReviews\Plugin::instance()->container()->get( 'review_fields' )->get_active(), $prefix ), \NdvReviews\Display\Html::allowed_html() ); ?>

					<?php if ( $this->settings->get( 'photo_uploads' ) ) : ?>
						<p class="ndv-reviews-field"><label><?php esc_html_e( 'Add photos (optional)', 'ndv-reviews' ); ?><input type="file" name="ndv_reviews_photos[]" accept="image/*" multiple="multiple" /></label></p>
					<?php endif; ?>

					<p class="ndv-reviews-field ndv-reviews-field-consent"><label><input type="checkbox" name="ndv_reviews_consent" value="1" required /> <?php esc_html_e( 'I consent to my review being stored and published.', 'ndv-reviews' ); ?></label></p>

					<p class="ndv-reviews-hp" aria-hidden="true" style="position:absolute;left:-9999px;">
						<input type="text" name="<?php echo esc_attr( AntiSpam::HONEYPOT ); ?>" tabindex="-1" autocomplete="off" />
						<?php echo wp_kses( \NdvReviews\Integrity\Scorer::rt_field(), \NdvReviews\Display\Html::allowed_html() ); ?>
					</p>

					<?php if ( in_array( $captcha, array( 'turnstile', 'hcaptcha' ), true ) ) : ?>
						<div class="ndv-reviews-captcha" data-provider="<?php echo esc_attr( $captcha ); ?>" data-sitekey="<?php echo esc_attr( AntiSpam::site_key( $captcha ) ); ?>"></div>
					<?php endif; ?>
					<input type="hidden" name="product_id" value="<?php echo esc_attr( $product_id ); ?>" />
					<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>" />

					<div class="ndv-reviews-collect-actions">
						<button type="submit" class="ndv-reviews-collect-submit"><?php esc_html_e( 'Submit review', 'ndv-reviews' ); ?></button>
						<span class="ndv-reviews-form-message" role="status" aria-live="polite"></span>
					</div>
				</div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX submission handler.
	 *
	 * @return void
	 */
	public function handle_submit() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Please reload.', 'ndv-reviews' ) ), 403 );
		}

		if ( ! $this->settings->get( 'allow_guest_reviews', true ) && ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to submit a review.', 'ndv-reviews' ) ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		// Sanitized at intake (plain text, arrays throughout; the review text below), then per field.
		$input = map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' );
		// The review text keeps the markup WordPress allows in comments (links, emphasis), as core comments do.
		$input['comment'] = isset( $_POST['comment'] ) && is_string( $_POST['comment'] ) ? wp_kses_data( wp_unslash( $_POST['comment'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$spam = $this->antispam->check( $input );
		if ( is_wp_error( $spam ) ) {
			wp_send_json_error( array( 'message' => $spam->get_error_message() ), 400 );
		}

		if ( empty( $input['ndv_reviews_consent'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please confirm consent.', 'ndv-reviews' ) ), 400 );
		}

		$product_id = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;

		// The target must be a published, reviewable post with reviews open;
		// products also follow "verified owners only" (below).
		if ( ! $this->accepts_reviews( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Reviews are not open for this item.', 'ndv-reviews' ) ), 403 );
		}

		// Products follow WooCommerce's "verified owners only" setting, the same
		// rule as the product form (RR-03: the transparency notice states it).
		if ( 'product' === get_post_type( $product_id ) && 'yes' === get_option( 'woocommerce_review_rating_verification_required' )
			&& ! ( is_user_logged_in() && function_exists( 'wc_customer_bought_product' ) && wc_customer_bought_product( '', get_current_user_id(), $product_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Only logged in customers who have purchased this product may leave a review.', 'ndv-reviews' ) ), 403 );
		}

		// Require at least one valid star rating — same rule as ReviewForm, checked
		// before any upload is stored.
		$criteria = $this->reviews->valid_scores( isset( $input['ndv_reviews_criteria'] ) && is_array( $input['ndv_reviews_criteria'] ) ? $input['ndv_reviews_criteria'] : array(), $product_id );
		if ( empty( $criteria ) ) {
			wp_send_json_error( array( 'message' => __( 'Please give a star rating before submitting your review.', 'ndv-reviews' ) ), 400 );
		}

		$long_enough = ReviewRepository::check_length(
			wp_kses_post( isset( $input['comment'] ) && is_string( $input['comment'] ) ? trim( $input['comment'] ) : '' ),
			array(
				'source'     => 'form',
				'product_id' => $product_id,
			)
		);
		if ( is_wp_error( $long_enough ) ) {
			wp_send_json_error( array( 'message' => $long_enough->get_error_message() ), 400 );
		}

		$fields  = \NdvReviews\Plugin::instance()->container()->get( 'review_fields' );
		$answers = $fields->sanitize( isset( $input['ndv_reviews_answers'] ) && is_array( $input['ndv_reviews_answers'] ) ? $input['ndv_reviews_answers'] : array() );
		$present = \NdvReviews\Reviews\ReviewFieldRepository::parse_present( isset( $input['ndv_reviews_answers_present'] ) ? $input['ndv_reviews_answers_present'] : '' );
		$checked = $fields->validate( $answers, 'form', $present );
		if ( is_wp_error( $checked ) ) {
			wp_send_json_error( array( 'message' => $checked->get_error_message() ), 400 );
		}

		$media = array();
		if ( $this->settings->get( 'photo_uploads' ) ) {
			$uploaded = $this->upload->handle( 'ndv_reviews_photos', $product_id );
			if ( is_wp_error( $uploaded ) ) {
				wp_send_json_error( array( 'message' => $uploaded->get_error_message() ), 400 );
			}
			$media = $uploaded;
		}

		$user_id = get_current_user_id();

		$result = $this->reviews->create(
			array(
				'product_id'      => $product_id,
				'author'          => isset( $input['author'] ) ? $input['author'] : '',
				// Signed in: always the account email (as core's comment form), never a posted one.
				'email'           => ( ! $user_id && isset( $input['email'] ) ) ? $input['email'] : '',
				'content'         => isset( $input['comment'] ) ? $input['comment'] : '',
				'title'           => isset( $input['ndv_reviews_title'] ) ? $input['ndv_reviews_title'] : '',
				'criteria'        => $criteria,
				'media'           => $media,
				'user_id'         => $user_id,
				'source'          => 'form',
				'answers'         => $answers,
				'answers_present' => $present,
				'consent'         => true,
				'approved'        => 0,
				'render_ts'       => isset( $input['ndv_reviews_rt'] ) && is_string( $input['ndv_reviews_rt'] ) ? $input['ndv_reviews_rt'] : '',
			)
		);

		if ( is_wp_error( $result ) ) {
			// Delete orphaned uploads when body validation fails (no media flood).
			foreach ( $media as $orphan_id ) {
				wp_delete_attachment( (int) $orphan_id, true );
			}
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		$this->antispam->record();

		/** This filter is documented in includes/Forms/ReviewForm.php */
		$message = (string) apply_filters( 'ndv_reviews_submit_success_message', __( 'Thank you. Your review is awaiting moderation.', 'ndv-reviews' ), (int) $result, array( 'source' => 'form' ) );
		wp_send_json_success( array( 'message' => wp_strip_all_tags( $message ) ) );
	}
}
