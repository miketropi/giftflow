<?php
/**
 * Dashboard widget statistics: periods, ranges, change percentages, chart points and assembly.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Dashboard\Home_Stats;
use GiftFlow\Dashboard\Home_Widget;
use PHPUnit\Framework\TestCase;

/**
 * Covers the pure parts of Home_Stats. The SQL in query_window() is checked on the dev site.
 */
final class HomeStatsTest extends TestCase {

	/**
	 * Unknown or missing periods fall back to 30 days.
	 *
	 * @return void
	 */
	public function test_normalize_period_allows_only_known_periods(): void {
		$this->assertSame( '7d', Home_Stats::normalize_period( '7d' ) );
		$this->assertSame( '90d', Home_Stats::normalize_period( '90d' ) );
		$this->assertSame( '30d', Home_Stats::normalize_period( '12m' ) );
		$this->assertSame( '30d', Home_Stats::normalize_period( '' ) );
		$this->assertSame( '30d', Home_Stats::normalize_period( null ) );
	}

	/**
	 * The current range ends today and covers the period length; the previous range is the same length before it.
	 *
	 * @return void
	 */
	public function test_windows_cover_the_period_and_the_one_before(): void {
		$w = Home_Stats::windows( '7d', '2026-12-28' );

		$this->assertSame( array( '2026-12-22', '2026-12-28' ), $w['current'] );
		$this->assertSame( array( '2026-12-15', '2026-12-21' ), $w['previous'] );
		$this->assertCount( 7, $w['labels'] );
		$this->assertSame( '2026-12-22', $w['labels'][0] );
		$this->assertSame( '2026-12-28', $w['labels'][6] );
	}

	/**
	 * A 90-day period crosses a month boundary and keeps every day in order.
	 *
	 * @return void
	 */
	public function test_windows_for_ninety_days_cross_month_boundaries(): void {
		$w = Home_Stats::windows( '90d', '2026-12-28' );

		$this->assertCount( 90, $w['labels'] );
		$this->assertSame( '2026-09-30', $w['labels'][0] );
		$this->assertSame( '2026-12-28', end( $w['labels'] ) );
		$this->assertSame( array( '2026-07-02', '2026-09-29' ), $w['previous'] );
	}

	/**
	 * A change is a rounded percentage; a zero prior period has no percentage.
	 *
	 * @return void
	 */
	public function test_percent_change(): void {
		$this->assertSame( 12, Home_Stats::percent_change( 112.0, 100.0 ) );
		$this->assertSame( -5, Home_Stats::percent_change( 95.0, 100.0 ) );
		$this->assertSame( 0, Home_Stats::percent_change( 100.0, 100.0 ) );
		$this->assertNull( Home_Stats::percent_change( 50.0, 0.0 ) );
	}

	/**
	 * Points start at the left edge, end at the right edge, and the peak sits at the top.
	 *
	 * @return void
	 */
	public function test_chart_points_scale_from_zero(): void {
		$this->assertSame( '0,100 50,50 100,0', Home_Stats::chart_points( array( 0.0, 50.0, 100.0 ), 100, 100 ) );
		$this->assertSame( '50,0', Home_Stats::chart_points( array( 5.0 ), 100, 100 ) );
		$this->assertSame( '0,100 100,100', Home_Stats::chart_points( array( 0.0, 0.0 ), 100, 100 ) );
		$this->assertSame( '', Home_Stats::chart_points( array(), 100, 100 ) );
	}

