/**
 * Donation Form v2: modal trigger.
 *
 * Delegated click on `.giftflow-v2-trigger` buttons, and the giftflow:open-donate-v2 event.
 * Fetches the campaign config over AJAX, then opens the popup through
 * window.GiftFlowDonationFormV2.openModal.
 *
 * Example:
 *   window.dispatchEvent( new CustomEvent( 'giftflow:open-donate-v2', {
 *       detail: { campaignId: 12, amount: 50, donationType: 'recurring' },
 *   } ) );
 *
 * @package
 */
( function () {
	const settings = window.giftflowDonationFormV2 || {};

	// The nonce in the page was made for a visitor. After a donor signs in, the form sends fresh
	// nonces with giftflow:donor-auth-changed. Keep them here, or the next popup fails the nonce check.
	document.addEventListener( 'giftflow:donor-auth-changed', function ( event ) {
		const nonces = event.detail && event.detail.nonces;
		if ( nonces && nonces.getForm ) {
			settings.nonce = nonces.getForm;
		}
	} );

	function showError( button, message ) {
		let note = button.parentNode.querySelector(
			`[data-giftflow-v2-error="${ button.dataset.campaignId }"]`
		);
		if ( ! note ) {
			note = document.createElement( 'p' );
			note.className = 'gf-v2-error';
			note.setAttribute( 'role', 'alert' );
			note.setAttribute(
				'data-giftflow-v2-error',
				button.dataset.campaignId
			);
			button.insertAdjacentElement( 'afterend', note );
		}
		note.textContent = message;
	}

	// Asks the server for the popup config. Resolves to { config } or { message }.
	async function fetchConfig( fields ) {
		const params = new URLSearchParams( {
			action: 'giftflow_get_campaign_donation_form_v2',
			nonce: settings.nonce || '',
			...fields,
		} );

		const response = await fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded',
			},
			body: params,
		} );
		// A rejected nonce comes back as a plain "-1" with status 403, not JSON.
		let json = null;
		try {
			json = await response.json();
		} catch ( e ) {
			json = null;
		}

		if ( ! json ) {
			return {
				message:
					'Your session has changed. Reload the page and try again.',
			};
		}

		if ( ! json.success ) {
			return {
				message:
					( json.data && json.data.message ) ||
					'Something went wrong. Please try again.',
			};
		}
		return { config: json.data.config };
	}

	async function open( button ) {
		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );

		try {
			const result = await fetchConfig( {
				campaign_id: button.dataset.campaignId || '0',
				default_amount: button.dataset.presetAmount || '0',
				fundraiser_id: button.dataset.fundraiserId || '0',
				accent: button.dataset.accent || '',
			} );

			if ( result.message ) {
				showError( button, result.message );
				return;
			}

			// A special design can hold the popup until its own effect has played (wipe: until "Thanks!" shows).
			// Capped, so a stalled effect never blocks the donor.
			if ( button.gfEffectHold ) {
				await Promise.race( [
					button.gfEffectHold,
					new Promise( ( resolve ) => setTimeout( resolve, 1500 ) ),
				] );
			}

			window.GiftFlowDonationFormV2.openModal( result.config );
		} catch ( e ) {
			showError( button, 'Network error. Please try again.' );
		} finally {
			button.disabled = false;
			button.removeAttribute( 'aria-busy' );
		}
	}

	function reportError( message ) {
		window.dispatchEvent(
			new CustomEvent( 'giftflow:donate-v2-error', {
				detail: { message },
			} )
		);
	}

	/**
	 * Opens the popup from code on the page. Options (all optional except campaignId):
	 * campaignId, amount, donationType ('one-time' | 'recurring'), fundraiserId, accent,
	 * donor: { name, email }. Donor details are ignored when the visitor is logged in.
	 *
	 * Errors are reported through the giftflow:donate-v2-error event.
	 *
	 * @param {Event} event The giftflow:open-donate-v2 event; options are in event.detail.
	 */
	function openFromEvent( event ) {
		const options = event.detail || {};
		const campaignId = parseInt( options.campaignId, 10 );

		if ( ! campaignId ) {
			reportError( 'campaignId is required.' );
			return;
		}
		// One popup at a time.
		if ( document.querySelector( '.gf-v2-overlay' ) ) {
			return;
		}

		const donor = options.donor || {};
		fetchConfig( {
			campaign_id: String( campaignId ),
			default_amount: String( options.amount || 0 ),
			donation_type: options.donationType || '',
			fundraiser_id: String( options.fundraiserId || 0 ),
			accent: options.accent || '',
			donor_name: donor.name || '',
			donor_email: donor.email || '',
		} )
			.then( ( result ) => {
				if ( result.message ) {
					reportError( result.message );
					return;
				}
				window.GiftFlowDonationFormV2.openModal( result.config );
			} )
			.catch( () => reportError( 'Network error. Please try again.' ) );
	}

	window.addEventListener( 'giftflow:open-donate-v2', openFromEvent );

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.giftflow-v2-trigger' );
		if ( ! button || button.disabled ) {
			return;
		}
		event.preventDefault();
		open( button );
	} );
} )();
