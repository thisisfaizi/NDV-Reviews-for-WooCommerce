<?php
/**
 * Small presentational HTML helpers for review display.
 *
 * @package RosetteReviews
 */

namespace RosetteReviews\Display;

defined( 'ABSPATH' ) || exit;

/**
 * Reusable, pre-escaped markup snippets shared by templates and the renderer.
 */
class Html {

	/**
	 * Render a star rating (0-5, supports halves) as accessible markup.
	 *
	 * @param float $rating Rating value.
	 * @return string Escaped HTML.
	 */
	public static function stars( $rating ) {
		$rating = max( 0, min( 5, (float) $rating ) );
		$full   = (int) floor( $rating );
		$half   = ( $rating - $full ) >= 0.25 && ( $rating - $full ) < 0.75;
		if ( ( $rating - $full ) >= 0.75 ) {
			++$full;
		}

		$out = '<span class="rosette-reviews-stars-display" role="img" aria-label="' . esc_attr(
			sprintf(
				/* translators: %s: rating out of 5. */
				__( 'Rated %s out of 5', 'rosette-reviews' ),
				number_format_i18n( $rating, 1 )
			)
		) . '">';

		for ( $i = 1; $i <= 5; $i++ ) {
			$class = 'rosette-reviews-star-empty';
			if ( $i <= $full ) {
				$class = 'rosette-reviews-star-full';
			} elseif ( $half && $i === $full + 1 ) {
				$class = 'rosette-reviews-star-half';
			}
			$out .= '<span class="rosette-reviews-star ' . esc_attr( $class ) . '"></span>';
		}

		$out .= '</span>';

		/**
		 * Filter the rendered star markup (add-ons can swap the markup).
		 *
		 * @param string $out    Star HTML.
		 * @param float  $rating Rating value.
		 */
		return (string) apply_filters( 'rosette_reviews_stars_html', $out, $rating );
	}

	/**
	 * Initials avatar: a coloured circle with the author's first letter.
	 *
	 * Used instead of get_avatar() because reviews rarely carry a Gravatar —
	 * every card would show the same grey silhouette — and because a Gravatar
	 * lookup is an external request (the free plugin makes none by default).
	 * The colour is derived from the name so it is stable across renders; each
	 * palette entry keeps white text at >= 4.5:1.
	 *
	 * @param string $name  Display name.
	 * @param string $class Extra class (e.g. the marquee's sizing class).
	 * @return string Escaped HTML.
	 */
	public static function avatar( $name, $class = '' ) {
		$palette = array( '#0f7d5b', '#2563eb', '#7c3aed', '#be185d', '#c2410c', '#0e7490', '#4f46e5', '#b45309' );
		$name    = trim( (string) $name );
		$color   = $palette[ abs( crc32( $name ) ) % count( $palette ) ];
		$initial = '' !== $name ? ( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 ) ) : '?';