	/**
	 * Currencies stay separate, counts and prior totals are matched by code, and the donor count comes from the current range.
	 *
	 * @return void
	 */
	public function test_assemble_keeps_currencies_apart(): void {
		$labels  = array( '2026-12-27', '2026-12-28' );
		$current = array(
			'by_currency' => array(
				'INR' => array(
					'total'  => 990.0,
					'count'  => 2,
					'daily'  => array( '2026-12-28' => 990.0 ),
				),
				'USD' => array(
					'total'  => 1500.5,
					'count'  => 5,
					'daily'  => array(
						'2026-12-27' => 500.5,
						'2026-12-28' => 1000.0,
					),
				),
			),
			'donors'      => 4,
		);
		$prior   = array(
			'by_currency' => array(
				'USD' => array(
					'total' => 750.0,
					'count' => 3,
				),
			),
			'donors'      => 2,
		);

		$data = Home_Stats::assemble( '7d', $labels, $current, $prior );

		$this->assertSame( array( 'USD', 'INR' ), array_keys( $data['currencies'] ) );
		$this->assertSame( 1500.5, $data['currencies']['USD']['total'] );
		$this->assertSame( 750.0, $data['currencies']['USD']['prev_total'] );
		$this->assertSame( array( 500.5, 1000.0 ), $data['currencies']['USD']['daily'] );
		$this->assertSame( 0, $data['currencies']['INR']['prev_count'] );
		$this->assertSame( array( 0.0, 990.0 ), $data['currencies']['INR']['daily'] );
		$this->assertSame( 7, $data['count'] );
		$this->assertSame( 3, $data['prev_count'] );
		$this->assertSame( 4, $data['donors'] );
		$this->assertSame( 2, $data['prev_donors'] );
		$this->assertSame( $labels, $data['labels'] );
	}

	/**
	 * The chart summary: lowest and highest day, and the average over every day, days without donations included.
	 *
	 * @return void
	 */
	public function test_series_summary_gives_min_max_and_daily_average(): void {
		$this->assertSame(
			array(
				'min' => 0.0,
				'max' => 300.0,
				'avg' => 100.0,
			),
			Home_Widget::series_summary( array( 0.0, 300.0, 0.0, 100.0 ) )
		);

		$this->assertSame(
			array(
				'min' => 42.5,
				'max' => 42.5,
				'avg' => 42.5,
			),
			Home_Widget::series_summary( array( 42.5 ) )
		);

		$this->assertSame(
			array(
				'min' => 0.0,
				'max' => 0.0,
				'avg' => 0.0,
			),
			Home_Widget::series_summary( array() )
		);

		// Integer and string values from the series are read as numbers, and keys are ignored.
		$this->assertSame(
			array(
				'min' => 10.0,
				'max' => 30.0,
				'avg' => 20.0,
			),
			Home_Widget::series_summary(
				array(
					'2026-12-27' => 10,
					'2026-12-28' => '30',
				)
			)
		);
	}

	/**
	 * The requested currency is used only when it has donations; anything else falls back to the first one.
	 *
	 * @return void
	 */
	public function test_pick_currency_checks_the_request_against_the_data(): void {
		$codes = array( 'USD', 'INR', 'VND' );

		$this->assertSame( 'INR', Home_Widget::pick_currency( $codes, 'INR' ) );
		$this->assertSame( 'INR', Home_Widget::pick_currency( $codes, ' inr ' ) );
		$this->assertSame( 'USD', Home_Widget::pick_currency( $codes, 'EUR' ) );
		$this->assertSame( 'USD', Home_Widget::pick_currency( $codes, '' ) );
		$this->assertSame( 'USD', Home_Widget::pick_currency( $codes, '<script>' ) );
		$this->assertSame( '', Home_Widget::pick_currency( array(), 'USD' ) );
	}

	/**
	 * The y axis has three gridlines on a 1, 2, 2.5 or 5 step that reaches the peak.
	 *
	 * @return void
	 */
	public function test_nice_axis_rounds_to_a_nice_step_above_the_peak(): void {
		$cases = array(
			// Peak => array( axis top, step ).
			array( 1236.0, 1500.0, 500.0 ),
			array( 563.0, 600.0, 200.0 ),
			array( 4930.0, 6000.0, 2000.0 ),
			array( 1500.0, 1500.0, 500.0 ),
			array( 7.0, 7.5, 2.5 ),
			array( 0.4, 0.6, 0.2 ),
			array( 250000.0, 300000.0, 100000.0 ),
		);

		foreach ( $cases as $case ) {
			list( $peak, $max, $step ) = $case;
			$axis                      = Home_Widget::nice_axis( $peak );

			$this->assertEqualsWithDelta( $max, $axis['max'], 1e-9, "Axis top for peak $peak" );
			$this->assertEqualsWithDelta( $step, $axis['step'], 1e-9, "Step for peak $peak" );
			$this->assertGreaterThanOrEqual( $peak, $axis['max'] );
		}

		$this->assertSame(
			array(
				'max'  => 3.0,
				'step' => 1.0,
			),
			Home_Widget::nice_axis( 0.0 )
		);
	}

