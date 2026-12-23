<?php
/**
 * Legacy sum helpers respect the campaign currency: the campaign raised amount and the top donors.
 *
 * The SQL runs against an in-memory SQLite copy of the posts and postmeta tables, so the query itself is tested.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Tests\Support\SqliteWpdbTestCase;

/**
 * Covers giftflow_get_campaign_raised_amount() and giftflow_get_top_donors().
 */
final class LegacySumCurrencyTest extends SqliteWpdbTestCase {

	/**
	 * A mixed-currency campaign counts only donations in its own currency; rows without currency meta count.
	 *
	 * @return void
	 */
	public function testRaisedAmountCountsOnlyTheCampaignCurrency(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'INR' ) );
		$this->donation( 11, 10, '500', 'INR' );
		$this->donation( 12, 10, '100', null );
		$this->donation( 13, 10, '50.25', '' );
		$this->donation( 14, 10, '1000', 'USD' );
		$this->donation( 15, 10, '20', 'usd' );
		$this->donation( 16, 10, '7', 'inr' );
		$this->donation( 17, 10, '999', 'INR', 'pending' );
		$this->donation( 18, 99, '300', 'INR' );

		$this->assertSame( 657.25, giftflow_get_campaign_raised_amount( 10 ) );
		$this->assertCount( 1, $GLOBALS['wpdb']->queries );
	}

	/**
	 * A single-currency campaign keeps the same total as before.
	 *
	 * @return void
	 */
	public function testRaisedAmountSingleCurrencyUnchanged(): void {
		$this->post( 20, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->donation( 21, 20, '200', 'USD' );
		$this->donation( 22, 20, '85', null );

		$this->assertSame( 285.0, giftflow_get_campaign_raised_amount( 20 ) );
	}

	/**
	 * No donation, or no campaign: 0.0, and the filter still runs.
	 *
	 * @return void
	 */
	public function testRaisedAmountEmptyAndFilter(): void {
		$this->post( 30, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->assertSame( 0.0, giftflow_get_campaign_raised_amount( 30 ) );
		$this->assertSame( 0.0, giftflow_get_campaign_raised_amount( 0 ) );

		add_filter(
			'giftflow_campaign_raised_amount',
			static function ( $total, $campaign_id ) {
				return 30 === $campaign_id ? $total + 1 : $total;
			},
			10,
			2
		);
		$this->assertSame( 1.0, giftflow_get_campaign_raised_amount( 30 ) );
	}

	/**
	 * Top donors: one row per donor and currency, never a sum across currencies.
	 *
	 * @return void
	 */
	public function testTopDonorsGroupByDonorAndCurrency(): void {
		$this->post( 40, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->post( 41, 'campaign', array( '_giftflow_campaign_currency' => 'INR' ) );
		$this->post( 42, 'campaign', array() );
		$this->post( 50, 'donor', array( '_email' => 'jane@example.org' ) );

		$this->donation( 61, 40, '100', 'USD', 'completed', 50 );
		$this->donation( 62, 40, '30', null, 'completed', 50 );
		$this->donation( 63, 41, '900', 'INR', 'completed', 50 );
		$this->donation( 64, 42, '5', null, 'completed', 50 );

		$rows = giftflow_get_top_donors();
		$map  = array();

		foreach ( $rows as $row ) {
			$this->assertSame( 'jane@example.org', $row['name'] );
			$map[ $row['currency'] ] = (float) $row['amount'];
		}

		// Campaign 42 has no currency meta, so its donation counts in the Default Currency (INR).
		$this->assertCount( 2, $rows );
		ksort( $map );
		$this->assertSame(
			array(
				'INR' => 905.0,
				'USD' => 130.0,
			),
			$map
		);
	}
}
