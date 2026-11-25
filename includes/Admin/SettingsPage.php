<?php
/**
 * Admin screen: general settings.
 *
 * @package NdvReviews
 */

namespace NdvReviews\Admin;

use NdvReviews\Support\Caps;
use NdvReviews\Support\Registerable;
use NdvReviews\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Core settings: which post types accept reviews, guest reviews, photos,
 * reCAPTCHA, schema, and data removal on uninstall.
 */
class SettingsPage implements Registerable {

	const PAGE_SLUG = 'ndv-reviews-settings';
	const NONCE     = 'ndv_reviews_settings';

	/**
	 * Upper bound for photos per review (matches the input's max).
	 */
	const MAX_PHOTOS = 20;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Notice.
	 *
	 * @var string
	 */
	private $notice = '';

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
		// Priority 11 — after CriteriaPage (10) creates the parent menu, so the
		// submenu's page hook is computed against the real parent (not "admin_*").
		add_action( 'admin_menu', array( $this, 'register_menu' ), 11 );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
	}

	/**
	 * Add the Settings submenu (first under the menu).
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'ndv-reviews',
			__( 'Settings', 'ndv-reviews' ),
			__( 'Settings', 'ndv-reviews' ),
			Caps::manage(),
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Persist settings.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! isset( $_POST['ndv_reviews_settings_save'] ) ) {
			return;
		}
		// Nonce first, then capability, then work (PRD-00 §2.2).
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( Caps::manage() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'ndv-reviews' ), 403 );
		}

		// Only the public post types the screen offers may be stored.
		$cpts = isset( $_POST['reviewable_post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['reviewable_post_types'] ) ) : array();
		$cpts = array_values( array_intersect( $cpts, array_keys( $this->offered_post_types() ) ) );

		$schema_mode = isset( $_POST['schema_mode'] ) ? sanitize_key( wp_unslash( $_POST['schema_mode'] ) ) : 'auto';
		if ( ! in_array( $schema_mode, array( 'auto', 'plugin', 'off' ), true ) ) {
			$schema_mode = 'auto';
		}

		// One captcha provider (RR-13). `recaptcha_enabled` mirrors it, so older
		// code (a rollback, a restored option without the new key) agrees.
		$provider = isset( $_POST['captcha_provider'] ) ? sanitize_key( wp_unslash( $_POST['captcha_provider'] ) ) : 'none';
		if ( ! in_array( $provider, \NdvReviews\Forms\AntiSpam::PROVIDERS, true ) ) {
			$provider = 'none';
		}

		$values = array(
			'enable_reviews'           => ! empty( $_POST['enable_reviews'] ),
			'reviewable_post_types'    => $cpts,
			'allow_guest_reviews'      => ! empty( $_POST['allow_guest_reviews'] ),
			'photo_uploads'            => ! empty( $_POST['photo_uploads'] ),
			'max_photos'               => isset( $_POST['max_photos'] ) ? min( self::MAX_PHOTOS, absint( $_POST['max_photos'] ) ) : 5,
			'captcha_provider'         => $provider,
			'recaptcha_enabled'        => 'recaptcha' === $provider,
			'recaptcha_site_key'       => isset( $_POST['recaptcha_site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['recaptcha_site_key'] ) ) : '',
			'turnstile_site_key'       => isset( $_POST['turnstile_site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['turnstile_site_key'] ) ) : '',
			'hcaptcha_site_key'        => isset( $_POST['hcaptcha_site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['hcaptcha_site_key'] ) ) : '',
			'schema_mode'              => $schema_mode,
			'remove_data_on_uninstall' => ! empty( $_POST['remove_data_on_uninstall'] ),
		);

		// Secrets are never printed back, so an empty field keeps the saved
		// one; the "Remove" box clears it.
		foreach ( array( 'recaptcha_secret', 'turnstile_secret', 'hcaptcha_secret' ) as $key ) {
			$secret = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( ! empty( $_POST[ $key . '_remove' ] ) ) {
				$values[ $key ] = '';
			} elseif ( '' !== $secret ) {
				$values[ $key ] = $secret;
			}
		}

		// Keys features registered for this page (RR-00 F6); other pages' keys
		// are left as stored.
		$values = array_merge( SettingsFields::sanitize_page( 'settings', $_POST ), $values );

		$this->settings->update( $values );

		$this->notice = __( 'Settings saved.', 'ndv-reviews' );
	}

	/**
	 * Public post types (other than products and attachments) the screen
	 * offers as reviewable.
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	private function offered_post_types() {
		$cpts = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		);
		unset( $cpts['product'], $cpts['attachment'] );

		return $cpts;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Caps::manage() ) ) {
			return;
		}
		$s = $this->settings;

		$cpts    = $this->offered_post_types();
		$enabled = (array) $s->get( 'reviewable_post_types', array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'ndv-reviews' ); ?></h1>

			<?php if ( '' !== $this->notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $this->notice ); ?></p></div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( self::NONCE ); ?>

				<?php // ── Card: Collection ── ?>
				<div class="ndv-reviews-card">
					<div class="ndv-reviews-card-header"><h2><?php esc_html_e( 'Collection', 'ndv-reviews' ); ?></h2></div>
					<div class="ndv-reviews-field">
						<label style="font-weight:700;"><?php esc_html_e( 'Reviews', 'ndv-reviews' ); ?></label>
						<label style="display:flex;align-items:center;gap:8px;font-weight:400;margin-bottom:8px;">
							<input type="checkbox" name="enable_reviews" value="1" <?php checked( (bool) $s->get( 'enable_reviews' ) ); ?> />
							<?php esc_html_e( 'Enable reviews', 'ndv-reviews' ); ?>
						</label>
						<label style="display:flex;align-items:center;gap:8px;font-weight:400;">
							<input type="checkbox" name="allow_guest_reviews" value="1" <?php checked( (bool) $s->get( 'allow_guest_reviews' ) ); ?> />
							<?php esc_html_e( 'Allow guest (logged-out) reviews', 'ndv-reviews' ); ?>
						</label>
					</div>

					<?php if ( ! empty( $cpts ) ) : ?>
					<div class="ndv-reviews-field" style="margin-top:18px;">
						<label style="font-weight:700;"><?php esc_html_e( 'Also collect reviews on', 'ndv-reviews' ); ?></label>
						<span class="description" style="display:block;margin-bottom:10px;"><?php esc_html_e( 'WooCommerce products are always reviewable. Add other public post types here.', 'ndv-reviews' ); ?></span>
						<div style="display:flex;flex-wrap:wrap;gap:10px;">
							<?php foreach ( $cpts as $cpt ) : ?>
								<label style="display:inline-flex;align-items:center;gap:7px;background:var(--ndv-reviews-haze);border-radius:8px;padding:7px 12px;font-weight:500;cursor:pointer;">
									<input type="checkbox" name="reviewable_post_types[]" value="<?php echo esc_attr( $cpt->name ); ?>" <?php checked( in_array( $cpt->name, $enabled, true ) ); ?> />
									<?php echo esc_html( $cpt->labels->singular_name ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>

					<div class="ndv-reviews-field" style="margin-top:18px;">
						<label style="font-weight:700;"><?php esc_html_e( 'Photo uploads', 'ndv-reviews' ); ?></label>
						<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
							<label style="display:flex;align-items:center;gap:7px;font-weight:400;">
								<input type="checkbox" name="photo_uploads" value="1" <?php checked( (bool) $s->get( 'photo_uploads' ) ); ?> />
								<?php esc_html_e( 'Allow photo uploads', 'ndv-reviews' ); ?>
							</label>
							<label style="display:flex;align-items:center;gap:7px;font-weight:400;color:var(--ndv-reviews-slate);">
								<?php esc_html_e( 'Max per review:', 'ndv-reviews' ); ?>
								<input type="number" name="max_photos" min="0" max="<?php echo esc_attr( self::MAX_PHOTOS ); ?>" value="<?php echo esc_attr( $s->get( 'max_photos', 5 ) ); ?>" style="width:60px;" />
							</label>
						</div>
					</div>
				</div>

				<?php // ── Card: Spam protection ── ?>
				<div class="ndv-reviews-card">
					<div class="ndv-reviews-card-header"><h2><?php esc_html_e( 'Spam Protection', 'ndv-reviews' ); ?></h2></div>
					<?php
					$ndv_reviews_provider  = \NdvReviews\Forms\AntiSpam::provider();
					$ndv_reviews_providers = array(
						'recaptcha' => array( __( 'Google reCAPTCHA v3', 'ndv-reviews' ), 'https://www.google.com/recaptcha/admin', '6Lcxxx...' ),
						'turnstile' => array( __( 'Cloudflare Turnstile', 'ndv-reviews' ), 'https://dash.cloudflare.com/?to=/:account/turnstile', '0x4AAAAAAA...' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Admin link to the provider dashboard for getting keys, not loaded content.
						'hcaptcha'  => array( __( 'hCaptcha', 'ndv-reviews' ), 'https://dashboard.hcaptcha.com/sites', '10000000-ffff-...' ),
					);
					?>
					<div class="ndv-reviews-field">
						<label for="ndv-reviews-captcha-provider" style="font-weight:600;"><?php esc_html_e( 'Captcha', 'ndv-reviews' ); ?></label>
						<select id="ndv-reviews-captcha-provider" name="captcha_provider">
							<option value="none" <?php selected( 'none', $ndv_reviews_provider ); ?>><?php esc_html_e( 'None', 'ndv-reviews' ); ?></option>
							<?php foreach ( $ndv_reviews_providers as $ndv_reviews_key => $ndv_reviews_def ) : ?>
								<option value="<?php echo esc_attr( $ndv_reviews_key ); ?>" <?php selected( $ndv_reviews_key, $ndv_reviews_provider ); ?>><?php echo esc_html( $ndv_reviews_def[0] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'A captcha loads a script from the provider on pages that show a review form. It\'s off by default. Choose one only if you get spam.', 'ndv-reviews' ); ?></p>
						<?php if ( 'none' !== $ndv_reviews_provider && isset( $ndv_reviews_providers[ $ndv_reviews_provider ] ) && ! \NdvReviews\Forms\AntiSpam::configured( $ndv_reviews_provider ) ) : ?>
							<div class="notice notice-warning inline"><p>
								<?php
								printf(
									/* translators: %s: captcha provider name. */
									esc_html__( '%s needs both keys. Without the site key no captcha shows; without the secret key nothing is checked.', 'ndv-reviews' ),
									esc_html( $ndv_reviews_providers[ $ndv_reviews_provider ][0] )
								);
								?>
							</p></div>
						<?php endif; ?>
						<?php
						$ndv_reviews_outage = \NdvReviews\Forms\AntiSpam::last_unreachable();
						if ( $ndv_reviews_outage && $ndv_reviews_outage['provider'] === $ndv_reviews_provider && isset( $ndv_reviews_providers[ $ndv_reviews_provider ] ) ) :
							?>
							<div class="notice notice-warning inline"><p>
								<?php
								printf(
									/* translators: 1: captcha provider name, 2: date and time, 3: error message. */
									esc_html__( '%1$s could not be reached on %2$s (%3$s). Reviews sent while it is unreachable are accepted without the captcha check and held for moderation. If this keeps happening, check that your server can connect to the provider.', 'ndv-reviews' ),
									esc_html( $ndv_reviews_providers[ $ndv_reviews_provider ][0] ),
									esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ndv_reviews_outage['time'] ) ),
									esc_html( $ndv_reviews_outage['error'] )
								);
								?>
							</p></div>
						<?php endif; ?>
					</div>
					<?php foreach ( $ndv_reviews_providers as $ndv_reviews_key => $ndv_reviews_def ) : ?>
						<fieldset class="ndv-reviews-field ndv-reviews-captcha-keys" data-provider="<?php echo esc_attr( $ndv_reviews_key ); ?>" style="margin-top:14px;">
							<legend style="font-weight:600;"><?php echo esc_html( $ndv_reviews_def[0] ); ?></legend>
							<p class="description"><a href="<?php echo esc_url( $ndv_reviews_def[1] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get your keys from the provider', 'ndv-reviews' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ndv-reviews' ); ?></span></a></p>
							<div class="ndv-reviews-field-row">
								<div class="ndv-reviews-field">
									<label for="ndv-reviews-<?php echo esc_attr( $ndv_reviews_key ); ?>-site-key"><?php esc_html_e( 'Site key', 'ndv-reviews' ); ?></label>
									<input type="text" id="ndv-reviews-<?php echo esc_attr( $ndv_reviews_key ); ?>-site-key" name="<?php echo esc_attr( $ndv_reviews_key ); ?>_site_key" value="<?php echo esc_attr( (string) $s->get( $ndv_reviews_key . '_site_key' ) ); ?>" placeholder="<?php echo esc_attr( $ndv_reviews_def[2] ); ?>" />
								</div>
								<div class="ndv-reviews-field">
									<?php SettingsFields::render_secret_input( $ndv_reviews_key . '_secret', __( 'Secret key', 'ndv-reviews' ), '' !== (string) $s->get( $ndv_reviews_key . '_secret' ) ); ?>
								</div>
							</div>
						</fieldset>
					<?php endforeach; ?>
					<?php
					// Without JS every key group shows; with JS only the chosen one.
					wp_print_inline_script_tag( "(function(){var s=document.getElementById('ndv-reviews-captcha-provider');if(!s){return;}function t(){document.querySelectorAll('.ndv-reviews-captcha-keys').forEach(function(g){g.style.display=g.getAttribute('data-provider')===s.value?'':'none';});}s.addEventListener('change',t);t();})();" );
					?>
				</div>

				<?php
				// ── Card: Reviews and trust (RR-00 F6) ── shown once a feature registers a field.
				if ( SettingsFields::card_fields( 'settings', 'trust' ) ) :
					?>
					<div class="ndv-reviews-card">
						<div class="ndv-reviews-card-header"><h2><?php esc_html_e( 'Reviews and trust', 'ndv-reviews' ); ?></h2></div>
						<?php SettingsFields::render_card_fields( 'settings', 'trust', $s->all() ); ?>
					</div>
				<?php endif; ?>

				<?php // ── Card: SEO & Advanced ── ?>
				<div class="ndv-reviews-card">
					<div class="ndv-reviews-card-header"><h2><?php esc_html_e( 'SEO & Advanced', 'ndv-reviews' ); ?></h2></div>
					<div class="ndv-reviews-field">
						<label><?php esc_html_e( 'Schema markup (JSON-LD)', 'ndv-reviews' ); ?></label>
						<select name="schema_mode" style="max-width:340px;">
							<option value="auto"   <?php selected( $s->get( 'schema_mode' ), 'auto' ); ?>><?php esc_html_e( 'Automatic: add ratings to WooCommerce\'s product schema; skip standalone schema if an SEO plugin is active (recommended)', 'ndv-reviews' ); ?></option>
							<option value="plugin" <?php selected( $s->get( 'schema_mode' ), 'plugin' ); ?>><?php esc_html_e( 'Always: also output standalone product schema when an SEO plugin is active', 'ndv-reviews' ); ?></option>
							<option value="off"    <?php selected( $s->get( 'schema_mode' ), 'off' ); ?>><?php esc_html_e( 'Off: add no review schema', 'ndv-reviews' ); ?></option>
						</select>
					</div>
					<?php SettingsFields::render_card_fields( 'settings', 'seo', $s->all() ); // RR-25: product identifiers. ?>
					<div class="ndv-reviews-field" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--ndv-reviews-line);">
						<label style="display:flex;align-items:center;gap:8px;font-weight:400;color:var(--ndv-reviews-slate);">
							<input type="checkbox" name="remove_data_on_uninstall" value="1" <?php checked( (bool) $s->get( 'remove_data_on_uninstall' ) ); ?> />
							<?php esc_html_e( 'Delete all NDV Reviews data when the plugin is uninstalled', 'ndv-reviews' ); ?>
						</label>
					</div>
				</div>

				<div style="margin-top:4px;">
					<button type="submit" name="ndv_reviews_settings_save" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'ndv-reviews' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}
}
