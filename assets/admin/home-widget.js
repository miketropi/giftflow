/**
 * GiftFlow dashboard widget: switch the period and the currency without reloading wp-admin.
 *
 * Plain ES2017, no dependencies, no build step. Without this script the currency buttons are links and the
 * footer period form (GET, with an Apply button) reloads the dashboard.
 *
 * Settings come from wp_localize_script() as window.giftflowHomeWidget.
 */
( function () {
	'use strict';

	const settings = window.giftflowHomeWidget;
	if ( ! settings || ! window.fetch || ! window.FormData ) {
		return;
	}

	/**
	 * POST a FormData to admin-ajax.php and resolve with the card HTML, or reject with a message.
	 *
	 * @param {FormData} body Request fields, action included.
	 * @return {Promise<Object>} The response's data object.
	 */
	function post( body ) {
		return window
			.fetch( settings.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body,
			} )
			.then( function ( response ) {
				return response.json().catch( function () {
					return null;
				} );
			} )
			.then( function ( json ) {
				if ( json && json.success && json.data && json.data.html ) {
					return json.data;
				}
				const message =
					json && json.data && json.data.message
						? json.data.message
						: settings.errorText;
				throw new Error( message );
			} );
	}

	/**
	 * The card element inside an HTML string.
	 *
	 * @param {string} html Card markup from the server.
	 * @return {Element|null} The .gf-home-widget element.
	 */
	function parseCard( html ) {
		const template = document.createElement( 'template' );
		template.innerHTML = html;
		return template.content.querySelector( '.gf-home-widget' );
	}

	/**
	 * Show a short error line at the start of a container, replacing an earlier one.
	 *
	 * @param {Element} container Where to show it.
	 * @param {string}  message   Text to show.
	 */
	function showError( container, message ) {
		clearError( container );
		const line = document.createElement( 'p' );
		line.className = 'gf-home-widget__meta gf-home-widget__error';
		line.setAttribute( 'role', 'alert' );
		line.textContent = message || settings.errorText;
		container.insertBefore( line, container.firstChild );
	}

	/**
	 * Remove the error line from a container.
	 *
	 * @param {Element} container Container.
	 */
	function clearError( container ) {
		const old = container.querySelector( '.gf-home-widget__error' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
	}

	// With the script, a period change applies at once: the Apply button is only kept for screen readers.
	document.querySelectorAll( '.gf-home-widget' ).forEach( function ( card ) {
		card.classList.add( 'gf-home-widget--js' );
	} );

	/**
	 * Re-render the card for a currency and a period, then restore focus and update the URL.
	 *
	 * @param {Element}  card    The .gf-home-widget element (kept; only its content is replaced).
	 * @param {Object}   fields  currency, period and remember ('1' saves the period).
	 * @param {string}   focusOn Selector of the element to focus in the new content.
	 * @param {Function} onError Called after the error line is shown.
	 * @return {Promise} Settles when the request is done.
	 */
	function update( card, fields, focusOn, onError ) {
		const body = new window.FormData();
		body.append( 'action', settings.renderAction );
		body.append( 'nonce', settings.renderNonce );
		body.append( 'currency', fields.currency || '' );
		body.append( 'period', fields.period || '' );
		body.append( 'remember', fields.remember || '' );

		card.setAttribute( 'aria-busy', 'true' );

		return post( body )
			.then( function ( data ) {
				const fresh = parseCard( data.html );
				if ( ! fresh ) {
					throw new Error( settings.errorText );
				}
				card.innerHTML = fresh.innerHTML;

				const target = card.querySelector( focusOn );
				if ( target ) {
					target.focus();
				}

				// A refresh shows the same card. The nonce never goes in the URL from here.
				const url = new window.URL( window.location.href );
				if ( fields.remember ) {
					url.searchParams.set( settings.periodArg, data.period );
				} else if ( fields.currency ) {
					url.searchParams.set(
						settings.currencyArg,
						fields.currency
					);
				}
				url.searchParams.delete( settings.nonceArg );
				window.history.replaceState( null, '', url.toString() );
			} )
			.catch( function ( error ) {
				showError( card, error.message );
				if ( onError ) {
					onError();
				}
			} )
			.then( function () {
				card.removeAttribute( 'aria-busy' );
			} );
	}

	// Currency buttons: each link carries the currency and the period it shows. They never save the period.
	document.addEventListener( 'click', function ( event ) {
		const link =
			event.target.closest &&
			event.target.closest( '.gf-home-widget__switch a' );
		const card = link && link.closest( '.gf-home-widget' );

		// Let the browser handle new-tab clicks; ignore clicks while a request runs.
		if (
			! card ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}
		event.preventDefault();
		if ( card.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}

		const params = new window.URL( link.href, window.location.href )
			.searchParams;
		update(
			card,
			{
				currency: params.get( settings.currencyArg ) || '',
				period: params.get( settings.periodArg ) || '',
				remember: '',
			},
			'.gf-home-widget__switch [aria-current="true"]'
		);
	} );

	/**
	 * Apply the footer period select: render the card for the new period and save it for the user.
	 *
	 * @param {HTMLFormElement} form The footer period form.
	 */
	function applyPeriod( form ) {
		const card = form.closest( '.gf-home-widget' );
		const select = form.querySelector( '.gf-home-widget__period' );
		if ( ! card || ! select ) {
			return;
		}

		// The value the server rendered, to restore after an error or a change made while busy.
		const selected = select.querySelector( 'option[selected]' );
		const before = selected ? selected.value : select.value;

		if ( card.getAttribute( 'aria-busy' ) === 'true' ) {
			select.value = before;
			return;
		}
		if ( select.value === before ) {
			return;
		}

		const currency = form.querySelector(
			'input[name="' + settings.currencyArg + '"]'
		);
		update(
			card,
			{
				currency: currency ? currency.value : '',
				period: select.value,
				remember: '1',
			},
			'.gf-home-widget__period',
			function () {
				select.value = before;
			}
		);
	}

	document.addEventListener( 'change', function ( event ) {
		if (
			event.target.matches &&
			event.target.matches( '.gf-home-widget__period' )
		) {
			applyPeriod( event.target.form );
		}
	} );

	// The visually hidden Apply button (or Enter in some browsers) takes the same path, without a reload.
	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;
		if ( form.matches && form.matches( '.gf-home-widget__period-form' ) ) {
			event.preventDefault();
			applyPeriod( form );
		}
	} );
} )();
