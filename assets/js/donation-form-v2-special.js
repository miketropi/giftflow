/**
 * Donation Form v2: motion for the special button designs.
 *
 * Glow, fly, chevron and wipe, after the reference: a rotating gradient border, a paper plane
 * that flies out and back, chevrons that run on hover, and a sweep that swaps the label for a
 * thank-you on click. GSAP drives the motion. The trigger script (donation-form-v2-trigger.js)
 * still opens the popup. With reduced motion, no tween runs and each design keeps its static look.
 *
 * @package
 */
import { gsap } from 'gsap';

const reduceMotion = window.matchMedia(
	'(prefers-reduced-motion: reduce)'
).matches;

const designs = {
	glow( button ) {
		const ring = button.querySelector( '.gf-v2-special__ring' );
		if ( ! ring ) {
			return;
		}

		// Centre the oversized gradient on the button, then spin it; the core hides everything but the rim.
		gsap.set( ring, { xPercent: -50, yPercent: -50, autoAlpha: 0 } );
		const spin = gsap.to( ring, {
			rotation: 360,
			duration: 2.4,
			ease: 'none',
			repeat: -1,
			paused: true,
		} );

		button.addEventListener( 'mouseenter', () => {
			spin.play();
			gsap.to( ring, {
				autoAlpha: 1,
				duration: 0.3,
				ease: 'power2.out',
			} );
		} );
		button.addEventListener( 'mouseleave', () => {
			gsap.to( ring, {
				autoAlpha: 0,
				duration: 0.3,
				ease: 'power2.out',
				onComplete: () => spin.pause(),
			} );
		} );
	},

	fly( button ) {
		const plane = button.querySelector( '.gf-v2-special__plane' );
		if ( ! plane ) {
			return;
		}
		const label = button.querySelector( '.gf-v2-special__label' );

		// The label slides right, the plane flies out, then returns from the left.
		const fly = gsap
			.timeline( { paused: true } )
			.to(
				label,
				{ x: 16, opacity: 0.2, duration: 0.3, ease: 'power2.in' },
				0
			)
			.to(
				plane,
				{ x: 110, opacity: 0, duration: 0.3, ease: 'power2.in' },
				0
			)
			.set( plane, { x: -26 } )
			.to( plane, {
				x: 0,
				opacity: 1,
				duration: 0.45,
				ease: 'power3.out',
			} )
			.to(
				label,
				{ x: 0, opacity: 1, duration: 0.3, ease: 'power2.out' },
				'<0.15'
			);

		button.addEventListener( 'mouseenter', () => fly.restart() );
	},

	chevron( button ) {
		const chevs = button.querySelectorAll( '.gf-v2-special__chev' );
		if ( ! chevs.length ) {
			return;
		}

		// Chevrons run left to right in a loop while hovered.
		const run = gsap.fromTo(
			chevs,
			{ opacity: 0.2, x: -3 },
			{
				opacity: 1,
				x: 3,
				duration: 0.35,
				stagger: 0.12,
				repeat: -1,
				yoyo: true,
				ease: 'power1.inOut',
				paused: true,
			}
		);

		button.addEventListener( 'mouseenter', () => run.play() );
		button.addEventListener( 'mouseleave', () => {
			run.pause();
			gsap.to( chevs, { opacity: 1, x: 0, duration: 0.2 } );
		} );
	},

	wipe( button ) {
		const wipe = button.querySelector( '.gf-v2-special__wipe' );
		const label = button.querySelector( '.gf-v2-special__label' );
		const done = button.querySelector( '.gf-v2-special__done' );
		if ( ! wipe || ! label || ! done ) {
			return;
		}

		gsap.set( wipe, { opacity: 1, xPercent: -105, skewX: -12 } );
		gsap.set( done, { yPercent: 120, opacity: 0 } );

		// Accent sweep across the button, the label becomes the thank-you, then everything resets.
		let release = null;

		const sequence = gsap
			.timeline( {
				paused: true,
				onComplete: () => {
					button.dataset.gfWiping = '';
				},
			} )
			.fromTo(
				wipe,
				{ xPercent: -105 },
				{
					xPercent: 0,
					duration: 0.45,
					ease: 'power2.inOut',
					immediateRender: false,
				}
			)
			.call( () => button.classList.add( 'is-swept' ), null, 0.3 )
			.to(
				label,
				{
					yPercent: -120,
					opacity: 0,
					duration: 0.3,
					ease: 'power2.in',
				},
				0.45
			)
			.to(
				done,
				{
					yPercent: 0,
					opacity: 1,
					duration: 0.35,
					ease: 'back.out(2)',
				},
				0.55
			)
			.to( {}, { duration: 1.4 } )
			.to( done, {
				yPercent: -120,
				opacity: 0,
				duration: 0.25,
				ease: 'power2.in',
			} )
			.to(
				label,
				{ yPercent: 0, opacity: 1, duration: 0.3, ease: 'power2.out' },
				'<0.1'
			)
			.fromTo(
				wipe,
				{ xPercent: 0 },
				{
					xPercent: 105,
					duration: 0.4,
					ease: 'power2.inOut',
					immediateRender: false,
				},
				'<0.1'
			)
			.call( () => button.classList.remove( 'is-swept' ), null, '<0.2' )
			.set( wipe, { xPercent: -105 } )
			// Thanks! has been on screen for about 0.3s: let the popup open now.
			.call( () => release && release(), null, 1.2 );

		button.addEventListener( 'click', () => {
			if ( button.dataset.gfWiping ) {
				return;
			}
			button.dataset.gfWiping = '1';
			button.gfEffectHold = new Promise( ( resolve ) => {
				release = resolve;
			} );
			sequence.restart();
		} );
	},
};

function setup( button ) {
	if ( button.dataset.gfSpecialReady ) {
		return;
	}
	button.dataset.gfSpecialReady = '1';

	const design = designs[ button.dataset.variant ];
	if ( ! design || reduceMotion ) {
		return;
	}
	design( button );
}

function init() {
	document.querySelectorAll( '.gf-v2-trigger--special' ).forEach( setup );
}

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
