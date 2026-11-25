<?php
/**
 * Admin screen: review questions (RR-11).
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Admin;

use RosetteReviews\Reviews\ReviewFieldRepository;
use RosetteReviews\Support\Caps;
use RosetteReviews\Support\Registerable;

defined( 'ABSPATH' ) || exit;

/**
 * Reviews → Review Questions: add, edit, reorder, activate and delete the
 * questions shown on every customer review form.
 */
class QuestionsPage implements Registerable {

	const PAGE_SLUG = 'rosette-reviews-questions';
	const NONCE     = 'rosette_reviews_review_fields';

	/**
	 * Questions.
	 *
	 * @var ReviewFieldRepository
	 */
	private $fields;

	/**
	 * Notices for this request.
	 *
	 * @var array<int,array{type:string,message:string}>
	 */
	private $notices = array();

	/**
	 * Constructor.
	 *
	 * @param ReviewFieldRepository $fields Questions.
	 */
	public function __construct( ReviewFieldRepository $fields ) {
		$this->fields = $fields;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
	}

	/**
	 * Add the submenu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			CriteriaPage::MENU_SLUG,
			__( 'Review Questions', 'rosette-reviews' ),
			__( 'Review Questions', 'rosette-reviews' ),
			Caps::manage( 'questions' ),
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Handle the screen's POSTs: nonce, then capability, then work.
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( ! isset( $_POST['rosette_reviews_fields_do'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; the nonce is checked next.
			return;
		}
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( Caps::manage( 'questions' ) ) ) {
			wp_die( esc_html__( 'You are not allowed to manage review questions.', 'rosette-reviews' ), 403 );
		}

		$do = sanitize_key( wp_unslash( $_POST['rosette_reviews_fields_do'] ) );
		$id = isset( $_POST['rosette_reviews_id'] ) ? absint( wp_unslash( $_POST['rosette_reviews_id'] ) ) : 0;

		if ( 'save' === $do ) {
			$data   = array(
				'label'    => isset( $_POST['rosette_reviews_label'] ) ? sanitize_text_field( wp_unslash( $_POST['rosette_reviews_label'] ) ) : '',
				'type'     => isset( $_POST['rosette_reviews_type'] ) ? sanitize_key( wp_unslash( $_POST['rosette_reviews_type'] ) ) : 'text',
				'options'  => isset( $_POST['rosette_reviews_options'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rosette_reviews_options'] ) ) : '',
				'required' => ! empty( $_POST['rosette_reviews_required'] ),
			);
			$before = $id ? $this->fields->find( $id ) : null;
			$result = $id ? $this->fields->update( $id, $data ) : $this->fields->insert( $data );
			// A retyped question keeps its old answers exactly as written.
			if ( $before && ! is_wp_error( $result ) && $before['type'] !== $data['type'] ) {
				$answered = $this->fields->count_answers( $id );
				if ( $answered ) {
					$this->notices[] = array(
						'type'    => 'warning',
						'message' => sprintf(
							/* translators: %s: number of reviews. */
							_n( '%s review has an answer to this question; it keeps its text.', '%s reviews have answers to this question; they keep their text.', $answered, 'rosette-reviews' ),
							number_format_i18n( $answered )
						),
					);
				}
			}
			if ( ! is_wp_error( $result ) ) {
				$saved = $id ? $id : (int) $result;

				/**
				 * Fires after a review question was saved (add-ons save their own fields).
				 *
				 * @param int   $id   Question id.
				 * @param array $post The posted data, unslashed and sanitized as text.
				 */
				do_action( 'rosette_reviews_review_fields_saved', $saved, map_deep( wp_unslash( $_POST ), 'sanitize_text_field' ) );
			}
			$this->push( $result, $id ? __( 'Question saved.', 'rosette-reviews' ) : __( 'Question added.', 'rosette-reviews' ) );
		} elseif ( 'delete' === $do ) {
			$this->push( $this->fields->delete( $id ) ? true : new \WP_Error( 'rosette_reviews_field_missing', __( 'That question no longer exists.', 'rosette-reviews' ) ), __( 'Question deleted.', 'rosette-reviews' ) );
		} elseif ( 'toggle' === $do ) {
			$status = isset( $_POST['rosette_reviews_status'] ) && 'active' === $_POST['rosette_reviews_status'] ? 'active' : 'inactive';
			$this->push( $this->fields->update( $id, array( 'status' => $status ) ), __( 'Question updated.', 'rosette-reviews' ) );
		} elseif ( 'up' === $do || 'down' === $do ) {
			$this->fields->move( $id, $do );
		}
	}

	/**
	 * Record a notice.
	 *
	 * @param mixed  $result  Result.
	 * @param string $success Success text.
	 * @return void
	 */
	private function push( $result, $success ) {
		$this->notices[] = is_wp_error( $result )
			? array(
				'type'    => 'error',
				'message' => $result->get_error_message(),
			)
			: array(
				'type'    => 'success',
				'message' => $success,
			);
	}

	/**
	 * Type labels.
	 *
	 * @return array<string,string>
	 */
	private static function types() {
		return array(
			'choice' => __( 'Choice', 'rosette-reviews' ),
			'text'   => __( 'Short text', 'rosette-reviews' ),
			'yesno'  => __( 'Yes or no', 'rosette-reviews' ),
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Caps::manage( 'questions' ) ) ) {
			return;
		}
		$all    = $this->fields->get_all();
		$active = $this->fields->count_active();
		$max    = $this->fields->max_active();
		$types  = self::types();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which question to prefill.
		$edit_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$editing = $edit_id ? $this->fields->find( $edit_id ) : null;
		$ids     = array_keys( $all );
		$live    = $this->fields->get_active();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Review Questions', 'rosette-reviews' ); ?></h1>
			<?php foreach ( $this->notices as $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( in_array( $notice['type'], array( 'error', 'warning' ), true ) ? $notice['type'] : 'success' ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endforeach; ?>
			<?php if ( ! $this->fields->ready() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Rosette Reviews is finishing a database update. Questions are available once it is done.', 'rosette-reviews' ); ?></p></div>
			<?php endif; ?>

			<div class="rosette-reviews-card">
				<div class="rosette-reviews-card-header"><h2><?php esc_html_e( 'Questions', 'rosette-reviews' ); ?></h2></div>
				<p class="description">
					<?php
					echo esc_html(
						PHP_INT_MAX === $max
							? sprintf(
								/* translators: %s: active questions. */
								_n( 'Customers see active questions on every review form, after their review text. %s question active.', 'Customers see active questions on every review form, after their review text. %s questions active.', $active, 'rosette-reviews' ),
								number_format_i18n( $active )
							)
							: sprintf(
								/* translators: 1: active questions, 2: maximum set for this site. */
								__( 'Customers see active questions on every review form, after their review text. %1$s of %2$s questions active.', 'rosette-reviews' ),
								number_format_i18n( $active ),
								number_format_i18n( $max )
							)
					);
					?>
				</p>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Question', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'Type', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'Options', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'Required', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'Active', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'CSV column', 'rosette-reviews' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'rosette-reviews' ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $all ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No questions yet.', 'rosette-reviews' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $all as $id => $field ) : ?>
						<?php $at = array_search( $id, $ids, true ); ?>
						<tr>
							<td><?php echo esc_html( $field['label'] ); ?></td>
							<td><?php echo esc_html( $types[ $field['type'] ] ?? $field['type'] ); ?></td>
							<td><?php echo esc_html( implode( ', ', $field['options'] ) ); ?></td>
							<td><?php echo esc_html( $field['required'] ? __( 'Yes', 'rosette-reviews' ) : __( 'No', 'rosette-reviews' ) ); ?></td>
							<td>
								<?php
								if ( 'active' !== $field['status'] ) {
									esc_html_e( 'No', 'rosette-reviews' );
								} elseif ( isset( $live[ $id ] ) ) {
									esc_html_e( 'Yes', 'rosette-reviews' );
								} else {
									esc_html_e( 'Yes, but not shown (over the limit)', 'rosette-reviews' );
								}
								?>
							</td>
							<td><code>q_<?php echo esc_html( $field['slug'] ); ?></code></td>
							<td>
								<form method="post" style="display:inline;">
									<?php wp_nonce_field( self::NONCE ); ?>
									<input type="hidden" name="rosette_reviews_id" value="<?php echo (int) $id; ?>" />
									<button type="submit" class="button button-small" name="rosette_reviews_fields_do" value="up" <?php disabled( 0 === $at ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: question. */ __( 'Move up: %s', 'rosette-reviews' ), $field['label'] ) ); ?>">↑</button>
									<button type="submit" class="button button-small" name="rosette_reviews_fields_do" value="down" <?php disabled( count( $ids ) - 1 === $at ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: question. */ __( 'Move down: %s', 'rosette-reviews' ), $field['label'] ) ); ?>">↓</button>
								</form>
								<a class="button button-small" href="
								<?php
								echo esc_url(
									add_query_arg(
										array(
											'page' => self::PAGE_SLUG,
											'edit' => $id,
										),
										admin_url( 'admin.php' )
									)
								);
								?>
																		"><?php esc_html_e( 'Edit', 'rosette-reviews' ); ?></a>
								<form method="post" style="display:inline;">
									<?php wp_nonce_field( self::NONCE ); ?>
									<input type="hidden" name="rosette_reviews_id" value="<?php echo (int) $id; ?>" />
									<input type="hidden" name="rosette_reviews_status" value="<?php echo 'active' === $field['status'] ? 'inactive' : 'active'; ?>" />
									<button type="submit" class="button button-small" name="rosette_reviews_fields_do" value="toggle"><?php echo esc_html( 'active' === $field['status'] ? __( 'Deactivate', 'rosette-reviews' ) : __( 'Activate', 'rosette-reviews' ) ); ?></button>
								</form>
								<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this question? Its answers stop showing on reviews.', 'rosette-reviews' ) ); ?>');">
									<?php wp_nonce_field( self::NONCE ); ?>
									<input type="hidden" name="rosette_reviews_id" value="<?php echo (int) $id; ?>" />
									<button type="submit" class="button button-small button-link-delete" name="rosette_reviews_fields_do" value="delete"><?php esc_html_e( 'Delete', 'rosette-reviews' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="rosette-reviews-card">
				<div class="rosette-reviews-card-header"><h2><?php echo esc_html( $editing ? __( 'Edit question', 'rosette-reviews' ) : __( 'Add a question', 'rosette-reviews' ) ); ?></h2></div>
				<?php if ( ! $editing && $active >= $max ) : ?>
					<div class="notice notice-info inline"><p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: active questions, 2: maximum. */
								__( '%1$s of %2$s questions active. Deactivate one to add another.', 'rosette-reviews' ),
								number_format_i18n( $active ),
								number_format_i18n( $max )
							)
						);
						?>
					</p></div>
				<?php else : ?>
					<?php
					$field = $editing ? $editing : array(
						'id'       => 0,
						'label'    => '',
						'type'     => 'choice',
						'options'  => array(),
						'required' => false,
						'slug'     => '',
						'status'   => 'active',
						'position' => 0,
					);
					?>
					<form method="post">
						<?php wp_nonce_field( self::NONCE ); ?>
						<input type="hidden" name="rosette_reviews_id" value="<?php echo (int) $field['id']; ?>" />
						<p><label for="rosette-reviews-label"><?php esc_html_e( 'Question', 'rosette-reviews' ); ?></label><br>
							<input type="text" id="rosette-reviews-label" name="rosette_reviews_label" class="regular-text" maxlength="191" required value="<?php echo esc_attr( $field['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. How does it fit?', 'rosette-reviews' ); ?>" /></p>
						<p><label for="rosette-reviews-type"><?php esc_html_e( 'Type', 'rosette-reviews' ); ?></label><br>
							<select id="rosette-reviews-type" name="rosette_reviews_type">
								<?php foreach ( $types as $key => $text ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $field['type'], $key ); ?>><?php echo esc_html( $text ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p><label for="rosette-reviews-options"><?php esc_html_e( 'Options (one per line, for Choice)', 'rosette-reviews' ); ?></label><br>
							<textarea id="rosette-reviews-options" name="rosette_reviews_options" rows="5" class="regular-text"><?php echo esc_textarea( implode( "\n", (array) $field['options'] ) ); ?></textarea></p>
						<p><label><input type="checkbox" name="rosette_reviews_required" value="1" <?php checked( ! empty( $field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'rosette-reviews' ); ?></label></p>
						<?php
						/**
						 * Fires inside the question form (add-ons add their own controls).
						 *
						 * @param array<string,mixed> $field The question being edited (id 0 when new).
						 */
						do_action( 'rosette_reviews_review_field_form_after', $field );
						?>
						<p>
							<button type="submit" class="button button-primary" name="rosette_reviews_fields_do" value="save"><?php echo esc_html( $editing ? __( 'Save question', 'rosette-reviews' ) : __( 'Add question', 'rosette-reviews' ) ); ?></button>
							<?php if ( $editing ) : ?>
								<a class="button" href="<?php echo esc_url( add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'rosette-reviews' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Answers show on the review card, can be edited on the review\'s Edit screen, and are exported and imported as CSV columns named q_ followed by the question\'s slug.', 'rosette-reviews' ); ?></p>
			</div>
		</div>
		<?php
	}
}
