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

const FIELD_KEYS = [
	'donation_type',
	'donation_amount',
	'donor_name',
	'donor_email',
	'donor_message',
	'payment_method',
];

const ERROR_TEXT = {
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
	gateway_no_recurring:
		'This payment method does not support monthly donations.',
	card_token_required: 'Enter your card details.',
};

function errorText( code, config ) {
	const min = config.amounts.min;
	const max = config.amounts.max;
	return ( ERROR_TEXT[ code ] || 'Please check this field.' )
		.replace( '{min}', formatMoney( min, config ) )
		.replace( '{max}', formatMoney( max, config ) );
}

function formatMoney( value, config ) {
	const symbol = config.currency.symbol || '';
	return `${ symbol }${ Number( value ).toFixed( 2 ) }`;
}

function clientAmount( raw ) {
	const s = String( raw ).trim();
	if ( ! /^\d{1,9}(\.\d{1,2})?$/.test( s ) ) {
		return null;
	}
	return Math.round( parseFloat( s ) * 100 ) / 100;
}

// Client validation mirrors the server rules. The server always runs again.
function clientValidate( state, config ) {
	const errors = {};
	const amount = clientAmount( state.amount );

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
		type: types[ 0 ] || '',
		amount: String( preset !== null ? preset : defaultAmount ),
		name: config.donor.name,
		email: config.donor.email,
		message: '',
		anonymous: false,
		method: config.gateways.length ? config.gateways[ 0 ].id : '',
	};
}

