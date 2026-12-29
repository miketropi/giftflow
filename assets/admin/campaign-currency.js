/**
 * Campaign currency picker.
 *
 * Replaces the Currency select of the campaign edit screen with a searchable combobox. The original select stays
 * in the form (hidden) and still carries the submitted value. Changing the currency also updates the symbol shown
 * on the amount fields of the campaign.
 *
 * Keyboard: Arrow keys move through the matches, Enter chooses, Escape closes.
 */
( function () {
	'use strict';

	var select = document.querySelector( 'select[name="campaign_currency"]' );

	if ( ! select || ! select.id ) {
		return;
	}

	var symbols = ( window.giftflowCampaignCurrency && window.giftflowCampaignCurrency.symbols ) || {};
	var scope = document.getElementById( 'general-tab' ) || document;
	var options = Array.prototype.map.call( select.options, function ( option ) {
		return { value: option.value, label: option.textContent };
	} );

	var wrapper = document.createElement( 'div' );
	wrapper.className = 'giftflow-currency-combobox';

	var input = document.createElement( 'input' );
	input.type = 'text';
	input.id = select.id + '-search';
	input.className = 'regular-text giftflow-currency-search';
	input.setAttribute( 'role', 'combobox' );
	input.setAttribute( 'aria-autocomplete', 'list' );
	input.setAttribute( 'aria-expanded', 'false' );
	input.setAttribute( 'aria-controls', select.id + '-listbox' );
	input.setAttribute( 'autocomplete', 'off' );
	input.setAttribute( 'placeholder', 'Search by code, name, symbol or country' );
	input.disabled = select.disabled;

	var list = document.createElement( 'ul' );
	list.id = select.id + '-listbox';
	list.className = 'giftflow-currency-list';
	list.setAttribute( 'role', 'listbox' );
	list.setAttribute( 'aria-label', 'Currencies' );
	list.hidden = true;

	wrapper.appendChild( input );
	wrapper.appendChild( list );
	select.parentNode.insertBefore( wrapper, select );
	select.hidden = true;

	var open = false;
	var query = '';
	var matches = options;
	var active = 0;

	function selectedLabel() {
		var current = select.options[ select.selectedIndex ];
		return current ? current.textContent : '';
	}

	function optionId( index ) {
		return select.id + '-option-' + index;
	}

	function updateSymbols( code ) {
		var symbol = symbols[ code ] || code;

		scope.querySelectorAll( '.giftflow-currency-symbol' ).forEach( function ( node ) {
			node.textContent = symbol;
		} );
	}

	function render() {
		list.innerHTML = '';

		if ( ! matches.length ) {
			var empty = document.createElement( 'li' );
			empty.className = 'giftflow-currency-empty';
			empty.setAttribute( 'role', 'presentation' );
			empty.textContent = 'No currency matches "' + query + '".';
			list.appendChild( empty );
		}

		matches.forEach( function ( option, index ) {
			var item = document.createElement( 'li' );
			item.id = optionId( index );
			item.setAttribute( 'role', 'option' );
			item.setAttribute( 'aria-selected', option.value === select.value ? 'true' : 'false' );
			item.className = 'giftflow-currency-option' + ( index === active ? ' is-active' : '' );
			item.textContent = option.label;
			item.addEventListener( 'mousedown', function ( event ) {
				event.preventDefault();
			} );
			item.addEventListener( 'mouseenter', function () {
				active = index;
				highlight();
			} );
			item.addEventListener( 'click', function () {
				choose( option );
			} );
			list.appendChild( item );
		} );

		input.setAttribute( 'aria-activedescendant', open && matches[ active ] ? optionId( active ) : '' );
	}

	function highlight() {
		Array.prototype.forEach.call( list.children, function ( item, index ) {
			item.classList.toggle( 'is-active', index === active );
		} );
		input.setAttribute( 'aria-activedescendant', matches[ active ] ? optionId( active ) : '' );
	}

	function setOpen( value ) {
		open = value;
		list.hidden = ! value;
		input.setAttribute( 'aria-expanded', value ? 'true' : 'false' );
	}

	function filter() {
		var term = query.trim().toLowerCase();

		matches = term
			? options.filter( function ( option ) {
					return option.label.toLowerCase().indexOf( term ) !== -1;
			  } )
			: options;
		active = 0;
		render();
	}

	function choose( option ) {
		select.value = option.value;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		updateSymbols( option.value );
		query = '';
		input.value = selectedLabel();
		setOpen( false );
	}

	input.value = selectedLabel();
	updateSymbols( select.value );
	input.setAttribute( 'autocomplete', 'off' );

	input.addEventListener( 'focus', function () {
		query = '';
		matches = options;
		active = Math.max(
			options.findIndex( function ( option ) {
				return option.value === select.value;
			} ),
			0
		);
		setOpen( true );
		render();
		input.select();
	} );

	input.addEventListener( 'input', function () {
		query = input.value;
		setOpen( true );
		filter();
	} );

	input.addEventListener( 'blur', function () {
		setOpen( false );
		query = '';
		input.value = selectedLabel();
	} );

	input.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'ArrowDown' ) {
			event.preventDefault();
			setOpen( true );
			active = Math.min( active + 1, Math.max( matches.length - 1, 0 ) );
			highlight();
		} else if ( event.key === 'ArrowUp' ) {
			event.preventDefault();
			active = Math.max( active - 1, 0 );
			highlight();
		} else if ( event.key === 'Enter' ) {
			// Enter chooses the highlighted currency and never submits the campaign form.
			event.preventDefault();
			if ( open && matches[ active ] ) {
				choose( matches[ active ] );
			}
		} else if ( event.key === 'Escape' ) {
			setOpen( false );
			query = '';
			input.value = selectedLabel();
		}
	} );
} )();
