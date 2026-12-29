/**
 * Donation Form v2: React app (inline and modal).
 *
 * Free owns the React runtime (wp.element) and the form. Extensions (Pro) use
 * window.GiftFlowDonationFormV2: registerSection, addFilter, addAction, eventHub
 * and getFields. Contract version: 1 (see giftflow_donation_form_v2_contract_version).
 *
 * @package
 */

import {
	createElement as h,
	Fragment,
	useEffect,
	useMemo,
	useRef,
	useState,
} from 'react';
import * as ReactDOM from 'react-dom';
import {
	CircleCheck,
	CircleAlert,
	RotateCw,
	LifeBuoy,
	CreditCard,
	Wallet,
	Landmark,
	Gift,
	Repeat,
} from 'lucide-react';

// Mounts through wp.element. createRoot exists from WordPress 6.2; older sites use render (WordPress 6.0 minimum).
function mountRoot( el, node ) {
	if ( ReactDOM.createRoot ) {
		const root = ReactDOM.createRoot( el );
		root.render( node );
		return () => root.unmount();
	}
	// WordPress 6.0/6.1 only: no createRoot yet.
	// eslint-disable-next-line react/no-deprecated
	ReactDOM.render( node, el );
	return () => ReactDOM.unmountComponentAtNode( el ); // eslint-disable-line react/no-deprecated
}

const CONTRACT_VERSION = 1;
const REFRESH_EVENT = 'giftflow:donation-form-v2:refresh';
const POSITIONS = [
	'before_form',
	'before_donor_information',
	'after_payment_method',
	'after_form',
];

// ---------------------------------------------------------------------------
// Extension registry (public API)
// ---------------------------------------------------------------------------

const registry = {
	sections: [],
	filters: {},
	actions: {},
};

const eventHubListeners = {};

// Client-side gateway handlers, registered with registerGateway(). Stripe and PayPal do not
// register one, so their flows are unchanged.
const gatewayHandlers = new Map();

const api = {
	contractVersion: CONTRACT_VERSION,

	// The React runtime of this form. Extensions must use these, not their own React copy:
	// hooks break when two React instances run on one page.
	react: { createElement: h, Fragment, useState, useEffect, useMemo, useRef },

	registerSection( section ) {
		if (
			! section ||
			! section.id ||
			typeof section.component !== 'function'
		) {
			throw new Error(
				'GiftFlowDonationFormV2.registerSection needs { id, component }.'
			);
		}
		if ( ! POSITIONS.includes( section.position ) ) {
			throw new Error(
				`Unknown section position: ${ section.position }`
			);
		}
		registry.sections = registry.sections
			.filter( ( s ) => s.id !== section.id )
			.concat( section );
	},

	addFilter( name, fn ) {
		( registry.filters[ name ] = registry.filters[ name ] || [] ).push(
			fn
		);
	},

	addAction( name, fn ) {
		( registry.actions[ name ] = registry.actions[ name ] || [] ).push(
			fn
		);
	},

	/**
	 * Register client-side behaviour for a gateway whose checkout runs in the browser
	 * (for example, a payment modal). The gateway's server side still runs through
	 * `giftflow_register_gateways`.
	 *
	 * handler.prepareBody( body, context ) may return an extended request body (or a promise of one).
	 * handler.handleResult( json, context ) gets the server response of a successful submit. Return true
	 * when the handler took over the flow. Call context.complete( data ) or context.fail( message, code )
	 * to finish it, so the form shows the same success and error states as the built-in gateways.
	 *
	 * @param {string} id      Gateway ID, as registered on the server.
	 * @param {Object} handler Handler with prepareBody and/or handleResult.
	 */
	registerGateway( id, handler ) {
		if (
			typeof id !== 'string' ||
			! id ||
			! handler ||
			( typeof handler.prepareBody !== 'function' &&
				typeof handler.handleResult !== 'function' )
		) {
			throw new Error(
				'GiftFlowDonationFormV2.registerGateway needs an id and { prepareBody?, handleResult? }.'
			);
		}
		gatewayHandlers.set( id, handler );
	},

	// Adapter for the v1 event names, so v1 gateway scripts keep working on v2 forms.
	eventHub: {
		on( name, fn ) {
			( eventHubListeners[ name ] =
				eventHubListeners[ name ] || [] ).push( fn );
		},
		emit( name, payload ) {
			( eventHubListeners[ name ] || [] ).forEach( ( fn ) =>
				fn( payload )
			);
		},
	},

	/**
	 * Re-run the paymentMethods filters on every open form. Extensions call this
	 * when state they keep outside React changes (for example, a selected reward).
	 */
	refresh() {
		window.dispatchEvent( new CustomEvent( REFRESH_EVENT ) );
	},

	/**
	 * Current field values of one form. Pass the form root element (the
	 * `.giftflow-form-v2` node or the modal panel). Without it, returns the
	 * values of the most recently updated form.
	 *
	 * @param {Element} [rootEl] Form root element.
	 * @return {Object} Field values, keyed by field name.
	 */
	getFields( rootEl ) {
		if ( rootEl ) {
			return fieldsByRoot.get( rootEl ) || {};
		}
		return lastFields;
	},
};

const fieldsByRoot = new WeakMap();
let lastFields = {};

function runFilters( name, value, extra ) {
	return ( registry.filters[ name ] || [] ).reduce(
		( acc, fn ) => fn( acc, extra ),
		value
	);
}

function runActions( name, payload ) {
	( registry.actions[ name ] || [] ).forEach( ( fn ) => fn( payload ) );
}

window.GiftFlowDonationFormV2 = api;

// ---------------------------------------------------------------------------
// Events on document (CustomEvent with detail), per spec section 4.
// ---------------------------------------------------------------------------

// Returns false when a listener called preventDefault() (only for cancelable events).
function emitEvent( name, detail, cancelable = false ) {
	return document.dispatchEvent(
		new CustomEvent( `giftflow:${ name }`, {
			detail,
			bubbles: true,
			cancelable,
		} )
	);
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

// Server error keys that map to a field rendered in this form.
/**
 * Run a reCAPTCHA v3 action and resolve with the token. Rejects if the
 * script is not loaded (site has reCAPTCHA but the browser blocks Google).
 *
 * @param {string} siteKey Google reCAPTCHA site key.
 * @return {Promise<string>} Resolves with the token.
 */
function getRecaptchaToken( siteKey ) {
	return new Promise( ( resolve, reject ) => {
		const grecaptcha = window.grecaptcha;
		if ( ! grecaptcha || ! grecaptcha.ready ) {
			reject( new Error( 'recaptcha_unavailable' ) );
			return;
		}
		grecaptcha.ready( () => {
			grecaptcha
				.execute( siteKey, { action: 'submit' } )
				.then( resolve, () =>
					reject( new Error( 'recaptcha_unavailable' ) )
				);
		} );
	} );
}

const PENDING_KEY = 'giftflow_v2_stripe_pending';
const PENDING_MAX_AGE = 30 * 60 * 1000;

/**
 * Remember a donation that is waiting for a 3D Secure challenge. Stripe may
 * navigate the page away during the challenge, so the state lives in the tab's
 * sessionStorage, not in the URL.
 *
 * @param {number} donationId      Donation created by this checkout.
 * @param {string} paymentIntentId Intent waiting for the challenge.
 */
function savePendingStripe( donationId, paymentIntentId ) {
	try {
		window.sessionStorage.setItem(
			PENDING_KEY,
			JSON.stringify( {
				donationId,
				paymentIntentId,
				savedAt: Date.now(),
			} )
		);
	} catch ( e ) {
		// Storage can be disabled. The donor then sees the normal error if the page reloads.
	}
}

/**
 * Forget the pending 3D Secure donation.
 */
function clearPendingStripe() {
	try {
		window.sessionStorage.removeItem( PENDING_KEY );
	} catch ( e ) {
		// Nothing to clear.
	}
}

/**
 * Read a pending 3D Secure donation left in this tab. Stale entries are dropped.
 *
 * @return {{donationId: number, paymentIntentId: string}|null} Pending donation, or null.
 */
function readPendingStripe() {
	// Only a real return from the 3D Secure page finishes a donation (the page adds this flag).
	// A plain reload leaves the stored state alone.
	if (
		! new URLSearchParams( window.location.search ).get(
			'giftflow_v2_return'
		)
	) {
		clearPendingStripe();
		return null;
	}
	let pending = null;
	try {
		pending = JSON.parse( window.sessionStorage.getItem( PENDING_KEY ) );
	} catch ( e ) {
		pending = null;
	}
	if (
		! pending ||
		! pending.donationId ||
		! pending.paymentIntentId ||
		Date.now() - pending.savedAt > PENDING_MAX_AGE
	) {
		clearPendingStripe();
		return null;
	}
	return {
		donationId: parseInt( pending.donationId, 10 ),
		paymentIntentId: String( pending.paymentIntentId ),
	};
}

let pendingStripeReturn = readPendingStripe();

/**
 * Ask the server to finish a 3D Secure donation.
 *
 * @param {Object} config          Form config (endpoints, nonces).
 * @param {number} donationId      Donation created by this checkout.
 * @param {string} paymentIntentId Intent the donor just authorised.
 * @return {Promise<{ok: boolean, processing?: boolean, message?: string}>} Outcome.
 */
async function confirmStripeDonation( config, donationId, paymentIntentId ) {
	const response = await fetch( config.endpoints.confirm, {
		method: 'POST',
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			'X-Giftflow-Nonce': config.nonces.submit,
		},
		body: JSON.stringify( {
			donation_id: donationId,
			payment_intent_id: paymentIntentId,
		} ),
	} );
	const json = await response.json();

	if ( ! json.success ) {
		return {
			ok: false,
			message:
				( json.data && json.data.message ) ||
				'We could not confirm your payment.',
		};
	}
	if (
		json.data.status !== 'succeeded' &&
		json.data.status !== 'processing'
	) {
		return {
			ok: false,
			message: 'Your payment was not completed. Please try again.',
		};
	}
	return { ok: true, processing: json.data.status === 'processing' };
}

/**
 * Resolve the global PayPal SDK once it has loaded.
 *
 * @return {Promise<Object>} Resolves with window.paypal.
 */
function whenPayPal() {
	return new Promise( ( resolve, reject ) => {
		const started = Date.now();
		const check = () => {
			if (
				window.paypal &&
				typeof window.paypal.Buttons === 'function'
			) {
				resolve( window.paypal );
			} else if ( Date.now() - started > 10000 ) {
				reject( new Error( 'paypal_not_loaded' ) );
			} else {
				window.setTimeout( check, 100 );
			}
		};
		check();
	} );
}

/**
 * Resolve the global Stripe constructor once Stripe.js has loaded.
 *
 * @return {Promise<Function>} Resolves with the Stripe constructor.
 */
function whenStripe() {
	return new Promise( ( resolve, reject ) => {
		const started = Date.now();
		const check = () => {
			if ( typeof window.Stripe === 'function' ) {
				resolve( window.Stripe );
			} else if ( Date.now() - started > 10000 ) {
				reject( new Error( 'stripe_not_loaded' ) );
			} else {
				window.setTimeout( check, 100 );
			}
		};
		check();
	} );
}

/**
 * Error that carries a message to show in the banner, from Stripe or the card form.
 *
 * @param {string} message Text for the donor.
 * @return {Error} Error carrying stripeMessage.
 */
function stripeError( message ) {
	const err = new Error( 'stripe_error' );
	err.stripeMessage = message;
	return err;
}

const FIELD_KEYS = [
	'donation_type',
	'donation_amount',
	'donor_name',
	'donor_email',
	'donor_message',
	'card_name',
	'payment_method',
];

