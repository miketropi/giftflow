/**
 * Donation Form v2: modal trigger.
 *
 * Delegated click on `.giftflow-v2-trigger` buttons. Fetches the campaign config
 * over AJAX, then opens the popup through window.GiftFlowDonationFormV2.openModal.
 *
 * @package
 */
( function () {
	const settings = window.giftflowDonationFormV2 || {};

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

	async function open( button ) {
		const params = new URLSearchParams( {
			action: 'giftflow_get_campaign_donation_form_v2',
			nonce: settings.nonce || '',
			campaign_id: button.dataset.campaignId || '0',
			default_amount: button.dataset.presetAmount || '0',
			fundraiser_id: button.dataset.fundraiserId || '0',
			accent: button.dataset.accent || '',
		} );

		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );

		try {
			const response = await fetch( settings.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded',
				},
				body: params,
			} );
			const json = await response.json();

			if ( ! json.success ) {
				showError(
					button,
					( json.data && json.data.message ) ||
						'This campaign is not accepting donations.'
				);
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

			window.GiftFlowDonationFormV2.openModal( json.data.config );
		} catch ( e ) {
			showError( button, 'Network error. Please try again.' );
		} finally {
			button.disabled = false;
			button.removeAttribute( 'aria-busy' );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.giftflow-v2-trigger' );
		if ( ! button || button.disabled ) {
			return;
		}
		event.preventDefault();
		open( button );
	} );
} )();
