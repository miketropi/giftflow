<?php
/**
 * Donation statistics for the WordPress dashboard widget.
 *
 * @package GiftFlow
 * @subpackage Dashboard
 */

namespace GiftFlow\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the numbers behind the wp-admin home widget: per-currency totals and counts for the
 * selected period, the same period before it, a daily series per currency and the donor count.
 *
 * Amounts are never added across currencies. A completed donation counts in its own currency
 * (`_giftflow_payment_currency`, else its campaign's currency, else the Default Currency).
 */
final class Home_Stats {

	/**
	 * Allowed periods and their length in days.
	 */
	const PERIODS = array(
		'7d'  => 7,
		'30d' => 30,
		'90d' => 90,
	);

	/**
	 * Period used when the saved value is missing or invalid.
	 */
	const DEFAULT_PERIOD = '30d';

	/**
	 * How long the aggregated numbers are reused, in seconds. Matches the overview refresh.
	 */
	const CACHE_TTL = 900;

	/**
	 * Return the period when it is allowed, else the default.
	 *
	 * @param mixed $period Requested period.
	 * @return string One of the keys of PERIODS.
	 */
	public static function normalize_period( $period ): string {
		return is_string( $period ) && isset( self::PERIODS[ $period ] ) ? $period : self::DEFAULT_PERIOD;
	}

	/**
	 * Date ranges for the period and the period before it, both inclusive, in Y-m-d.
	 *
	 * @param string $period Allowed period key.
	 * @param string $today  Today's date in the site time zone, Y-m-d.
	 * @return array{current: string[], previous: string[], labels: string[]} `labels` lists every day of the current range.
	 */
	public static function windows( string $period, string $today ): array {
		$period = self::normalize_period( $period );
		$days   = self::PERIODS[ $period ];
		$base   = strtotime( $today );

		$current_start  = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', $base ) );
		$previous_end   = gmdate( 'Y-m-d', strtotime( '-' . $days . ' days', $base ) );
		$previous_start = gmdate( 'Y-m-d', strtotime( '-' . ( 2 * $days - 1 ) . ' days', $base ) );

		$labels = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$labels[] = gmdate( 'Y-m-d', strtotime( '-' . $i . ' days', $base ) );
		}

		return array(
			'current'  => array( $current_start, $today ),
			'previous' => array( $previous_start, $previous_end ),
			'labels'   => $labels,
		);
	}

	/**
	 * Change in percent against the previous period, rounded to a whole number.
	 *
	 * @param float $current  Value in the current period.
	 * @param float $previous Value in the previous period.
	 * @return int|null Null when the previous period is zero, because a percentage is not meaningful then.
	 */
	public static function percent_change( float $current, float $previous ): ?int {
		if ( abs( $previous ) < 0.00001 ) {
			return null;
		}

		return (int) round( ( ( $current - $previous ) / $previous ) * 100 );
	}

	/**
	 * SVG `points` attribute for a line chart. The y axis starts at zero, so the line never exaggerates a change.
	 *
	 * @param float[] $values Values in order, one per day.
	 * @param int     $width  Width of the drawing area.
	 * @param int     $height Height of the drawing area.
	 * @return string For example "0,80 10,40 20,60". Empty when there are no values.
	 */
	public static function chart_points( array $values, int $width, int $height ): string {
		$count = count( $values );
		if ( 0 === $count ) {
			return '';
		}

		$max = max( array_map( 'floatval', $values ) );
		$max = $max > 0 ? $max : 1.0;
		$pts = array();

		foreach ( array_values( $values ) as $index => $value ) {
			$x = $count > 1 ? $index * $width / ( $count - 1 ) : $width / 2;
			$y = $height - ( (float) $value / $max ) * $height;
			$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}

		return implode( ' ', $pts );
	}

	/**
	 * Build the widget data for a period. Results are cached for CACHE_TTL seconds.
	 *
	 * @param string      $period           Allowed period key.
	 * @param string      $default_currency Default Currency code, used for donations with no currency.
	 * @param string|null $today            Today's date (Y-m-d). Defaults to the site date.
	 * @return array See assemble().
	 */
	public static function build( string $period, string $default_currency, ?string $today = null ): array {
		$period   = self::normalize_period( $period );
		$currency = strtoupper( trim( $default_currency ) );
		$currency = '' === $currency ? 'USD' : $currency;
		$today    = $today ?? current_time( 'Y-m-d' );

		$key    = 'giftflow_home_stats_' . md5( implode( '|', array( $period, $currency, $today ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$windows = self::windows( $period, $today );
		$current = self::query_window( $windows['current'][0], $windows['current'][1], $currency );
		$prior   = self::query_window( $windows['previous'][0], $windows['previous'][1], $currency );
		$data    = self::assemble( $period, $windows['labels'], $current, $prior );

		set_transient( $key, $data, self::CACHE_TTL );

		return $data;
	}

	/**
	 * Combine the two query results into the shape the widget renders.
	 *
	 * @param string $period  Allowed period key.
	 * @param string[] $labels Days of the current range, in order.
	 * @param array  $current Result of query_window() for the current range.
	 * @param array  $prior   Result of query_window() for the previous range.
	 * @return array {
	 *     @type string   $period      Period key.
	 *     @type string[] $labels      Days of the current range.
	 *     @type array    $currencies  Per currency (most donations first): total, count, prev_total, prev_count, daily.
	 *     @type int      $count       Completed donations in the current range, all currencies.
	 *     @type int      $prev_count  Completed donations in the previous range, all currencies.
	 *     @type int      $donors      Distinct donors in the current range.
	 *     @type int      $prev_donors Distinct donors in the previous range.
	 *     @type int      $updated     Unix time the numbers were computed.
	 * }
	 */
	public static function assemble( string $period, array $labels, array $current, array $prior ): array {
		$currencies = array();
		$count      = 0;
		$prev_count = 0;

		foreach ( $current['by_currency'] ?? array() as $code => $entry ) {
			$before   = $prior['by_currency'][ $code ] ?? array(
				'total' => 0.0,
				'count' => 0,
			);
			$decimals = self::exponent( (string) $code );
			$daily    = array();

			foreach ( $labels as $day ) {
				$daily[] = round( (float) ( $entry['daily'][ $day ] ?? 0.0 ), $decimals );
			}

			$currencies[ $code ] = array(
				'total'      => round( (float) $entry['total'], $decimals ),
				'count'      => (int) $entry['count'],
				'prev_total' => round( (float) $before['total'], $decimals ),
				'prev_count' => (int) $before['count'],
				'daily'      => $daily,
			);

			$count += (int) $entry['count'];
		}

		foreach ( $prior['by_currency'] ?? array() as $entry ) {
			$prev_count += (int) $entry['count'];
		}

		uksort(
			$currencies,
			static function ( $a, $b ) use ( $currencies ) {
				return array( $currencies[ $b ]['count'], $a ) <=> array( $currencies[ $a ]['count'], $b );
			}
		);

		return array(
			'period'     => $period,
			'labels'     => array_values( $labels ),
			'currencies' => $currencies,
			'count'      => $count,
			'prev_count' => $prev_count,
			'donors'     => (int) ( $current['donors'] ?? 0 ),
			'prev_donors' => (int) ( $prior['donors'] ?? 0 ),
			'updated'    => time(),
		);
	}

	/**
	 * Read completed donations between two dates, grouped by day and currency, plus the distinct donor count.
	 *
	 * @param string $start            First day, Y-m-d (inclusive).
	 * @param string $end              Last day, Y-m-d (inclusive).
	 * @param string $default_currency Currency for donations with no currency meta.
	 * @return array {
	 *     @type array<string, array{total: float, count: int, daily: array<string, float>}> $by_currency
	 *     @type int $donors Distinct donors. Each donation without a donor counts as one donor.
	 * }
	 */
	public static function query_window( string $start, string $end, string $default_currency ): array {
		global $wpdb;

		$from = $start . ' 00:00:00';
		$to   = $end . ' 23:59:59';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Aggregates over postmeta, which has no API for this.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(p.post_date) AS day,
					COALESCE(NULLIF(UPPER(TRIM(dcur.meta_value)), ''), NULLIF(UPPER(TRIM(ccur.meta_value)), ''), %s) AS currency,
					COUNT(*) AS donations,
					SUM(CAST(amount_pm.meta_value AS DECIMAL(20,4))) AS total
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} status_pm ON status_pm.post_id = p.ID
					AND status_pm.meta_key = %s AND status_pm.meta_value = %s
				LEFT JOIN {$wpdb->postmeta} amount_pm ON amount_pm.post_id = p.ID AND amount_pm.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} dcur ON dcur.post_id = p.ID AND dcur.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} campaign_pm ON campaign_pm.post_id = p.ID AND campaign_pm.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} ccur ON ccur.post_id = campaign_pm.meta_value AND ccur.meta_key = %s
				WHERE p.post_type = %s AND p.post_status = %s
				AND p.post_date BETWEEN %s AND %s
				GROUP BY day, currency",
				$default_currency,
				'_status',
				'completed',
				'_amount',
				'_giftflow_payment_currency',
				'_campaign_id',
				'_giftflow_campaign_currency',
				'donation',
				'publish',
				$from,
				$to
			),
			ARRAY_A
		);

		$donors = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT CASE WHEN CAST(donor_pm.meta_value AS UNSIGNED) > 0 THEN CAST(donor_pm.meta_value AS UNSIGNED) END) AS known_donors,
					SUM(CASE WHEN CAST(donor_pm.meta_value AS UNSIGNED) > 0 THEN 0 ELSE 1 END) AS anonymous_donations
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} status_pm ON status_pm.post_id = p.ID
					AND status_pm.meta_key = %s AND status_pm.meta_value = %s
				LEFT JOIN {$wpdb->postmeta} donor_pm ON donor_pm.post_id = p.ID AND donor_pm.meta_key = %s
				WHERE p.post_type = %s AND p.post_status = %s
				AND p.post_date BETWEEN %s AND %s",
				'_status',
				'completed',
				'_donor_id',
				'donation',
				'publish',
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_currency = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$code = strtoupper( trim( (string) ( $row['currency'] ?? '' ) ) );
			$code = '' === $code ? strtoupper( $default_currency ) : $code;
			$day  = substr( (string) ( $row['day'] ?? '' ), 0, 10 );

			if ( ! isset( $by_currency[ $code ] ) ) {
				$by_currency[ $code ] = array(
					'total' => 0.0,
					'count' => 0,
					'daily' => array(),
				);
			}

			$amount                                 = (float) ( $row['total'] ?? 0 );
			$by_currency[ $code ]['total']         += $amount;
			$by_currency[ $code ]['count']         += (int) ( $row['donations'] ?? 0 );
			$by_currency[ $code ]['daily'][ $day ] = ( $by_currency[ $code ]['daily'][ $day ] ?? 0.0 ) + $amount;
		}

		$donors_count = is_array( $donors )
			? (int) ( $donors['known_donors'] ?? 0 ) + (int) ( $donors['anonymous_donations'] ?? 0 )
			: 0;

		return array(
			'by_currency' => $by_currency,
			'donors'      => $donors_count,
		);
	}

	/**
	 * Decimal places for a currency, from the checkout money rules when they are loaded.
	 *
	 * @param string $code Currency code.
	 * @return int
	 */
	public static function exponent( string $code ): int {
		if ( ! class_exists( '\GiftFlow\Services\CheckoutMoney' ) ) {
			return 2;
		}

		$exponent = \GiftFlow\Services\CheckoutMoney::exponent( $code );

		return is_int( $exponent ) ? $exponent : 2;
	}
}
