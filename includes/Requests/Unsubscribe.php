<?php
/**
 * Review-request unsubscribe endpoint.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Requests;

use RosetteReviews\Support\Registerable;

defined( 'ABSPATH' ) || exit;

/**
 * Honors unsubscribe links from reminder emails (HMAC-verified).
 *
 * A GET only shows a confirm button: mail security scanners open every link
 * in a message, and would otherwise unsubscribe people who never clicked. The
 * unsubscribe itself happens on POST — from that button, or from a mail
 * client's RFC 8058 one-click request to the List-Unsubscribe URL.
 */
class Unsubscribe implements Registerable {

	/**
	 * Mailer (owns the suppression list + key).
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Constructor.
	 *
	 * @param Mailer $mailer Mailer.
	 */
	public function __construct( Mailer $mailer ) {
		$this->mailer = $mailer;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_handle' ) );
	}

	/**
	 * Handle an unsubscribe request.
	 *
	 * @return void
	 */
	public function maybe_handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the HMAC key in the URL is the credential; one-click POSTs from mail clients (RFC 8058) cannot carry a nonce.
		if ( empty( $_GET['rosette_reviews_unsub'] ) || empty( $_GET['rosette_reviews_key'] ) ) {
			return;
		}

		$email = sanitize_email( wp_unslash( $_GET['rosette_reviews_unsub'] ) );
		$key   = sanitize_text_field( wp_unslash( $_GET['rosette_reviews_key'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$ok      = is_email( $email ) && hash_equals( $this->mailer->unsub_key( $email ), $key );
		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		$confirm = false;
		if ( ! $ok ) {
			status_header( 400 );
			$message = __( 'This unsubscribe link is invalid or has expired.', 'rosette-reviews' );
		} elseif ( $is_post ) {
			$this->mailer->suppress( $email );
			$message = __( 'You have been unsubscribed from review requests.', 'rosette-reviews' );
		} elseif ( $this->mailer->is_suppressed( $email ) ) {
			$message = __( 'You are already unsubscribed from review requests.', 'rosette-reviews' );
		} else {
			$confirm = true;
			/* translators: %s: email address. */
			$message = sprintf( __( 'Stop sending review request emails to %s?', 'rosette-reviews' ), $email );
		}
		// A standalone page: print our one registered stylesheet in its head.
		wp_register_style( 'rosette-reviews-unsubscribe', ROSETTE_REVIEWS_URL . 'assets/css/unsubscribe.css', array(), ROSETTE_REVIEWS_VERSION );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex,nofollow" />
	<title><?php esc_html_e( 'Unsubscribe', 'rosette-reviews' ); ?></title>
		<?php wp_print_styles( 'rosette-reviews-unsubscribe' ); ?>
</head>
<body>
	<div>
		<h1><?php esc_html_e( 'Review requests', 'rosette-reviews' ); ?></h1>
		<p><?php echo esc_html( $message ); ?></p>
		<?php if ( $confirm ) : ?>
			<form method="post" action="<?php echo esc_url( $this->mailer->unsubscribe_link( $email ) ); ?>">
				<p><button type="submit"><?php esc_html_e( 'Unsubscribe', 'rosette-reviews' ); ?></button></p>
			</form>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'rosette-reviews' ); ?></a></p>
	</div>
</body>
</html>
		<?php
		exit;
	}
}
