<?php
/**
 * GiftFlow widget on the WordPress dashboard (wp-admin/index.php).
 *
 * @package GiftFlow
 * @subpackage Dashboard
 */

namespace GiftFlow\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the donation summary card: three KPIs, a mini chart of daily raised and links to the dashboard.
 *
 * Visible to users who can manage options, the same capability as the GiftFlow dashboard page.
 */
final class Home_Widget {

	/**
	 * Dashboard widget ID.
	 */
	const ID = 'giftflow_home_widget';

	/**
	 * User meta key for the period chosen with the period buttons (and, before, in the widget control).
	 */
	const META_PERIOD = 'giftflow_home_widget_period';

	/**
	 * Query argument that selects the period (7d, 30d or 90d).
	 */
	const QUERY_PERIOD = 'giftflow_home_period';

	/**
	 * Query argument with the nonce of the footer period form. A page load saves the period only when it is
	 * valid, so a bookmarked or shared URL shows a period without changing the saved one.
	 */
	const QUERY_NONCE = 'giftflow_home_nonce';

	/**
	 * Query argument that selects the currency shown in the chart.
	 */
	const QUERY_CURRENCY = 'giftflow_home_currency';

	/**
	 * Style handle for the widget stylesheet.
	 */
	const STYLE_HANDLE = 'giftflow-home-widget';

	/**
	 * Script handle for the widget script (AJAX currency and period switches).
	 */
	const SCRIPT_HANDLE = 'giftflow-home-widget';

	/**
	 * AJAX action that renders the card for a currency and a period, and saves the period when asked.
	 * Its nonce also signs the footer period form for the page-load path.
	 */
	const AJAX_RENDER = 'giftflow_home_widget_render';

	/**
	 * Chart drawing size in SVG units. The drawing stretches to the plot, so one unit is about one pixel
	 * at a 500px-wide plot.
	 */
	const CHART_WIDTH  = 500;
	const CHART_HEIGHT = 140;