function DonationForm( { config, onClose, rootEl, autoFocus = false } ) {
	const [ state, setState ] = useState( () => initialState( config ) );
	const [ errors, setErrors ] = useState( {} );
	const [ submitting, setSubmitting ] = useState( false );
	const [ serverError, setServerError ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const mounted = useRef( false );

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
		} ),
		[ config, state ]
	);

	// Focus the first visible field once React has committed it. Opening a modal
	// focuses inside the dialog, not on the page behind it.
	useEffect( () => {
		if ( ! autoFocus || ! rootEl ) {
			return;
		}
		const first = rootEl.querySelector(
			'input:not([type=hidden]), select, textarea'
		);
		if ( first ) {
			first.focus();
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
		const list = config.gateways.map( ( g ) => ( {
			...g,
			disabled: false,
			reason: '',
		} ) );
		return runFilters( 'paymentMethods', list, { config, state } );
	}, [ config, state ] );

	const selectedMethod = methods.find( ( m ) => m.id === state.method );

	const submit = async ( event ) => {
		event.preventDefault();
		if ( submitting ) {
			return;
		}

		setServerError( '' );
		const localErrors = {
			...clientValidate( state, config ),
			...runFilters( 'validation', {}, { config, state } ),
		};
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
		try {
			const body = { ...payload };
			if ( config.recaptcha && config.recaptcha.siteKey ) {
				body.recaptcha_token = await getRecaptchaToken(
					config.recaptcha.siteKey
				);
			}

			const response = await fetch( config.endpoints.submit, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-Giftflow-Nonce': config.nonces.submit,
				},
				body: JSON.stringify( body ),
			} );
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

			setResult( json.data );
			emitEvent( 'success', { donationId: json.data.donation_id } );
			runActions( 'success', json.data );
		} catch ( e ) {
			const recaptchaFailed = e && e.message === 'recaptcha_unavailable';
			setServerError(
				recaptchaFailed
					? errorText( 'recaptcha_unavailable', config )
					: 'Network error. Your details are kept. Please try again.'
			);
			emitEvent( 'error', {
				code: recaptchaFailed ? 'recaptcha_unavailable' : 'network',
				message: String( e ),
			} );
		} finally {
			setSubmitting( false );
		}
	};

	const successView = result
		? h(
				'div',
				{
					className: 'gf-v2-result gf-v2-result--success',
					role: 'status',
				},
				h( 'h3', null, 'Thank you for your generous support!' ),
				h(
					'p',
					null,
					'Your donation makes a real difference. A confirmation email is on its way.'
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
						'Return to campaign'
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
					clientAmount( state.amount ) === amount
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

	return (
		successView ||
		h(
			'form',
			{ className: 'gf-v2-form', onSubmit: submit, noValidate: true },
			slot( 'before_form' ),

			h(
				'fieldset',
				{ className: 'gf-v2-field' },
				h( 'legend', null, 'Donation type' ),
				config.donationTypes.map( ( t ) =>
					h(
						'label',
						{ key: t.value, className: 'gf-v2-radio' },
						h( 'input', {
							type: 'radio',
							name: 'donation_type',
							value: t.value,
							checked: state.type === t.value,
							onChange: () => update( { type: t.value } ),
						} ),
						' ',
						t.label
					)
				)
			),

			h(
				'div',
				{ className: 'gf-v2-field' },
				h( 'span', { className: 'gf-v2-label' }, 'Donation amount' ),
				h( 'div', { className: 'gf-v2-chips' }, amountChips ),
				config.amounts.allowCustom &&
					h( 'input', {
						type: 'text',
						inputMode: 'decimal',
						name: 'donation_amount',
						className: 'gf-v2-input',
						'aria-label': 'Custom amount',
						'aria-invalid': !! errors.donation_amount,
						value: state.amount,
						onChange: ( e ) => update( { amount: e.target.value } ),
					} ),
				errors.donation_amount &&
					h(
						'p',
						{ className: 'gf-v2-error', role: 'alert' },
						errorText( errors.donation_amount, config )
					)
			),

			slot( 'before_donor_information' ),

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
					value: state.name,
					onChange: ( e ) => update( { name: e.target.value } ),
				} ),
				errors.donor_name &&
					h(
						'p',
						{ className: 'gf-v2-error', role: 'alert' },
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
					value: state.email,
					onChange: ( e ) => update( { email: e.target.value } ),
				} ),
				errors.donor_email &&
					h(
						'p',
						{ className: 'gf-v2-error', role: 'alert' },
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

			h(
				'fieldset',
				{ className: 'gf-v2-field' },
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
								update( { method: m.id } );
								emitEvent( 'payment:change', { method: m.id } );
							},
						} ),
						' ',
						m.title,
						m.disabled &&
							m.reason &&
							h(
								'span',
								{ className: 'gf-v2-muted' },
								` (${ m.reason })`
							)
					)
				),
				errors.payment_method &&
					h(
						'p',
						{ className: 'gf-v2-error', role: 'alert' },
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

			slot( 'after_payment_method' ),

			serverError &&
				h(
					'div',
					{ className: 'gf-v2-banner', role: 'alert' },
					serverError
				),

			h(
				'button',
				{
					type: 'submit',
					className: 'gf-v2-btn gf-v2-btn--primary',
					disabled: submitting,
					'aria-busy': submitting,
				},
				submitting ? 'Processing...' : 'Complete donation'
			),

			slot( 'after_form' )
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
 * Keep Tab and Shift+Tab inside the modal panel.
 *
 * @param {KeyboardEvent} e
 * @param {Element}       panel
 */
function trapFocus( e, panel ) {
	const items = Array.from(
		panel.querySelectorAll(
			'button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), a[href]'
		)
	).filter( ( el ) => el.offsetParent !== null || el === e.target );
	if ( ! items.length ) {
		return;
	}
	const first = items[ 0 ];
	const last = items[ items.length - 1 ];
	const active = panel.ownerDocument.activeElement;
	if ( e.shiftKey && ( active === first || ! panel.contains( active ) ) ) {
		e.preventDefault();
		last.focus();
	} else if (
		! e.shiftKey &&
		( active === last || ! panel.contains( active ) )
	) {
		e.preventDefault();
		first.focus();
	}
}

function openModal( config ) {
	const overlay = document.createElement( 'div' );
	overlay.className = 'gf-v2-overlay';
	overlay.setAttribute( 'role', 'dialog' );
	overlay.setAttribute( 'aria-modal', 'true' );
	overlay.setAttribute( 'aria-label', config.campaign.title );

	const panel = document.createElement( 'div' );
	panel.className = 'gf-v2-modal';
	overlay.appendChild( panel );

	// Bridge inputs sit outside the React root, like inline mode, so React never removes them.
	panel.insertAdjacentHTML( 'beforeend', config.bridgeHtml || '' );

	const mountNode = document.createElement( 'div' );
	mountNode.className = 'gf-v2-root';
	panel.prepend( mountNode );

	document.body.appendChild( overlay );

	const previous = overlay.ownerDocument.activeElement;
	let unmount = () => {};

	const onKey = ( e ) => {
		if ( e.key === 'Escape' ) {
			close( 'escape' );
			return;
		}
		if ( e.key === 'Tab' ) {
			trapFocus( e, panel );
		}
	};

	let closed = false;
	function close( reason ) {
		if ( closed ) {
			return;
		}
		closed = true;
		unmount();
		overlay.remove();
		document.removeEventListener( 'keydown', onKey );
		if ( previous && previous.focus ) {
			previous.focus();
		}
		emitEvent( 'form:close', { reason } );
	}

	overlay.addEventListener( 'click', ( e ) => {
		if ( e.target === overlay ) {
			close( 'overlay' );
		}
	} );

	// Mount after close() exists, so the form receives the real handler.
	unmount = mountRoot(
		mountNode,
		h(
			Fragment,
			null,
			h(
				'button',
				{
					type: 'button',
					className: 'gf-v2-close',
					'aria-label': 'Close',
					onClick: () => close( 'x' ),
				},
				'×'
			),
			h( DonationForm, {
				config,
				rootEl: panel,
				onClose: close,
				autoFocus: true,
			} )
		)
	);

	document.addEventListener( 'keydown', onKey );
	emitEvent( 'form:open', { campaignId: config.campaign.id } );
}

api.openModal = openModal;

function boot() {
	document
		.querySelectorAll( '.giftflow-form-v2[data-config]' )
		.forEach( mountInline );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
