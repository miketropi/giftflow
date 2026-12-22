<?php
/**
 * Gateway API contract tests.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Gateways\Gateway_API;
use PHPUnit\Framework\TestCase;

// Files under includes/ are loaded manually by the plugin, not by the PSR-4 autoloader.
require_once dirname( __DIR__, 2 ) . '/includes/gateways/class-gateway-api.php';

/**
 * Covers the pure parts of the Gateway API: requirement matching and currency filter names.
 */
final class GatewayApiTest extends TestCase {

	/**
	 * A requirement above the installed version is reported; one at or below it is not.
	 *
	 * @return void
	 */
	public function testFindIncompatibleReportsOnlyUnmetRequirements(): void {
		$requirements = array(
			'giftflow-pro' => array(
				'name' => 'GiftFlow Pro',
				'min'  => 2,
			),
			'other-addon'  => array(
				'name' => 'Other add-on',
				'min'  => 1,
			),
		);

		$unmet = Gateway_API::find_incompatible( $requirements, 1 );

		$this->assertSame( array( 'giftflow-pro' ), array_keys( $unmet ) );
		$this->assertSame( 2, $unmet['giftflow-pro']['min'] );
	}

	/**
	 * Equal versions satisfy the requirement.
	 *
	 * @return void
	 */
	public function testFindIncompatibleAcceptsEqualVersion(): void {
		$requirements = array(
			'giftflow-pro' => array(
				'name' => 'GiftFlow Pro',
				'min'  => 1,
			),
		);

		$this->assertSame( array(), Gateway_API::find_incompatible( $requirements, 1 ) );
	}

	/**
	 * With no requirements, nothing is reported.
	 *
	 * @return void
	 */
	public function testFindIncompatibleWithNoRequirementsIsEmpty(): void {
		$this->assertSame( array(), Gateway_API::find_incompatible( array(), 1 ) );
	}

	/**
	 * Currency filters keep the names that Stripe and PayPal already use.
	 *
	 * @return void
	 */
	public function testCurrencyFilterNamesMatchExistingGatewayFilters(): void {
		$this->assertSame( 'giftflow_stripe_currency', Gateway_API::currency_filter_name( 'stripe' ) );
		$this->assertSame( 'giftflow_paypal_currency', Gateway_API::currency_filter_name( 'paypal' ) );
		$this->assertSame( 'giftflow_razorpay_currency', Gateway_API::currency_filter_name( 'razorpay' ) );
	}

	/**
	 * Unsafe characters are removed from gateway IDs before they reach a hook name.
	 *
	 * @return void
	 */
	public function testCurrencyFilterNameStripsUnsafeCharacters(): void {
		$this->assertSame( 'giftflow_paypal_currency', Gateway_API::currency_filter_name( 'Pay Pal!' ) );
		$this->assertSame( '', Gateway_API::currency_filter_name( '!!!' ) );
	}
}
