<?php
/**
 * Minimum review length (RR-12).
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Reviews;

use RosetteReviews\Support\Registerable;

defined( 'ABSPATH' ) || exit;

/**
 * A floor on the number of characters in a customer-written review.
 *
 * - Setting `min_review_length` (0 = off, up to 500) on the "Reviews and
 *   trust" card; filter `rosette_reviews_min_review_length` ( $min, $data ).
 * - Counted on the cleaned text: tags stripped, entities decoded, invisible
 *   padding (U+200B, U+2060, U+00AD) dropped, runs of whitespace (one explicit
 *   set, `SPACE`) collapsed, Unicode code points (the form scripts count alike).
 * - Enforced in `ReviewRepository::create()` for interactive sources only;
 *   imports are exempt. The forms show a hint, a counter and one quiet
 *   screen-reader announcement; the server decides.
 */
class ReviewLength implements Registerable {

	const SETTING = 'min_review_length';
	const MAX     = 500;

	/**
	 * Whitespace for counting (a PCRE class body; reviews.js and collect.js use
	 * the same set, so `\s` differences between engines don't matter).
	 */
	const SPACE = '\t\n\x{0B}\f\r \x{85}\x{A0}\x{1680}\x{180E}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'rosette_reviews_settings_fields', array( $this, 'register_fields' ) );
	}

	/**
	 * The setting on the "Reviews and trust" card.
	 *
	 * @param array<string,array<string,mixed>> $fields Fields.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_fields( $fields ) {
		$fields                  = (array) $fields;
		$fields[ self::SETTING ] = array(
			'sanitize' => array( __CLASS__, 'sanitize' ),
			'default'  => 0,
			'page'     => 'settings',
			'card'     => 'trust',
			'render'   => array( $this, 'render_setting' ),
		);

		return $fields;
	}

	/**
	 * 0–500.
	 *
	 * @param mixed $raw Posted value or null.
	 * @return int
	 */
	public static function sanitize( $raw ) {
		return min( self::MAX, max( 0, (int) ( is_scalar( $raw ) ? $raw : 0 ) ) );
	}

	/**
	 * The number field.
	 *
	 * @param mixed $value Current value.
	 * @return void
	 */
	public function render_setting( $value ) {
		?>
		<p class="rosette-reviews-field">
			<label for="rosette-reviews-min-review-length"><?php esc_html_e( 'Minimum review length (characters)', 'rosette-reviews' ); ?></label><br>
			<input type="number" id="rosette-reviews-min-review-length" name="<?php echo esc_attr( self::SETTING ); ?>" min="0" max="<?php echo (int) self::MAX; ?>" class="small-text" value="<?php echo esc_attr( (string) self::sanitize( $value ) ); ?>" />
			<span class="description"><?php esc_html_e( '0 means no minimum. Applies to reviews customers write, not to imports.', 'rosette-reviews' ); ?></span>
		</p>
		<?php
	}

	/**
	 * The minimum for a submission (0 = none).
	 *
	 * The filter always gets `source` and `product_id` (0 when unknown) at
	 * render time, in the early check and in create().
	 *
	 * @param array<string,mixed> $data Submission data (`source`, `product_id` …).
	 * @return int
	 */
	public static function min( array $data = array() ) {
		$data += array(
			'source'     => 'onsite',
			'product_id' => 0,
		);

		$min = (int) \RosetteReviews\Plugin::instance()->container()->get( 'settings' )->get( self::SETTING, 0 );

		/**
		 * Filter the minimum review length for a submission (per product, …).
		 *
		 * @param int                 $min  Characters (0 = none).
		 * @param array<string,mixed> $data Submission data.
		 */
		return min( self::MAX, max( 0, (int) apply_filters( 'rosette_reviews_min_review_length', $min, $data ) ) );
	}

	/**
	 * Characters in review text, as the server counts them.
	 *
	 * @param string $html Review text (already through wp_kses_post).
	 * @return int
	 */
	public static function count( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = wp_check_invalid_utf8( $text, true );
		// Invisible padding doesn't count (ZWJ/ZWNJ stay: scripts and emoji need them).
		$text = (string) preg_replace( '/[\x{200B}\x{2060}\x{00AD}]/u', '', $text );
		// One explicit whitespace set, the same as the form scripts use.
		$text = trim( (string) preg_replace( '/[' . self::SPACE . ']+/u', ' ', $text ) );

		return (int) mb_strlen( $text, 'UTF-8' );
	}

	/**
	 * Long enough? Interactive sources only.
	 *
	 * @param string              $content Review text (kses'd).
	 * @param array<string,mixed> $data    Submission data (`source` …).
	 * @return true|\WP_Error
	 */
	public static function check( $content, array $data ) {
		$source = isset( $data['source'] ) ? sanitize_key( (string) $data['source'] ) : 'onsite';
		if ( ! Sources::is_interactive( $source ) ) {
			return true;
		}
		$min   = self::min( $data );
		$count = self::count( $content );
		if ( $min > 0 && $count < $min ) {
			return new \WP_Error(
				'rosette_reviews_too_short',
				sprintf(
					/* translators: 1: minimum number of characters, 2: characters counted (text inside < > is not counted). */
					_n( 'Please write at least %1$s character (%2$s counted).', 'Please write at least %1$s characters (%2$s counted).', $min, 'rosette-reviews' ),
					number_format_i18n( $min ),
					number_format_i18n( $count )
				)
			);
		}

		return true;
	}

	/**
	 * Print a review textarea's length attributes (hint id, minimum, counter
	 * texts), each escaped as it is printed. Nothing when there is no minimum.
	 *
	 * @param string $hint_id Id of the hint element.
	 * @param int    $min     Minimum.
	 * @return void
	 */
	public static function print_textarea_attrs( $hint_id, $min ) {
		foreach ( self::textarea_attr_list( $hint_id, $min ) as $name => $value ) {
			printf( ' %s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * The same attributes as one escaped string, for theme copies of the 1.0.0
	 * templates (review-edit-form.php, magic-landing.php) that still call it.
	 *
	 * @deprecated 1.0.1 Use print_textarea_attrs().
	 *
	 * @param string $hint_id Id of the hint element.
	 * @param int    $min     Minimum.
	 * @return string Escaped attribute string, with a leading space.
	 */
	public static function textarea_attrs( $hint_id, $min ) {
		$out = '';
		foreach ( self::textarea_attr_list( $hint_id, $min ) as $name => $value ) {
			$out .= sprintf( ' %s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}
		return $out;
	}

	/**
	 * Length attributes by name (none when there is no minimum).
	 *
	 * @param string $hint_id Id of the hint element.
	 * @param int    $min     Minimum.
	 * @return array<string,string>
	 */
	private static function textarea_attr_list( $hint_id, $min ) {
		if ( $min <= 0 ) {
			return array();
		}
		return array(
			'aria-describedby'                    => $hint_id,
			'data-rosette-reviews-min-length'     => (string) (int) $min,
			/* translators: 1: characters typed, 2: minimum. Shown under the review box; keep %1$d and %2$d. */
			'data-rosette-reviews-count-format'   => __( '%1$d / %2$d', 'rosette-reviews' ),
			'data-rosette-reviews-status-reached' => __( 'Minimum length reached.', 'rosette-reviews' ),
			/* translators: 1: characters typed, 2: minimum. Read by screen readers; keep %1$d and %2$d. */
			'data-rosette-reviews-status-format'  => __( '%1$d of %2$d characters.', 'rosette-reviews' ),
		);
	}

	/**
	 * Hint, counter and status after a review textarea ('' when no minimum).
	 *
	 * @param string $hint_id Id of the hint element.
	 * @param int    $min     Minimum.
	 * @return string HTML.
	 */
	public static function after_textarea( $hint_id, $min ) {
		if ( $min <= 0 ) {
			return '';
		}

		return sprintf(
			'<span class="rosette-reviews-length-hint" id="%1$s">%2$s</span><span class="rosette-reviews-length-count" id="%1$s-count" aria-hidden="true"></span><span class="rosette-reviews-length-status screen-reader-text" id="%1$s-status" role="status" aria-live="polite"></span>',
			esc_attr( $hint_id ),
			esc_html(
				sprintf(
					/* translators: %s: minimum number of characters. */
					_n( 'At least %s character.', 'At least %s characters.', $min, 'rosette-reviews' ),
					number_format_i18n( $min )
				)
			)
		);
	}
}
