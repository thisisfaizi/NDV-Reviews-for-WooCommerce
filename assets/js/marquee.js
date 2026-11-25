/**
 * Rosette Reviews — marquee accessibility + speed-normalization helper.
 * The scroll animation itself is pure CSS; this adds keyboard-pause on focus,
 * the visible pause/play button, and normalizes px/s across instances (see normalizeSpeed below). Vanilla
 * JS, no jQuery.
 */
( function () {
	'use strict';

	var marquees = document.querySelectorAll( '.rosette-reviews-marquee-pause' );
	Array.prototype.forEach.call( marquees, function ( marquee ) {
		var track = marquee.querySelector( '.rosette-reviews-marquee-track' );
		if ( ! track ) {
			return;
		}
		marquee.addEventListener( 'focusin', function () { track.style.animationPlayState = 'paused'; } );
		marquee.addEventListener( 'focusout', function () { track.style.animationPlayState = ''; } );
	} );

	// ── Pause / play button (WCAG 2.2.2) ────────────────────────────
	// Hover/focus pausing is not enough: keyboard and touch users need a
	// persistent way to stop the motion. One button controls every track in
	// its wrapper (both rows of a rows=2 marquee).
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.rosette-reviews-marquee-toggle' ) : null;
		if ( ! btn ) {
			return;
		}
		var wrap = btn.closest( '.rosette-reviews-marquee-wrap' );
		if ( ! wrap ) {
			return;
		}
		var paused = wrap.classList.toggle( 'is-paused' );
		var label = btn.getAttribute( paused ? 'data-label-play' : 'data-label-pause' ) || '';
		var text = btn.querySelector( '.rosette-reviews-marquee-toggle-text' );
		if ( text ) {
			text.textContent = label;
		}
	} );

	// ── Speed (px/s) normalization ──────────────────────────────────────
	// The `speed` setting is authored in seconds against a REFERENCE_SIZE-px
	// group (roughly what a typical marquee's rendered width/height looked
	// like when that default was chosen). Without this step, --rosette-reviews-duration
	// is a flat number of seconds regardless of how many cards are actually
	// in the group, so a review set with many cards (a much wider/taller
	// group) visually scrolls far faster (more px/s) than a sparse one at the
	// same duration. Scaling duration by the group's real rendered size keeps
	// perceived scroll speed constant across instances and reviews counts.
	var REFERENCE_SIZE = 1200;

	function normalizeSpeed( marquee ) {
		var group = marquee.querySelector( '.rosette-reviews-marquee-group' );
		if ( ! group ) {
			return;
		}
		var vertical = marquee.classList.contains( 'rosette-reviews-marquee-vertical' );
		var size     = vertical ? group.offsetHeight : group.offsetWidth;
		if ( ! size ) {
			return;
		}
		var authored = parseFloat( getComputedStyle( marquee ).getPropertyValue( '--rosette-reviews-duration' ) ) || 40;
		if ( ! marquee.dataset.rosetteReviewsBaseDuration ) {
			// Only capture the PHP-authored duration once — recomputing from an
			// already-normalized value on a later resize would compound the scale.
			marquee.dataset.rosetteReviewsBaseDuration = String( authored );
		}
		var base       = parseFloat( marquee.dataset.rosetteReviewsBaseDuration );
		var normalized = base * ( size / REFERENCE_SIZE );
		marquee.style.setProperty( '--rosette-reviews-duration', Math.max( 5, normalized ).toFixed( 2 ) + 's' );
	}

	var allMarquees = document.querySelectorAll( '.rosette-reviews-marquee' );
	Array.prototype.forEach.call( allMarquees, normalizeSpeed );

	if ( allMarquees.length ) {
		var resizeTimer;
		window.addEventListener( 'resize', function () {
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( function () {
				Array.prototype.forEach.call( allMarquees, normalizeSpeed );
			}, 200 );
		} );
	}
}() );
