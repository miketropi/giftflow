import { useEffect, useRef, useState } from 'react';
import { getDashboardStatisticsCharts } from '../ulti/api';
import { Chart, Line } from 'react-chartjs-2';
import { Ban, ChartColumn, RotateCcw } from 'lucide-react';
import {
	Chart as ChartJS,
	CategoryScale,
	LinearScale,
	PointElement,
	LineElement,
	LineController,
	BarElement,
	BarController,
	Tooltip,
} from 'chart.js';

ChartJS.register(
	CategoryScale,
	LinearScale,
	PointElement,
	LineElement,
	LineController,
	BarElement,
	BarController,
	Tooltip
);

// Chart text uses the same system sans stack as the page (no font files).
ChartJS.defaults.font.family =
	'-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", Helvetica, Arial, sans-serif';

// Chart colours are CSS tokens on .giftflow-dashboard-view (_dashboard-view.scss): the 1st
// currency uses the admin scheme accent, the 2nd WordPress ink, the 3rd and later success, error
// and warning in turn. Canvas cannot read CSS variables, so the resolved values are read here.
const SERIES_TOKENS = [
	'--gfh-chart-series-1',
	'--gfh-chart-series-2',
	'--gfh-chart-series-3',
	'--gfh-chart-series-4',
	'--gfh-chart-series-5',
];
function readChartColors() {
	const el =
		window.document.querySelector( '.giftflow-dashboard-view' ) ||
		window.document.body;
	const style = window.getComputedStyle( el );
	const token = ( name ) => style.getPropertyValue( name ).trim();
	return {
		series: SERIES_TOKENS.map( token ),
		donors: token( '--gfh-chart-donors' ),
		donorLabel: token( '--gfh-chart-donor-label' ),
		axis: token( '--gfh-chart-axis' ),
		grid: token( '--gfh-chart-grid' ),
		tooltipBg: token( '--gfh-chart-tooltip-bg' ),
		tooltipText: token( '--gfh-chart-tooltip-text' ),
	};
}
const MONO_FONT =
	'ui-monospace, "SF Mono", SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace';

const PERIODS = [
	{ value: '7d', label: 'last 7 days', unit: 'day' },
	{ value: '30d', label: 'last 30 days', unit: 'day' },
	{ value: '6m', label: 'last 6 months', unit: 'month' },
];

