/**
 * Donation Form v2: motion for the special button designs.
 *
 * Every design runs three states: idle (always on), hover and click. GSAP drives the motion.
 * Tweens that share a property are kept apart: idle runs first, hover and click take over,
 * and idle resumes after. The trigger script (donation-form-v2-trigger.js) still opens the popup.
 * With reduced motion, no tween runs and each design keeps its static look.
 *
 * @package
 */
import { gsap } from 'gsap';

const reduceMotion = window.matchMedia(
	'(prefers-reduced-motion: reduce)'
).matches;

/**
 * Holds the popup until the click effect has played for a moment. The trigger script waits on
 * button.gfEffectHold (capped there), so the donor sees the effect before the form opens.
 *
 * @param {HTMLElement} button  Trigger button.
 * @param {number}      seconds Time to hold.
 */
function holdPopup( button, seconds ) {
	button.gfEffectHold = new Promise( ( resolve ) => {
		gsap.delayedCall( seconds, resolve );
	} );
}

/**
 * Press feedback shared by every design: the button dips and springs back.
 *
 * @param {HTMLElement} button Trigger button.
 */
function press( button ) {
	gsap.fromTo(
		button,
		{ scale: 0.95 },
		{
			scale: 1,
			duration: 0.6,
			ease: 'elastic.out(1, 0.4)',
			overwrite: 'auto',
		}
	);
}

/**
 * Splits a label into one inline span per letter. Spaces stay as non-breaking spaces.
 *
 * @param {HTMLElement} el Label element.
 * @return {HTMLElement[]} Letter spans.
 */
function splitLetters( el ) {
	const text = el.textContent;
	el.textContent = '';

	return Array.from( text ).map( ( ch ) => {
		const span = document.createElement( 'span' );
		span.className = 'gf-v2-char';
		span.textContent = ch === ' ' ? '\u00a0' : ch;
		el.appendChild( span );
		return span;
	} );
}

