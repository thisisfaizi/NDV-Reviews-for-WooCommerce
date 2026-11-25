<?php
/**
 * GDPR: personal-data export and erasure for reviews.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Privacy;

use RosetteReviews\Support\Registerable;
use RosetteReviews\Support\Db;
use RosetteReviews\Moderation\Actions;
use RosetteReviews\Reviews\PostTypes;
use RosetteReviews\Reviews\Votes;
use RosetteReviews\Collection\TokenRepository;
use RosetteReviews\Requests\Mailer;
use RosetteReviews\Requests\RequestRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Integrates reviews (and their media/votes/consent), review-request emails,
 * review links and the unsubscribe list with WordPress's built-in Personal
 * Data Exporter and Eraser.
 */
class Privacy implements Registerable {

	/**
	 * Reviews handled per exporter/eraser page.
	 */
	const PER_PAGE = 50;

	/**
	 * Token repository.
	 *
	 * @var TokenRepository|null
	 */
	private $tokens;

	/**
	 * Mailer (suppression list).
	 *
	 * @var Mailer|null
	 */
	private $mailer;

	/**
	 * Request log.
	 *
	 * @var RequestRepository|null
	 */
	private $requests;

	/**
	 * Constructor. Dependencies are optional so `new Privacy()` keeps working;
	 * without them only the review data is handled.
	 *
	 * @param TokenRepository|null   $tokens   Token repository.
	 * @param Mailer|null            $mailer   Mailer.
	 * @param RequestRepository|null $requests Request log.
	 */
	public function __construct( ?TokenRepository $tokens = null, ?Mailer $mailer = null, ?RequestRepository $requests = null ) {
		$this->tokens   = $tokens;
		$this->mailer   = $mailer;
		$this->requests = $requests;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string,mixed> $exporters Exporters.
	 * @return array<string,mixed>
	 */
	public function register_exporter( $exporters ) {
		$exporters['rosette-reviews'] = array(
			'exporter_friendly_name' => __( 'Rosette Reviews', 'rosette-reviews' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string,mixed> $erasers Erasers.
	 * @return array<string,mixed>
	 */
	public function register_eraser( $erasers ) {
		$erasers['rosette-reviews'] = array(
			'eraser_friendly_name' => __( 'Rosette Reviews', 'rosette-reviews' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export rows for a review's question answers (RR-11).
	 *
	 * @param int $comment_id Review.
	 * @return array<int,array{name:string,value:string}>
	 */
	private function answer_rows( $comment_id ) {
		$rows = array();
		foreach ( \RosetteReviews\Plugin::instance()->container()->get( 'review_fields' )->answers_for_export( (int) $comment_id ) as $answer ) {
			$rows[] = array(
				/* translators: %s: review question. */
				'name'  => sprintf( __( 'Question: %s', 'rosette-reviews' ), $answer['label'] ),
				'value' => $answer['value'],
			);
		}

		return $rows;
	}

	/**
	 * A stored UTC datetime labelled as UTC for the export; empty stays empty.
	 *
	 * @param string|null $value MySQL datetime in UTC.
	 * @return string
	 */
	private static function utc( $value ) {
		$value = (string) $value;

		return '' === $value || '0000-00-00 00:00:00' === $value ? '' : $value . ' UTC';
	}

	/**
	 * One page of an email's reviews on every reviewable post type.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return \WP_Comment[]
	 */
	private function reviews_for( $email, $page ) {
		$args = array(
			'type__in'  => array( 'review', 'comment' ),
			'post_type' => PostTypes::all(),
			'status'    => 'all',
			'fields'    => 'ids',
		);
		$ids  = (array) get_comments( $args + array( 'author_email' => $email ) );

		// Also the account's own reviews, whose stored address may differ (the
		// account email changed since). Erasure sets user_id to 0, so a review
		// stops matching once it is erased and every erase pass can read page 1.
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$ids = array_merge( $ids, (array) get_comments( $args + array( 'user_id' => $user->ID ) ) );
		}

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		$ids = array_slice( $ids, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
		if ( ! $ids ) {
			return array();
		}

		return (array) get_comments(
			array(
				'comment__in' => $ids,
				'status'      => 'all',
				'orderby'     => 'comment_ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Export a user's reviews, review-request log and unsubscribe status.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data:array,done:bool}
	 */
	public function export( $email, $page = 1 ) {
		global $wpdb;

		$data     = array();
		$comments = $this->reviews_for( $email, $page );
		$rc_table = esc_sql( Db::table( 'review_criteria' ) );
		$cr_table = esc_sql( Db::table( 'criteria' ) );
		$media    = esc_sql( Db::table( 'review_media' ) );

		foreach ( $comments as $comment ) {
			$id        = (int) $comment->comment_ID;
			$fields    = array(
				array(
					'name'  => __( 'Product', 'rosette-reviews' ),
					'value' => get_the_title( $comment->comment_post_ID ),
				),
				array(
					'name'  => __( 'Name shown', 'rosette-reviews' ),
					'value' => $comment->comment_author,
				),
				array(
					'name'  => __( 'Rating', 'rosette-reviews' ),
					'value' => (string) get_comment_meta( $id, '_rosette_reviews_overall_rating', true ),
				),
				array(
					'name'  => __( 'Title', 'rosette-reviews' ),
					'value' => (string) get_comment_meta( $id, '_rosette_reviews_title', true ),
				),
				array(
					'name'  => __( 'Review', 'rosette-reviews' ),
					'value' => $comment->comment_content,
				),
				...$this->answer_rows( $id ),
				array(
					'name'  => __( 'Date', 'rosette-reviews' ),
					'value' => $comment->comment_date,
				),
			);
			$purchased = (string) get_comment_meta( $id, '_rosette_reviews_purchased_at', true );
			if ( '' !== $purchased ) {
				$fields[] = array(
					'name'  => __( 'Purchase date used for this review', 'rosette-reviews' ),
					'value' => get_date_from_gmt( $purchased ),
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from Db::table(), value placeholdered.
			$scores = $wpdb->get_results( $wpdb->prepare( "SELECT c.name, rc.rating FROM `{$rc_table}` rc INNER JOIN `{$cr_table}` c ON c.id = rc.criteria_id WHERE rc.comment_id = %d", $id ) );
			foreach ( (array) $scores as $score ) {
				$fields[] = array(
					/* translators: %s: rating criterion name. */
					'name'  => sprintf( __( 'Rating: %s', 'rosette-reviews' ), $score->name ),
					'value' => (string) (float) $score->rating,
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table(), value placeholdered.
			$files = $wpdb->get_results( $wpdb->prepare( "SELECT url, type FROM `{$media}` WHERE comment_id = %d ORDER BY position ASC", $id ) );
			foreach ( (array) $files as $file ) {
				if ( empty( $file->url ) ) {
					continue;
				}
				$fields[] = array(
					'name'  => 'video' === $file->type ? __( 'Video', 'rosette-reviews' ) : __( 'Photo', 'rosette-reviews' ),
					'value' => esc_url( $file->url ),
				);
			}

			$data[] = array(
				'group_id'    => 'rosette_reviews_reviews',
				'group_label' => __( 'Product Reviews', 'rosette-reviews' ),
				'item_id'     => 'rosette-reviews-review-' . $id,
				'data'        => $fields,
			);
		}

		$done = count( $comments ) < self::PER_PAGE;

		// Request log and unsubscribe status are small; add them with the last page.
		if ( $done ) {
			if ( $this->requests ) {
				foreach ( $this->requests->for_email( $email ) as $row ) {
					$data[] = array(
						'group_id'    => 'rosette_reviews_review_requests',
						'group_label' => __( 'Review request emails', 'rosette-reviews' ),
						'item_id'     => 'rosette-reviews-request-' . (int) $row->id,
						'data'        => array(
							array(
								'name'  => __( 'Order', 'rosette-reviews' ),
								'value' => (string) $row->order_id,
							),
							array(
								'name'  => __( 'Status', 'rosette-reviews' ),
								'value' => (string) $row->status,
							),
							array(
								'name'  => __( 'Scheduled', 'rosette-reviews' ),
								'value' => self::utc( $row->scheduled_at ),
							),
							array(
								'name'  => __( 'Sent', 'rosette-reviews' ),
								'value' => self::utc( $row->sent_at ),
							),
							array(
								'name'  => __( 'Source', 'rosette-reviews' ),
								'value' => isset( $row->source ) ? (string) $row->source : '',
							),
							array(
								'name'  => __( 'Link opened', 'rosette-reviews' ),
								'value' => self::utc( $row->opened_at ?? '' ),
							),
							array(
								'name'  => __( 'Reviewed', 'rosette-reviews' ),
								'value' => self::utc( $row->reviewed_at ?? '' ),
							),
							array(
								'name'  => __( 'First name (from an uploaded list)', 'rosette-reviews' ),
								'value' => (string) ( \RosetteReviews\Requests\RequestRepository::meta( $row )['first_name'] ?? '' ),
							),
						),
					);
				}
			}

			if ( $this->mailer && $this->mailer->is_suppressed( $email ) ) {
				$data[] = array(
					'group_id'    => 'rosette_reviews_review_requests',
					'group_label' => __( 'Review request emails', 'rosette-reviews' ),
					'item_id'     => 'rosette-reviews-unsubscribed',
					'data'        => array(
						array(
							'name'  => __( 'Unsubscribed from review requests', 'rosette-reviews' ),
							'value' => __( 'Yes', 'rosette-reviews' ),
						),
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/**
	 * Delete the helpful votes an account cast on reviews; each review's
	 * count follows its remaining votes.
	 *
	 * @param string $email Email address.
	 * @return bool Whether anything changed.
	 */
	private function votes_erase( $email ) {
		global $wpdb;

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return false;
		}

		$table = esc_sql( Db::table( 'review_votes' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table(); values placeholdered.
		$comment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT comment_id FROM `{$table}` WHERE user_id = %d", (int) $user->ID ) );
		$deleted     = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE user_id = %d", (int) $user->ID ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $comment_ids as $comment_id ) {
			Votes::recount( (int) $comment_id );
		}

		return $deleted > 0;
	}

	/**
	 * Erase a user's personal data: anonymize their reviews (removing photos,
	 * votes and identifying meta), drop the address from the request log,
	 * delete their review links, and keep any unsubscribe as a hash only.
	 *
	 * Erased reviews no longer match the email, so every pass reads page 1.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based; unused, see above).
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public function erase( $email, $page = 1 ) {
		global $wpdb;

		$removed  = false;
		$comments = $this->reviews_for( $email, 1 );

		foreach ( $comments as $comment ) {
			$id = (int) $comment->comment_ID;

			// Direct update: wp_update_comment() would re-run comment filters
			// and date handling on a row we only want to strip.
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->comments,
				array(
					'comment_author'       => __( 'Anonymous', 'rosette-reviews' ),
					'comment_author_email' => '',
					'comment_author_IP'    => '',
					'comment_author_url'   => '',
					'comment_agent'        => '',
					'user_id'              => 0,
				),
				array( 'comment_ID' => $id ),
				array( '%s', '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);
			clean_comment_cache( $id );

			$media_table = esc_sql( Db::table( 'review_media' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table(), value placeholdered.
			$attachment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM `{$media_table}` WHERE comment_id = %d", $id ) );
			$wpdb->delete( $media_table, array( 'comment_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $attachment_ids as $attachment_id ) {
				// Erasure must remove the customer's photo itself (may carry
				// EXIF/geolocation), not just the row that pointed to it. Library
				// items an admin picked, or that another review still uses, stay.
				Actions::delete_photo_if_unused( (int) $attachment_id, $id );
			}

			$wpdb->delete( Db::table( 'review_votes' ), array( 'comment_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Votes::recount( $id );
			delete_comment_meta( $id, '_rosette_reviews_country' );
			delete_comment_meta( $id, '_rosette_reviews_consent' );
			delete_comment_meta( $id, '_rosette_reviews_title' );
			delete_comment_meta( $id, '_rosette_reviews_order_id' );
			delete_comment_meta( $id, '_rosette_reviews_answers' );
			foreach ( array( '_rosette_reviews_risk', '_rosette_reviews_risk_reasons', '_rosette_reviews_risk_held', '_rosette_reviews_token_id', '_rosette_reviews_recovery_status', '_rosette_reviews_recovery_note', '_rosette_reviews_recovery_resolved_at', '_rosette_reviews_recovery_invited_at', '_rosette_reviews_purchased_at' ) as $extra_key ) {
				delete_comment_meta( $id, $extra_key ); // RR-21, RR-22, RR-23.
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id = %d AND meta_key LIKE %s", $id, $wpdb->esc_like( '_rosette_reviews_ans_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( $id, 'comment_meta' );
			update_comment_meta( $id, '_rosette_reviews_source', 'erased' );

			$removed = true;
		}

		$done = count( $comments ) < self::PER_PAGE;

		if ( $done ) {
			if ( $this->requests ) {
				// Pending requests to this address must never send (any origin).
				if ( $this->requests->cancel_pending_for_email( $email, __( 'Not sent: the address was erased for privacy.', 'rosette-reviews' ) ) > 0 ) {
					$removed = true;
				}
				if ( $this->requests->anonymize_email( $email ) > 0 ) {
					$removed = true;
				}
			}
			if ( $this->tokens && $this->tokens->delete_for_email( $email ) > 0 ) {
				$removed = true;
			}
			if ( $this->votes_erase( $email ) ) {
				$removed = true;
			}
			if ( $this->mailer && $this->mailer->hash_suppressed( $email ) ) {
				$removed = true;
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $done,
		);
	}
}