export default function DonationsChart() {
	const [ dataChart, setDataChart ] = useState( emptyChartData() );
	const [ period, setPeriod ] = useState( '7d' );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ updatedAt, setUpdatedAt ] = useState( null );

	useEffect( () => {
		let cancelled = false;

		const fetchChartData = async () => {
			try {
				setLoading( true );
				setError( null );

				const cacheKey = `${ CACHE_PREFIX }${ period }`;
				const cacheRaw = window.localStorage.getItem( cacheKey );
				let cache = null;
				if ( cacheRaw ) {
					try {
						cache = JSON.parse( cacheRaw );
					} catch {
						cache = null;
					}
				}

				const now = Date.now();
				const FIFTEEN_MINUTES = 15 * 60 * 1000;

				if (
					cache &&
					cache.timestamp &&
					now - cache.timestamp < FIFTEEN_MINUTES &&
					cache.data
				) {
					if ( ! cancelled ) {
						setDataChart( pickChartData( cache.data ) );
						setUpdatedAt( cache.timestamp );
					}
				} else {
					const response = await getDashboardStatisticsCharts( {
						period,
					} );
					const chartData =
						response.donations_overview_chart_by_period || response;
					const picked = pickChartData( chartData );
					if ( ! cancelled ) {
						setDataChart( picked );
						setUpdatedAt( now );
					}
					window.localStorage.setItem(
						cacheKey,
						JSON.stringify( {
							timestamp: now,
							data: picked,
						} )
					);
				}
			} catch ( err ) {
				if ( ! cancelled ) {
					// eslint-disable-next-line no-console
					console.error( 'Error fetching chart data:', err );
					setError( err.message || 'Failed to load chart data' );
				}
			} finally {
				if ( ! cancelled ) {
					setLoading( false );
				}
			}
		};

		fetchChartData();
		return () => {
			cancelled = true;
		};
	}, [ period ] );

	const clearCache = () => {
		[ '7d', '30d', '6m', '1y' ].forEach( ( k ) => {
			window.localStorage.removeItem( `giftflow_chartdata_${ k }` );
			window.localStorage.removeItem( `${ CACHE_PREFIX }${ k }` );
		} );
		window.location.reload();
	};

	// ---- Loading state ----
	if ( loading ) {
		return (
			<div className="giftflow-chart-container">
				<Header period={ period } setPeriod={ setPeriod } />
				<div className="giftflow-chart-loading">
					<div className="giftflow-chart-loading__spinner" />
					<p>Loading chart data...</p>
				</div>
			</div>
		);
	}

	// ---- Error state ----
	if ( error ) {
		return (
			<div className="giftflow-chart-container">
				<Header period={ period } setPeriod={ setPeriod } />
				<div className="giftflow-chart-error">
					<div className="giftflow-chart-error__icon">
						<Ban
							size={ 24 }
							strokeWidth={ 1.75 }
							aria-hidden="true"
						/>
					</div>
					<h4>Chart Error</h4>
					<p>{ error }</p>
					<button
						className="giftflow-chart-error__retry"
						onClick={ () => window.location.reload() }
					>
						Retry
					</button>
				</div>
			</div>
		);
	}

	// ---- Empty state ----
	const isEmpty =
		! dataChart.labels.length ||
		( dataChart.currencies.length === 0 &&
			! dataChart.donorsData.some( ( count ) => count > 0 ) );

	if ( isEmpty ) {
		return (
			<div className="giftflow-chart-container">
				<Header period={ period } setPeriod={ setPeriod } />
				<div className="giftflow-chart-empty">
					<div className="giftflow-chart-empty__icon">
						<ChartColumn
							size={ 24 }
							strokeWidth={ 1.75 }
							aria-hidden="true"
						/>
					</div>
					<h4>No Data Available</h4>
					<p>
						No donation data found for the selected period. Try
						selecting a different time range or check back later.
					</p>
				</div>
			</div>
		);
	}

	// ---- Data state ----
	const defaultCurrency = String(
		window.giftflow_admin?.default_currency || ''
	).toUpperCase();
	const currencies = orderCurrencies( dataChart, defaultCurrency );
	const palette = readChartColors();
	const colors = currencyColors( currencies, palette.series );
	const legend = [
		...currencies.map( ( code ) => ( {
			label: code,
			color: colors[ code ],
		} ) ),
		{ label: 'Donors (count)', color: palette.donors },
	];

	return (
		<div className="giftflow-chart-container">
			<Header
				period={ period }
				setPeriod={ setPeriod }
				legend={ legend }
			/>
			<RevenueChart
				key={ `${ period }-${ dataChart.labels.length }` }
				dataChart={ dataChart }
				currencies={ currencies }
				colors={ colors }
				palette={ palette }
			/>
			<div className="giftflow-chart-footer">
				<span className="giftflow-chart-footer__cache __monospace">
					{ updatedAt
						? `Updated ${ formatTime(
								updatedAt
						  ) } · Cached for 15 min`
						: 'Cached for 15 min' }
				</span>
				<button
					type="button"
					className="giftflow-btn giftflow-btn--small giftflow-chart-footer__refresh-btn"
					onClick={ clearCache }
					title="Clear the cached chart data and reload"
				>
					<RotateCcw
						size={ 14 }
						strokeWidth={ 2 }
						aria-hidden="true"
					/>
					Refresh
				</button>
			</div>
		</div>
	);
}

// Currencies in the order they first have a donation in the period (server order breaks ties),
// with the Default Currency first when it has donations, so it gets the left axis.
function orderCurrencies( data, defaultCurrency ) {
	const firstDay = ( code ) => {
		const index = ( data.donationsByCurrency[ code ] || [] ).findIndex(
			( value ) => Number( value ) > 0
		);
		return index === -1 ? Infinity : index;
	};
	const list = data.currencies
		.map( ( code, index ) => ( { code, index, first: firstDay( code ) } ) )
		.sort( ( a, b ) => a.first - b.first || a.index - b.index )
		.map( ( item ) => item.code );

	return list.includes( defaultCurrency )
		? [
				defaultCurrency,
				...list.filter( ( code ) => code !== defaultCurrency ),
		  ]
		: list;
}

// Series colours by position. The first currency (the Default Currency when it has donations)
// takes the accent and the second the ink; from the third on, the last three colours repeat.
function currencyColors( currencies, series ) {
	const colors = {};
	currencies.forEach( ( code, index ) => {
		colors[ code ] =
			index < 2 ? series[ index ] : series[ 2 + ( ( index - 2 ) % 3 ) ];
	} );
	return colors;
}

