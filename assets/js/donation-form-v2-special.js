/**
 * Donation Form v2: motion for the special button designs.
 *
 * Heartbeat, shine, ticket and coin. GSAP drives the motion. The trigger script
 * (donation-form-v2-trigger.js) still opens the popup on click. With reduced
 * motion enabled, no tween runs and the button keeps its static look.
 *
 * @package
 */
import { gsap } from 'gsap';

const reduceMotion = window.matchMedia(
	'(prefers-reduced-motion: reduce)'
).matches;

const designs = {
	heartbeat( button ) {
		const heart = button.querySelector( '.gf-v2-special__heart' );

		// Idle: a double beat, then a pause.
		if ( heart ) {
			gsap.timeline( { repeat: -1, repeatDelay: 0.9 } )
				.to( heart, {
					scale: 1.22,
					duration: 0.14,
					ease: 'power2.out',
				} )
				.to( heart, { scale: 1, duration: 0.16, ease: 'power2.in' } )
				.to( heart, {
					scale: 1.12,
					duration: 0.12,
					ease: 'power2.out',
				} )
				.to( heart, {
					scale: 1,
					duration: 0.45,
					ease: 'elastic.out(1, 0.4)',
				} );
		}

		button.addEventListener( 'mouseenter', () => {
			gsap.to( button, { y: -3, duration: 0.35, ease: 'power3.out' } );
		} );
		button.addEventListener( 'mouseleave', () => {
			gsap.to( button, {
				y: 0,
				scale: 1,
				duration: 0.35,
				ease: 'power3.out',
			} );
		} );
		button.addEventListener( 'pointerdown', () => {
			gsap.to( button, {
				scale: 0.94,
				duration: 0.12,
				ease: 'power2.out',
			} );
		} );
		button.addEventListener( 'pointerup', () => {
			gsap.to( button, {
				scale: 1,
				duration: 0.5,
				ease: 'elastic.out(1, 0.5)',
			} );
			if ( heart ) {
				// Rotation only, so the idle beat on scale keeps running.
				gsap.fromTo(
					heart,
					{ rotation: -18 },
					{ rotation: 0, duration: 0.7, ease: 'elastic.out(1, 0.3)' }
				);
			}
		} );
	},

	shine( button ) {
		const sheen = button.querySelector( '.gf-v2-special__shine' );
		if ( ! sheen ) {
			return;
		}

		// One sweep, repeated while idle. A hover restarts it.
		const sweep = gsap
			.timeline( { repeat: -1, repeatDelay: 2.6 } )
			.fromTo(
				sheen,
				{ xPercent: -160 },
				{ xPercent: 280, duration: 0.9, ease: 'power2.inOut' }
			);

		button.addEventListener( 'mouseenter', () => sweep.restart() );
		button.addEventListener( 'click', () => {
			gsap.fromTo(
				button,
				{ scale: 0.96 },
				{ scale: 1, duration: 0.5, ease: 'back.out(2.5)' }
			);
		} );
	},

	ticket( button ) {
		const stub = button.querySelector( '.gf-v2-special__ticket' );

		button.addEventListener( 'mouseenter', () => {
			gsap.to( button, {
				rotation: -1.5,
				y: -2,
				duration: 0.35,
				ease: 'power3.out',
			} );
		} );
		button.addEventListener( 'mouseleave', () => {
			gsap.to( button, {
				rotation: 0,
				y: 0,
				duration: 0.45,
				ease: 'elastic.out(1, 0.5)',
			} );
		} );
		button.addEventListener( 'click', () => {
			// Stamp: the button compresses, then springs back; the stub tears a little.
			gsap.fromTo(
				button,
				{ scale: 0.94 },
				{ scale: 1, duration: 0.6, ease: 'elastic.out(1, 0.4)' }
			);
			if ( stub ) {
				gsap.fromTo(
					stub,
					{ x: 0 },
					{
						x: 4,
						duration: 0.12,
						yoyo: true,
						repeat: 3,
						ease: 'power1.inOut',
					}
				);
			}
		} );
	},

	coin( button ) {
		const coin = button.querySelector( '.gf-v2-special__coin' );
		if ( ! coin ) {
			return;
		}

		gsap.set( coin, { autoAlpha: 0, y: -40 } );

		button.addEventListener( 'click', () => {
			// The coin drops onto the button, spins, bounces, then sinks in and fades.
			gsap.timeline()
				.set( coin, { autoAlpha: 1, y: -46, rotationY: 0 } )
				.to( coin, { y: 0, duration: 0.5, ease: 'bounce.out' } )
				.to( coin, { rotationY: 720, duration: 0.5, ease: 'none' }, 0 )
				.to(
					button,
					{
						scaleY: 0.92,
						duration: 0.08,
						yoyo: true,
						repeat: 1,
						transformOrigin: '50% 100%',
					},
					0.5
				)
				.to(
					coin,
					{ y: -12, autoAlpha: 0, duration: 0.35, ease: 'power2.in' },
					'+=0.2'
				)
				.set( coin, { y: -40, rotationY: 0 } );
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