const ERROR_TEXT = {
	paypal_use_button: 'Pay with the PayPal button.',
	recaptcha_unavailable:
		'The security check could not load. Please reload the page and try again.',
	campaign_unavailable: 'This campaign is not available.',
	campaign_closed: 'This campaign is not accepting donations.',
	amount_format: 'Enter an amount with up to two decimals.',
	amount_not_positive: 'Enter an amount greater than zero.',
	amount_below_min: 'The minimum donation is {min}.',
	amount_above_max: 'The maximum donation is {max}.',
	amount_not_preset: 'Choose one of the suggested amounts.',
	type_disabled: 'This donation type is not available.',
	type_invalid: 'Choose a donation type.',
	name_required: 'Enter your name.',
	name_too_long: 'Your name is too long (100 characters max).',
	email_invalid: 'Enter a valid email address.',
	message_too_long: 'Your message is too long (500 characters max).',
	gateway_required: 'Choose a payment method.',
	gateway_disabled: 'This payment method is not available.',
	gateway_locked:
		'This payment method cannot be used with your selection. Choose another one.',
	gateway_no_recurring:
		'This payment method does not support monthly donations.',
	card_token_required: 'Enter your card details.',
	card_name_required: 'Enter the name on your card.',
};

function errorText( code, config ) {
	const min = config.amounts.min;
	const max = config.amounts.max;
	if ( code === 'gateway_currency' && config.currency.unsupportedMessage ) {
		return config.currency.unsupportedMessage;
	}
	if ( code === 'currency_mismatch' && config.currency.mismatchMessage ) {
		return config.currency.mismatchMessage;
	}
	if ( code === 'amount_format' && currencyExponent( config ) !== 2 ) {
		return currencyExponent( config ) === 0
			? 'Enter a whole amount, without decimals.'
			: `Enter an amount with up to ${ currencyExponent(
					config
			  ) } decimals.`;
	}
	return ( ERROR_TEXT[ code ] || 'Please check this field.' )
		.replace( '{min}', formatMoney( min, config ) )
		.replace( '{max}', formatMoney( max, config ) );
}

function formatMoney( value, config ) {
	const symbol = config.currency.symbol || '';
	// Thousands separators as in the spec ($1,200.00). Fixed to en-US until locale formatting is in scope.
	const number = new Intl.NumberFormat( 'en-US', {
		minimumFractionDigits: currencyExponent( config ),
		maximumFractionDigits: currencyExponent( config ),
	} ).format( Number( value ) || 0 );
	return `${ symbol }${ number }`;
}

// Recurring donations through a gateway in config.presetAmountGateways use a campaign preset only.
// No presets on the campaign: the rule cannot apply, so nothing is forced (the server does the same).
function presetAmountOnly( state, config ) {
	const ids = Array.isArray( config.presetAmountGateways )
		? config.presetAmountGateways
		: [];
	return (
		state.type === 'recurring' &&
		ids.includes( state.method ) &&
		config.amounts.presets.length > 0
	);
}

// ISO 4217 decimals of the site currency, from the server (JPY 0, USD 2, KWD 3).
function currencyExponent( config ) {
	const exponent = config && config.currency && config.currency.exponent;
	return Number.isInteger( exponent ) && exponent >= 0 ? exponent : 2;
}

// Currencies Stripe takes in two-decimal form although ISO 4217 gives them none (docs.stripe.com/currencies).
const STRIPE_TWO_DECIMAL_FORM = [ 'ISK', 'UGX' ];

// Stripe amount (smallest unit) for a major-unit amount, as the server computes it.
function stripeAmount( amount, config ) {
	const minor = Math.round(
		amount * Math.pow( 10, currencyExponent( config ) )
	);
	const code = String( config.currency.code || '' ).toUpperCase();
	return STRIPE_TWO_DECIMAL_FORM.includes( code ) ? minor * 100 : minor;
}

function clientAmount( raw, config ) {
	const s = String( raw ).trim();
	const exponent = currencyExponent( config );
	const pattern =
		exponent === 0
			? /^\d{1,9}$/
			: new RegExp( `^\\d{1,9}(\\.\\d{1,${ exponent }})?$` );
	if ( ! pattern.test( s ) ) {
		return null;
	}
	const factor = Math.pow( 10, exponent );
	return Math.round( parseFloat( s ) * factor ) / factor;
}

// Client validation mirrors the server rules. The server always runs again.
function clientValidate( state, config, options = {} ) {
	const errors = {};
	const amount = clientAmount( state.amount, config );

	if ( amount === null ) {
		errors.donation_amount = 'amount_format';
	} else if ( amount <= 0 ) {
		errors.donation_amount = 'amount_not_positive';
	} else if ( amount < config.amounts.min ) {
		errors.donation_amount = 'amount_below_min';
	} else if ( config.amounts.max > 0 && amount > config.amounts.max ) {
		errors.donation_amount = 'amount_above_max';
	} else if (
		! config.amounts.allowCustom &&
		config.amounts.presets.length &&
		! config.amounts.presets.includes( amount )
	) {
		errors.donation_amount = 'amount_not_preset';
	} else if (
		presetAmountOnly( state, config ) &&
		! config.amounts.presets.includes( amount )
	) {
		errors.donation_amount = 'amount_not_preset';
	}

	if ( ! state.name.trim() ) {
		errors.donor_name = 'name_required';
	} else if ( state.name.trim().length > 100 ) {
		errors.donor_name = 'name_too_long';
	}

	if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( state.email.trim() ) ) {
		errors.donor_email = 'email_invalid';
	}

	if ( state.message.length > 500 ) {
		errors.donor_message = 'message_too_long';
	}

	if ( ! state.method ) {
		errors.payment_method = 'gateway_required';
	}

	// A wallet supplies the donor's name and card details, so the card name is not needed.
	if ( state.method === 'stripe' && ! options.wallet && ! ( state.cardName || '' ).trim() ) {
		errors.card_name = 'card_name_required';
	}

	return errors;
}

// ---------------------------------------------------------------------------
// Form
// ---------------------------------------------------------------------------

function initialState( config ) {
	const types = config.donationTypes.map( ( t ) => t.value );
	const presets = config.amounts.presets;
	const defaultAmount = config.amounts.default;
	const preset = presets.includes( defaultAmount ) ? defaultAmount : null;

	return {
		type: config.initialType || types[ 0 ] || '',
		amount: String( preset !== null ? preset : defaultAmount ),
		name: config.donor.name,
		cardName: config.donor.name,
		email: config.donor.email,
		message: '',
		anonymous: false,
		method: config.gateways.length ? config.gateways[ 0 ].id : '',
	};
}

// One-line description under the donation type toggle (spec, Donation type).
// One bank transfer value with its own copy button. Used for every account detail and the reference number.
function CopyValue( { label, value, reference } ) {
	const [ copied, setCopied ] = useState( false );
	const copy = () => {
		const done = () => {
			setCopied( true );
			window.setTimeout( () => setCopied( false ), 2000 );
		};
		if ( window.isSecureContext && window.navigator.clipboard ) {
			window.navigator.clipboard
				.writeText( value )
				.then( done, () => {} );
			return;
		}
		// Plain http sites have no async clipboard API. Select a hidden field and use the legacy command.
		const field = window.document.createElement( 'textarea' );
		field.value = value;
		field.setAttribute( 'readonly', '' );
		field.style.position = 'fixed';
		field.style.opacity = '0';
		window.document.body.appendChild( field );
		field.select();
		const ok = window.document.execCommand( 'copy' );
		window.document.body.removeChild( field );
		if ( ok ) {
			done();
		}
	};
	return h(
		'li',
		{ className: 'gf-v2-bank__row' + ( reference ? ' is-reference' : '' ) },
		h( 'span', { className: 'gf-v2-bank__label' }, label ),
		h( 'span', { className: 'gf-v2-bank__value' }, value ),
		h(
			'button',
			{
				type: 'button',
				className: 'gf-v2-bank__copy' + ( copied ? ' is-copied' : '' ),
				onClick: copy,
				'aria-label': `Copy ${ label }`,
			},
			copied ? 'Copied' : 'Copy'
		)
	);
}

const SEGMENT_ICONS = {
	'one-time': Gift,
	recurring: Repeat,
};

// Client key for one submit attempt (see submit). Server accepts 16 to 64 letters, digits and dashes.
function newSubmissionKey() {
	if ( window.crypto && window.crypto.randomUUID ) {
		return window.crypto.randomUUID();
	}
	return (
		Date.now().toString( 36 ) +
		Math.random().toString( 36 ).slice( 2 ) +
		Math.random().toString( 36 ).slice( 2 )
	);
}

const TYPE_DESCRIPTIONS = {
	'one-time': 'A single gift, quick and secure.',
};

// Recurring copy follows the campaign's interval (server: config.recurring.adverb / label), never a fixed month.
function recurringAdverb( config ) {
	return (
		( config && config.recurring && config.recurring.adverb ) || 'monthly'
	);
}

function recurringLabel( config ) {
	return (
		( config && config.recurring && config.recurring.label ) || 'Monthly'
	);
}

function typeHint( value, config ) {
	if ( value === 'recurring' ) {
		return `Repeats ${ recurringAdverb( config ) }. Cancel anytime.`;
	}
	return TYPE_DESCRIPTIONS[ value ] || '';
}

// Lucide icon for each payment method on its card.
const PAYMENT_ICONS = {
	stripe: CreditCard,
	paypal: Wallet,
	direct_bank_transfer: Landmark,
};

// Other gateways send their own sanitised SVG as config.icon (see gateway_icon_markup in PHP).
function PaymentIcon( { id, icon } ) {
	const Icon = PAYMENT_ICONS[ id ];
	if ( Icon ) {
		return h( Icon, {
			size: 20,
			strokeWidth: 1.75,
			'aria-hidden': 'true',
			className: 'gf-v2-method__icon',
		} );
	}
	if ( icon ) {
		return h( 'span', {
			className: 'gf-v2-method__icon',
			'aria-hidden': 'true',
			dangerouslySetInnerHTML: { __html: icon },
		} );
	}
	return null;
}

// Recovery tips for the error panel (H12). Same copy as templates/donation-form-error.php.
const RECOVERY_TIPS = [
	[
		'Check your internet connection and refresh the page',
		'A stable connection is required for secure payment processing',
	],
	[
		'Verify your payment information is correct',
		'Double-check your card number, expiration date, and CVV code',
	],
	[
		'Try a different payment method or card',
		'We accept credit cards, PayPal, and bank transfers',
	],
	[
		'Clear your browser cache and cookies',
		'This can resolve common payment form issues',
	],
];

/**
 * Load Google Identity Services once. Resolves when window.google.accounts.id is ready.
 *
 * @return {Promise<void>}
 */
function loadGoogleIdentity() {
	if ( window.google && window.google.accounts && window.google.accounts.id ) {
		return Promise.resolve();
	}
	if ( ! window.gfGoogleIdentityLoading ) {
		window.gfGoogleIdentityLoading = new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			script.src = 'https://accounts.google.com/gsi/client';
			script.async = true;
			script.onload = () => resolve();
			script.onerror = () => {
				window.gfGoogleIdentityLoading = null;
				reject( new Error( 'Google Identity Services failed to load' ) );
			};
			document.head.appendChild( script );
		} );
	}
	return window.gfGoogleIdentityLoading;
}