// Writes each day's donor count above its column. Skipped when columns are too narrow to read.
const donorCountLabels = {
	id: 'giftflowDonorCounts',
	afterDatasetsDraw( chart ) {
		const index = chart.data.datasets.findIndex(
			( dataset ) => dataset.isDonors
		);
		if ( index === -1 || ! chart.isDatasetVisible( index ) ) {
			return;
		}
		const meta = chart.getDatasetMeta( index );
		const values = chart.data.datasets[ index ].data;
		const { ctx } = chart;
		ctx.save();
		ctx.font = `12px ${ MONO_FONT }`;
		ctx.fillStyle = chart.options.plugins.giftflowDonorCounts?.color;
		ctx.textAlign = 'center';
		ctx.textBaseline = 'bottom';
		meta.data.forEach( ( bar, i ) => {
			const value = Number( values[ i ] ) || 0;
			if ( value > 0 && bar.width >= 12 ) {
				ctx.fillText( String( value ), bar.x, bar.y - 3 );
			}
		} );
		ctx.restore();
	},
};

// Main plot (selected range) plus the brush band (whole period).
function RevenueChart( { dataChart, currencies, colors, palette } ) {
	const total = dataChart.labels.length;
	const [ range, setRange ] = useState( [ 0, Math.max( 0, total - 1 ) ] );
	const [ start, end ] = range;
	const slice = ( values ) => ( values || [] ).slice( start, end + 1 );
	const donors = dataChart.donorsData.map(
		( value ) => Number( value ) || 0
	);
	const maxDonors = Math.max( 1, ...slice( donors ) );
	const axisId = ( code ) => `y_${ code }`;

	const datasets = [
		...currencies.map( ( code ) => ( {
			type: 'line',
			label: code,
			currency: code,
			data: slice( dataChart.donationsByCurrency[ code ] ),
			borderColor: colors[ code ],
			backgroundColor: colors[ code ],
			borderWidth: 2,
			pointRadius: 3,
			pointHoverRadius: 4,
			tension: 0,
			yAxisID: axisId( code ),
			order: 1,
		} ) ),
		{
			type: 'bar',
			label: 'Donors',
			isDonors: true,
			data: slice( donors ),
			backgroundColor: palette.donors,
			borderWidth: 0,
			barPercentage: 0.5,
			categoryPercentage: 0.8,
			yAxisID: 'yDonors',
			order: 2,
		},
	];

	// Left axis: the first currency (the Default Currency when it has donations). Right axis: the
	// second. Further currencies keep their own scale but show no axis; the tooltip has their values.
	const scales = {
		x: {
			grid: { display: false },
			border: { color: palette.donors },
			ticks: {
				color: palette.axis,
				font: { size: 12 },
				maxRotation: 0,
				autoSkip: true,
				maxTicksLimit: 8,
			},
		},
		yDonors: {
			display: false,
			min: 0,
			// Columns use at most the lower 40% of the plot, so the lines stay readable.
			max: maxDonors / 0.4,
		},
	};
	currencies.forEach( ( code, index ) => {
		scales[ axisId( code ) ] = {
			type: 'linear',
			display: index < 2,
			position: index === 1 ? 'right' : 'left',
			beginAtZero: true,
			border: { display: false },
			grid:
				index === 0
					? { color: palette.grid, borderDash: [ 4, 4 ] }
					: { drawOnChartArea: false },
			ticks: {
				color: palette.axis,
				font: { size: 12, family: MONO_FONT },
				maxTicksLimit: 5,
				// Whole amounts only, so an empty range shows 0 and 1, not 0.5 steps.
				precision: 0,
				callback: ( value ) =>
					formatCompactAmount(
						dataChart.currencyFormats,
						code,
						value
					),
			},
		};
	} );

	const options = {
		responsive: true,
		maintainAspectRatio: false,
		animation: { duration: 500 },
		interaction: { mode: 'index', intersect: false },
		plugins: {
			legend: { display: false },
			giftflowDonorCounts: { color: palette.donorLabel },
			tooltip: {
				backgroundColor: palette.tooltipBg,
				titleColor: palette.tooltipText,
				bodyColor: palette.tooltipText,
				cornerRadius: 2,
				titleFont: { size: 12 },
				bodyFont: { size: 12 },
				callbacks: {
					label: ( context ) =>
						context.dataset.isDonors
							? `Donors: ${ context.parsed.y }`
							: `${
									context.dataset.currency
							  }: ${ formatCurrencyAmount(
									dataChart.currencyFormats,
									context.dataset.currency,
									context.parsed.y
							  ) }`,
				},
			},
		},
		scales,
	};

	return (
		<>
			<div className="giftflow-chart-wrapper">
				<Chart
					type="bar"
					data={ { labels: slice( dataChart.labels ), datasets } }
					options={ options }
					plugins={ [ donorCountLabels ] }
					aria-label="Revenue per currency and donors who gave, by day"
					role="img"
				/>
			</div>
			{ total > 2 && (
				<Brush
					labels={ dataChart.labels }
					series={ currencies.map( ( code ) => ( {
						code,
						color: colors[ code ],
						data: dataChart.donationsByCurrency[ code ] || [],
					} ) ) }
					start={ start }
					end={ end }
					onChange={ ( from, to ) => setRange( [ from, to ] ) }
				/>
			) }
		</>
	);
}

