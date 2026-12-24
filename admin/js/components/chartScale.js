/**
 * Scale rules of the Revenue by day chart (F-20).
 *
 * - Two or fewer currencies: each currency keeps its own amount scale, the first on the left axis and the
 *   second on the right axis.
 * - Three or more currencies ("shape" mode): no amount axis is shown. Each line is normalised to its own peak
 *   in the period shown (0 to 100%), on one shared axis titled "Shape: % of each currency's peak" with no
 *   scale labels. The tooltip shows the real amounts.
 *
 * A line is never drawn against a scale that is not on a visible axis.
 */

/** Number of currencies from which the chart switches to shape mode. */
export const SHAPE_MODE_MIN_CURRENCIES = 3;

/** Axis ID shared by every line in shape mode. */
export const SHAPE_AXIS_ID = 'yShape';

/** Y-axis title in shape mode. */
export const SHAPE_AXIS_TITLE = "Shape: % of each currency's peak";

/**
 * Whether the chart shows the lines as shapes (three or more currencies).
 *
 * @param {number} count Number of currencies shown.
 * @return {boolean} True in shape mode.
 */
export function usesShapeMode( count ) {
	return count >= SHAPE_MODE_MIN_CURRENCIES;
}

/**
 * Scale each value to a percentage of the series' highest value. A series with no positive value stays at 0.
 *
 * @param {Array<number|string>} values Raw amounts.
 * @return {number[]} Percentages from 0 to 100.
 */
export function normaliseToPeak( values ) {
	const numbers = ( values || [] ).map( ( value ) => Number( value ) || 0 );
	const peak = Math.max( 0, ...numbers );

	return numbers.map( ( value ) =>
		peak > 0 ? Math.max( 0, ( value / peak ) * 100 ) : 0
	);
}

/**
 * Where a currency's line is plotted.
 *
 * @param {string} code  Currency code.
 * @param {number} index Position of the currency (0 = the Default Currency when it has donations).
 * @param {number} count Number of currencies shown.
 * @return {{axisId: string, showAxis: boolean, position: string|null, shape: boolean}} Placement.
 */
export function axisPlacement( code, index, count ) {
	if ( usesShapeMode( count ) ) {
		return {
			axisId: SHAPE_AXIS_ID,
			showAxis: false,
			position: null,
			shape: true,
		};
	}

	return {
		axisId: `y_${ code }`,
		showAxis: true,
		position: index === 1 ? 'right' : 'left',
		shape: false,
	};
}

/**
 * Legend text for a currency: "USD (left axis)" and "INR (right axis)" with two or fewer currencies, the code
 * alone in shape mode.
 *
 * @param {string} code  Currency code.
 * @param {number} index Position of the currency.
 * @param {number} count Number of currencies shown.
 * @return {string} Legend text.
 */
export function legendLabel( code, index, count ) {
	const placement = axisPlacement( code, index, count );

	if ( ! placement.showAxis ) {
		return code;
	}

	return `${ code } (${ placement.position } axis)`;
}

/** Legend key of the donor columns. Currency keys are their codes. */
export const DONORS_KEY = 'donors';

/**
 * The hidden series that apply to this chart: unknown keys are dropped, and when every currency would be
 * hidden the first one is shown again, so at least one currency line stays visible (F-22 item 2).
 *
 * @param {string[]} hidden     Stored hidden keys.
 * @param {string[]} currencies Currencies of the chart, in order.
 * @return {string[]} Hidden keys to use.
 */
export function effectiveHidden( hidden, currencies ) {
	const known = ( hidden || [] ).filter(
		( key ) => key === DONORS_KEY || currencies.includes( key )
	);
	const allCurrenciesHidden =
		currencies.length > 0 &&
		currencies.every( ( code ) => known.includes( code ) );

	return allCurrenciesHidden
		? known.filter( ( key ) => key !== currencies[ 0 ] )
		: known;
}

