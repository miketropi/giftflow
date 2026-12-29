<?php
/**
 * Dashboard chart: one series per currency and one donor series, run on SQLite.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Tests\Support\SqliteWpdbTestCase;

/**
 * Covers giftflow_get_donations_overview_stats_by_period().
 */
final class DashboardChartCurrencyTest extends SqliteWpdbTestCase {

	/**
	 * Today and yesterday, as the stats function computes them (current_time is UTC in the stubs).
	 *
	 * @param int $days_ago Days before today.
	 * @return string Y-m-d.
	 */
	private function day( int $days_ago ): string {
		return gmdate( 'Y-m-d', strtotime( "-{$days_ago} days", strtotime( gmdate( 'Y-m-d' ) ) ) );
	}

	/**
	 * The value of one currency's series on a given day.
	 *
	 * @param array  $chart Chart data.
	 * @param string $code  Currency code.
	 * @param string $day   Y-m-d.
	 * @return float
	 */
	private function amount_on( array $chart, string $code, string $day ): float {
		$index = array_search( $day, $chart['labels'], true );
		$this->assertNotFalse( $index );
		return (float) $chart['donationsByCurrency'][ $code ][ $index ];
	}

	/**
	 * One currency: one series, zeros on empty days, no summed key.
	 *
	 * @return void
	 */
	public function testOneCurrency(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->donation( 11, 10, '25', 'USD', 'completed', 50, $this->day( 0 ) . ' 09:00:00' );
		$this->donation( 12, 10, '15.5', 'USD', 'completed', 51, $this->day( 0 ) . ' 10:00:00' );
		$this->donation( 13, 10, '100', 'USD', 'pending', 52, $this->day( 0 ) . ' 11:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '7d' );

		$this->assertCount( 7, $chart['labels'] );
		$this->assertSame( array( 'USD' ), $chart['currencies'] );
		$this->assertSame( 40.5, $this->amount_on( $chart, 'USD', $this->day( 0 ) ) );
		$this->assertSame( 0.0, $this->amount_on( $chart, 'USD', $this->day( 1 ) ) );
		$this->assertSame( 2, end( $chart['donorsData'] ) );
		$this->assertArrayNotHasKey( 'donationsData', $chart );
		$this->assertSame( '$', $chart['currency_formats']['USD']['symbol'] );
		$this->assertSame( 2, $chart['currency_formats']['USD']['decimals'] );
		$this->assertCount( 1, $GLOBALS['wpdb']->queries );

		$bucket = end( $chart['buckets'] );
		$this->assertSame( $this->day( 0 ), $bucket['label'] );
		$this->assertSame( array( 'USD' => 40.5 ), $bucket['donation_amount_by_currency'] );
		$this->assertSame( 2, $bucket['donors_count'] );
	}

	/**
	 * Two currencies: two series, never summed, most donations first, zeros for each currency on empty days.
	 *
	 * @return void
	 */
	public function testTwoCurrencies(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->post( 20, 'campaign', array( '_giftflow_campaign_currency' => 'INR' ) );
		$this->donation( 11, 10, '1000', 'USD', 'completed', 50, $this->day( 2 ) . ' 09:00:00' );
		$this->donation( 21, 20, '100', 'INR', 'completed', 51, $this->day( 2 ) . ' 09:00:00' );
		$this->donation( 22, 20, '200', 'INR', 'completed', 52, $this->day( 0 ) . ' 09:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '7d' );

		$this->assertSame( array( 'INR', 'USD' ), $chart['currencies'] );
		$this->assertSame( 1000.0, $this->amount_on( $chart, 'USD', $this->day( 2 ) ) );
		$this->assertSame( 100.0, $this->amount_on( $chart, 'INR', $this->day( 2 ) ) );
		$this->assertSame( 0.0, $this->amount_on( $chart, 'USD', $this->day( 0 ) ) );
		$this->assertSame( 200.0, $this->amount_on( $chart, 'INR', $this->day( 0 ) ) );
		$this->assertSame( 0.0, $this->amount_on( $chart, 'INR', $this->day( 1 ) ) );
		$this->assertCount( 7, $chart['donationsByCurrency']['USD'] );
		$this->assertCount( 7, $chart['donationsByCurrency']['INR'] );
		$this->assertSame( '₹', $chart['currency_formats']['INR']['symbol'] );
	}

	/**
	 * A donation without currency meta counts in its campaign's currency; with neither, the Default Currency.
	 *
	 * @return void
	 */
	public function testMissingDonationCurrencyFallsBackToTheCampaign(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->post( 30, 'campaign', array() );
		$this->donation( 11, 10, '40', null, 'completed', 50, $this->day( 0 ) . ' 09:00:00' );
		$this->donation( 31, 30, '7', null, 'completed', 51, $this->day( 0 ) . ' 09:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '7d' );

		$this->assertEqualsCanonicalizing( array( 'USD', 'INR' ), $chart['currencies'] );
		$this->assertSame( 40.0, $this->amount_on( $chart, 'USD', $this->day( 0 ) ) );
		$this->assertSame( 7.0, $this->amount_on( $chart, 'INR', $this->day( 0 ) ) );
	}

	/**
	 * A donor who gave in two currencies in one bucket counts once.
	 *
	 * @return void
	 */
	public function testDonorCountedOnceAcrossCurrencies(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->post( 20, 'campaign', array( '_giftflow_campaign_currency' => 'INR' ) );
		$this->donation( 11, 10, '10', 'USD', 'completed', 50, $this->day( 0 ) . ' 09:00:00' );
		$this->donation( 21, 20, '500', 'INR', 'completed', 50, $this->day( 0 ) . ' 12:00:00' );
		$this->donation( 22, 20, '300', 'INR', 'completed', 0, $this->day( 0 ) . ' 13:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '7d' );

		$this->assertSame( 2, end( $chart['donorsData'] ) );
		$this->assertSame( 0, $chart['donorsData'][0] );
	}

	/**
	 * Monthly buckets group by month.
	 *
	 * @return void
	 */
	public function testMonthlyBuckets(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->donation( 11, 10, '10', 'USD', 'completed', 50, gmdate( 'Y-m' ) . '-01 09:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '6m' );

		$this->assertCount( 6, $chart['labels'] );
		$this->assertSame( gmdate( 'Y-m' ), end( $chart['labels'] ) );
		$this->assertSame( 10.0, end( $chart['donationsByCurrency']['USD'] ) );
	}

	/**
	 * An empty range: labels with zero donors, no currency series.
	 *
	 * @return void
	 */
	public function testEmptyRange(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->donation( 11, 10, '10', 'USD', 'completed', 50, '2020-01-01 09:00:00' );

		$chart = giftflow_get_donations_overview_stats_by_period( '30d' );

		$this->assertCount( 30, $chart['labels'] );
		$this->assertSame( array(), $chart['currencies'] );
		$this->assertSame( array(), $chart['donationsByCurrency'] );
		$this->assertSame( array_fill( 0, 30, 0 ), $chart['donorsData'] );
		$this->assertSame( array(), $chart['buckets'][0]['donation_amount_by_currency'] );
	}
}
