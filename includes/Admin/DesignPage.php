<?php
/**
 * Admin screen: storefront design.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Admin;

use NdvReviews\Support\Caps;
use NdvReviews\Support\Registerable;
use NdvReviews\Support\Settings;
use NdvReviews\Display\Design;
use NdvReviews\Display\Html;
use NdvReviews\Support\View;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the merchant choose how reviews look — accent color, layout, summary
 * style, card style, rating icon and typography — with a live preview of the
 * unsaved choices.
 */
class DesignPage implements Registerable {

	const PAGE_SLUG  = 'ndv-reviews-design';
	const NONCE      = 'ndv_reviews_design';

	/**
	 * The admin-post action (and nonce action) of the preview document.
	 */
	const PREVIEW_ACTION = 'ndv_reviews_design_preview';

	/**
	 * Design keys and their allowed values (first = default).
	 *
	 * @var array<string,string[]>
	 */
	private static $choices = array(
		'design_template' => array( 'list', 'grid' ),
		'design_summary'  => array( 'panel', 'compact' ),
		'design_card'     => array( 'soft', 'bordered', 'flat' ),
		'design_rating'   => array( 'stars', 'hearts', 'thumbs', 'emoji' ),
		'design_font'     => array( 'system', 'serif', 'rounded', 'mono' ),
		'design_scale'    => array( 'normal', 'compact', 'large' ),
	);

