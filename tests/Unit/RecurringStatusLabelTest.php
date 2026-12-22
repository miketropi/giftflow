<?php
/**
 * Recurring status labels shown on the donor's My Donations list.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;

// Helper functions live in includes/common.php, which the plugin loads manually.
require_once dirname( __DIR__, 2 ) . '/includes/common.php';

/**
 * Covers giftflow_get_recurring_status_label() and the giftflow_recurring_status_labels filter.
 */
final class RecurringStatusLabelTest extends TestCase {

	/**
	 * Start every test with no filter callbacks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_hooks'] = array();
	}

	/**
	 * Remove filter callbacks added by a test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_hooks'] = array();
		parent::tearDown();
	}

	/**
	 * Known values and their labels.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function knownStatusProvider(): array {
		return array(
			'pending'   => array( 'pending', 'Pending' ),
			'active'    => array( 'active', 'Active' ),
			'past_due'  => array( 'past_due', 'Past due' ),
			'unpaid'    => array( 'unpaid', 'Unpaid' ),
			'suspended' => array( 'suspended', 'Suspended' ),
			'cancelled' => array( 'cancelled', 'Cancelled' ),
			'expired'   => array( 'expired', 'Expired' ),
			'completed' => array( 'completed', 'Completed' ),
		);
	}

	/**
	 * Each known value has a readable label.
	 *
	 * @dataProvider knownStatusProvider
	 *
	 * @param string $status Stored value.
	 * @param string $label  Expected label.
	 * @return void
	 */
	public function testKnownStatusLabel( string $status, string $label ): void {
		$this->assertSame( $label, giftflow_get_recurring_status_label( $status ) );
	}

	/**
	 * An unknown value keeps the old output: raw value, first letter capitalised.
	 *
	 * @return void
	 */
	public function testUnknownStatusFallsBackToCapitalisedValue(): void {
		$this->assertSame( 'Halted', giftflow_get_recurring_status_label( 'halted' ) );
		$this->assertSame( 'On_hold', giftflow_get_recurring_status_label( 'on_hold' ) );
	}

	/**
	 * The filter can replace a label and add a new value.
	 *
	 * @return void
	 */
	public function testFilterReplacesAndAddsLabels(): void {
		add_filter(
			'giftflow_recurring_status_labels',
			static function ( $labels ) {
				$labels['past_due'] = 'Payment overdue';
				$labels['halted']   = 'Halted by gateway';
				return $labels;
			}
		);

		$this->assertSame( 'Payment overdue', giftflow_get_recurring_status_label( 'past_due' ) );
		$this->assertSame( 'Halted by gateway', giftflow_get_recurring_status_label( 'halted' ) );
		$this->assertSame( 'Active', giftflow_get_recurring_status_label( 'active' ) );
	}
}
