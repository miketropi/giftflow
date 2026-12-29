/**
 * Internal dependencies
 */
import {
	DONORS_KEY,
	SHAPE_AXIS_ID,
	axisPlacement,
	canToggle,
	effectiveHidden,
	layoutAxes,
	legendLabelFor,
	niceAxis,
	toggleHidden,
	legendLabel,
	normaliseToPeak,
	usesShapeMode,
} from '../chartScale';

describe( 'chart scale rules', () => {
	describe( 'two or fewer currencies', () => {
		it( 'keeps a visible left axis for the first and right axis for the second', () => {
			expect( usesShapeMode( 2 ) ).toBe( false );
			expect( axisPlacement( 'INR', 0, 2 ) ).toEqual( {
				axisId: 'y_INR',
				showAxis: true,
				position: 'left',
				shape: false,
			} );
			expect( axisPlacement( 'USD', 1, 2 ) ).toEqual( {
				axisId: 'y_USD',
				showAxis: true,
				position: 'right',
				shape: false,
			} );
		} );

		it( 'names the axis in the legend', () => {
			expect( legendLabel( 'INR', 0, 2 ) ).toBe( 'INR (left axis)' );
			expect( legendLabel( 'USD', 1, 2 ) ).toBe( 'USD (right axis)' );
			expect( legendLabel( 'USD', 0, 1 ) ).toBe( 'USD (left axis)' );
		} );
	} );

	describe( 'three or more currencies', () => {
		it( 'puts every line on the shared shape axis and shows no amount axis', () => {
			expect( usesShapeMode( 3 ) ).toBe( true );
			[ 'INR', 'USD', 'EUR' ].forEach( ( code, index ) => {
				const placement = axisPlacement( code, index, 3 );
				expect( placement.axisId ).toBe( SHAPE_AXIS_ID );
				expect( placement.showAxis ).toBe( false );
				expect( placement.shape ).toBe( true );
			} );
		} );

		it( 'lists every currency in the legend without an axis note', () => {
			expect( legendLabel( 'INR', 0, 3 ) ).toBe( 'INR' );
			expect( legendLabel( 'USD', 1, 3 ) ).toBe( 'USD' );
			expect( legendLabel( 'EUR', 2, 4 ) ).toBe( 'EUR' );
		} );

		it( 'normalises each line to its own peak', () => {
			expect( normaliseToPeak( [ 0, 250, 1000, '500' ] ) ).toEqual( [
				0, 25, 100, 50,
			] );
			expect( normaliseToPeak( [ 3, 6 ] ) ).toEqual( [ 50, 100 ] );
		} );

		it( 'keeps a line with no donations at 0 instead of dividing by zero', () => {
			expect( normaliseToPeak( [ 0, 0, 0 ] ) ).toEqual( [ 0, 0, 0 ] );
			expect( normaliseToPeak( [] ) ).toEqual( [] );
		} );
	} );

	describe( 'legend toggles', () => {
		const currencies = [ 'INR', 'USD', 'EUR' ];

		it( 'hides and shows a currency and the donors', () => {
			expect( toggleHidden( 'USD', [], currencies ) ).toEqual( [
				'USD',
			] );
			expect( toggleHidden( 'USD', [ 'USD' ], currencies ) ).toEqual(
				[]
			);
			expect( toggleHidden( DONORS_KEY, [], currencies ) ).toEqual( [
				DONORS_KEY,
			] );
		} );

		it( 'never hides the last visible currency', () => {
			const hidden = [ 'INR', 'USD' ];
			expect( canToggle( 'EUR', hidden, currencies ) ).toBe( false );
			expect( toggleHidden( 'EUR', hidden, currencies ) ).toBe( hidden );
			expect( canToggle( DONORS_KEY, hidden, currencies ) ).toBe( true );
			expect( canToggle( 'USD', [], [ 'USD' ] ) ).toBe( false );
		} );

		it( 'shows the first currency again when a stored choice hides them all', () => {
			expect(
				effectiveHidden(
					[ 'INR', 'USD', DONORS_KEY ],
					[ 'INR', 'USD' ]
				)
			).toEqual( [ 'USD', DONORS_KEY ] );
		} );

		it( 'keeps choices for currencies that are not in this period', () => {
			expect( effectiveHidden( [ 'GBP', 'USD' ], currencies ) ).toEqual( [
				'USD',
			] );
			expect( toggleHidden( 'INR', [ 'GBP' ], currencies ) ).toEqual( [
				'GBP',
				'INR',
			] );
		} );

		it( 'does not change the shape of a line when another is hidden', () => {
			const inr = [ 100, 400, 200 ];
			const before = normaliseToPeak( inr );
			toggleHidden( 'USD', [], currencies );
			expect( normaliseToPeak( inr ) ).toEqual( before );
			expect( usesShapeMode( currencies.length ) ).toBe( true );
		} );
	} );

	describe( 'axes follow the visible currencies', () => {
		const currencies = [ 'INR', 'USD', 'EUR' ];

		it( 'shows no amount axis with three visible currencies', () => {
			const layout = layoutAxes( currencies, [] );
			expect( layout.shape ).toBe( true );
			expect( layout.placements.EUR.axisId ).toBe( SHAPE_AXIS_ID );
			expect( legendLabelFor( 'INR', layout ) ).toBe( 'INR' );
		} );

		it( 'gives two visible currencies a left and a right axis', () => {
			const layout = layoutAxes( currencies, [ 'INR' ] );
			expect( layout.shape ).toBe( false );
			expect( layout.placements.USD.position ).toBe( 'left' );
			expect( layout.placements.EUR.position ).toBe( 'right' );
			expect( layout.placements.INR.showAxis ).toBe( false );
			expect( legendLabelFor( 'USD', layout ) ).toBe( 'USD (left axis)' );
			expect( legendLabelFor( 'INR', layout ) ).toBe( 'INR' );
		} );

		it( 'moves the last visible currency to the left axis', () => {
			const layout = layoutAxes( [ 'INR', 'USD' ], [ 'INR' ] );
			expect( layout.placements.USD ).toEqual( {
				axisId: 'y_USD',
				showAxis: true,
				position: 'left',
				shape: false,
			} );
			expect( layout.placements.INR.showAxis ).toBe( false );
		} );
	} );

	describe( 'rounded axis top', () => {
		it( 'has three whole steps from 0 to a rounded top', () => {
			expect( niceAxis( 1450 ) ).toEqual( { max: 1500, stepSize: 500 } );
			expect( niceAxis( 990 ) ).toEqual( { max: 1500, stepSize: 500 } );
			expect( niceAxis( 250 ) ).toEqual( { max: 300, stepSize: 100 } );
			expect( niceAxis( 40 ) ).toEqual( { max: 60, stepSize: 20 } );
			expect( niceAxis( 70 ) ).toEqual( { max: 75, stepSize: 25 } );
		} );

		it( 'keeps an empty range at 0 to 3', () => {
			expect( niceAxis( 0 ) ).toEqual( { max: 3, stepSize: 1 } );
		} );
	} );
} );