const designs = {
	glow( button ) {
		const ring = button.querySelector( '.gf-v2-special__ring' );
		if ( ! ring ) {
			return;
		}

		let hovered = false;
		gsap.set( ring, { xPercent: -50, yPercent: -50, autoAlpha: 0.22 } );

		// Idle: a slow rim turn. Hover speeds it up and brightens it; click flashes it.
		const spin = gsap.to( ring, {
			rotation: 360,
			duration: 9,
			ease: 'none',
			repeat: -1,
		} );

		button.addEventListener( 'mouseenter', () => {
			hovered = true;
			gsap.to( spin, { timeScale: 3, duration: 0.4 } );
			gsap.to( ring, {
				autoAlpha: 1,
				duration: 0.3,
				ease: 'power2.out',
			} );
		} );
		button.addEventListener( 'mouseleave', () => {
			hovered = false;
			gsap.to( spin, { timeScale: 1, duration: 0.6 } );
			gsap.to( ring, {
				autoAlpha: 0.22,
				duration: 0.4,
				ease: 'power2.out',
			} );
		} );
		button.addEventListener( 'click', () => {
			press( button );
			holdPopup( button, 0.5 );
			gsap.timeline()
				.to( spin, { timeScale: 7, duration: 0.2, ease: 'power2.out' } )
				.to( spin, {
					timeScale: hovered ? 3 : 1,
					duration: 0.8,
					ease: 'power2.inOut',
				} );
		} );
	},

	fly( button ) {
		const plane = button.querySelector( '.gf-v2-special__plane' );
		if ( ! plane ) {
			return;
		}
		const label = button.querySelector( '.gf-v2-special__label' );

		// Idle: the plane floats gently.
		gsap.to( plane, {
			y: -2.5,
			duration: 1.4,
			ease: 'sine.inOut',
			yoyo: true,
			repeat: -1,
		} );

		// Hover: the label slides and the plane flies out, then returns from the left.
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

		// Click: a full spin of the plane and a press.
		button.addEventListener( 'click', () => {
			press( button );
			holdPopup( button, 0.5 );
			gsap.fromTo(
				plane,
				{ rotation: 0 },
				{
					rotation: 360,
					duration: 0.7,
					ease: 'back.out(1.7)',
					overwrite: 'auto',
				}
			);
		} );
	},

	chevron( button ) {
		const chevs = button.querySelectorAll( '.gf-v2-special__chev' );
		if ( ! chevs.length ) {
			return;
		}

		let hovered = false;
		gsap.set( chevs, { opacity: 1, x: 0 } );

		// Idle: a slow run of the chevrons every few seconds.
		const idle = gsap.timeline( { repeat: -1, repeatDelay: 2.2 } ).fromTo(
			chevs,
			{ opacity: 0.35, x: -2 },
			{
				opacity: 1,
				x: 3,
				duration: 0.5,
				stagger: 0.12,
				ease: 'power1.inOut',
				yoyo: true,
				repeat: 1,
			}
		);

		// Hover: the chevrons run continuously.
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

		button.addEventListener( 'mouseenter', () => {
			hovered = true;
			idle.pause();
			run.play();
		} );
		button.addEventListener( 'mouseleave', () => {
			hovered = false;
			run.pause();
			gsap.to( chevs, {
				opacity: 1,
				x: 0,
				duration: 0.2,
				overwrite: 'auto',
				onComplete: () => idle.play(),
			} );
		} );

		// Click: the chevrons burst forward, then carry on with the current state.
		button.addEventListener( 'click', () => {
			press( button );
			holdPopup( button, 0.5 );
			idle.pause();
			run.pause();
			gsap.timeline( {
				onComplete: () => ( hovered ? run.play() : idle.play() ),
			} ).fromTo(
				chevs,
				{ x: 0 },
				{
					x: 9,
					duration: 0.14,
					stagger: 0.05,
					ease: 'power2.out',
					yoyo: true,
					repeat: 1,
				}
			);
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

		// Idle: the letters of the label rise in a wave, left to right, every few seconds.
		// The text is split into letters once. Each letter is a normal inline span, so the label reads as one word.
		const letters = splitLetters( label );
		const wave = letters.length
			? gsap.timeline( { repeat: -1, repeatDelay: 2.6 } ).fromTo(
					letters,
					{ y: 0 },
					{
						y: -2.5,
						duration: 0.55,
						ease: 'sine.inOut',
						stagger: { each: 0.07, yoyo: true, repeat: 1 },
					}
			  )
			: null;
		const idle = ( on ) => {
			if ( ! wave ) {
				return;
			}
			if ( on ) {
				wave.play();
			} else {
				wave.pause();
			}
		};

		// Hover: a light accent preview fills the button; it retreats on leave.
		let preview = null;
		let hovered = false;
		button.addEventListener( 'mouseenter', () => {
			if ( button.dataset.gfWiping ) {
				return;
			}
			hovered = true;
			idle( false );
			preview = gsap.to( wipe, {
				xPercent: 0,
				opacity: 0.16,
				duration: 0.45,
				ease: 'power2.out',
			} );
		} );
		button.addEventListener( 'mouseleave', () => {
			hovered = false;
			if ( button.dataset.gfWiping ) {
				return;
			}
			if ( preview ) {
				preview.kill();
			}
			gsap.to( wipe, {
				xPercent: -105,
				opacity: 1,
				duration: 0.4,
				ease: 'power2.inOut',
			} );
			idle( true );
		} );

		let release = null;

		// Click: an accent sweep across the button, the label becomes the thank-you, then everything resets.
		const sequence = gsap
			.timeline( {
				paused: true,
				onComplete: () => {
					button.dataset.gfWiping = '';
					if ( ! hovered ) {
						idle( true );
					}
				},
			} )
			.set( wipe, { opacity: 1 }, 0 )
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
			idle( false );
			if ( preview ) {
				preview.kill();
			}
			press( button );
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