		return sprintf(
			'<span class="%1$s" style="background:%2$s" aria-hidden="true">%3$s</span>',
			esc_attr( trim( 'rosette-reviews-avatar ' . $class ) ),
			esc_attr( $color ),
			esc_html( $initial )
		);
	}

	/**
	 * The tags and attributes our rendered markup uses, for wp_kses() at the
	 * point of output: post HTML plus inline SVG, form controls and the
	 * ARIA/data attributes the storefront scripts read.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return self::filter_allowed( $allowed );
		}

		$global = array_fill_keys(
			array(
				'class',
				'id',
				'style',
				'title',
				'role',
				'hidden',
				'tabindex',
				'lang',
				'dir',
				'data-*',
				'inert',
				'aria-activedescendant',
				'aria-atomic',
				'aria-busy',
				'aria-checked',
				'aria-controls',
				'aria-current',
				'aria-describedby',
				'aria-details',
				'aria-disabled',
				'aria-errormessage',
				'aria-expanded',
				'aria-haspopup',
				'aria-hidden',
				'aria-invalid',
				'aria-label',
				'aria-labelledby',
				'aria-level',
				'aria-live',
				'aria-modal',
				'aria-multiselectable',
				'aria-orientation',
				'aria-posinset',
				'aria-pressed',
				'aria-readonly',
				'aria-relevant',
				'aria-required',
				'aria-roledescription',
				'aria-selected',
				'aria-setsize',
				'aria-sort',
				'aria-valuemax',
				'aria-valuemin',
				'aria-valuenow',
				'aria-valuetext',
			),
			true
		);
		$extra  = array(
			// Inline SVG (stars, icons, the QR code).
			'svg'            => array( 'xmlns', 'width', 'height', 'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'preserveaspectratio', 'focusable', 'shape-rendering', 'version' ),
			'g'              => array( 'fill', 'stroke', 'stroke-width', 'transform', 'opacity', 'clip-path', 'mask' ),
			'path'           => array( 'd', 'fill', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity', 'fill-opacity', 'stroke-opacity' ),
			'circle'         => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'opacity' ),
			'ellipse'        => array( 'cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width' ),
			'rect'           => array( 'x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'opacity' ),
			'line'           => array( 'x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap' ),
			'polygon'        => array( 'points', 'fill', 'stroke', 'stroke-width', 'stroke-linejoin' ),
			'polyline'       => array( 'points', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ),
			'defs'           => array(),
			'lineargradient' => array( 'x1', 'y1', 'x2', 'y2', 'gradientunits', 'gradienttransform' ),
			'stop'           => array( 'offset', 'stop-color', 'stop-opacity' ),
			'clippath'       => array( 'clippathunits' ),
			'mask'           => array( 'maskunits', 'x', 'y', 'width', 'height' ),
			'symbol'         => array( 'viewbox' ),
			'use'            => array( 'href', 'xlink:href', 'x', 'y', 'width', 'height' ),
			'title'          => array(),
			'desc'           => array(),
			// Forms (review, testimonial and edit forms; filters; votes).
			'form'           => array( 'action', 'method', 'enctype', 'novalidate', 'name', 'target', 'autocomplete', 'accept-charset' ),
			'input'          => array( 'type', 'name', 'value', 'checked', 'disabled', 'required', 'readonly', 'placeholder', 'min', 'max', 'step', 'minlength', 'maxlength', 'size', 'pattern', 'accept', 'multiple', 'autocomplete', 'inputmode', 'form', 'list', 'capture', 'spellcheck', 'autofocus' ),
			'textarea'       => array( 'name', 'rows', 'cols', 'required', 'disabled', 'readonly', 'placeholder', 'minlength', 'maxlength', 'autocomplete', 'spellcheck', 'wrap', 'form' ),
			'select'         => array( 'name', 'required', 'disabled', 'multiple', 'size', 'autocomplete', 'form' ),
			'option'         => array( 'value', 'selected', 'disabled', 'label' ),
			'optgroup'       => array( 'label', 'disabled' ),
			'button'         => array( 'type', 'name', 'value', 'disabled', 'form', 'popovertarget', 'popovertargetaction' ),
			'label'          => array( 'for' ),
			'fieldset'       => array( 'disabled', 'name', 'form' ),
			'legend'         => array(),
			'output'         => array( 'for', 'name', 'form' ),
			'progress'       => array( 'value', 'max' ),
			'meter'          => array( 'value', 'min', 'max', 'low', 'high', 'optimum' ),
			'datalist'       => array(),
			'noscript'       => array(),
			'time'           => array( 'datetime' ),
			'details'        => array( 'open', 'name' ),
			'summary'        => array(),
			'picture'        => array(),
			'source'         => array( 'src', 'srcset', 'sizes', 'type', 'media', 'width', 'height' ),
			'img'            => array( 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'fetchpriority', 'crossorigin', 'referrerpolicy' ),
			'a'              => array( 'href', 'target', 'rel', 'download', 'hreflang', 'type', 'referrerpolicy' ),
		);

		$allowed = wp_kses_allowed_html( 'post' );
		foreach ( $extra as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), array_fill_keys( $attrs, true ) );
		}
		foreach ( $allowed as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( is_array( $attrs ) ? $attrs : array(), $global );
		}

		return self::filter_allowed( $allowed );
	}

	/**
	 * Let add-ons that print into our hooks allow their own markup (for
	 * example a video embed). ROSETTE_REVIEWS_API 17.
	 *
	 * @param array<string,array<string,bool>> $allowed Tags and attributes.
	 * @return array<string,array<string,bool>>
	 */
	private static function filter_allowed( array $allowed ) {
		/**
		 * Filter the tags and attributes allowed in Rosette Reviews output.
		 *
		 * @param array<string,array<string,bool>> $allowed wp_kses() allowlist.
		 */
		$filtered = apply_filters( 'rosette_reviews_allowed_html', $allowed );

		return is_array( $filtered ) ? $filtered : $allowed;
	}
}