// Brush band: a mini chart of the whole period with a draggable window. Each handle is a slider
// (arrow keys, Home and End); dragging the window moves the range.
function Brush( { labels, series, start, end, onChange } ) {
	const trackRef = useRef( null );
	const last = labels.length - 1;
	const percent = ( index ) => ( last > 0 ? ( index / last ) * 100 : 0 );

	const indexAt = ( clientX ) => {
		const rect = trackRef.current.getBoundingClientRect();
		const ratio = Math.min(
			1,
			Math.max( 0, ( clientX - rect.left ) / rect.width )
		);
		return Math.round( ratio * last );
	};

	const startDrag = ( mode, event ) => {
		event.preventDefault();
		event.stopPropagation();
		const origin = indexAt( event.clientX );
		const width = end - start;
		const move = ( moveEvent ) => {
			const index = indexAt( moveEvent.clientX );
			if ( mode === 'start' ) {
				onChange( Math.min( index, end - 1 ), end );
			} else if ( mode === 'end' ) {
				onChange( start, Math.max( index, start + 1 ) );
			} else {
				const from = Math.min(
					Math.max( 0, start + index - origin ),
					last - width
				);
				onChange( from, from + width );
			}
		};
		const stop = () => {
			window.removeEventListener( 'pointermove', move );
			window.removeEventListener( 'pointerup', stop );
		};
		window.addEventListener( 'pointermove', move );
		window.addEventListener( 'pointerup', stop );
	};

	const onKey = ( which, event ) => {
		const step = {
			ArrowLeft: -1,
			ArrowDown: -1,
			ArrowRight: 1,
			ArrowUp: 1,
		}[ event.key ];
		let value = which === 'start' ? start : end;
		if ( step ) {
			value += step;
		} else if ( event.key === 'Home' ) {
			value = which === 'start' ? 0 : start + 1;
		} else if ( event.key === 'End' ) {
			value = which === 'start' ? end - 1 : last;
		} else {
			return;
		}
		event.preventDefault();
		if ( which === 'start' ) {
			onChange( Math.min( Math.max( 0, value ), end - 1 ), end );
		} else {
			onChange( start, Math.max( Math.min( last, value ), start + 1 ) );
		}
	};

	const mini = {
		labels,
		datasets: series.map( ( item ) => ( {
			data: item.data,
			borderColor: item.color,
			borderWidth: 1,
			pointRadius: 0,
			tension: 0,
			yAxisID: `y_${ item.code }`,
		} ) ),
	};
	const miniScales = { x: { display: false, offset: false } };
	series.forEach( ( item ) => {
		miniScales[ `y_${ item.code }` ] = {
			display: false,
			beginAtZero: true,
		};
	} );

	const handle = ( which, index ) => (
		<span
			className={ `giftflow-chart-brush__handle giftflow-chart-brush__handle--${ which }` }
			role="slider"
			tabIndex={ 0 }
			aria-label={ which === 'start' ? 'Range start' : 'Range end' }
			aria-valuemin={ 0 }
			aria-valuemax={ last }
			aria-valuenow={ index }
			aria-valuetext={ String( labels[ index ] ) }
			onPointerDown={ ( event ) => startDrag( which, event ) }
			onKeyDown={ ( event ) => onKey( which, event ) }
		/>
	);

	return (
		<div className="giftflow-chart-brush">
			<div className="giftflow-chart-brush__mini" aria-hidden="true">
				<Line
					data={ mini }
					options={ {
						responsive: true,
						maintainAspectRatio: false,
						animation: false,
						events: [],
						layout: { padding: 0 },
						plugins: {
							legend: { display: false },
							tooltip: { enabled: false },
						},
						scales: miniScales,
					} }
				/>
			</div>
			<div className="giftflow-chart-brush__track" ref={ trackRef }>
				<div
					className="giftflow-chart-brush__window"
					style={ {
						left: `${ percent( start ) }%`,
						width: `${ percent( end ) - percent( start ) }%`,
					} }
					onPointerDown={ ( event ) => startDrag( 'move', event ) }
				>
					{ handle( 'start', start ) }
					{ handle( 'end', end ) }
				</div>
			</div>
			<p className="screen-reader-text" aria-live="polite">
				{ `Showing ${ labels[ start ] } to ${ labels[ end ] }` }
			</p>
		</div>
	);
}

