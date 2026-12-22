<?php
/**
 * Preset amounts for recurring donations through preset-amount gateways (form v2).
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Frontend\Donation_Form_V2;
use PHPUnit\Framework\TestCase;

// Files under includes/ are loaded manually by the plugin, not by the PSR-4 autoloader.
require_once dirname( __DIR__, 2 ) . '/includes/core/class-base.php';
require_once dirname( __DIR__, 2 ) . '/includes/frontend/class-donation-form-v2.php';

/**
 * Covers the giftflow_donation_form_v2_preset_amount_gateways filter and the server preset check.
 */
final class DonationFormV2PresetAmountTest extends TestCase {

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
	 * Without a filter callback, only PayPal uses preset amounts.
	 *
	 * @return void
	 */
	public function testDefaultGatewayListIsPaypal(): void {
		$this->assertSame( array( 'paypal' ), Donation_Form_V2::preset_amount_gateway_ids() );
	}

	/**
	 * A filter can add a gateway; duplicates and empty IDs are dropped.
	 *
	 * @return void
	 */
	public function testFilterAddsGateway(): void {
		add_filter(
			'giftflow_donation_form_v2_preset_amount_gateways',
			static function ( $ids ) {
				return array_merge( $ids, array( 'razorpay', 'paypal', '' ) );
			}
		);

		$this->assertSame( array( 'paypal', 'razorpay' ), Donation_Form_V2::preset_amount_gateway_ids() );
	}

	/**
	 * Cases for the server check.
	 *
	 * @return array<string, array{0: array, 1: bool}>
	 */
	public function presetCheckProvider(): array {
		$recurring_paypal = array(
			'donation_type'  => 'recurring',
			'payment_method' => 'paypal',
		);

		return array(
			'recurring paypal, preset amount'     => array( $recurring_paypal + array( 'donation_amount' => '50' ), false ),
			'recurring paypal, preset with cents' => array( $recurring_paypal + array( 'donation_amount' => '25.50' ), false ),
			'recurring paypal, custom amount'     => array( $recurring_paypal + array( 'donation_amount' => '42' ), true ),
			'one-time paypal, custom amount'      => array(
				array(
					'donation_type'   => 'one-time',
					'payment_method'  => 'paypal',
					'donation_amount' => '42',
				),
				false,
			),
			'recurring stripe, custom amount'     => array(
				array(
					'donation_type'   => 'recurring',
					'payment_method'  => 'stripe',
					'donation_amount' => '42',
				),
				false,
			),
		);
	}

	/**
	 * Only a recurring donation through a listed gateway with a non-preset amount is refused.
	 *
	 * @dataProvider presetCheckProvider
	 *
	 * @param array $fields   Submission fields.
	 * @param bool  $expected Whether the amount breaks the rule.
	 * @return void
	 */
	public function testRecurringAmountNotPreset( array $fields, bool $expected ): void {
		$presets = array( 25.5, 50.0, 100.0 );

		$this->assertSame( $expected, Donation_Form_V2::recurring_amount_not_preset( $fields, $presets, array( 'paypal' ) ) );
	}

	/**
	 * A campaign without presets cannot apply the rule, so nothing is refused.
	 *
	 * @return void
	 */
	public function testNoPresetsMeansNoRestriction(): void {
		$fields = array(
			'donation_type'   => 'recurring',
			'payment_method'  => 'paypal',
			'donation_amount' => '42',
		);

		$this->assertFalse( Donation_Form_V2::recurring_amount_not_preset( $fields, array(), array( 'paypal' ) ) );
	}
}
