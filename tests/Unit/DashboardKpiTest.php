<?php
/**
 * Overview KPIs: donors who gave and campaigns ending this month, run on SQLite.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Tests\Support\SqliteWpdbTestCase;

/**
 * Covers giftflow_get_donors_who_gave_count() and giftflow_get_campaigns_ending_this_month_count().
 */
final class DashboardKpiTest extends SqliteWpdbTestCase {

	/**
	 * A donor who gave in two currencies counts once; pending donations and donations without a donor do not count.
	 *
	 * @return void
	 */
	public function testDonorsWhoGaveCountsEachDonorOnce(): void {
		$this->post( 10, 'campaign', array( '_giftflow_campaign_currency' => 'USD' ) );
		$this->post( 20, 'campaign', array( '_giftflow_campaign_currency' => 'INR' ) );

		$this->donation( 11, 10, '10', 'USD', 'completed', 50 );
		$this->donation( 21, 20, '500', 'INR', 'completed', 50 );
		$this->donation( 12, 10, '20', 'USD', 'completed', 51 );
		$this->donation( 13, 10, '30', 'USD', 'pending', 52 );
		$this->donation( 14, 10, '40', 'USD', 'completed', 0 );

		$this->assertSame( 2, giftflow_get_donors_who_gave_count() );
	}

	/**
	 * Only active published campaigns whose end date is in the current month.
	 *
	 * @return void
	 */
	public function testCampaignsEndingThisMonth(): void {
		$this_month = gmdate( 'Y-m' ) . '-15T12:00';
		$next_month = gmdate( 'Y-m', strtotime( 'first day of next month' ) ) . '-02T12:00';

		$this->post(
			30,
			'campaign',
			array(
				'_status' => 'active',
				'_end_date' => $this_month,
			)
		);
		$this->post(
			31,
			'campaign',
			array(
				'_status' => 'active',
				'_end_date' => $this_month,
			)
		);
		$this->post(
			32,
			'campaign',
			array(
				'_status' => 'active',
				'_end_date' => $next_month,
			)
		);
		$this->post(
			33,
			'campaign',
			array(
				'_status' => 'closed',
				'_end_date' => $this_month,
			)
		);
		$this->post(
			34,
			'campaign',
			array(
				'_status' => 'active',
				'_end_date' => $this_month,
			),
			'draft'
		);
		$this->post( 35, 'campaign', array( '_status' => 'active' ) );

		$this->assertSame( 2, giftflow_get_campaigns_ending_this_month_count() );
	}
}