/**
 * Sign-in, registration and password reset over the form. It posts to the Donation Form v2
 * auth endpoints and never reloads the page, so what the donor has typed stays put.
 *
 * @param {Object}   props
 * @param {Object}   props.auth        Config block: canRegister, nonce, endpoints.
 * @param {string}   props.initialView 'login', 'register' or 'lost'.
 * @param {Function} props.onSession   Called with the session payload after a successful sign-in or sign-up.
 * @param {Function} props.onClose     Called to close the panel.
 */
function DonorAuthPanel( { auth, initialView, onSession, onClose } ) {
	const [ view, setView ] = useState( initialView || 'login' );
	const [ busy, setBusy ] = useState( false );
	const panelRef = useRef( null );
	// The element that had focus when the panel opened gets focus back when it closes.
	const openerRef = useRef( typeof document !== 'undefined' ? document.activeElement : null );

	useEffect( () => {
		const opener = openerRef.current;
		return () => {
			if ( opener && typeof opener.focus === 'function' && document.contains( opener ) ) {
				opener.focus();
			}
		};
	}, [] );

	// Set by the tab keys, so the tab that got focus keeps it when the view changes.
	const keepTabFocusRef = useRef( false );

	// Focus the first field when the panel opens or changes view, so Escape and Enter reach it.
	useEffect( () => {
		if ( keepTabFocusRef.current ) {
			keepTabFocusRef.current = false;
			return;
		}
		const first = panelRef.current && panelRef.current.querySelector( 'input' );
		if ( first ) {
			first.focus();
		}
	}, [ view ] );
	const [ notice, setNotice ] = useState( { type: '', text: '' } );
	// Inline error under the confirmation field. Cleared when the donor edits it.
	const [ confirmError, setConfirmError ] = useState( '' );
	const [ values, setValues ] = useState( {
		log: '',
		pwd: '',
		remember: true,
		email: '',
		firstName: '',
		lastName: '',
		regPwd: '',
		regPwdConfirm: '',
		lostLogin: '',
	} );

	const set = ( key ) => ( e ) =>
		setValues( ( prev ) => ( {
			...prev,
			[ key ]: 'checkbox' === e.target.type ? e.target.checked : e.target.value,
		} ) );

	const views = [
		{ id: 'login', label: 'Log in' },
		...( auth.canRegister ? [ { id: 'register', label: 'Register' } ] : [] ),
		{ id: 'lost', label: 'Forgot password' },
	];

	const switchView = ( id ) => {
		setView( id );
		setNotice( { type: '', text: '' } );
	};

	// Google sign-in: the button is shown on the login and register views when the site has it on.
	const googleRef = useRef( null );
	// Stops the render watch started by the last armGoogle() call (a new view, a retry, or unmount).
	const googleWatchRef = useRef( null );
	const googleEnabled = Boolean( auth.google && auth.google.enabled ) && ( 'login' === view || 'register' === view );

	// Sends the Google ID token. A reply that fails carries a fresh nonce, so the button is armed again.
	const onGoogle = async ( credential, nonce ) => {
		setNotice( { type: '', text: '' } );
		const json = await post( auth.endpoints.google, { credential, google_nonce: nonce } );
		if ( json.success ) {
			onSession( json.data );
			return;
		}
		setNotice( { type: 'error', text: json.data?.message || 'Google sign-in failed. Try again.' } );
		if ( json.data?.google?.enabled ) {
			armGoogle( json.data.google, view );
		}
	};

	// Initialise Google with a one-time nonce and render the official button into googleRef.
	const armGoogle = ( google, currentView ) => {
		const gis = window.google.accounts.id;
		gis.initialize( {
			client_id: google.clientId,
			nonce: google.nonce,
			callback: ( response ) => onGoogle( response.credential, google.nonce ),
		} );
		const box = googleRef.current;
		if ( box ) {
			if ( googleWatchRef.current ) {
				googleWatchRef.current.stop();
			}
			box.innerHTML = '';
			box.classList.remove( 'is-ready' );

			// Google inserts its iframe at 0x0 and sizes it a moment later. Fade the button in only once the
			// iframe has a real size; until then the box shows a neutral placeholder of the same size.
			let poll = null;
			let timeout = null;
			const stop = () => {
				window.clearInterval( poll );
				window.clearTimeout( timeout );
				googleWatchRef.current = null;
			};
			googleWatchRef.current = { stop };
			poll = window.setInterval( () => {
				const frame = box.querySelector( 'iframe' );
				if ( frame && frame.offsetWidth > 0 && frame.offsetHeight > 0 ) {
					box.classList.add( 'is-ready' );
					stop();
				}
			}, 100 );
			timeout = window.setTimeout( () => {
				if ( ! box.classList.contains( 'is-ready' ) ) {
					stop();
					setNotice( { type: 'error', text: 'Google sign-in could not load. Use your email and password.' } );
				}
			}, 5000 );

			gis.renderButton( box, {
				type: 'standard',
				theme: 'outline',
				size: 'large',
				shape: 'rectangular',
				text: 'register' === currentView ? 'signup_with' : 'continue_with',
				// Google adds 20px to the width it is given, so subtract it to keep the button inside the box.
				width: Math.min( 400, Math.max( 200, ( box.offsetWidth || 340 ) - 20 ) ),
			} );
		}
	};

	useEffect( () => {
		if ( ! googleEnabled ) {
			return undefined;
		}
		let cancelled = false;
		loadGoogleIdentity()
			.then( () => {
				if ( ! cancelled ) {
					armGoogle( auth.google, view );
				}
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setNotice( { type: 'error', text: 'Google sign-in could not load. Use your email and password.' } );
				}
			} );
		return () => {
			cancelled = true;
			if ( googleWatchRef.current ) {
				googleWatchRef.current.stop();
			}
		};
		// The button is armed again when the view changes; armGoogle reads the latest props it needs.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ googleEnabled, view ] );

	// Sends the form as multipart data with the auth nonce. Errors come back as JSON too.
	const post = async ( url, body ) => {
		const data = new FormData();
		data.append( 'nonce', auth.nonce );
		Object.entries( body ).forEach( ( [ key, value ] ) => {
			data.append( key, 'boolean' === typeof value ? ( value ? '1' : '' ) : value );
		} );
		try {
			const response = await fetch( url, {
				method: 'POST',
				body: data,
				credentials: 'same-origin',
			} );
			const json = await response.json();
			return json;
		} catch ( e ) {
			return {
				success: false,
				data: { message: 'The connection failed. Check your network and try again.' },
			};
		}
	};

	const submit = async () => {
		if ( busy ) {
			return;
		}
		setBusy( true );
		setNotice( { type: '', text: '' } );

		if ( 'login' === view ) {
			const json = await post( auth.endpoints.login, {
				log: values.log.trim(),
				pwd: values.pwd,
				remember: values.remember,
			} );
			setBusy( false );
			if ( json.success ) {
				onSession( json.data );
				return;
			}
			setNotice( { type: 'error', text: json.data?.message || 'Log in failed.' } );
			// The password is cleared on a failed login and the field gets focus again. The typed email stays.
			setValues( ( prev ) => ( { ...prev, pwd: '' } ) );
			const pwdField = panelRef.current && panelRef.current.querySelector( '#gf-v2-auth-pwd' );
			if ( pwdField ) {
				pwdField.focus();
			}
			return;
		}

		if ( 'register' === view ) {
			// The two passwords must match. The check runs here first, and the server repeats it.
			if ( values.regPwd !== values.regPwdConfirm ) {
				setBusy( false );
				setConfirmError( 'The passwords do not match.' );
				const confirmField = panelRef.current && panelRef.current.querySelector( '#gf-v2-auth-regpwd2' );
				if ( confirmField ) {
					confirmField.focus();
				}
				return;
			}
			setConfirmError( '' );
			const json = await post( auth.endpoints.register, {
				email: values.email.trim(),
				first_name: values.firstName.trim(),
				last_name: values.lastName.trim(),
				pwd: values.regPwd,
				pwd_confirm: values.regPwdConfirm,
			} );
			setBusy( false );
			if ( json.success ) {
				onSession( json.data );
				return;
			}
			setNotice( { type: 'error', text: json.data?.message || 'Registration failed.' } );
			return;
		}

		const json = await post( auth.endpoints.lostPassword, {
			user_login: values.lostLogin.trim(),
		} );
		setBusy( false );
		setNotice( {
			type: json.success ? 'success' : 'error',
			text: json.data?.message || 'The reset link could not be sent.',
		} );
	};

	const onKeyDown = ( e ) => {
		if ( 'Escape' === e.key ) {
			// Close only this panel, not the donation modal behind it.
			e.stopPropagation();
			onClose();
			return;
		}
		if ( 'Enter' === e.key && 'INPUT' === e.target.tagName ) {
			e.preventDefault();
			submit();
		}
	};

	const field = ( id, label, type, key, autoComplete, error = '' ) =>
		h(
			'div',
			{ className: 'gf-v2-field' },
			h( 'label', { className: 'gf-v2-label', htmlFor: id }, label ),
			h( 'input', {
				id,
				className: 'gf-v2-input',
				type,
				value: values[ key ],
				autoComplete,
				onChange: ( e ) => {
					set( key )( e );
					if ( 'regPwdConfirm' === key || 'regPwd' === key ) {
						setConfirmError( '' );
					}
				},
				required: true,
				'aria-invalid': error ? 'true' : undefined,
				'aria-describedby': error ? id + '-error' : undefined,
			} ),
			error ? h( 'p', { id: id + '-error', className: 'gf-v2-error', role: 'alert' }, error ) : null
		);

	// Divider and the Google button container. Rendered only when Google sign-in is on for this view.
	const googleBlock = () =>
		googleEnabled
			? h(
					Fragment,
					null,
					h(
						'div',
						{ className: 'gf-v2-auth__or', role: 'separator' },
						h( 'span', null, 'or' )
					),
					h( 'div', { ref: googleRef, className: 'gf-v2-auth__google' } )
			  )
			: null;

	const subtitles = {
		login: 'Log in to fill in your details and keep your donations in one place.',
		register: 'Create a donor account to track your donations.',
		lost: 'Enter your email or username and we will send you a reset link.',
	};

	let body = null;
	if ( 'login' === view ) {
		body = h(
			Fragment,
			null,
			field( 'gf-v2-auth-log', 'Email or username', 'text', 'log', 'username' ),
			field( 'gf-v2-auth-pwd', 'Password', 'password', 'pwd', 'current-password' ),
			h(
				'div',
				{ className: 'gf-v2-auth__row' },
				h(
					'label',
					{ className: 'gf-v2-auth__remember' },
					h( 'input', {
						type: 'checkbox',
						checked: values.remember,
						onChange: set( 'remember' ),
					} ),
					' Keep me logged in'
				),
				h(
					'button',
					{ type: 'button', className: 'gf-v2-auth-link', onClick: () => switchView( 'lost' ) },
					'Forgot password?'
				)
			),
			h(
				'button',
				{ type: 'button', className: 'gf-v2-btn gf-v2-btn--primary gf-v2-auth__submit', disabled: busy, onClick: submit },
				busy ? 'Logging in…' : 'Log in'
			),
			googleBlock()
		);
	} else if ( 'register' === view ) {
		body = h(
			Fragment,
			null,
			field( 'gf-v2-auth-email', 'Email address', 'email', 'email', 'email' ),
			h(
				'div',
				{ className: 'gf-v2-auth__cols' },
				field( 'gf-v2-auth-first', 'First name', 'text', 'firstName', 'given-name' ),
				field( 'gf-v2-auth-last', 'Last name', 'text', 'lastName', 'family-name' )
			),
			field( 'gf-v2-auth-regpwd', 'Create a password (8 characters or more)', 'password', 'regPwd', 'new-password' ),
			field( 'gf-v2-auth-regpwd2', 'Confirm password', 'password', 'regPwdConfirm', 'new-password', confirmError ),
			h(
				'button',
				{ type: 'button', className: 'gf-v2-btn gf-v2-btn--primary gf-v2-auth__submit', disabled: busy, onClick: submit },
				busy ? 'Creating account…' : 'Create account'
			),
			googleBlock()
		);
	} else {
		body = h(
			Fragment,
			null,
			field( 'gf-v2-auth-lost', 'Email or username', 'text', 'lostLogin', 'username' ),
			h(
				'button',
				{ type: 'button', className: 'gf-v2-btn gf-v2-btn--primary gf-v2-auth__submit', disabled: busy, onClick: submit },
				busy ? 'Sending…' : 'Send reset link'
			)
		);
	}

	return h(
		'div',
		{
			ref: panelRef,
			className: 'gf-v2-auth',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-label': 'Donor account',
			onKeyDown,
		},
		h(
			'div',
			{ className: 'gf-v2-auth__card' },
			h(
				'div',
				{ className: 'gf-v2-auth__head' },
				h( 'h3', { className: 'gf-v2-auth__title' }, 'Donor account' ),
				h(
					'button',
					{
						type: 'button',
						className: 'gf-v2-auth__close',
						'aria-label': 'Close',
						onClick: onClose,
					},
					h(
						'svg',
						{ viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' },
						h( 'path', { d: 'M3.5 3.5l9 9M12.5 3.5l-9 9', fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round' } )
					)
				)
			),
			h(
				'div',
				{
					className: 'gf-v2-auth__tabs',
					role: 'tablist',
					onKeyDown: ( e ) => {
						if ( 'ArrowRight' !== e.key && 'ArrowLeft' !== e.key ) {
							return;
						}
						e.preventDefault();
						const index = views.findIndex( ( v ) => v.id === view );
						const step = 'ArrowRight' === e.key ? 1 : -1;
						const next = views[ ( index + step + views.length ) % views.length ];
						const tabs = panelRef.current ? panelRef.current.querySelectorAll( '[role="tab"]' ) : [];
						const target = Array.from( tabs ).find( ( tab ) => tab.textContent === next.label );
						if ( target ) {
							keepTabFocusRef.current = true;
							target.focus();
						}
						switchView( next.id );
					},
				},
				views.map( ( v ) =>
					h(
						'button',
						{
							key: v.id,
							type: 'button',
							role: 'tab',
							'aria-selected': view === v.id,
							className: 'gf-v2-auth__tab' + ( view === v.id ? ' is-active' : '' ),
							onClick: () => switchView( v.id ),
						},
						v.label
					)
				)
			),
			h( 'p', { className: 'gf-v2-auth__sub' }, subtitles[ view ] ),
			notice.text
				? h(
						'p',
						{
							className: 'gf-v2-auth__notice gf-v2-auth__notice--' + notice.type,
							role: notice.type === 'error' ? 'alert' : 'status',
						},
						notice.text
					)
				: null,
			body,
			'login' === view && auth.canRegister
				? h(
						'p',
						{ className: 'gf-v2-auth__footer' },
						'New here? ',
						h(
							'button',
							{ type: 'button', className: 'gf-v2-auth-link', onClick: () => switchView( 'register' ) },
							'Create an account'
						)
					)
				: null,
			'register' === view
				? h(
						'p',
						{ className: 'gf-v2-auth__footer' },
						'Already have an account? ',
						h(
							'button',
							{ type: 'button', className: 'gf-v2-auth-link', onClick: () => switchView( 'login' ) },
							'Log in'
						)
					)
				: null
		)
	);
}

function DonationForm( { config, onClose, rootEl, autoFocus = false } ) {
	const [ state, setState ] = useState( () => initialState( config ) );
	const [ filterTick, setFilterTick ] = useState( 0 );
	// One automatic move per donor choice. Stops two filters from moving the donor back and forth.
	const autoMovedRef = useRef( false );
	const attemptKeyRef = useRef( null );

	// Extensions can ask for the payment method list to be rebuilt (see api.refresh).
	useEffect( () => {
		const onRefresh = () => setFilterTick( ( n ) => n + 1 );
		window.addEventListener( REFRESH_EVENT, onRefresh );
		return () => window.removeEventListener( REFRESH_EVENT, onRefresh );
	}, [] );
	const [ errors, setErrors ] = useState( {} );
	const [ submitting, setSubmitting ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	// Errors after the payment was handed to a gateway. Retrying could charge twice, so they get the error panel (H12), not the banner.
	const [ fatalError, setFatalError ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const [ cardError, setCardError ] = useState( '' );
	const mounted = useRef( false );

	// Returning from a 3D Secure redirect: finish the donation shown on this page.
	useEffect( () => {
		const ret = pendingStripeReturn;
		if ( ! ret ) {
			return;
		}
		pendingStripeReturn = null;
		setSubmitting( true );
		confirmStripeDonation( config, ret.donationId, ret.paymentIntentId )
			.then( ( outcome ) => {
				clearPendingStripe();
				if ( outcome.ok ) {
					setResult( {
						donation_id: ret.donationId,
						processing: outcome.processing,
					} );
					emitEvent( 'success', {
						donationId: ret.donationId,
						processing: outcome.processing,
					} );
				} else {
					setFatalError(
						outcome.message || 'We could not confirm your payment.'
					);
				}
			} )
			.catch( () =>
				setFatalError(
					'We could not confirm your payment. Please contact us if you were charged.'
				)
			)
			.finally( () => setSubmitting( false ) );
		// Runs once per page load, on mount.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	const stripeRef = useRef( null );
	const cardRef = useRef( null );
	const cardMountRef = useRef( null );
	const formRef = useRef( null );
	const walletMountRef = useRef( null );
	const paymentRequestRef = useRef( null );
	const walletPaymentRef = useRef( null );
	const [ walletAvailable, setWalletAvailable ] = useState( false );
	const paypalMountRef = useRef( null );
	const [ paypalError, setPaypalError ] = useState( '' );

	// Donor sign-in popup: null when closed, otherwise the view to open.
	const [ authView, setAuthView ] = useState( null );

	// After a sign-in or sign-up: the donor's details fill the form, and the nonces are replaced
	// because the ones issued to a visitor no longer match this session.
	const applySession = ( data ) => {
		config.donor = {
			...config.donor,
			name: data.donor.name,
			email: data.donor.email,
			readonly: true,
		};
		config.nonces = { ...config.nonces, ...data.nonces };
		setState( ( prev ) => ( {
			...prev,
			name: data.donor.name,
			cardName: data.donor.name,
			email: data.donor.email,
		} ) );
		setAuthView( null );
		emitEvent( 'donor-auth-changed', { authenticated: true, donor: config.donor, nonces: config.nonces } );
	};

	// Other parts of the form (the reward section in Pro) ask for the sign-in popup with a bubbling event.
	useEffect( () => {
		const target = rootEl || document;
		const open = ( e ) => {
			if ( config.auth && ! config.donor.readonly ) {
				setAuthView( e.detail?.view || 'login' );
			}
		};
		target.addEventListener( 'giftflow:open-donor-auth', open );
		return () => target.removeEventListener( 'giftflow:open-donor-auth', open );
	}, [ rootEl, config ] );

	// Shown under "Your information" to a visitor who is not signed in.
	const authPrompt =
		! config.donor.readonly && config.auth
			? h(
					'p',
					{ className: 'gf-v2-auth-prompt' },
					'Already donated before? ',
					h(
						'button',
						{
							type: 'button',
							className: 'gf-v2-auth-link',
							onClick: () => setAuthView( 'login' ),
						},
						'Log in to fill in your details'
					)
				)
			: null;

	const stripeGateway = config.gateways.find( ( g ) => g.id === 'stripe' );
	const stripeKey = stripeGateway ? stripeGateway.publishableKey : '';

	// Apple Pay and Google Pay. Offered only when the Stripe setting is on, the account
	// country is known, and the donor has entered a name, an email and an amount.
	const walletAmount = clientAmount( state.amount, config );
	const walletOffered = Boolean(
		state.method === 'stripe' &&
			stripeKey &&
			stripeGateway &&
			stripeGateway.wallets &&
			stripeGateway.country &&
			walletAmount &&
			state.name.trim() &&
			state.email.trim()
	);
	useEffect( () => {
		if ( ! walletOffered ) {
			return undefined;
		}
		let cancelled = false;
		let button = null;

		whenStripe()
			.then( ( Stripe ) => {
				if ( cancelled || ! walletMountRef.current ) {
					return undefined;
				}
				if ( ! stripeRef.current ) {
					stripeRef.current = Stripe( stripeKey );
				}
				const request = stripeRef.current.paymentRequest( {
					country: stripeGateway.country,
					currency: config.currency.code.toLowerCase(),
					total: {
						label: config.campaign.title,
						amount: stripeAmount( walletAmount, config ),
					},
					requestPayerName: true,
					requestPayerEmail: true,
				} );
				return request.canMakePayment().then( ( result ) => {
					if ( cancelled || ! result || ! walletMountRef.current ) {
						return;
					}
					paymentRequestRef.current = request;
					button = stripeRef.current.elements().create( 'paymentRequestButton', {
						paymentRequest: request,
						style: { paymentRequestButton: { theme: 'dark', height: '44px' } },
					} );
					button.mount( walletMountRef.current );
					request.on( 'paymentmethod', ( ev ) => {
						// The wallet has the payment method. Close its sheet, then let the form
						// submit it like a card. The card fields are not used for this payment.
						walletPaymentRef.current = ev.paymentMethod.id;
						ev.complete( 'success' );
						if ( formRef.current ) {
							formRef.current.requestSubmit();
						}
					} );
					setWalletAvailable( true );
				} );
			} )
			.catch( () => setWalletAvailable( false ) );

		return () => {
			cancelled = true;
			paymentRequestRef.current = null;
			setWalletAvailable( false );
			if ( button ) {
				button.destroy();
			}
		};
	// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ walletOffered, stripeKey ] );

	// Keep the wallet sheet total in step with the amount.
	useEffect( () => {
		if ( paymentRequestRef.current && walletAmount ) {
			paymentRequestRef.current.update( {
				total: {
					label: config.campaign.title,
					amount: stripeAmount( walletAmount, config ),
				},
			} );
		}
	}, [ walletAmount ] );

	// Mount the Stripe card field while Stripe is the chosen method.
	useEffect( () => {
		if ( state.method !== 'stripe' || ! stripeKey ) {
			return undefined;
		}
		let cancelled = false;
		let card = null;

		whenStripe()
			.then( ( Stripe ) => {
				if ( cancelled || ! cardMountRef.current ) {
					return;
				}
				if ( ! stripeRef.current ) {
					stripeRef.current = Stripe( stripeKey );
				}
				card = stripeRef.current.elements().create( 'card', {
					hidePostalCode: true,
					style: {
						base: {
							fontSize: '15px',
							color: window.getComputedStyle(
								cardMountRef.current
							).color,
						},
						invalid: { color: '#fa755a' },
					},
				} );
				card.mount( cardMountRef.current );
				card.on( 'change', ( ev ) =>
					setCardError( ev.error ? ev.error.message : '' )
				);
				cardRef.current = card;
			} )
			.catch( () =>
				setCardError(
					'The card form could not load. Please reload the page.'
				)
			);

		return () => {
			cancelled = true;
			if ( card ) {
				card.destroy();
			}
			if ( cardRef.current === card ) {
				cardRef.current = null;
			}
		};
	}, [ state.method, stripeKey ] );

	useEffect( () => {
		if ( mounted.current ) {
			return;
		}
		mounted.current = true;
		emitEvent( 'form:mounted', {
			form: rootEl,
			campaignId: config.campaign.id,
		} );
	}, [ config.campaign.id, rootEl ] );

	const update = ( patch ) =>
		setState( ( prev ) => ( { ...prev, ...patch } ) );

	// An error clears as soon as its field changes and the local rules pass. A field that still
	// fails keeps its message. Server-only errors clear on the edit; the server checks again on submit.
	const prevStateRef = useRef( state );
	useEffect( () => {
		const before = prevStateRef.current;
		prevStateRef.current = state;
		const local = clientValidate( state, config );
		const fieldOf = {
			donation_amount: 'amount',
			donor_name: 'name',
			donor_email: 'email',
			donor_message: 'message',
			payment_method: 'method',
			card_name: 'cardName',
		};
		setErrors( ( prev ) => {
			let changed = false;
			const next = {};
			Object.keys( prev ).forEach( ( key ) => {
				const field = fieldOf[ key ];
				const edited = !! field && before[ field ] !== state[ field ];
				if ( local[ key ] ) {
					next[ key ] = local[ key ];
				} else if ( edited ) {
					changed = true;
				} else {
					next[ key ] = prev[ key ];
				}
			} );
			return changed ? next : prev;
		} );
	}, [ state, config ] );

	// A payment error belongs to the method that raised it. Clear the banner when the donor switches method.
	useEffect( () => {
		setServerError( '' );
	}, [ state.method ] );

	// Publish the live field map for v1 gateway scripts and extensions.
	const fields = useMemo(
		() => ( {
			campaign_id: config.campaign.id,
			donation_type: state.type,
			donation_amount: state.amount,
			donor_name: state.name,
			donor_email: state.email,
			donor_message: state.message,
			anonymous_donation: state.anonymous,
			payment_method: state.method,
			// The campaign currency the form shows. The server refuses another one.
			currency: config.currency.code,
		} ),
		[ config, state ]
	);

	// PayPal: the SDK buttons create and capture the order through the v2 endpoints.
	// Refs keep the latest values for the SDK callbacks, which are set up once.
	const stateRef = useRef( state );
	const fieldsRef = useRef( fields );
	stateRef.current = state;
	fieldsRef.current = fields;

	useEffect( () => {
		if ( state.method !== 'paypal' || state.type === 'recurring' ) {
			return undefined;
		}
		let cancelled = false;
		let buttons = null;

		whenPayPal()
			.then( ( paypal ) => {
				if ( cancelled || ! paypalMountRef.current ) {
					return;
				}
				buttons = paypal.Buttons( {
					style: {
						layout: 'vertical',
						color: 'blue',
						shape: 'rect',
						label: 'paypal',
					},
					createOrder: async () => {
						// Same client checks and payload filters as the normal submit, so extensions (rewards) reach the server.
						const local = {
							...clientValidate( stateRef.current, config ),
							...runFilters(
								'validation',
								{},
								{ config, state: stateRef.current }
							),
						};
						if ( Object.keys( local ).length ) {
							setErrors( local );
							throw new Error( 'invalid_form' );
						}
						setServerError( '' );

						const body = runFilters(
							'fields',
							{
								...fieldsRef.current,
								donor_name: stateRef.current.name.trim(),
								donor_email: stateRef.current.email.trim(),
								payment_method: 'paypal',
							},
							{ config, state: stateRef.current }
						);
						if ( config.recaptcha && config.recaptcha.siteKey ) {
							body.recaptcha_token = await getRecaptchaToken(
								config.recaptcha.siteKey
							);
						}

						const response = await fetch(
							config.endpoints.paypalCreate,
							{
								method: 'POST',
								credentials: 'same-origin',
								headers: {
									'Content-Type': 'application/json',
									'X-Giftflow-Nonce': config.nonces.submit,
								},
								body: JSON.stringify( body ),
							}
						);
						const json = await response.json();

						if ( ! json.success ) {
							setErrors(
								( json.data && json.data.errors ) || {}
							);
							setServerError(
								( json.data && json.data.message ) ||
									'PayPal could not start the payment.'
							);
							throw new Error( 'paypal_create_failed' );
						}
						return json.data.orderID;
					},
					onApprove: async ( data ) => {
						setSubmitting( true );
						try {
							const response = await fetch(
								config.endpoints.paypalCapture,
								{
									method: 'POST',
									credentials: 'same-origin',
									headers: {
										'Content-Type': 'application/json',
										'X-Giftflow-Nonce':
											config.nonces.submit,
									},
									body: JSON.stringify( {
										orderID: data.orderID,
									} ),
								}
							);
							const json = await response.json();

							if ( ! json.success ) {
								setFatalError(
									( json.data && json.data.message ) ||
										'We could not complete the PayPal payment.'
								);
								emitEvent( 'error', {
									code:
										( json.data && json.data.code ) ||
										'paypal_capture_failed',
									message: '',
								} );
								return;
							}

							setResult( {
								donation_id: json.data.donation_id,
								processing: false,
							} );
							emitEvent( 'success', {
								donationId: json.data.donation_id,
							} );
							runActions( 'success', json.data );
						} catch ( e ) {
							setFatalError(
								'Network error while confirming PayPal. Please contact us if you were charged.'
							);
							emitEvent( 'error', {
								code: 'network',
								message: String( e ),
							} );
						} finally {
							setSubmitting( false );
						}
					},
					onCancel: () =>
						setServerError( 'The PayPal payment was cancelled.' ),
					onError: () =>
						setServerError(
							'PayPal could not complete the payment. Please try again.'
						),
				} );

				return buttons.render( paypalMountRef.current );
			} )
			.catch( ( e ) => {
				if ( ! cancelled && e && e.message === 'paypal_not_loaded' ) {
					setPaypalError(
						'PayPal could not load. Please reload the page.'
					);
				}
			} );

		return () => {
			cancelled = true;
			if ( buttons && typeof buttons.close === 'function' ) {
				buttons.close();
			}
		};
	}, [ state.method, state.type, config ] );

	// Focus the first visible field once React has committed it. Opening a modal
	// focuses inside the dialog, not on the page behind it.
	useEffect( () => {
		if ( ! autoFocus || ! rootEl ) {
			return;
		}
		// On narrow screens the form is a bottom sheet: focusing a field would scroll
		// the sheet past its heading and open the on-screen keyboard, so skip it there.
		if (
			window.matchMedia &&
			window.matchMedia( '(max-width: 767px)' ).matches
		) {
			return;
		}
		const first = rootEl.querySelector(
			'input:not([type=hidden]), select, textarea'
		);
		if ( first ) {
			first.focus( { preventScroll: true } );
		}
		// Run once, on mount.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	useEffect( () => {
		fieldsByRoot.set( rootEl, fields );
		lastFields = fields;
		rootEl
			.querySelectorAll( '[data-giftflow-v2-bridge="amount"]' )
			.forEach( ( el ) => {
				el.value = fields.donation_amount;
			} );
		rootEl
			.querySelectorAll( '[data-giftflow-v2-bridge="method"]' )
			.forEach( ( el ) => {
				el.value = fields.payment_method;
			} );
	}, [ fields, rootEl ] );

	const methods = useMemo( () => {
		void filterTick; // Re-run the filters when an extension asks (see REFRESH_EVENT).
		// Monthly donations only use gateways the server lists as recurring-capable (bank transfer is not).
		const recurringIds = Array.isArray( config.recurringGateways )
			? config.recurringGateways
			: null;
		const list = config.gateways.map( ( g ) => {
			// A gateway that cannot take the site currency (filter giftflow_gateway_supports_currency).
			if ( g.currencyUnsupported ) {
				return {
					...g,
					disabled: true,
					reason:
						g.currencyReason ||
						'This payment method is not available.',
				};
			}
			const blocked =
				state.type === 'recurring' &&
				recurringIds !== null &&
				! recurringIds.includes( g.id );
			return {
				...g,
				disabled: blocked,
				reason: blocked ? 'Not available for monthly donations.' : '',
			};
		} );
		return runFilters( 'paymentMethods', list, { config, state } );
	}, [ config, state, filterTick ] );

	const selectedMethod = methods.find( ( m ) => m.id === state.method );

	// If an extension locks the selected method, move the donor to an open one (once per donor choice).
	useEffect( () => {
		// The selected method is open again: a later lock may move the donor once more.
		if ( ! selectedMethod || ! selectedMethod.disabled ) {
			autoMovedRef.current = false;
			return;
		}
		if ( autoMovedRef.current ) {
			return;
		}
		const fallback = methods.find( ( m ) => ! m.disabled );
		if ( fallback ) {
			autoMovedRef.current = true;
			update( { method: fallback.id } );
		}
	}, [ selectedMethod, methods ] );

	// Recurring through a preset-amount gateway: a custom amount becomes the first preset.
	const presetOnly = presetAmountOnly( state, config );
	useEffect( () => {
		if (
			presetOnly &&
			! config.amounts.presets.includes(
				clientAmount( state.amount, config )
			)
		) {
			update( { amount: String( config.amounts.presets[ 0 ] ) } );
		}
	}, [ presetOnly, state.amount, config ] );

	const submit = async ( event ) => {
		event.preventDefault();
		if ( submitting ) {
			return;
		}

		setServerError( '' );
		// A payment method from Apple Pay or Google Pay, used once.
		const walletId = walletPaymentRef.current;
		walletPaymentRef.current = null;
		const localErrors = {
			...clientValidate( state, config, { wallet: Boolean( walletId ) } ),
			...runFilters( 'validation', {}, { config, state } ),
		};
		// A method an extension has locked cannot be submitted, even if it is still selected.
		if ( selectedMethod && selectedMethod.disabled ) {
			localErrors.payment_method = 'gateway_locked';
		}
		setErrors( localErrors );
		if ( Object.keys( localErrors ).length ) {
			return;
		}

		const payload = runFilters(
			'fields',
			{
				...fields,
				donor_name: state.name.trim(),
				donor_email: state.email.trim(),
			},
			{ config, state }
		);

		const proceed = emitEvent( 'beforeSubmit', { fields: payload }, true );
		if ( ! proceed ) {
			return;
		}
		runActions( 'beforeSubmit', payload );

		setSubmitting( true );
		// Set when handleResult takes over: Submit then stays disabled until complete() or fail().
		let handedOff = false;
		let settled = false;
		try {
			let body = { ...payload };
			const gatewayHandler = gatewayHandlers.get( state.method );
			const gatewayContext = {
				config,
				state,
				complete( data = {} ) {
					settled = true;
					handedOff = false;
					setSubmitting( false );
					setResult( {
						...data,
						amount: clientAmount( state.amount, config ),
					} );
					emitEvent( 'success', { donationId: data.donation_id } );
					runActions( 'success', data );
				},
				fail( message, code ) {
					settled = true;
					handedOff = false;
					setSubmitting( false );
					setServerError(
						message || 'The payment could not be completed.'
					);
					emitEvent( 'error', {
						code: code || 'error',
						message: message || '',
					} );
				},
			};
			const bankGateway = config.gateways.find(
				( g ) => g.id === 'direct_bank_transfer'
			);
			if (
				state.method === 'direct_bank_transfer' &&
				bankGateway &&
				bankGateway.bankDetails &&
				bankGateway.bankDetails.referenceNumber
			) {
				body.reference_number = bankGateway.bankDetails.referenceNumber;
			}
			if ( config.recaptcha && config.recaptcha.siteKey ) {
				body.recaptcha_token = await getRecaptchaToken(
					config.recaptcha.siteKey
				);
			}
			if ( state.method === 'stripe' ) {
				if ( walletId ) {
					body.payment_method_id = walletId;
				} else {
					if ( ! cardRef.current || ! stripeRef.current ) {
						throw new Error( 'stripe_not_ready' );
					}
					const { paymentMethod, error } =
						await stripeRef.current.createPaymentMethod( {
							type: 'card',
							card: cardRef.current,
							billing_details: {
								name: ( state.cardName || state.name ).trim(),
								email: state.email.trim(),
							},
						} );
					if ( error ) {
						throw stripeError( error.message );
					}
					body.payment_method_id = paymentMethod.id;
				}
				// Stripe returns the browser to this page after 3D Secure.
				body.return_url = window.location.href;
			}

			// One key per attempt. A network failure keeps it, so a retry cannot create a second donation.
			// A new key whenever the donor's choices change, so an edited retry is never matched to the first attempt.
			const signature = JSON.stringify(
				Object.keys( body )
					.filter(
						( k ) => k !== 'recaptcha_token' && k !== 'return_url'
					)
					.sort()
					.map( ( k ) => [ k, body[ k ] ] )
			);
			if (
				! attemptKeyRef.current ||
				attemptKeyRef.current.signature !== signature
			) {
				attemptKeyRef.current = { key: newSubmissionKey(), signature };
			}

			// Add-on fields join the body after the signature, so they never change the key on a retry.
			if (
				gatewayHandler &&
				typeof gatewayHandler.prepareBody === 'function'
			) {
				const prepared = await gatewayHandler.prepareBody(
					body,
					gatewayContext
				);
				if ( prepared && typeof prepared === 'object' ) {
					body = prepared;
				}
			}

			// PayPal monthly donations start a subscription and redirect the donor to PayPal.
			const isPaypalSubscription =
				state.method === 'paypal' && state.type === 'recurring';

			body.submission_key = attemptKeyRef.current.key;
			const response = await fetch(
				isPaypalSubscription
					? config.endpoints.paypalSubscribe
					: config.endpoints.submit,
				{
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-Giftflow-Nonce': config.nonces.submit,
					},
					body: JSON.stringify( body ),
				}
			);
			// Any response ends this attempt. The next click starts a new one.
			attemptKeyRef.current = null;
			const json = await response.json();

			if ( ! json.success ) {
				const data = json.data || {};
				const serverErrors = data.errors || {};
				setErrors( serverErrors );

				// Errors that are not tied to a visible field (e.g. the campaign itself)
				// must still be explained, so show their text in the banner.
				const unmapped = Object.entries( serverErrors ).find(
					( [ key ] ) => ! FIELD_KEYS.includes( key )
				);
				const fallback =
					data.message || 'Something went wrong. Please try again.';
				setServerError(
					unmapped ? errorText( unmapped[ 1 ], config ) : fallback
				);
				emitEvent( 'error', {
					code: data.code || 'error',
					message: data.message || '',
				} );
				return;
			}

			if (
				gatewayHandler &&
				typeof gatewayHandler.handleResult === 'function' &&
				( await gatewayHandler.handleResult( json, gatewayContext ) )
			) {
				// The handler may already have called complete() or fail() before returning.
				handedOff = ! settled;
				return;
			}

			if ( isPaypalSubscription ) {
				window.location.assign( json.data.approvalUrl );
				return;
			}

			const paymentResult = json.data.payment_result || {};

			if (
				paymentResult.requires_action &&
				paymentResult.client_secret
			) {
				const pendingIntentId =
					paymentResult.payment_intent_id ||
					paymentResult.client_secret.split( '_secret_' )[ 0 ];
				savePendingStripe( json.data.donation_id, pendingIntentId );

				// One-time intents need manual server confirmation (handleCardAction). Subscription
				// first invoices confirm automatically (confirmCardPayment).
				const { error, paymentIntent } =
					state.type === 'recurring'
						? await stripeRef.current.confirmCardPayment(
								paymentResult.client_secret
						  )
						: await stripeRef.current.handleCardAction(
								paymentResult.client_secret
						  );
				if ( error ) {
					clearPendingStripe();
					throw stripeError( error.message );
				}

				const confirmResponse = await fetch( config.endpoints.confirm, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-Giftflow-Nonce': config.nonces.submit,
					},
					body: JSON.stringify( {
						donation_id: json.data.donation_id,
						payment_intent_id: paymentIntent.id,
					} ),
				} );
				const confirmJson = await confirmResponse.json();
				clearPendingStripe();

				if ( ! confirmJson.success ) {
					setServerError(
						( confirmJson.data && confirmJson.data.message ) ||
							'We could not confirm your payment.'
					);
					emitEvent( 'error', {
						code:
							( confirmJson.data && confirmJson.data.code ) ||
							'confirm_failed',
						message: '',
					} );
					return;
				}

				// Only succeeded or processing is a donation. requires_action and failed are not.
				if (
					confirmJson.data.status !== 'succeeded' &&
					confirmJson.data.status !== 'processing'
				) {
					setServerError(
						'Your payment was not completed. Please try again.'
					);
					emitEvent( 'error', {
						code: 'payment_not_completed',
						message: '',
					} );
					return;
				}

				const processing = confirmJson.data.status === 'processing';
				setResult( {
					...json.data,
					processing,
					amount: clientAmount( state.amount, config ),
				} );
				emitEvent( 'success', {
					donationId: json.data.donation_id,
					processing,
				} );
				runActions( 'success', json.data );
				return;
			}

			setResult( {
				...json.data,
				amount: clientAmount( state.amount, config ),
			} );
			emitEvent( 'success', { donationId: json.data.donation_id } );
			runActions( 'success', json.data );
		} catch ( e ) {
			const recaptchaFailed = e && e.message === 'recaptcha_unavailable';
			let message =
				'Network error. Your details are kept. Please try again.';
			let code = 'network';

			if ( recaptchaFailed ) {
				message = errorText( 'recaptcha_unavailable', config );
				code = 'recaptcha_unavailable';
			} else if ( e && e.stripeMessage ) {
				message = e.stripeMessage;
				code = 'stripe_error';
			} else if ( e && e.message === 'stripe_not_ready' ) {
				message =
					'The card form is not ready yet. Please wait a moment and try again.';
				code = 'stripe_not_ready';
			}

			setServerError( message );
			emitEvent( 'error', { code, message: String( e ) } );
		} finally {
			if ( ! handedOff ) {
				setSubmitting( false );
			}
		}
	};

	const amountLabel =
		result && Number.isFinite( result.amount ) && ! result.processing
			? formatMoney( result.amount, config )
			: '';

	const successView = result
		? h(
				'div',
				{
					className: 'gf-v2-result gf-v2-result--success',
					role: 'status',
				},
				h(
					'span',
					{ className: 'gf-v2-result__icon', 'aria-hidden': 'true' },
					h( CircleCheck, { size: 48, strokeWidth: 1.75 } )
				),
				h(
					'h3',
					null,
					result.processing
						? 'Your payment is being processed'
						: 'Thank You for Your Generous Support!'
				),
				h(
					'p',
					null,
					result.processing
						? 'We will email you once the bank confirms the payment.'
						: 'Your donation makes a real difference. A confirmation email is on its way.'
				),
				amountLabel &&
					h(
						'p',
						{ className: 'gf-v2-result__amount' },
						amountLabel
					),
				h( 'p', { className: 'gf-v2-muted' }, config.campaign.title ),
				onClose &&
					h(
						'button',
						{
							type: 'button',
							className: 'gf-v2-btn',
							onClick: () => onClose( 'success' ),
						},
						'Return to Campaign'
					)
		  )
		: null;

	const fatalView =
		fatalError && ! result
			? h(
					'div',
					{
						className: 'gf-v2-result gf-v2-result--error',
						role: 'alert',
					},
					h(
						'span',
						{
							className: 'gf-v2-result__icon',
							'aria-hidden': 'true',
						},
						h( CircleAlert, { size: 48, strokeWidth: 1.75 } )
					),
					h( 'h3', null, 'Oops! Something Went Wrong' ),
					h( 'p', null, fatalError ),
					h(
						'p',
						{ className: 'gf-v2-muted' },
						'We could not confirm this donation. If you were charged, contact us before you try again.'
					),
					h(
						'ul',
						{ className: 'gf-v2-tips' },
						RECOVERY_TIPS.map( ( [ title, help ] ) =>
							h(
								'li',
								{ key: title },
								title,
								h( 'small', null, help )
							)
						)
					),
					h(
						'div',
						{ className: 'gf-v2-result__actions' },
						h(
							'button',
							{
								type: 'button',
								className: 'gf-v2-btn gf-v2-btn--primary',
								onClick: () => {
									setFatalError( '' );
									setServerError( '' );
								},
							},
							h( RotateCw, { size: 16, 'aria-hidden': 'true' } ),
							' Try Again'
						),
						config.supportUrl &&
							h(
								'a',
								{
									className: 'gf-v2-btn',
									href: config.supportUrl,
								},
								h( LifeBuoy, {
									size: 16,
									'aria-hidden': 'true',
								} ),
								' Contact Support'
							)
					)
			  )
			: null;

	// Bank transfer: the button confirms the donor's choice (H5). Recurring: monthly (H9).
	let ctaLabel = 'Complete Donation';
	if ( state.method === 'direct_bank_transfer' ) {
		ctaLabel = 'Confirm donation';
	} else if ( state.type === 'recurring' && state.method === 'paypal' ) {
		ctaLabel = `Start ${ recurringAdverb( config ) } on PayPal`;
	} else if ( state.type === 'recurring' ) {
		ctaLabel = `Start ${ recurringAdverb( config ) } donation`;
	}

	const bankConfig = config.gateways.find(
		( g ) => g.id === 'direct_bank_transfer'
	);
	const bankInfo = bankConfig && bankConfig.bankDetails;
	const bankField =
		state.method === 'direct_bank_transfer' && bankInfo
			? h(
					'div',
					{ className: 'gf-v2-field gf-v2-bank' },
					bankInfo.instructions &&
						h(
							'p',
							{ className: 'gf-v2-muted' },
							bankInfo.instructions
						),
					bankInfo.referenceNumber &&
						h(
							'p',
							{ className: 'gf-v2-bank__text' },
							h( CircleAlert, {
								size: 16,
								strokeWidth: 2.25,
								'aria-hidden': 'true',
								className: 'gf-v2-bank__text-icon',
							} ),
							h(
								'span',
								null,
								'Please include the reference number in your transfer description so we can match your donation.'
							)
						),
					h(
						'ul',
						{
							className: 'gf-v2-bank__list',
							'aria-label': 'Bank transfer details',
						},
						bankInfo.referenceNumber &&
							h( CopyValue, {
								key: 'reference',
								label: 'Reference number',
								value: bankInfo.referenceNumber,
								reference: true,
							} ),
						bankInfo.details.map( ( d ) =>
							h( CopyValue, {
								key: d.label,
								label: d.label,
								value: d.value,
							} )
						)
					)
			  )
			: null;

	const amountHint = `Minimum ${ formatMoney( config.amounts.min, config ) }${
		config.amounts.max > 0
			? `, maximum ${ formatMoney( config.amounts.max, config ) }`
			: ''
	}.`;
	const summaryAmount = clientAmount( state.amount, config );
	const summaryLine =
		summaryAmount !== null && summaryAmount > 0
			? h(
					'p',
					{ className: 'gf-v2-summary' },
					`${
						state.type === 'recurring'
							? recurringLabel( config )
							: 'One-time'
					} donation of ${ formatMoney( summaryAmount, config ) }`
			  )
			: null;

	const stripeField =
		state.method === 'stripe' && stripeKey
			? h(
					'div',
					{ className: 'gf-v2-card-row' },
					h(
						'div',
						{ className: 'gf-v2-field' },
						h(
							'label',
							{ htmlFor: 'gf-v2-card-name' },
							'Name on card'
						),
						h( 'input', {
							id: 'gf-v2-card-name',
							type: 'text',
							name: 'card_name',
							className: 'gf-v2-input',
							autoComplete: 'cc-name',
							'aria-invalid': !! errors.card_name,
							'aria-describedby': errors.card_name
								? 'gf-v2-err-' +
								  config.campaign.id +
								  '-card_name'
								: undefined,
							value: state.cardName,
							onChange: ( e ) =>
								update( { cardName: e.target.value } ),
						} ),
						errors.card_name &&
							h(
								'p',
								{
									className: 'gf-v2-error',
									role: 'alert',
									id:
										'gf-v2-err-' +
										config.campaign.id +
										'-card_name',
								},
								errorText( errors.card_name, config )
							)
					),
					h(
						'div',
						{ className: 'gf-v2-field' },
						h(
							'span',
							{ className: 'gf-v2-field__label' },
							'Card number'
						),
						h( 'div', {
							ref: cardMountRef,
							className: 'gf-v2-stripe-card',
						} ),
						h(
							'div',
							{
								className: 'gf-v2-wallet',
								hidden: ! walletAvailable,
							},
							h(
								'p',
								{ className: 'gf-v2-wallet__or' },
								'or pay with'
							),
							h( 'div', {
								ref: walletMountRef,
								className: 'gf-v2-wallet__button',
							} )
						),
						cardError &&
							h(
								'p',
								{ className: 'gf-v2-error', role: 'alert' },
								cardError
							)
					)
			  )
			: null;

	const paypalField =
		state.method === 'paypal' && state.type !== 'recurring'
			? h(
					'div',
					{ className: 'gf-v2-field' },
					h( 'div', {
						ref: paypalMountRef,
						className: 'gf-v2-paypal-buttons',
					} ),
					paypalError &&
						h(
							'p',
							{ className: 'gf-v2-error', role: 'alert' },
							paypalError
						)
			  )
			: null;

	const slot = ( position ) =>
		registry.sections
			.filter(
				( s ) =>
					s.position === position &&
					( ! s.isVisible || s.isVisible( state ) )
			)
			.map( ( s ) =>
				h(
					Fragment,
					{ key: s.id },
					h( s.component, { state, config, update } )
				)
			);

	const amountChips = config.amounts.presets.map( ( amount ) =>
		h(
			'button',
			{
				key: amount,
				type: 'button',
				className: `gf-v2-chip${
					clientAmount( state.amount, config ) === amount
						? ' is-selected'
						: ''
				}`,
				onClick: () => {
					update( { amount: String( amount ) } );
					emitEvent( 'amount:change', { amount, type: state.type } );
				},
			},
			formatMoney( amount, config )
		)
	);

	const goal = Number( config.campaign.goal ) || 0;
	const raised = Number( config.campaign.raised ) || 0;
	const percent = goal > 0 ? Math.min( 100, ( raised / goal ) * 100 ) : 0;
	// Desktop uses the cover image as the card background (CSS); mobile keeps the thumbnail.
	const campaignImage = config.campaign.image
		? String( config.campaign.image )
		: '';
	const campaignPanel = h(
		'div',
		{
			className:
				'gf-v2-campaign' +
				( campaignImage ? ' gf-v2-campaign--has-image' : '' ),
			style: campaignImage
				? {
						'--gf-v2-campaign-image': `url("${ campaignImage.replace(
							/["\\()\s'<>]/g,
							( c ) => '%' + c.charCodeAt( 0 ).toString( 16 ).padStart( 2, '0' )
						) }")`,
				  }
				: undefined,
		},
		config.campaign.image
			? h( 'img', {
					className: 'gf-v2-campaign__image',
					src: config.campaign.image,
					alt: '',
			  } )
			: null,
		h(
			'h2',
			{ className: 'gf-v2-campaign__title' },
			config.campaign.title
		),
		h(
			'div',
			{
				className: 'gf-v2-progress',
				role: 'progressbar',
				'aria-valuemin': 0,
				'aria-valuemax': 100,
				'aria-valuenow': Math.round( percent ),
			},
			h( 'span', { style: { width: `${ percent }%` } } )
		),
		h(
			'p',
			{ className: 'gf-v2-muted gf-v2-campaign__stats' },
			`${ formatMoney( raised, config ) } raised from ${ formatMoney(
				goal,
				config
			) } goal (${ percent.toFixed( 2 ) }%)`
		),
		goal > 0 &&
			raised >= goal &&
			h(
				'p',
				{ className: 'gf-v2-goal-note', role: 'status' },
				'This campaign has reached its goal. Your donation is still welcome.'
			)
	);

	const donorFields = [
		h( 'h3', { className: 'gf-v2-section-title' }, 'Your Information' ),
		h(
			'div',
			{ className: 'gf-v2-field' },
			h(
				'label',
				{ className: 'gf-v2-label', htmlFor: 'gf-v2-name' },
				'Full name'
			),
			h( 'input', {
				id: 'gf-v2-name',
				type: 'text',
				name: 'donor_name',
				className: 'gf-v2-input',
				autoComplete: 'name',
				readOnly: config.donor.readonly,
				'aria-invalid': !! errors.donor_name,
				'aria-describedby': errors.donor_name
					? 'gf-v2-err-' + config.campaign.id + '-donor_name'
					: undefined,
				value: state.name,
				onChange: ( e ) => update( { name: e.target.value } ),
			} ),
			errors.donor_name &&
				h(
					'p',
					{
						className: 'gf-v2-error',
						role: 'alert',
						id: 'gf-v2-err-' + config.campaign.id + '-donor_name',
					},
					errorText( errors.donor_name, config )
				)
		),

		h(
			'div',
			{ className: 'gf-v2-field' },
			h(
				'label',
				{ className: 'gf-v2-label', htmlFor: 'gf-v2-email' },
				'Email address'
			),
			h( 'input', {
				id: 'gf-v2-email',
				type: 'email',
				name: 'donor_email',
				className: 'gf-v2-input',
				autoComplete: 'email',
				readOnly: config.donor.readonly,
				'aria-invalid': !! errors.donor_email,
				'aria-describedby': errors.donor_email
					? 'gf-v2-err-' + config.campaign.id + '-donor_email'
					: undefined,
				value: state.email,
				onChange: ( e ) => update( { email: e.target.value } ),
			} ),
			errors.donor_email &&
				h(
					'p',
					{
						className: 'gf-v2-error',
						role: 'alert',
						id: 'gf-v2-err-' + config.campaign.id + '-donor_email',
					},
					errorText( errors.donor_email, config )
				)
		),

		h(
			'div',
			{ className: 'gf-v2-field' },
			h(
				'label',
				{ className: 'gf-v2-label', htmlFor: 'gf-v2-message' },
				'Message (optional)'
			),
			h( 'textarea', {
				id: 'gf-v2-message',
				name: 'donor_message',
				className: 'gf-v2-input',
				rows: 3,
				maxLength: 500,
				value: state.message,
				onChange: ( e ) => update( { message: e.target.value } ),
			} ),
			h(
				'label',
				{ className: 'gf-v2-checkbox' },
				h( 'input', {
					type: 'checkbox',
					name: 'anonymous_donation',
					checked: state.anonymous,
					onChange: ( e ) =>
						update( { anonymous: e.target.checked } ),
				} ),
				' Make this donation anonymous'
			)
		),
	];

	if ( config.unavailable ) {
		return h(
			'div',
			{ className: 'gf-v2-unavailable', role: 'status' },
			h( 'h2', { className: 'gf-v2-heading' }, config.campaign.title ),
			h(
				'p',
				{ className: 'gf-v2-muted' },
				'This campaign is not accepting donations right now.'
			)
		);
	}

	return (
		successView ||
		fatalView ||
		h(
			'form',
			{
				className: 'gf-v2-form gf-v2-layout',
				onSubmit: submit,
				noValidate: true,
				ref: formRef,
			},
			h(
				'fieldset',
				{ className: 'gf-v2-side', disabled: submitting },
				campaignPanel,
				h(
					'fieldset',
					{ className: 'gf-v2-donor', disabled: submitting },
					...donorFields,
					authPrompt
				)
			),
			authView
				? h( DonorAuthPanel, {
						auth: config.auth,
						initialView: authView,
						onSession: applySession,
						onClose: () => setAuthView( null ),
				  } )
				: null,
			h(
				ScrollPanel,
				null,
				h(
				'div',
				{ className: 'gf-v2-main' },
			h(
				'fieldset',
				{ className: 'gf-v2-top', disabled: submitting },
				h( 'h2', { className: 'gf-v2-heading' }, 'Make a donation' ),
				slot( 'before_form' ),

				// Only one type is accepted and it is recurring: say so, since there is no type switch.
				( config.donationTypes || [] ).length === 1 &&
				config.donationTypes[ 0 ].value === 'recurring' &&
				h(
					'p',
					{ className: 'gf-v2-type-note', role: 'note' },
					h( SEGMENT_ICONS.recurring, {
						size: 16,
						strokeWidth: 2,
						'aria-hidden': 'true',
					} ),
					h(
						'span',
						null,
						`This campaign accepts recurring donations only. Your gift repeats ${ recurringAdverb( config ) } until you cancel.`
					)
				),
				( config.donationTypes || [] ).length > 1 &&
				h(
					'fieldset',
					{ className: 'gf-v2-field' },
					h( 'legend', null, 'Donation type' ),
					h(
						'div',
						{
							className: 'gf-v2-segmented',
							role: 'radiogroup',
							'aria-label': 'Donation type',
						},
						config.donationTypes.map( ( t ) => {
							const selected = state.type === t.value;
							return h(
								'label',
								{
									key: t.value,
									className:
										'gf-v2-segment' +
										( selected ? ' is-selected' : '' ),
								},
								h( 'input', {
									type: 'radio',
									name: 'donation_type',
									value: t.value,
									checked: selected,
									onChange: () => update( { type: t.value } ),
								} ),
								h(
									'span',
									{ className: 'gf-v2-segment__head' },
									h( SEGMENT_ICONS[ t.value ], {
										size: 16,
										strokeWidth: 2,
										'aria-hidden': 'true',
										className: 'gf-v2-segment__icon',
									} ),
									h(
										'span',
										{ className: 'gf-v2-segment__label' },
										t.label
									)
								),
								typeHint( t.value, config ) &&
									h(
										'span',
										{ className: 'gf-v2-segment__hint' },
										typeHint( t.value, config )
									)
							);
						} )
					)
				),

				h(
					'div',
					{ className: 'gf-v2-field' },
					h(
						'span',
						{ className: 'gf-v2-label' },
						'Donation amount'
					),
					h(
						'div',
						{ className: 'gf-v2-chips' },
						amountChips,
						config.amounts.allowCustom &&
							h(
								'div',
								{ className: 'gf-v2-amount-input' },
								h(
									'span',
									{
										className: 'gf-v2-amount-input__prefix',
										'aria-hidden': 'true',
									},
									config.currency.symbol
								),
								h( 'input', {
									type: 'text',
									inputMode: 'decimal',
									name: 'donation_amount',
									className: 'gf-v2-input',
									'aria-label': 'Custom amount',
									'aria-invalid': !! errors.donation_amount,
									'aria-describedby': errors.donation_amount
										? 'gf-v2-err-' +
										  config.campaign.id +
										  '-donation_amount'
										: undefined,
									value: state.amount,
											disabled: presetOnly,
											'aria-disabled': presetOnly
												? 'true'
												: undefined,
									onChange: ( e ) =>
										update( { amount: e.target.value } ),
										} ),
										presetOnly &&
											h(
												'button',
												{
													type: 'button',
													className:
														'gf-v2-tip gf-v2-amount-tip',
													'aria-label':
														'Why is the custom amount unavailable?',
													'aria-describedby': `gf-v2-amount-tip-${ config.campaign.id }`,
												},
												h( CircleAlert, {
													size: 14,
													strokeWidth: 2.25,
													'aria-hidden': 'true',
												} )
											)
									),
								presetOnly &&
									h(
										'span',
										{
											className:
												'gf-v2-tip__bubble gf-v2-amount-tip__bubble',
											role: 'tooltip',
											id: `gf-v2-amount-tip-${ config.campaign.id }`,
										},
										config.amounts.presetOnlyTip ||
											'Monthly donations with this payment method use one of the suggested amounts. Pick one above.'
									)
					),
							presetOnly &&
								h(
									'p',
									{ className: 'gf-v2-muted' },
									config.amounts.presetOnlyHint ||
										'For a monthly donation, pick one of the suggested amounts.'
								),
							! presetOnly &&
								config.amounts.allowCustom &&
						h( 'p', { className: 'gf-v2-muted' }, amountHint ),
					errors.donation_amount &&
						h(
							'p',
							{
								className: 'gf-v2-error',
								role: 'alert',
								id:
									'gf-v2-err-' +
									config.campaign.id +
									'-donation_amount',
							},
							errorText( errors.donation_amount, config )
						)
				),

				slot( 'before_donor_information' )
			),
			h(
				'fieldset',
				{ className: 'gf-v2-bottom', disabled: submitting },
				h(
					'fieldset',
					{
						className: 'gf-v2-field gf-v2-methods-field',
						'aria-describedby': errors.payment_method
							? 'gf-v2-err-' +
							  config.campaign.id +
							  '-payment_method'
							: undefined,
					},
					h( 'legend', null, 'Payment method' ),
					methods.map( ( m ) =>
						h(
							'label',
							{
								key: m.id,
								className: `gf-v2-radio${
									m.disabled ? ' is-disabled' : ''
								}`,
							},
							h( 'input', {
								type: 'radio',
								name: 'payment_method',
								value: m.id,
								disabled: m.disabled,
								checked: state.method === m.id,
								onChange: () => {
									autoMovedRef.current = false;
									update( { method: m.id } );
									emitEvent( 'payment:change', {
										method: m.id,
									} );
								},
							} ),
							h( PaymentIcon, { id: m.id, icon: m.icon } ),
							m.title,
							m.disabled &&
								m.reason &&
								h(
									'span',
									{
										className: 'gf-v2-tip',
										tabIndex: 0,
										'aria-describedby': `gf-v2-tip-${ m.id }`,
									},
									h( CircleAlert, {
										size: 14,
										strokeWidth: 2.25,
										'aria-hidden': 'true',
									} ),
									h(
										'span',
										{
											className: 'gf-v2-tip__bubble',
											role: 'tooltip',
											id: `gf-v2-tip-${ m.id }`,
										},
										m.reason
									)
								)
						)
					),
					errors.payment_method &&
						h(
							'p',
							{
								className: 'gf-v2-error',
								role: 'alert',
								id:
									'gf-v2-err-' +
									config.campaign.id +
									'-payment_method',
							},
							errorText( errors.payment_method, config )
						),
					selectedMethod &&
						selectedMethod.description &&
						h(
							'p',
							{ className: 'gf-v2-muted' },
							selectedMethod.description
						)
				),

				stripeField,
				state.method === 'paypal' &&
					h(
						'p',
						{ className: 'gf-v2-muted' },
						state.type === 'recurring'
							? `You will be redirected to PayPal to set up a ${ recurringAdverb(
									config
							  ) } donation. It repeats until you cancel.`
							: 'You will be redirected to PayPal to complete payment.'
					),
				paypalField,
				bankField,
				slot( 'after_payment_method' ),

				serverError &&
					h(
						'div',
						{ className: 'gf-v2-banner', role: 'alert' },
						serverError
					),


				slot( 'after_form' )
			),
h(
					'div',
					{ className: 'gf-v2-footer' },
					h(
						'div',
						{ className: 'gf-v2-footer__copy' },
						summaryLine,
						state.method === 'stripe' &&
							h(
								'p',
								{ className: 'gf-v2-note' },
								'Your payment information is encrypted and never stored on our servers.'
							)
					),
					state.method === 'paypal' && state.type !== 'recurring'
						? null
						: h(
								'button',
								{
									type: 'submit',
									className: 'gf-v2-btn gf-v2-btn--primary',
									disabled: submitting,
									'aria-busy': submitting,
								},
								submitting ? 'Processing...' : ctaLabel
						  )
				)
			)
			)
		)
	);
}

// ---------------------------------------------------------------------------
// Mount points
// ---------------------------------------------------------------------------

function mountInline( container ) {
	let config;
	try {
		config = JSON.parse( container.getAttribute( 'data-config' ) || '{}' );
	} catch ( e ) {
		return;
	}
	if ( ! config.campaign ) {
		return;
	}
	const root = container.querySelector( '.gf-v2-root' ) || container;
	mountRoot( root, h( DonationForm, { config, rootEl: container } ) );
}

/**
 * Keep Tab and Shift+Tab inside the modal (panel and close button).
 *
 * @param {KeyboardEvent} e
 * @param {Element}       scope
 */
function trapFocus( e, scope ) {
	const items = Array.from(
		scope.querySelectorAll(
			'button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), a[href]'
		)
	).filter( ( el ) => el.getClientRects().length > 0 || el === e.target );
	if ( ! items.length ) {
		return;
	}
	const first = items[ 0 ];
	const last = items[ items.length - 1 ];
	const active = scope.ownerDocument.activeElement;
	if ( e.shiftKey && ( active === first || ! scope.contains( active ) ) ) {
		e.preventDefault();
		last.focus();
	} else if (
		! e.shiftKey &&
		( active === last || ! scope.contains( active ) )
	) {
		e.preventDefault();
		first.focus();
	}
}

/**
 * Scrollable right column. Its height is limited to the viewport on desktop, and the
 * scrollbar is styled in CSS. On mobile the wrapper is display: contents, so the column
 * still renders as it did before and the overlay scrolls the sheet.
 *
 * The wrapper is always rendered. Switching it on and off by breakpoint changed the
 * tree shape on resize, which remounted the whole form and dropped typed values.
 * The close button sits in the modal, outside this panel, so it stays in view while the panel scrolls.
 *
 * @param {Object} props
 * @param {*}      props.children
 */
function ScrollPanel( { children } ) {
	return h( 'div', { className: 'gf-v2-scroll' }, children );
}

function openModal( config ) {
	const overlay = document.createElement( 'div' );
	// Carries the form scope so the theme tokens and form rules apply inside the modal.
	overlay.className = 'gf-v2-overlay giftflow-form-v2';
	overlay.setAttribute( 'role', 'dialog' );
	overlay.setAttribute( 'aria-modal', 'true' );
	overlay.setAttribute( 'aria-label', config.campaign.title );

	// The block's accent colour applies to the whole popup, not just the trigger.
	if ( config.accent ) {
		overlay.style.setProperty( '--gf-v2-accent', config.accent );
	}

	const panel = document.createElement( 'div' );
	panel.className = 'gf-v2-modal';
	overlay.appendChild( panel );

	// Close button sits on the overlay, outside the panel, so it stays put while the form scrolls.
	const closeButton = overlay.ownerDocument.createElement( 'button' );
	closeButton.type = 'button';
	closeButton.className = 'gf-v2-close';
	closeButton.setAttribute( 'aria-label', 'Close' );
	// Inline SVG glyph: centred by geometry, not by the font's line box.
	const closeIcon = overlay.ownerDocument.createElementNS(
		'http://www.w3.org/2000/svg',
		'svg'
	);
	closeIcon.setAttribute( 'viewBox', '0 0 16 16' );
	closeIcon.setAttribute( 'aria-hidden', 'true' );
	closeIcon.setAttribute( 'focusable', 'false' );
	const closePath = overlay.ownerDocument.createElementNS(
		'http://www.w3.org/2000/svg',
		'path'
	);
	closePath.setAttribute( 'd', 'M3.5 3.5l9 9M12.5 3.5l-9 9' );
	closePath.setAttribute( 'fill', 'none' );
	closePath.setAttribute( 'stroke', 'currentColor' );
	closePath.setAttribute( 'stroke-width', '1.75' );
	closePath.setAttribute( 'stroke-linecap', 'round' );
	closeIcon.appendChild( closePath );
	closeButton.appendChild( closeIcon );
	// Inside the panel, top right. The panel is the positioning context, so the button stays in its corner.
	panel.appendChild( closeButton );

	// Bridge inputs sit outside the React root, like inline mode, so React never removes them.
	panel.insertAdjacentHTML( 'beforeend', config.bridgeHtml || '' );

	const mountNode = document.createElement( 'div' );
	mountNode.className = 'gf-v2-root';
	panel.prepend( mountNode );

	document.body.appendChild( overlay );

	// Lock the page behind the modal; restored on close.
	const bodyOverflow = document.body.style.overflow;
	document.body.style.overflow = 'hidden';

	const previous = overlay.ownerDocument.activeElement;
	let unmount = () => {};

	const onKey = ( e ) => {
		if ( e.key === 'Escape' ) {
			close( 'escape' );
			return;
		}
		if ( e.key === 'Tab' ) {
			trapFocus( e, overlay );
		}
	};

	let closed = false;
	function close( reason ) {
		if ( closed ) {
			return;
		}
		closed = true;
		document.removeEventListener( 'keydown', onKey );

		const finish = () => {
			unmount();
			overlay.remove();
			document.body.style.overflow = bodyOverflow;
			if ( previous && previous.focus ) {
				previous.focus();
			}
			emitEvent( 'form:close', { reason } );
		};

		// Play the exit animation first; the form stays mounted until it ends.
		const reduceMotion =
			window.matchMedia &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reduceMotion ) {
			finish();
			return;
		}

		overlay.classList.add( 'is-closing' );
		let done = false;
		const once = () => {
			if ( ! done ) {
				done = true;
				finish();
			}
		};
		panel.addEventListener(
			'animationend',
			( e ) => {
				if ( e.target === panel ) {
					once();
				}
			},
			{ once: true }
		);
		// Fallback in case the animation never fires (hidden tab, reduced motion switched on).
		setTimeout( once, 320 );
	}

	overlay.addEventListener( 'click', ( e ) => {
		if ( e.target === overlay ) {
			close( 'overlay' );
		}
	} );

	closeButton.addEventListener( 'click', () => close( 'x' ) );

	// Mount after close() exists, so the form receives the real handler.
	unmount = mountRoot(
		mountNode,
		h( DonationForm, {
			config,
			rootEl: panel,
			onClose: close,
			autoFocus: true,
		} )
	);

	document.addEventListener( 'keydown', onKey );
	emitEvent( 'form:open', { campaignId: config.campaign.id } );
}

api.openModal = openModal;

function boot() {
	const inline = document.querySelectorAll(
		'.giftflow-form-v2[data-config]'
	);
	inline.forEach( mountInline );

	// A modal page returning from 3D Secure: open the popup so the result shows.
	if ( pendingStripeReturn && ! inline.length ) {
		window.addEventListener( 'load', () => {
			const trigger = document.querySelector( '.giftflow-v2-trigger' );
			if ( trigger ) {
				trigger.click();
			}
		} );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