	const DEFAULT_ACCENT = '#181a1f';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 10 );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::PREVIEW_ACTION, array( $this, 'render_preview' ) );
	}

	/**
	 * Add the Design submenu (just under the top-level item).
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'ndv-reviews',
			__( 'Design', 'ndv-reviews' ),
			__( 'Design', 'ndv-reviews' ),
			Caps::manage( 'design' ),
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Persist the design choices (or reset them), then redirect so a refresh
	 * never re-submits the form (post/redirect/get).
	 *
	 * @return void
	 */
	public function handle_save() {
		$save  = isset( $_POST['ndv_reviews_design_save'] );
		$reset = isset( $_POST['ndv_reviews_design_reset'] );
		if ( ! ( $save || $reset ) ) {
			return;
		}
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( Caps::manage( 'design' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to change the design.', 'ndv-reviews' ), 403 );
		}

		$values = array(
			'design_accent'       => self::DEFAULT_ACCENT,
			'design_rating_color' => '',
			'design_bar_color'    => '',
		);
		foreach ( self::$choices as $key => $allowed ) {
			$values[ $key ] = $allowed[0];
		}

		if ( $save ) {
			foreach ( self::$choices as $key => $allowed ) {
				$value          = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
				$values[ $key ] = in_array( $value, $allowed, true ) ? $value : $allowed[0];
			}
			$accent = isset( $_POST['design_accent'] ) ? Design::sanitize_color( sanitize_text_field( wp_unslash( $_POST['design_accent'] ) ) ) : '';
			if ( '' !== $accent ) {
				$values['design_accent'] = $accent;
			}
			// A colour is stored only when its "Use a custom colour" box is ticked; '' keeps the built-in one.
			foreach ( array_keys( self::colors() ) as $key ) {
				if ( ! empty( $_POST[ $key . '_custom' ] ) && isset( $_POST[ $key ] ) ) {
					$values[ $key ] = Design::sanitize_color( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
				}
			}
		}

		// Keys features registered for the Design page (RR-00 F6): saved with
		// the form, or back to their defaults on reset. Built-in keys win.
		$registered = $save ? SettingsFields::sanitize_page( 'design', $_POST ) : SettingsFields::page_defaults( 'design' );
		$this->settings->update( $values + $registered );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'updated' => $reset ? 'reset' : 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Current value of a design key, falling back to its default.
	 *
	 * @param string $key Design key.
	 * @return string
	 */
	private function value( $key ) {
		$value = (string) $this->settings->get( $key );

		return in_array( $value, self::$choices[ $key ], true ) ? $value : self::$choices[ $key ][0];
	}

	/**
	 * Optional storefront colours: setting key => [label, help, built-in colour shown in the picker].
	 *
	 * @return array<string,string[]>
	 */
	private static function colors() {
		return array(
			'design_rating_color' => array(
				__( 'Rating icon color', 'ndv-reviews' ),
				__( 'Stars and hearts in reviews, the summary, the review form and widgets. Thumbs and emoji keep their own colors.', 'ndv-reviews' ),
				'#d97706',
			),
			'design_bar_color'    => array(
				__( 'Rating bar color', 'ndv-reviews' ),
				__( 'The star distribution bars and the rating breakdown bars (Quality, Value…). By default the distribution bars match the stars and the breakdown bars are green.', 'ndv-reviews' ),
				'#0f7d5b',
			),
		);
	}

	/**
	 * Render one optional colour: a "custom" checkbox, the picker and a
	 * contrast warning for colours too light to see on white.
	 *
	 * @param string   $key   Setting key.
	 * @param string[] $field Label, help text, built-in colour.
	 * @return void
	 */
	private function color_field( $key, array $field ) {
		$saved  = Design::sanitize_color( (string) $this->settings->get( $key ) );
		$custom = '' !== $saved;
		$value  = $custom ? $saved : $field[2];
		$ratio  = Design::contrast_on_white( $value );
		$id     = 'ndv-reviews-' . str_replace( '_', '-', $key );
		?>
		<div class="ndv-reviews-color-field" data-ndv-reviews-color="<?php echo esc_attr( $key ); ?>">
			<p class="ndv-reviews-color-label"><strong><?php echo esc_html( $field[0] ); ?></strong></p>
			<p class="ndv-reviews-accent-help" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $field[1] ); ?></p>
			<div class="ndv-reviews-color-row">
				<label class="ndv-reviews-color-toggle">
					<input type="checkbox" name="<?php echo esc_attr( $key ); ?>_custom" value="1" <?php checked( $custom ); ?> />
					<?php esc_html_e( 'Use a custom color', 'ndv-reviews' ); ?>
				</label>
				<input type="color" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" data-default="<?php echo esc_attr( $field[2] ); ?>" aria-label="<?php echo esc_attr( $field[0] ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-help <?php echo esc_attr( $id ); ?>-warn" />
			</div>
			<p class="ndv-reviews-contrast-warning" id="<?php echo esc_attr( $id ); ?>-warn" role="status" <?php echo ( $custom && $ratio < 3 ) ? '' : 'hidden'; ?>>
				<?php
				printf(
					/* translators: %s: contrast ratio such as 2.1 */
					esc_html__( 'This color is hard to see on a white background (%s:1). Ratings need at least 3:1, so pick a darker shade.', 'ndv-reviews' ),
					'<span class="ndv-reviews-contrast-ratio">' . esc_html( number_format_i18n( $ratio, 1 ) ) . '</span>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render an option card (label-wrapped radio).
	 *
	 * @param string $group   Field name.
	 * @param string $value   Option value.
	 * @param string $label   Caption.
	 * @param string $preview Pre-escaped preview markup.
	 * @return void
	 */
	private function option( $group, $value, $label, $preview ) {
		printf(
			'<label class="ndv-reviews-opt"><input type="radio" name="%1$s" value="%2$s" %3$s /><span class="ndv-reviews-opt-card"><span class="ndv-reviews-opt-preview" aria-hidden="true">%4$s</span><span class="ndv-reviews-opt-label">%5$s</span></span></label>',
			esc_attr( $group ),
			esc_attr( $value ),
			checked( $this->value( $group ), $value, false ),
			wp_kses( $preview, \NdvReviews\Display\Html::allowed_html() ),
			esc_html( $label )
		);
	}

	/**
	 * Static sample markup for the preview (mirrors summary.php and
	 * review-item.php classes; no hooks fire, so add-ons never see fake data).
	 *
	 * @return string
	 */
	private function preview_markup() {
		$summary = View::render(
			'summary.php',
			array(
				'summary' => array(
					'average'      => 4.6,
					'count'        => 128,
					'distribution' => array(
						5 => 92,
						4 => 24,
						3 => 7,
						2 => 3,
						1 => 2,
					),
					'recommend'    => 94,
					'verified'     => 117,
					'criteria'     => array(
						array(
							'name'    => __( 'Quality', 'ndv-reviews' ),
							'average' => 4.8,
						),
						array(
							'name'    => __( 'Value', 'ndv-reviews' ),
							'average' => 4.3,
						),
					),
				),
				'form_id' => 'ndv-reviews-preview-form',
			)
		);

		$cards = array(
			array(
				'name'  => __( 'Maya R.', 'ndv-reviews' ),
				'stars' => 5,
				'title' => __( 'Exactly as described', 'ndv-reviews' ),
				'body'  => __( 'The fabric is heavier than I expected and the stitching is neat. It washed well and kept its shape.', 'ndv-reviews' ),
				'rec'   => true,
			),
			array(
				'name'  => __( 'Daniel K.', 'ndv-reviews' ),
				'stars' => 4,
				'title' => __( 'Good, runs slightly small', 'ndv-reviews' ),
				'body'  => __( 'Quality is good for the price. I would order one size up next time.', 'ndv-reviews' ),
				'rec'   => false,
			),
		);

		ob_start();
		echo wp_kses( $summary, \NdvReviews\Display\Html::allowed_html() );
		echo '<ol class="ndv-reviews-review-list">';
		foreach ( $cards as $card ) {
			?>
			<li class="ndv-reviews-review">
				<div class="ndv-reviews-review-head">
					<?php echo wp_kses( Html::avatar( $card['name'] ), \NdvReviews\Display\Html::allowed_html() ); ?>
					<div class="ndv-reviews-review-byline">
						<div class="ndv-reviews-review-author">
							<span class="ndv-reviews-review-name"><?php echo esc_html( $card['name'] ); ?></span>
							<span class="ndv-reviews-verified-badge"><?php esc_html_e( 'Verified buyer', 'ndv-reviews' ); ?></span>
						</div>
						<div class="ndv-reviews-review-meta">
							<?php echo wp_kses( Html::stars( $card['stars'] ), \NdvReviews\Display\Html::allowed_html() ); ?>
							<span class="ndv-reviews-review-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) ) ); ?></span>
						</div>
					</div>
				</div>
				<h4 class="ndv-reviews-review-title"><?php echo esc_html( $card['title'] ); ?></h4>
				<div class="ndv-reviews-review-body"><p><?php echo esc_html( $card['body'] ); ?></p></div>
				<div class="ndv-reviews-review-foot">
					<?php if ( $card['rec'] ) : ?>
						<span class="ndv-reviews-recommend ndv-reviews-recommend-yes"><?php esc_html_e( 'Recommends this product', 'ndv-reviews' ); ?></span>
					<?php endif; ?>
					<span class="ndv-reviews-helpful"><?php esc_html_e( 'Helpful', 'ndv-reviews' ); ?> <span class="ndv-reviews-helpful-count">(3)</span></span>
				</div>
			</li>
			<?php
		}
		echo '</ol>';

		return (string) ob_get_clean();
	}

	/**
	 * The preview iframe's own document (admin-post, nonce and capability
	 * checked). A separate document keeps wp-admin's styles (and the admin
	 * skin's token values) out of the preview, so it shows the storefront
	 * styles exactly. Styles are registered and printed, never inlined.
	 *
	 * @return void
	 */
	public function render_preview() {
		check_admin_referer( self::PREVIEW_ACTION );
		if ( ! current_user_can( Caps::manage( 'design' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to preview the design.', 'ndv-reviews' ), 403 );
		}

		\NdvReviews\Display\Renderer::register_assets();
		wp_register_style( 'ndv-reviews-design-preview', NDV_REVIEWS_URL . 'assets/css/design-preview.css', array( 'ndv-reviews-display' ), NDV_REVIEWS_VERSION );
		// The live colour/font variables. design-admin.js rewrites this block as
		// options change, so it is never empty (an empty one isn't printed).
		wp_register_style( 'ndv-reviews-preview-vars', false, array( 'ndv-reviews-design-preview' ), NDV_REVIEWS_VERSION );
		$vars = Design::inline_css( $this->settings );
		wp_add_inline_style( 'ndv-reviews-preview-vars', '' !== trim( $vars ) ? $vars : ':root{}' );

		$classes = 'ndv-reviews-reviews-wrap ndv-reviews-preview-root ' . Design::classes( $this->settings );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8" />
	<meta name="robots" content="noindex,nofollow" />
		<?php wp_print_styles( array( 'ndv-reviews-preview-vars' ) ); ?>
</head>
<body class="<?php echo esc_attr( Design::rating_class( $this->settings ) ); ?>">
	<div class="<?php echo esc_attr( trim( $classes ) ); ?>">
		<?php echo wp_kses( $this->preview_markup(), \NdvReviews\Display\Html::allowed_html() ); ?>
	</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * URL of the preview document.
	 *
	 * @return string
	 */
	private function preview_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PREVIEW_ACTION ), self::PREVIEW_ACTION );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Caps::manage( 'design' ) ) ) {
			return;
		}

		$accent = Design::sanitize_color( (string) $this->settings->get( 'design_accent' ) );
		$accent = '' !== $accent ? $accent : self::DEFAULT_ACCENT;

		$presets = array(
			self::DEFAULT_ACCENT => __( 'Ink', 'ndv-reviews' ),
			'#d6334f'            => __( 'Rose', 'ndv-reviews' ),
			'#0f7d5b'            => __( 'Green', 'ndv-reviews' ),
			'#2563eb'            => __( 'Blue', 'ndv-reviews' ),
			'#7c3aed'            => __( 'Violet', 'ndv-reviews' ),
			'#be185d'            => __( 'Pink', 'ndv-reviews' ),
			'#c2410c'            => __( 'Orange', 'ndv-reviews' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
		$updated = isset( $_GET['updated'] ) ? sanitize_key( wp_unslash( $_GET['updated'] ) ) : '';
		?>
		<div class="wrap ndv-reviews-design">
			<h1><?php esc_html_e( 'Design', 'ndv-reviews' ); ?></h1>
			<?php if ( 'saved' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Design saved.', 'ndv-reviews' ); ?></p></div>
			<?php elseif ( 'reset' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Design reset to the defaults.', 'ndv-reviews' ); ?></p></div>
			<?php endif; ?>
			<p class="ndv-reviews-design-intro"><?php esc_html_e( 'Choose how reviews look on your storefront: the product reviews tab, shortcodes, blocks, widgets and Elementor widgets. The preview updates as you change options; nothing is applied until you save.', 'ndv-reviews' ); ?></p>

			<div class="ndv-reviews-design-layout">
				<form method="post" class="ndv-reviews-design-form" id="ndv-reviews-design-form">
					<?php wp_nonce_field( self::NONCE ); ?>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Accent color', 'ndv-reviews' ); ?></legend>
						<p class="ndv-reviews-accent-help" id="ndv-reviews-accent-help"><?php esc_html_e( 'Used for buttons, active filters and the current page number. Text on the accent switches between dark and white automatically for contrast.', 'ndv-reviews' ); ?></p>
						<div class="ndv-reviews-accent-row">
							<label class="ndv-reviews-accent-field" for="ndv-reviews-accent">
								<span><?php esc_html_e( 'Custom color', 'ndv-reviews' ); ?></span>
								<input type="color" id="ndv-reviews-accent" name="design_accent" value="<?php echo esc_attr( $accent ); ?>" aria-describedby="ndv-reviews-accent-help" />
							</label>
							<div class="ndv-reviews-swatches" role="group" aria-label="<?php esc_attr_e( 'Preset colors', 'ndv-reviews' ); ?>">
								<?php foreach ( $presets as $preset => $name ) : ?>
									<button type="button" class="ndv-reviews-swatch" data-color="<?php echo esc_attr( $preset ); ?>" aria-pressed="<?php echo strtolower( $preset ) === strtolower( $accent ) ? 'true' : 'false'; ?>">
										<span class="ndv-reviews-swatch-dot" style="background:<?php echo esc_attr( $preset ); ?>" aria-hidden="true"></span>
										<span class="ndv-reviews-swatch-name"><?php echo esc_html( $name ); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
						</div>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Review layout', 'ndv-reviews' ); ?></legend>
						<div class="ndv-reviews-opts">
							<?php
							$this->option( 'design_template', 'list', __( 'List', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><rect x="8" y="10" width="74" height="14" rx="3" fill="#dfe3e9"/><rect x="8" y="30" width="74" height="14" rx="3" fill="#dfe3e9"/></svg>' );
							$this->option( 'design_template', 'grid', __( 'Grid', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><rect x="8" y="10" width="34" height="34" rx="4" fill="#dfe3e9"/><rect x="48" y="10" width="34" height="34" rx="4" fill="#dfe3e9"/></svg>' );
							?>
						</div>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Summary style', 'ndv-reviews' ); ?></legend>
						<div class="ndv-reviews-opts">
							<?php
							$this->option( 'design_summary', 'panel', __( 'Full panel', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><text x="8" y="34" font-size="22" font-weight="800" fill="#181a1f">4.5</text><rect x="44" y="14" width="38" height="5" rx="2" fill="#d97706"/><rect x="44" y="24" width="30" height="5" rx="2" fill="#d97706"/><rect x="44" y="34" width="22" height="5" rx="2" fill="#dfe3e9"/></svg>' );
							$this->option( 'design_summary', 'compact', __( 'Compact', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><text x="10" y="32" font-size="16" font-weight="800" fill="#181a1f">4.5</text><text x="34" y="31" font-size="13" fill="#d97706">&#9733;&#9733;&#9733;&#9733;</text></svg>' );
							?>
						</div>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Card style', 'ndv-reviews' ); ?></legend>
						<div class="ndv-reviews-opts">
							<?php
							$this->option( 'design_card', 'soft', __( 'Soft shadow', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><rect x="12" y="12" width="66" height="34" rx="8" fill="#e3e6eb"/><rect x="12" y="10" width="66" height="34" rx="8" fill="#fff" stroke="#e8eaef"/></svg>' );
							$this->option( 'design_card', 'bordered', __( 'Bordered', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><rect x="12" y="10" width="66" height="36" rx="8" fill="#fff" stroke="#9aa3b2" stroke-width="1.5"/></svg>' );
							$this->option( 'design_card', 'flat', __( 'Flat', 'ndv-reviews' ), '<svg viewBox="0 0 90 56" width="90" height="56"><rect x="12" y="14" width="66" height="6" rx="3" fill="#dfe3e9"/><rect x="12" y="26" width="50" height="6" rx="3" fill="#dfe3e9"/><rect x="12" y="38" width="58" height="6" rx="3" fill="#dfe3e9"/></svg>' );
							?>
						</div>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Rating icon', 'ndv-reviews' ); ?></legend>
						<div class="ndv-reviews-opts ndv-reviews-opts-rating">
							<?php
							$this->option( 'design_rating', 'stars', __( 'Stars', 'ndv-reviews' ), '<span class="ndv-reviews-glyph ndv-reviews-glyph-star">&#9733;&#9733;&#9733;&#9733;&#9733;</span>' );
							$this->option( 'design_rating', 'hearts', __( 'Hearts', 'ndv-reviews' ), '<span class="ndv-reviews-glyph ndv-reviews-glyph-heart">&#9829;&#9829;&#9829;&#9829;&#9829;</span>' );
							$this->option( 'design_rating', 'thumbs', __( 'Thumbs', 'ndv-reviews' ), '<span class="ndv-reviews-glyph">&#128077;&#128077;&#128077;</span>' );
							$this->option( 'design_rating', 'emoji', __( 'Emoji', 'ndv-reviews' ), '<span class="ndv-reviews-glyph">&#128525;&#128525;&#128525;</span>' );
							?>
						</div>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Rating colors', 'ndv-reviews' ); ?></legend>
						<?php
						foreach ( self::colors() as $key => $field ) {
							$this->color_field( $key, $field );
						}
						?>
					</fieldset>

					<fieldset class="ndv-reviews-design-section">
						<legend><?php esc_html_e( 'Typography', 'ndv-reviews' ); ?></legend>
						<div class="ndv-reviews-typo-row">
							<label for="ndv-reviews-design-font"><?php esc_html_e( 'Font', 'ndv-reviews' ); ?>
								<select id="ndv-reviews-design-font" name="design_font">
									<?php foreach ( array( 'system' => __( 'System (matches the visitor\'s device)', 'ndv-reviews' ), 'serif' => __( 'Serif', 'ndv-reviews' ), 'rounded' => __( 'Rounded', 'ndv-reviews' ), 'mono' => __( 'Monospace', 'ndv-reviews' ) ) as $val => $label ) : ?>
										<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $this->value( 'design_font' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label for="ndv-reviews-design-scale"><?php esc_html_e( 'Text size', 'ndv-reviews' ); ?>
								<select id="ndv-reviews-design-scale" name="design_scale">
									<?php foreach ( array( 'compact' => __( 'Small (14px)', 'ndv-reviews' ), 'normal' => __( 'Normal (15px)', 'ndv-reviews' ), 'large' => __( 'Large (17px)', 'ndv-reviews' ) ) as $val => $label ) : ?>
										<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $this->value( 'design_scale' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</div>
					</fieldset>

					<p class="ndv-reviews-design-actions">
						<button type="submit" name="ndv_reviews_design_save" value="1" class="button button-primary"><?php esc_html_e( 'Save design', 'ndv-reviews' ); ?></button>
						<button type="submit" name="ndv_reviews_design_reset" value="1" class="button ndv-reviews-design-reset" data-confirm="<?php esc_attr_e( 'Reset every design option to its default?', 'ndv-reviews' ); ?>"><?php esc_html_e( 'Reset to defaults', 'ndv-reviews' ); ?></button>
					</p>
				</form>

				<aside class="ndv-reviews-design-preview" aria-label="<?php esc_attr_e( 'Preview', 'ndv-reviews' ); ?>">
					<h2 class="ndv-reviews-design-preview-title"><?php esc_html_e( 'Preview', 'ndv-reviews' ); ?></h2>
					<iframe
						class="ndv-reviews-design-preview-frame"
						title="<?php esc_attr_e( 'Preview of the review summary and two sample reviews', 'ndv-reviews' ); ?>"
						src="<?php echo esc_url( $this->preview_url() ); ?>"
						data-fonts="<?php echo esc_attr( wp_json_encode( Design::fonts() ) ); ?>"
						data-scales="<?php echo esc_attr( wp_json_encode( Design::scales() ) ); ?>"
					></iframe>
				</aside>
			</div>
		</div>
		<?php
	}
}
