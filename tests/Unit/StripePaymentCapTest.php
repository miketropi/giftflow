<?php
/**
 * Stripe recurring payment cap tests.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Stripe\StripeWebhookDispatcher;
use GiftFlow\Tests\Support\UnitTestCase;

/**
 * N is the total number of charges, including the first (parent) payment, as on PayPal.
 */
class StripePaymentCapTest extends UnitTestCase {

	/**
	 * Ongoing donations never reach a cap.
	 *
	 * @return void
	 */
	public function test_zero_means_ongoing(): void {
		$this->assertFalse( StripeWebhookDispatcher::payment_cap_reached( 0, 0 ) );
		$this->assertFalse( StripeWebhookDispatcher::payment_cap_reached( 50, 0 ) );
	}

	/**
	 * With N = 1 the first payment alone reaches the cap.
	 *
	 * @return void
	 */
	public function test_single_payment_stops_after_the_first_charge(): void {
		$this->assertTrue( StripeWebhookDispatcher::payment_cap_reached( 0, 1 ) );
	}

	/**
	 * With N = 3 the cap is reached on the third total charge (first plus two renewals), not the fourth.
	 *
	 * @return void
	 */
	public function test_total_charges_equal_n(): void {
		$this->assertFalse( StripeWebhookDispatcher::payment_cap_reached( 0, 3 ) ); // Charge 1 recorded.
		$this->assertFalse( StripeWebhookDispatcher::payment_cap_reached( 1, 3 ) ); // Charge 2 recorded.
		$this->assertTrue( StripeWebhookDispatcher::payment_cap_reached( 2, 3 ) );  // Charge 3 recorded: cancel now.
	}
}