	/**
	 * Gap between bars in SVG units (about 4px), reduced on long periods so bars stay visible.
	 */
	const BAR_GAP = 4;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_dashboard_setup', array( self::class, 'add_widget' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX_RENDER, array( self::class, 'ajax_render' ) );
	}

	/**
	 * Add the widget to the dashboard for users who can manage GiftFlow. No control callback: the period
	 * is chosen on the card, so there is no Configure link.
	 *
	 * @return void
	 */
	public static function add_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::ID,
			__( 'GiftFlow donations', 'giftflow' ),
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the widget stylesheet and script on the dashboard only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/css/admin-home-widget.css',
			array(),
			GIFTFLOW_VERSION
		);

		// Plain script, no build step and no dependencies. Without it, the links reload the page.
		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/admin/home-widget.js',
			array(),
			GIFTFLOW_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'giftflowHomeWidget',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'currencyArg'  => self::QUERY_CURRENCY,
				'periodArg'    => self::QUERY_PERIOD,
				'nonceArg'     => self::QUERY_NONCE,
				'renderAction' => self::AJAX_RENDER,
				'renderNonce'  => wp_create_nonce( self::AJAX_RENDER ),
				'errorText'    => __( 'Could not update the widget. Try again, or reload the page.', 'giftflow' ),
			)
		);
	}

	/**
	 * AJAX: the card markup for a currency and a period, for the currency and period buttons.
	 *
	 * Logged-in users only (wp_ajax_). Needs manage_options and the nonce for this action. With remember=1
	 * (the footer period select), a valid period is saved to the current user's meta in the same request.
	 *
	 * @return void
	 */
	public static function ajax_render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view this widget.', 'giftflow' ) ), 403 );
		}

		// A stale nonce returns a JSON error the script can show, not WordPress's bare "-1".
		if ( ! check_ajax_referer( self::AJAX_RENDER, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'giftflow' ) ), 403 );
		}

		$currency  = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '';
		$requested = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : '';
		$period    = self::pick_period( $requested, self::current_period() );

		if ( ! empty( $_POST['remember'] ) && $requested === $period ) {
			update_user_meta( get_current_user_id(), self::META_PERIOD, $period );
		}

		wp_send_json_success(
			array(
				'html'   => self::card_html( $currency, $period ),
				'period' => $period,
			)
		);
	}

	/**
	 * The card markup as a string, for the AJAX response. Same output as render().
	 *
	 * @param string $currency Requested currency; checked against the data.
	 * @param string $period   Period to show, already checked.
	 * @return string
	 */
	private static function card_html( string $currency, string $period ): string {
		$default = (string) giftflow_get_current_currency();
		$stats   = Home_Stats::build( $period, $default );

		ob_start();
		self::render_card( $stats, $default, $currency );
		return (string) ob_get_clean();
	}

	/**
	 * Render the widget.
	 *
	 * The period comes from the query string when it is valid, otherwise from the user's saved period.
	 * It is saved only when the form's nonce is valid, that is after the footer period form was submitted
	 * without the script; a plain page view or a bookmarked URL never changes the saved period.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only selection; the save below checks the nonce.
		$requested = isset( $_GET[ self::QUERY_PERIOD ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_PERIOD ] ) ) : '';
		$nonce     = isset( $_GET[ self::QUERY_NONCE ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_NONCE ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$period = self::pick_period( $requested, self::current_period() );

		if ( $requested === $period && '' !== $nonce && wp_verify_nonce( $nonce, self::AJAX_RENDER ) ) {
			update_user_meta( get_current_user_id(), self::META_PERIOD, $period );
		}

		$default = (string) giftflow_get_current_currency();
		$stats   = Home_Stats::build( $period, $default );

		self::render_card( $stats, $default );
	}

	/**
	 * Card markup for a set of stats. Split from render() so the markup can be rendered from sample data.
	 *
	 * @param array       $stats            Result of Home_Stats::build().
	 * @param string      $default_currency Default Currency code, used for the empty state.
	 * @param string|null $currency         Requested currency. Null reads it from the URL.
	 * @return void
	 */
	public static function render_card( array $stats, string $default_currency, ?string $currency = null ): void {
		$period = Home_Stats::normalize_period( (string) ( $stats['period'] ?? '' ) );
		$days   = Home_Stats::PERIODS[ $period ];
		$chosen = 0 === (int) $stats['count'] ? '' : self::pick_currency( array_keys( $stats['currencies'] ), $currency ?? self::requested_currency() );

		echo '<div class="gf-home-widget">';

		if ( 0 === (int) $stats['count'] ) {
			self::render_empty( $default_currency, $days );
		} else {
			self::render_kpis( $stats, $days, $chosen );
			self::render_also_raised( $stats, $chosen );
			self::render_chart( $stats, $chosen, $days );
		}

		self::render_footer( $stats, $period, $chosen );

		echo '</div>';
	}

	/**
	 * Period saved for the current user, or the default.
	 *
	 * @return string
	 */
	private static function current_period(): string {
		return Home_Stats::normalize_period( (string) get_user_meta( get_current_user_id(), self::META_PERIOD, true ) );
	}

	/**
	 * The period to show: the requested one when it is a known period, otherwise the saved one.
	 *
	 * @param string $requested Requested period, for example from the query string.
	 * @param string $saved     Period saved for the user.
	 * @return string One of the keys of Home_Stats::PERIODS.
	 */
	public static function pick_period( string $requested, string $saved ): string {
		return isset( Home_Stats::PERIODS[ $requested ] ) ? $requested : Home_Stats::normalize_period( $saved );
	}

	/**
	 * Currency in the URL, for the page load and the no-JavaScript links.
	 *
	 * @return string Empty when there is none.
	 */
	private static function requested_currency(): string {
		// Read-only selection of the currency; it changes nothing and pick_currency() checks it against the data.
		return isset( $_GET[ self::QUERY_CURRENCY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_CURRENCY ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Currency to show: the requested one when it has donations, else the first one (most donations).
	 *
	 * @param string[] $codes     Currencies with donations, most donations first.
	 * @param string   $requested Requested code, any case.
	 * @return string Empty when there are no currencies.
	 */
	public static function pick_currency( array $codes, string $requested ): string {
		if ( empty( $codes ) ) {
			return '';
		}

		$requested = strtoupper( trim( $requested ) );

		return in_array( $requested, $codes, true ) ? $requested : (string) $codes[0];
	}

	/**
	 * Empty state: the three stats at zero, then a short message and the call to action.
	 *
	 * @param string $default_currency Default Currency code.
	 * @param int    $days             Period length in days.
	 * @return void
	 */
	private static function render_empty( string $default_currency, int $days ): void {
		$code = strtoupper( '' !== $default_currency ? $default_currency : 'USD' );

		echo '<div class="gf-home-widget__kpis">';
		$none = self::change_state( 0.0, 0.0 );
		self::render_stat( __( 'Raised', 'giftflow' ), array( array( self::amount( 0.0, $code ), $code, $none ) ), true );
		self::render_stat( __( 'Donations', 'giftflow' ), array( array( number_format_i18n( 0 ), '', $none ) ) );
		self::render_stat( __( 'Donors', 'giftflow' ), array( array( number_format_i18n( 0 ), '', $none ) ) );
		echo '</div>';

		echo '<div class="gf-home-widget__empty">';
		echo '<p class="gf-home-widget__message">' . esc_html(
			sprintf(
				/* translators: %d: number of days in the period. */
				_n( 'No donations in the last %d day.', 'No donations in the last %d days.', $days, 'giftflow' ),
				$days
			)
		) . '</p>';
		echo '<p class="gf-home-widget__meta">' . esc_html__( 'Create a campaign to start collecting donations.', 'giftflow' ) . '</p>';
		echo '<p class="gf-home-widget__cta"><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=campaign' ) ) . '">' . esc_html__( 'Create campaign', 'giftflow' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Currency select on the chart card's title row, shown only when more than one currency has donations.
	 *
	 * The chosen currency drives the Raised column and the chart. The select sits in a GET form to index.php
	 * with the period shown in a hidden field and no nonce, so it never saves the period. Without the script,
	 * the Apply button reloads the dashboard; with the script, a change re-renders the card in place.
	 *
	 * @param array  $stats  Result of Home_Stats::build().
	 * @param string $chosen Currency shown.
	 * @return void
	 */
	private static function render_switch( array $stats, string $chosen ): void {
		if ( count( $stats['currencies'] ) < 2 ) {
			return;
		}

		$period = Home_Stats::normalize_period( (string) ( $stats['period'] ?? '' ) );
		$field  = 'gf-home-widget-currency';

		echo '<div class="gf-home-widget__switch gf-home-widget__switch--currency">';
		echo '<form class="gf-home-widget__currency-form" method="get" action="' . esc_url( admin_url( 'index.php' ) ) . '">';
		echo '<label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Currency', 'giftflow' ) . '</label>';
		echo '<select class="gf-home-widget__currency" id="' . esc_attr( $field ) . '" name="' . esc_attr( self::QUERY_CURRENCY ) . '">';
		foreach ( array_keys( $stats['currencies'] ) as $code ) {
			echo '<option value="' . esc_attr( (string) $code ) . '"' . selected( $chosen, (string) $code, false ) . '>' . esc_html( (string) $code ) . '</option>';
		}
		echo '</select>';
		echo '<input type="hidden" name="' . esc_attr( self::QUERY_PERIOD ) . '" value="' . esc_attr( $period ) . '" />';
		echo '<button type="submit" class="button button-small gf-home-widget__apply gf-home-widget__apply--currency">' . esc_html__( 'Apply', 'giftflow' ) . '</button>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * The KPI row: three cards of one height. Raised (chosen currency, the primary card), donations and donors.
	 * Each card shows only a signed percentage (or "New"); one caption under the row says what it is compared with.
	 *
	 * @param array  $stats  Result of Home_Stats::build().
	 * @param int    $days   Period length in days.
	 * @param string $chosen Currency shown in the Raised card.
	 * @return void
	 */
	private static function render_kpis( array $stats, int $days, string $chosen ): void {
		$entry  = $stats['currencies'][ $chosen ];
		$states = array(
			'raised'    => self::change_state( (float) $entry['total'], (float) $entry['prev_total'] ),
			'donations' => self::change_state( (float) $stats['count'], (float) $stats['prev_count'] ),
			'donors'    => self::change_state( (float) $stats['donors'], (float) $stats['prev_donors'] ),
		);

		echo '<div class="gf-home-widget__kpis">';
		self::render_stat(
			__( 'Raised', 'giftflow' ),
			array( array( self::amount( (float) $entry['total'], $chosen ), $chosen, $states['raised'] ) ),
			true
		);
		self::render_stat(
			__( 'Donations', 'giftflow' ),
			array( array( number_format_i18n( (int) $stats['count'] ), '', $states['donations'] ) )
		);
		self::render_stat(
			__( 'Donors', 'giftflow' ),
			array( array( number_format_i18n( (int) $stats['donors'] ), '', $states['donors'] ) )
		);
		echo '</div>';

		$caption = self::change_caption( $states, $days );
		if ( '' !== $caption ) {
			echo '<p class="gf-home-widget__meta gf-home-widget__caption">' . esc_html( $caption ) . '</p>';
		}
	}

	/**
	 * What a card's change line shows, from this period's value and the previous period's value.
	 *
	 * @param float $current  Value in the current period.
	 * @param float $previous Value in the previous period.
	 * @return array{kind: string, percent: int|null} Kind "percent" with the rounded change; "new" when only the
	 *                                                 previous period is zero; "none" when both are zero.
	 */
	public static function change_state( float $current, float $previous ): array {
		$percent = Home_Stats::percent_change( $current, $previous );

		if ( null !== $percent ) {
			$kind = 'percent';
		} elseif ( abs( $current ) >= 0.00001 ) {
			$kind = 'new';
		} else {
			$kind = 'none';
		}

		return array(
			'kind'    => $kind,
			'percent' => $percent,
		);
	}

	/**
	 * The one caption under the KPI row. It explains the percentages, or says once that there is nothing to
	 * compare with, so the cards themselves stay short.
	 *
	 * @param array $states Results of change_state(), one per card.
	 * @param int   $days   Period length in days.
	 * @return string Empty when no card has a change to explain.
	 */
	public static function change_caption( array $states, int $days ): string {
		$kinds = array_column( $states, 'kind' );

		if ( in_array( 'percent', $kinds, true ) ) {
			return sprintf(
				/* translators: %d: number of days in the period. */
				_n( 'Change compared with the previous %d day.', 'Change compared with the previous %d days.', $days, 'giftflow' ),
				$days
			);
		}

		if ( in_array( 'new', $kinds, true ) ) {
			return sprintf(
				/* translators: %d: number of days in the period. */
				_n( 'No prior data: no donations in the previous %d day.', 'No prior data: no donations in the previous %d days.', $days, 'giftflow' ),
				$days
			);
		}

		return '';
	}

	/**
	 * One full-width line under the stats row with the totals of the other currencies, for example
	 * "Also raised: INR 990.00, VND 500,000". Nothing when only one currency has donations.
	 *
	 * @param array  $stats  Result of Home_Stats::build().
	 * @param string $chosen Currency already shown in the Raised column.
	 * @return void
	 */
	private static function render_also_raised( array $stats, string $chosen ): void {
		$others = array();
		foreach ( $stats['currencies'] as $code => $entry ) {
			if ( $code === $chosen ) {
				continue;
			}
			$others[] = (string) $code . ' ' . self::amount( (float) $entry['total'], (string) $code );
		}

		if ( empty( $others ) ) {
			return;
		}

		echo '<p class="gf-home-widget__meta gf-home-widget__also">' . esc_html(
			sprintf(
				/* translators: %s: comma-separated totals of the other currencies, for example "INR 990.00, VND 500,000". */
				__( 'Also raised: %s', 'giftflow' ),
				implode( ', ', $others )
			)
		) . '</p>';
	}

	/**
	 * One KPI card: a label, then the value and its code on one line, with the change line below.
	 *
	 * @param string $label   Card label.
	 * @param array  $lines   List of array( value, currency code or '', change_state() result ).
	 * @param bool   $primary Whether this is the primary metric (tinted with the admin colour).
	 * @return void
	 */
	private static function render_stat( string $label, array $lines, bool $primary = false ): void {
		echo '<div class="' . esc_attr( 'gf-home-widget__kpi' . ( $primary ? ' gf-home-widget__kpi--primary' : '' ) ) . '">';
		echo '<span class="gf-home-widget__label">' . esc_html( $label ) . '</span>';

		foreach ( $lines as $line ) {
			list( $value, $code, $state ) = $line;

			echo '<div class="gf-home-widget__line">';
			echo '<span class="gf-home-widget__value"><span class="gf-home-widget__number">' . esc_html( (string) $value ) . '</span>';
			if ( '' !== $code ) {
				echo '<span class="gf-home-widget__code">' . esc_html( (string) $code ) . '</span>';
			}
			echo '</span>';
			self::render_change( $state );
			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * An amount without its symbol, with the currency's own number of decimals. The code is shown beside it.
	 *
	 * @param float  $amount Amount.
	 * @param string $code   Currency code.
	 * @return string
	 */
	private static function amount( float $amount, string $code ): string {
		return number_format_i18n( $amount, Home_Stats::exponent( $code ) );
	}

	/**
	 * Change line: the signed percentage in the sign colour (the sign is in the text, so colour is not the only
	 * signal), "New" when only the previous period was zero, or "No change to show" when both are zero.
	 *
	 * @param array $state Result of change_state().
	 * @return void
	 */
	private static function render_change( array $state ): void {
		if ( 'new' === $state['kind'] ) {
			echo '<span class="gf-home-widget__change gf-home-widget__change--up">' . esc_html__( 'New', 'giftflow' ) . '</span>';
			return;
		}

		if ( 'percent' !== $state['kind'] ) {
			echo '<span class="gf-home-widget__change">' . esc_html__( 'No change to show', 'giftflow' ) . '</span>';
			return;
		}

		$change = (int) $state['percent'];
		$class  = $change > 0 ? ' gf-home-widget__change--up' : ( $change < 0 ? ' gf-home-widget__change--down' : '' );

		echo '<span class="gf-home-widget__change' . esc_attr( $class ) . '">' . esc_html( sprintf( '%+d%%', $change ) ) . '</span>';
	}

	/**
	 * Lowest, highest and average value of a daily series. The average counts every day, days without
	 * donations included, so it is the average daily total.
	 *
	 * @param array $values Daily totals, in order.
	 * @return array{min: float, max: float, avg: float} All zero for an empty series.
	 */
	public static function series_summary( array $values ): array {
		$values = array_map( 'floatval', array_values( $values ) );

		if ( empty( $values ) ) {
			return array(
				'min' => 0.0,
				'max' => 0.0,
				'avg' => 0.0,
			);
		}

		return array(
			'min' => min( $values ),
			'max' => max( $values ),
			'avg' => array_sum( $values ) / count( $values ),
		);
	}

	/**
	 * Y axis for a peak value: a "nice" step (1, 2, 2.5 or 5 times a power of ten) and three steps up to the top.
	 *
	 * @param float $peak Highest value in the series.
	 * @return array{max: float, step: float} The top of the axis and the gap between gridlines. 3 and 1 when the peak is zero.
	 */
	public static function nice_axis( float $peak ): array {
		if ( $peak <= 0 ) {
			return array(
				'max'  => 3.0,
				'step' => 1.0,
			);
		}

		$magnitude = pow( 10, floor( log10( $peak / 3 ) ) );
		$step      = 10 * $magnitude;

		foreach ( array( 1, 2, 2.5, 5, 10 ) as $multiple ) {
			if ( round( $multiple * $magnitude * 3, 10 ) >= $peak ) {
				$step = $multiple * $magnitude;
				break;
			}
		}

		$step = round( $step, 10 );

		return array(
			'max'  => round( $step * 3, 10 ),
			'step' => $step,
		);
	}

	/**
	 * Horizontal position and width of each bar. Each day gets an equal slot; the gap between bars is
	 * at most a third of a slot, so bars stay visible on 90-day periods.
	 *
	 * @param int   $count Number of bars.
	 * @param float $width Drawing width.
	 * @param float $gap   Wanted gap between bars.
	 * @return array<int, array{x: float, width: float}> Empty when there are no bars.
	 */
	public static function bar_geometry( int $count, float $width, float $gap ): array {
		if ( $count < 1 ) {
			return array();
		}

		$slot = $width / $count;
		$gap  = min( $gap, $slot / 3 );
		$bars = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$bars[] = array(
				'x'     => round( $i * $slot + $gap / 2, 2 ),
				'width' => round( $slot - $gap, 2 ),
			);
		}

		return $bars;
	}

	/**
	 * Elements and attributes the chart SVG may contain. The SVG is built from escaped parts and then
	 * passed through wp_kses() with this list.
	 *
	 * @return array
	 */
	private static function svg_allowed_html(): array {
		return array(
			'svg'   => array(
				'class'               => true,
				'viewbox'             => true,
				'preserveaspectratio' => true,
				'role'                => true,
				'aria-labelledby'     => true,
				'focusable'           => true,
			),
			'title' => array( 'id' => true ),
			'line'  => array(
				'class'            => true,
				'x1'               => true,
				'y1'               => true,
				'x2'               => true,
				'y2'               => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-dasharray' => true,
				'vector-effect'    => true,
			),
			'rect'  => array(
				'class'  => true,
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'role'   => true,
			),
		);
	}

	/**
	 * Chart card: title, description and currency switch, then a bar chart of daily raised in the chosen
	 * currency with y-axis gridlines and labels, the average as a dashed line, and x-axis labels.
	 *
	 * @param array  $stats  Result of Home_Stats::build().
	 * @param string $chosen Currency to draw.
	 * @param int    $days   Period length in days.
	 * @return void
	 */
	private static function render_chart( array $stats, string $chosen, int $days ): void {
		$daily   = array_map( 'floatval', array_values( $stats['currencies'][ $chosen ]['daily'] ) );
		$labels  = array_values( $stats['labels'] );
		$count   = count( $daily );
		$summary = self::series_summary( $daily );
		$axis    = self::nice_axis( $summary['max'] );
		$bars    = self::bar_geometry( $count, self::CHART_WIDTH, self::BAR_GAP );
		$width   = (int) self::CHART_WIDTH;
		$height  = (int) self::CHART_HEIGHT;
		$step_dp = floor( $axis['step'] ) === $axis['step'] ? 0 : Home_Stats::exponent( $chosen );

		// Heights on the axis scale: zero at the bottom, the axis top at the top.
		$scale = static function ( float $value ) use ( $axis, $height ): float {
			return round( $height - ( $value / $axis['max'] ) * $height, 2 );
		};

		echo '<div class="gf-home-widget__chart">';

		// Title row: title and description on the left, currency switch on the right.
		echo '<div class="gf-home-widget__chart-head">';
		echo '<div class="gf-home-widget__chart-heading">';
		echo '<h3 class="gf-home-widget__chart-title">' . esc_html__( 'Daily raised', 'giftflow' ) . '</h3>';
		echo '<p class="gf-home-widget__meta">' . esc_html(
			sprintf(
				/* translators: 1: currency code. 2: number of days in the period. */
				_n( 'Raised per day in %1$s, last %2$d day.', 'Raised per day in %1$s, last %2$d days.', $days, 'giftflow' ),
				$chosen,
				$days
			)
		) . '</p>';
		echo '</div>';
		self::render_switch( $stats, $chosen );
		echo '</div>';

		$first = self::short_date( (string) ( $labels[0] ?? '' ) );
		$last  = self::short_date( (string) ( $labels[ $count - 1 ] ?? '' ) );

		$svg  = '<svg class="gf-home-widget__svg" viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" role="group" aria-labelledby="gf-home-chart-title" focusable="false">';
		$svg .= '<title id="gf-home-chart-title">' . esc_html(
			sprintf(
				/* translators: 1: currency code. 2: first day. 3: last day. */
				__( 'Bar chart of daily amounts raised in %1$s from %2$s to %3$s', 'giftflow' ),
				$chosen,
				$first,
				$last
			)
		) . '</title>';

		// Gridlines above the baseline.
		for ( $i = 1; $i <= 3; $i++ ) {
			$y    = $scale( $axis['step'] * $i );
			$svg .= '<line class="gf-home-widget__grid" x1="0" y1="' . esc_attr( (string) $y ) . '" x2="' . $width . '" y2="' . esc_attr( (string) $y ) . '" stroke="#e2e8f0" stroke-width="1" vector-effect="non-scaling-stroke" />';
		}

		// One bar per day; its title gives the day and the amount on hover and to screen readers.
		foreach ( $bars as $index => $bar ) {
			$value = $daily[ $index ];
			$top   = $scale( $value );
			$svg  .= '<rect class="gf-home-widget__bar" role="img" x="' . esc_attr( (string) $bar['x'] ) . '" y="' . esc_attr( (string) $top ) . '" width="' . esc_attr( (string) $bar['width'] ) . '" height="' . esc_attr( (string) round( $height - $top, 2 ) ) . '">';
			$svg  .= '<title>' . esc_html(
				sprintf(
					/* translators: 1: day, for example Dec 1. 2: amount. 3: currency code. */
					__( '%1$s: %2$s %3$s', 'giftflow' ),
					self::short_date( (string) ( $labels[ $index ] ?? '' ) ),
					self::amount( $value, $chosen ),
					$chosen
				)
			) . '</title></rect>';
		}

		// Zero baseline, then the average daily total as a dashed line over the bars.
		$avg_y = $scale( $summary['avg'] );
		$svg  .= '<line class="gf-home-widget__baseline" x1="0" y1="' . $height . '" x2="' . $width . '" y2="' . $height . '" stroke="#dcdcde" stroke-width="1" vector-effect="non-scaling-stroke" />';
		$svg  .= '<line class="gf-home-widget__avg-line" x1="0" y1="' . esc_attr( (string) $avg_y ) . '" x2="' . $width . '" y2="' . esc_attr( (string) $avg_y ) . '" stroke="#646970" stroke-width="1" stroke-dasharray="4 3" vector-effect="non-scaling-stroke" />';
		$svg  .= '</svg>';

		echo '<div class="gf-home-widget__plot-grid" style="' . esc_attr( '--gf-avg-y:' . round( $avg_y / $height, 4 ) ) . '">';

		// Y axis labels, centred on their gridlines.
		echo '<div class="gf-home-widget__y-axis gf-home-widget__meta" aria-hidden="true">';
		for ( $i = 3; $i >= 0; $i-- ) {
			echo '<span style="' . esc_attr( '--gf-tick-y:' . round( 1 - $i / 3, 4 ) ) . '">' . esc_html( number_format_i18n( $axis['step'] * $i, (int) $step_dp ) ) . '</span>';
		}
		echo '</div>';

		echo '<div class="gf-home-widget__canvas">' . wp_kses( $svg, self::svg_allowed_html() ) . '</div>';

		// Avg beside the right edge, just above the dashed line, so it never covers a bar.
		echo '<div class="gf-home-widget__avg-col gf-home-widget__meta" aria-hidden="true"><span class="gf-home-widget__avg">' . esc_html(
			sprintf(
				/* translators: %s: formatted average daily total. */
				__( 'Avg %s', 'giftflow' ),
				self::amount( $summary['avg'], $chosen )
			)
		) . '</span></div>';

		// X axis labels: first, middle and last day. The middle one sits under its bar.
		echo '<div class="gf-home-widget__x-axis gf-home-widget__meta" aria-hidden="true">';
		echo '<span>' . esc_html( $first ) . '</span>';
		if ( $count >= 3 ) {
			$mid     = (int) floor( ( $count - 1 ) / 2 );
			$mid_pct = round( ( $bars[ $mid ]['x'] + $bars[ $mid ]['width'] / 2 ) / $width * 100, 2 );
			echo '<span class="gf-home-widget__x-mid" style="' . esc_attr( 'left:' . $mid_pct . '%' ) . '">' . esc_html( self::short_date( (string) ( $labels[ $mid ] ?? '' ) ) ) . '</span>';
		}
		echo '<span>' . esc_html( $last ) . '</span>';
		echo '</div>';

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Short date for the chart ends, for example "Dec 1", in the site language.
	 *
	 * @param string $day Day in Y-m-d.
	 * @return string The input when it is not a date.
	 */
	private static function short_date( string $day ): string {
		$time = strtotime( $day . ' 12:00:00 UTC' );
		if ( false === $time ) {
			return $day;
		}

		return (string) wp_date( 'M j', $time, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Time since the figures were computed, in whole minutes, for example "14 minutes".
	 *
	 * @param int $updated Unix time the numbers were computed.
	 * @return string
	 */
	private static function age( int $updated ): string {
		$seconds = max( 0, time() - $updated );

		if ( $seconds < MINUTE_IN_SECONDS ) {
			return __( 'less than a minute', 'giftflow' );
		}

		if ( $seconds < HOUR_IN_SECONDS ) {
			$minutes = (int) floor( $seconds / MINUTE_IN_SECONDS );
			/* translators: %d: number of minutes. */
			return sprintf( _n( '%d minute', '%d minutes', $minutes, 'giftflow' ), $minutes );
		}

		return human_time_diff( $updated, time() );
	}

	/**
	 * Footer: on the left the period select and the time of the last update, on the right the dashboard link.
	 *
	 * The select sits in a GET form to index.php with the currency shown and the nonce, so without the script
	 * "Apply" reloads the dashboard and render() saves the period. With the script, a change re-renders the
	 * card in place and the Apply button is only visually hidden.
	 *
	 * @param array  $stats  Result of Home_Stats::build().
	 * @param string $period Period shown.
	 * @param string $chosen Currency shown, or '' in the empty state.
	 * @return void
	 */
	private static function render_footer( array $stats, string $period, string $chosen ): void {
		$field = 'gf-home-widget-period';

		echo '<div class="gf-home-widget__footer">';
		echo '<form class="gf-home-widget__period-form" method="get" action="' . esc_url( admin_url( 'index.php' ) ) . '">';
		echo '<label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Period', 'giftflow' ) . '</label>';
		echo '<select class="gf-home-widget__period" id="' . esc_attr( $field ) . '" name="' . esc_attr( self::QUERY_PERIOD ) . '">';
		foreach ( Home_Stats::PERIODS as $key => $days ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $period, $key, false ) . '>' . esc_html(
				sprintf(
					/* translators: %d: number of days. */
					_n( 'Last %d day', 'Last %d days', $days, 'giftflow' ),
					$days
				)
			) . '</option>';
		}
		echo '</select>';
		if ( '' !== $chosen ) {
			echo '<input type="hidden" name="' . esc_attr( self::QUERY_CURRENCY ) . '" value="' . esc_attr( $chosen ) . '" />';
		}
		echo '<input type="hidden" name="' . esc_attr( self::QUERY_NONCE ) . '" value="' . esc_attr( wp_create_nonce( self::AJAX_RENDER ) ) . '" />';
		echo '<button type="submit" class="button gf-home-widget__apply">' . esc_html__( 'Apply', 'giftflow' ) . '</button>';
		echo '<span class="gf-home-widget__meta">' . esc_html(
			sprintf(
				/* translators: %s: time since the figures were calculated, for example 14 minutes. */
				__( '· updated %s ago', 'giftflow' ),
				self::age( (int) $stats['updated'] )
			)
		) . '</span>';
		echo '</form>';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=giftflow-dashboard' ) ) . '">' . esc_html__( 'View dashboard', 'giftflow' ) . '</a>';
		echo '</div>';
	}
}