// 24-hour HH:MM in the browser's time zone.
function formatTime( timestamp ) {
	return new Date( timestamp ).toLocaleTimeString( [], {
		hour: '2-digit',
		minute: '2-digit',
		hour12: false,
	} );
}

// Title "Revenue by day · last 7 days" (the period is a select), then the legend.
function Header( { period, setPeriod, legend = [] } ) {
	const current = PERIODS.find( ( p ) => p.value === period ) || PERIODS[ 0 ];

	return (
		<div className="giftflow-chart-header">
			<h3 className="giftflow-chart-header__title">
				{ `Revenue by ${ current.unit } · ` }
				<label
					className="screen-reader-text"
					htmlFor="giftflow-chart-period"
				>
					Chart period
				</label>
				<select
					id="giftflow-chart-period"
					className="giftflow-chart-header__period-select"
					value={ period }
					onChange={ ( event ) => setPeriod( event.target.value ) }
				>
					{ PERIODS.map( ( p ) => (
						<option key={ p.value } value={ p.value }>
							{ p.label }
						</option>
					) ) }
				</select>
			</h3>
			{ legend.length > 0 && (
				<ul className="giftflow-chart-header__legend">
					{ legend.map( ( item ) => (
						<li
							key={ item.label }
							className="giftflow-chart-header__legend-item"
						>
							<span
								className="giftflow-chart-header__legend-swatch"
								style={ { background: item.color } }
								aria-hidden="true"
							/>
							{ item.label }
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

const CACHE_PREFIX = 'giftflow_chartdata_v2_';

function emptyChartData() {
	return {
		labels: [],
		currencies: [],
		currencyFormats: {},
		donationsByCurrency: {},
		donorsData: [],
	};
}

// Keep only the keys the chart reads; an old cached or summed payload gives no currency lines.
function pickChartData( source ) {
	const raw = source || {};
	return {
		labels: Array.isArray( raw.labels ) ? raw.labels : [],
		currencies: Array.isArray( raw.currencies ) ? raw.currencies : [],
		currencyFormats: raw.currency_formats || raw.currencyFormats || {},
		donationsByCurrency: raw.donationsByCurrency || {},
		donorsData: Array.isArray( raw.donorsData )
			? raw.donorsData
			: Object.values( raw.donorsData || {} ),
	};
}

// Format an amount with the currency's own symbol, template and decimals.
function formatCurrencyAmount( formats, code, value, decimals ) {
	const format = ( formats && formats[ code ] ) || {};
	let digits = typeof format.decimals === 'number' ? format.decimals : 2;
	if ( typeof decimals === 'number' ) {
		digits = decimals;
	}
	const amount = Number( value || 0 ).toLocaleString( undefined, {
		minimumFractionDigits: digits,
		maximumFractionDigits: digits,
	} );
	const template = format.template || '{{currency_symbol}}{{amount}}';
	return template
		.replace( '{{currency_symbol}}', format.symbol || `${ code } ` )
		.replace( '{{amount}}', amount );
}

// Short axis label in the currency's own symbol, for example "$2.2K" or "₹600".
function formatCompactAmount( formats, code, value ) {
	const format = ( formats && formats[ code ] ) || {};
	const amount = Number( value || 0 ).toLocaleString( undefined, {
		notation: 'compact',
		maximumFractionDigits: 1,
	} );
	const template = format.template || '{{currency_symbol}}{{amount}}';
	return template
		.replace( '{{currency_symbol}}', format.symbol || `${ code } ` )
		.replace( '{{amount}}', amount );
}