/**
 * Whether a legend chip may be switched. Donors and hidden series always may; a currency may be hidden only
 * while another currency stays visible.
 *
 * @param {string}   key        Series key.
 * @param {string[]} hidden     Hidden keys.
 * @param {string[]} currencies Currencies of the chart.
 * @return {boolean} True when the chip can be toggled.
 */
export function canToggle( key, hidden, currencies ) {
	const current = effectiveHidden( hidden, currencies );
	if ( key === DONORS_KEY || current.includes( key ) ) {
		return true;
	}

	return currencies.some(
		( code ) => code !== key && ! current.includes( code )
	);
}

/**
 * The hidden keys after a chip is toggled. Keys of currencies not in this chart are kept, so a choice made in
 * another period survives. A refused toggle (the last visible currency) returns the list unchanged.
 *
 * @param {string}   key        Series key.
 * @param {string[]} hidden     Stored hidden keys.
 * @param {string[]} currencies Currencies of the chart.
 * @return {string[]} New hidden keys.
 */
export function toggleHidden( key, hidden, currencies ) {
	const stored = hidden || [];
	if ( ! canToggle( key, stored, currencies ) ) {
		return stored;
	}

	// Start from what the chart shows, plus the keys of currencies that are not in it.
	const current = effectiveHidden( stored, currencies );
	const elsewhere = stored.filter(
		( item ) => item !== DONORS_KEY && ! currencies.includes( item )
	);
	const base = [ ...elsewhere, ...current ];

	return current.includes( key )
		? base.filter( ( item ) => item !== key )
		: [ ...base, key ];
}

/**
 * Axes for the series that are visible (F-23). One visible currency: a left axis. Two: left for the first,
 * right for the second. Three or more: shape mode, no amount axis. A hidden currency has no axis, so hiding
 * the currency that owned the left axis moves the remaining one there.
 *
 * @param {string[]} currencies All currencies of the chart, in order.
 * @param {string[]} hidden     Hidden keys (after effectiveHidden()).
 * @return {{shape: boolean, visible: string[], placements: Object<string, Object>}} Layout.
 */
export function layoutAxes( currencies, hidden ) {
	const visible = currencies.filter( ( code ) => ! hidden.includes( code ) );
	const shape = usesShapeMode( visible.length );
	const placements = {};

	currencies.forEach( ( code ) => {
		const index = visible.indexOf( code );
		placements[ code ] =
			index === -1
				? {
						axisId: shape ? SHAPE_AXIS_ID : `y_${ code }`,
						showAxis: false,
						position: null,
						shape,
				  }
				: axisPlacement( code, index, visible.length );
	} );

	return { shape, visible, placements };
}

/**
 * Legend text from a layout: the axis side for a currency on a visible axis, else the code alone.
 *
 * @param {string} code   Currency code.
 * @param {Object} layout Result of layoutAxes().
 * @return {string} Legend text.
 */
export function legendLabelFor( code, layout ) {
	const placement = layout.placements[ code ];

	return placement && placement.showAxis
		? `${ code } (${ placement.position } axis)`
		: code;
}

/**
 * A rounded axis top with three equal steps: ticks at 0, two steps between, and the top (four ticks).
 * Steps are whole amounts of 1, 2, 2.5 or 5 times a power of ten.
 *
 * @param {number} peak Highest value on the axis.
 * @return {{max: number, stepSize: number}} Axis top and step.
 */
export function niceAxis( peak ) {
	const raw = Math.max( 0, Number( peak ) || 0 ) / 3;
	if ( raw <= 1 ) {
		return { max: 3, stepSize: 1 };
	}

	const magnitude = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
	const stepSize = [ 1, 2, 2.5, 5, 10 ]
		.map( ( factor ) => factor * magnitude )
		.find( ( step ) => step >= raw && Number.isInteger( step ) );

	return { max: stepSize * 3, stepSize };
}