	/**
	 * Bars share the width in equal slots with the gap between them; on long periods the gap shrinks.
	 *
	 * @return void
	 */
	public function test_bar_geometry_splits_the_width_into_equal_slots(): void {
		$bars = Home_Widget::bar_geometry( 5, 500.0, 4.0 );

		$this->assertCount( 5, $bars );
		$this->assertSame(
			array(
				'x'     => 2.0,
				'width' => 96.0,
			),
			$bars[0]
		);
		$this->assertSame(
			array(
				'x'     => 402.0,
				'width' => 96.0,
			),
			$bars[4]
		);
		$this->assertEqualsWithDelta( 4.0, $bars[1]['x'] - ( $bars[0]['x'] + $bars[0]['width'] ), 1e-9 );

		// 300 bars in 500 units: each slot is about 1.67, so the gap drops to a third of it.
		$long = Home_Widget::bar_geometry( 300, 500.0, 4.0 );
		$this->assertGreaterThan( 0, $long[0]['width'] );
		$this->assertEqualsWithDelta( 500.0, $long[299]['x'] + $long[299]['width'] + ( $long[1]['x'] - $long[0]['x'] - $long[0]['width'] ) / 2, 0.02 );

		$this->assertSame( array(), Home_Widget::bar_geometry( 0, 500.0, 4.0 ) );
	}

	/**
	 * A card shows a percentage when there is a previous value, "new" when only the previous period is zero,
	 * and "none" when both are zero.
	 *
	 * @return void
	 */
	public function test_change_state_tells_percent_new_and_none_apart(): void {
		$this->assertSame(
			array(
				'kind'    => 'percent',
				'percent' => -46,
			),
			Home_Widget::change_state( 54.0, 100.0 )
		);
		$this->assertSame(
			array(
				'kind'    => 'percent',
				'percent' => 0,
			),
			Home_Widget::change_state( 10.0, 10.0 )
		);
		$this->assertSame(
			array(
				'kind'    => 'new',
				'percent' => null,
			),
			Home_Widget::change_state( 8408.0, 0.0 )
		);
		$this->assertSame(
			array(
				'kind'    => 'none',
				'percent' => null,
			),
			Home_Widget::change_state( 0.0, 0.0 )
		);
	}

	/**
	 * One caption under the cards: it explains the percentages, says once that there is no prior data,
	 * or is empty when there is nothing to explain.
	 *
	 * @return void
	 */
	public function test_change_caption_uses_the_period_and_shows_once(): void {
		$percent = array(
			'kind'    => 'percent',
			'percent' => 12,
		);
		$new     = array(
			'kind'    => 'new',
			'percent' => null,
		);
		$none    = array(
			'kind'    => 'none',
			'percent' => null,
		);

		$this->assertSame( 'Change compared with the previous 30 days.', Home_Widget::change_caption( array( $percent, $new, $none ), 30 ) );
		$this->assertSame( 'Change compared with the previous 7 days.', Home_Widget::change_caption( array( $new, $percent ), 7 ) );
		$this->assertSame( 'No prior data: no donations in the previous 90 days.', Home_Widget::change_caption( array( $new, $new, $new ), 90 ) );
		$this->assertSame( '', Home_Widget::change_caption( array( $none, $none, $none ), 30 ) );
		$this->assertSame( '', Home_Widget::change_caption( array(), 30 ) );
	}

	/**
	 * A known period from the query string wins; anything else falls back to the saved period.
	 *
	 * @return void
	 */
	public function test_pick_period_falls_back_to_the_saved_period(): void {
		$this->assertSame( '7d', Home_Widget::pick_period( '7d', '30d' ) );
		$this->assertSame( '90d', Home_Widget::pick_period( '90d', '7d' ) );
		$this->assertSame( '7d', Home_Widget::pick_period( '12m', '7d' ) );
		$this->assertSame( '90d', Home_Widget::pick_period( '', '90d' ) );
		$this->assertSame( '30d', Home_Widget::pick_period( '7D', '' ), 'Unknown request and nothing saved: the default.' );
		$this->assertSame( '30d', Home_Widget::pick_period( '<b>7d</b>', 'junk' ) );
	}
}
