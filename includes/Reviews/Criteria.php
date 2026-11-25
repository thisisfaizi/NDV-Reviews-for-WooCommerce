<?php
/**
 * Criterion value object.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Reviews;

defined( 'ABSPATH' ) || exit;

/**
 * An immutable rating criterion (e.g. "Quality").
 */
class Criteria {

	/**
	 * Criterion id.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Display name.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug;

	/**
	 * Sort position.
	 *
	 * @var int
	 */
	public $position;

	/**
	 * Status: active|inactive.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Build from a DB row.
	 *
	 * @param array<string,mixed>|object $row Row data.
	 * @return Criteria
	 */
	public static function from_row( $row ) {
		$row              = (array) $row;
		$c                = new self();
		$c->id            = isset( $row['id'] ) ? (int) $row['id'] : 0;
		/**
		 * Filter a criterion's display name (multilingual plugins translate it).
		 *
		 * @param string $name Criterion name.
		 */
		$c->name          = isset( $row['name'] ) ? (string) apply_filters( 'rosette_reviews_criteria_name', (string) $row['name'] ) : '';
		$c->slug          = isset( $row['slug'] ) ? (string) $row['slug'] : '';
		$c->position      = isset( $row['position'] ) ? (int) $row['position'] : 0;
		$c->status        = isset( $row['status'] ) ? (string) $row['status'] : 'active';

		return $c;
	}
}
