<?php
/**
 * One currency rule: ISO 4217 exponents, minor-unit helpers, the admin list and the gateway currency filter.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Frontend\Donation_Form_V2_Validator;
use GiftFlow\Gateways\Gateway_API;
use GiftFlow\Gateways\PayPal_Gateway;
use GiftFlow\Gateways\Stripe_Gateway;
use GiftFlow\Services\CheckoutMoney;
use GiftFlow\Services\CurrencyService;
use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/includes/core/class-base.php';
require_once $giftflow_root . '/includes/core/class-logger.php';
require_once $giftflow_root . '/includes/gateways/class-gateway-api.php';
require_once $giftflow_root . '/includes/gateways/class-gateway-base.php';
require_once $giftflow_root . '/includes/gateways/class-stripe.php';
require_once $giftflow_root . '/includes/gateways/class-paypal.php';
require_once $giftflow_root . '/includes/frontend/class-donation-form-v2-validator.php';

/**
 * Covers CheckoutMoney, Gateway_API::supports_currency() and the gateway minor-unit overrides.
 */
final class CurrencyRuleTest extends TestCase {

	/**
	 * Codes removed from the admin list: not in ISO 4217 List One (published 2026-09-17).
	 *
	 * @var string[]
	 */
	const REMOVED = array( 'BOP', 'BGN', 'HRK', 'EEK', 'GHC', 'GGP', 'IMP', 'JEP', 'LVL', 'LTL', 'ANG', 'TVD', 'VEF', 'ZWD' );

	/**
	 * Default currency USD and no filter callbacks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_hooks']                = array();
		\GiftFlow_Test_Option_Store::$options = array( 'giftflow_general_options' => array( 'currency' => 'USD' ) );
	}

	/**
	 * Reset shared state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_hooks']                = array();
		\GiftFlow_Test_Option_Store::$options = array();
		parent::tearDown();
	}

	/**
	 * Exponents for zero, two and three-decimal currencies.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public function exponentProvider(): array {
		return array(
			'JPY 0'  => array( 'JPY', 0 ),
			'KRW 0'  => array( 'KRW', 0 ),
			'VND 0'  => array( 'VND', 0 ),
			'USD 2'  => array( 'USD', 2 ),
			'INR 2'  => array( 'INR', 2 ),
			'KWD 3'  => array( 'KWD', 3 ),
			'OMR 3'  => array( 'OMR', 3 ),
			'lower'  => array( 'eur', 2 ),
		);
	}

	/**
	 * Each currency has its ISO 4217 exponent.
	 *
	 * @dataProvider exponentProvider
	 *
	 * @param string $code     Currency code.
	 * @param int    $exponent Expected decimals.
	 * @return void
	 */
	public function testExponent( string $code, int $exponent ): void {
		$this->assertSame( $exponent, CheckoutMoney::exponent( $code ) );
	}

	/**
	 * Unknown and withdrawn codes are errors, never two decimals.
	 *
	 * @return void
	 */
	public function testInvalidCodeIsAnError(): void {
		foreach ( array( 'XYZ', '', 'HRK', 'US' ) as $code ) {
			$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::exponent( $code ), $code );
			$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::to_minor( '10', $code ), $code );
			$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::from_minor( 1000, $code ), $code );
		}

		$this->assertSame( 'giftflow_unknown_currency', CheckoutMoney::to_minor( '10', 'XYZ' )->get_error_code() );
	}

	/**
	 * Major to minor units follow the exponent, with string arithmetic.
	 *
	 * @return array<string, array{0: mixed, 1: string, 2: int}>
	 */
	public function toMinorProvider(): array {
		return array(
			'USD string'         => array( '25', 'USD', 2500 ),
			'USD cents'          => array( '19.99', 'USD', 1999 ),
			'USD float'          => array( 19.99, 'USD', 1999 ),
			'USD half rounds up' => array( '0.105', 'USD', 11 ),
			'EUR one decimal'    => array( '60.5', 'EUR', 6050 ),
			'INR int'            => array( 500, 'INR', 50000 ),
			'JPY'                => array( '1000', 'JPY', 1000 ),
			'JPY rounds'         => array( '1000.5', 'JPY', 1001 ),
			'KWD'                => array( '1.234', 'KWD', 1234 ),
			'KWD pads'           => array( '1.2', 'KWD', 1200 ),
			'negative'           => array( '-5.5', 'USD', -550 ),
		);
	}

	/**
	 * Converts major units to minor units.
	 *
	 * @dataProvider toMinorProvider
	 *
	 * @param mixed  $amount   Amount.
	 * @param string $code     Currency.
	 * @param int    $expected Minor units.
	 * @return void
	 */
	public function testToMinor( $amount, string $code, int $expected ): void {
		$this->assertSame( $expected, CheckoutMoney::to_minor( $amount, $code ) );
	}

	/**
	 * Two-decimal currencies give the same result as the old `round( $amount * 100 )`.
	 *
	 * @return void
	 */
	public function testToMinorMatchesOldMathForTwoDecimalCurrencies(): void {
		foreach ( array( 'USD', 'EUR', 'INR' ) as $code ) {
			foreach ( array( '1', '5', '9.99', '10', '19.99', '25.50', '33.33', '100', '0.01', '1234.56', '99999.99' ) as $amount ) {
				$this->assertSame( (int) round( (float) $amount * 100 ), CheckoutMoney::to_minor( $amount, $code ), $code . ' ' . $amount );
				$this->assertSame( (int) round( (float) $amount * 100 ), CheckoutMoney::to_minor( (float) $amount, $code ), $code . ' float ' . $amount );
			}
		}
	}

	/**
	 * Malformed amounts are errors.
	 *
	 * @return void
	 */
	public function testToMinorRejectsMalformedAmounts(): void {
		foreach ( array( 'abc', '1,000', '1e3', '', '1.2.3', null, array() ) as $amount ) {
			$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::to_minor( $amount, 'USD' ) );
		}
	}

	/**
	 * Minor units back to a decimal string.
	 *
	 * @return void
	 */
	public function testFromMinor(): void {
		$this->assertSame( '25.50', CheckoutMoney::from_minor( 2550, 'USD' ) );
		$this->assertSame( '0.05', CheckoutMoney::from_minor( 5, 'USD' ) );
		$this->assertSame( '-0.07', CheckoutMoney::from_minor( -7, 'USD' ) );
		$this->assertSame( '1000', CheckoutMoney::from_minor( 1000, 'JPY' ) );
		$this->assertSame( '1.234', CheckoutMoney::from_minor( 1234, 'KWD' ) );
		$this->assertSame( '0.005', CheckoutMoney::from_minor( '5', 'KWD' ) );
		$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::from_minor( 1.5, 'USD' ) );
	}

	/**
	 * The supported list is exactly the admin list, and every admin code is an ISO 4217 code.
	 *
	 * @return void
	 */
	public function testAdminListEqualsSupportedCurrencies(): void {
		$admin = array_map( 'strtoupper', array_column( giftflow_get_common_currency(), 'code' ) );

		$this->assertSame( $admin, CheckoutMoney::supported_currencies() );
		$this->assertSame( count( $admin ), count( array_unique( $admin ) ), 'No duplicate codes in the admin list.' );

		foreach ( $admin as $code ) {
			$this->assertTrue( CheckoutMoney::is_supported_currency( $code ), $code );
			$this->assertIsInt( CheckoutMoney::exponent( $code ), $code );
		}

		foreach ( self::REMOVED as $code ) {
			$this->assertNotContains( $code, $admin, $code );
			$this->assertFalse( CheckoutMoney::is_supported_currency( $code ), $code );
		}
	}

	/**
	 * A code added through giftflow_common_currencies is supported only when it is an ISO 4217 code.
	 *
	 * @return void
	 */
	public function testFilteredAdminListIsLimitedToIso(): void {
		add_filter(
			'giftflow_common_currencies',
			static function ( $currencies ) {
				$currencies[] = array( 'code' => 'KWD' );
				$currencies[] = array( 'code' => 'ABC' );
				return $currencies;
			}
		);

		$this->assertTrue( CheckoutMoney::is_supported_currency( 'KWD' ) );
		$this->assertFalse( CheckoutMoney::is_supported_currency( 'ABC' ) );
	}

	/**
	 * Strict parsing allows as many decimals as the currency has.
	 *
	 * @return void
	 */
	public function testParseFollowsExponent(): void {
		$this->assertSame( 6050, CheckoutMoney::parse( '60.5', 'USD' ) );
		$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::parse( '60.555', 'USD' ) );
		$this->assertSame( 1000, CheckoutMoney::parse( '1000', 'JPY' ) );
		$this->assertSame( 1000, CheckoutMoney::parse( '1000.00', 'JPY' ) );
		$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::parse( '1000.5', 'JPY' ) );
		$this->assertSame( 1234, CheckoutMoney::parse( '1.234', 'OMR' ) );
		$this->assertSame( '60.50', CheckoutMoney::format( 6050, 'USD' ) );
		$this->assertSame( '1000', CheckoutMoney::format( 1000, 'JPY' ) );
	}

	/**
	 * Only the Default Currency is accepted for P2P, rewards and checkout extensions.
	 *
	 * @return void
	 */
	public function testRequireDefaultCurrency(): void {
		$this->assertSame( 'USD', CheckoutMoney::default_currency() );
		$this->assertTrue( CheckoutMoney::require_default_currency( 'usd' ) );

		$error = CheckoutMoney::require_default_currency( 'EUR' );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'giftflow_currency_not_default', $error->get_error_code() );
		$this->assertStringContainsString( 'USD', $error->get_error_message() );
		$this->assertStringContainsString( 'EUR', $error->get_error_message() );
		$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::require_default_currency( '' ) );

		\GiftFlow_Test_Option_Store::$options['giftflow_general_options']['currency'] = 'INR';
		$this->assertTrue( CheckoutMoney::require_default_currency( 'INR' ) );
		$this->assertSame( 'INR', Gateway_API::gateway_currency( 'stripe' ) );
	}

	/**
	 * Gateways support every currency by default; the filter turns one off with a donor message.
	 *
	 * @return void
	 */
	public function testGatewaySupportsCurrencyFilter(): void {
		$this->assertTrue( Gateway_API::supports_currency( 'stripe' ) );

		add_filter(
			'giftflow_gateway_supports_currency',
			static function ( $supported, $gateway_id, $currency ) {
				return 'razorpay' === $gateway_id ? 'INR' === $currency : $supported;
			},
			10,
			3
		);

		$this->assertFalse( Gateway_API::supports_currency( 'razorpay' ) );
		$this->assertTrue( Gateway_API::supports_currency( 'razorpay', 'inr' ) );
		$this->assertTrue( Gateway_API::supports_currency( 'stripe' ) );
		$this->assertSame( 'This payment method does not support USD.', Gateway_API::unsupported_currency_message() );
		$this->assertSame( 'This payment method does not support JPY.', Gateway_API::unsupported_currency_message( 'jpy' ) );
	}

	/**
	 * The validator rejects a gateway that cannot take the currency, and decimals beyond the exponent.
	 *
	 * @return void
	 */
	public function testValidatorCurrencyRules(): void {
		$data    = array(
			'donation_amount' => '1000',
			'donation_type'   => 'one-time',
			'donor_name'      => 'Jane Doe',
			'donor_email'     => 'jane@example.org',
			'payment_method'  => 'razorpay',
			'campaign_id'     => 1,
		);
		$context = array(
			'campaign_publish'              => true,
			'campaign_status'               => 'active',
			'one_time'                      => true,
			'allow_custom'                  => true,
			'min_amount'                    => 1,
			'enabled_gateways'              => array( 'razorpay' ),
			'currency_exponent'             => 0,
			'currency_unsupported_gateways' => array( 'razorpay' ),
		);

		$result = Donation_Form_V2_Validator::validate( $data, $context );
		$this->assertSame( 'gateway_currency', $result['errors']['payment_method'] );
		$this->assertArrayNotHasKey( 'donation_amount', $result['errors'] );

		$data['donation_amount'] = '1000.50';
		$this->assertSame( 'amount_format', Donation_Form_V2_Validator::validate( $data, $context )['errors']['donation_amount'] );

		$context['currency_exponent'] = 3;
		$data['donation_amount']      = '1.234';
		$this->assertArrayNotHasKey( 'donation_amount', Donation_Form_V2_Validator::validate( $data, $context )['errors'] );
	}

	/**
	 * Provider rules on top of ISO: Stripe takes ISK and UGX x100; PayPal takes HUF and TWD in whole units.
	 *
	 * @return void
	 */
	public function testGatewayMinorUnitOverrides(): void {
		$this->assertSame( 1999, Stripe_Gateway::stripe_amount( '19.99', 'USD' ) );
		$this->assertSame( 1000, Stripe_Gateway::stripe_amount( '1000', 'JPY' ) );
		$this->assertSame( 1234, Stripe_Gateway::stripe_amount( '1.234', 'KWD' ) );
		$this->assertSame( 500, Stripe_Gateway::stripe_amount( '5', 'ISK' ) );
		$this->assertSame( 500, Stripe_Gateway::stripe_amount( '5', 'UGX' ) );

		$this->assertSame( '25.50', PayPal_Gateway::paypal_amount_value( 2550, 'USD' ) );
		$this->assertSame( '1000', PayPal_Gateway::paypal_amount_value( 1000, 'JPY' ) );
		$this->assertSame( '1000', PayPal_Gateway::paypal_amount_value( 100000, 'HUF' ) );
		$this->assertInstanceOf( \WP_Error::class, PayPal_Gateway::paypal_amount_value( 100050, 'TWD' ) );
	}

	/**
	 * CurrencyService formats and converts with the exponent and keeps two-decimal results.
	 *
	 * @return void
	 */
	public function testCurrencyServiceConversions(): void {
		$service = ( new \ReflectionClass( CurrencyService::class ) )->newInstanceWithoutConstructor();

		$this->assertSame( 2500, $service->to_cents( 25.0, 'USD' ) );
		$this->assertSame( 2500, $service->to_cents( 25.0 ) );
		$this->assertSame( 1000, $service->to_cents( 1000.0, 'JPY' ) );
		$this->assertSame( 25.5, $service->to_float( 2550, 'USD' ) );
		$this->assertSame( 1000.0, $service->to_float( 1000, 'JPY' ) );
		$this->assertSame( 1.234, $service->to_float( 1234, 'KWD' ) );
	}

	/**
	 * An unknown code is never converted with two decimals: 0 is returned and a warning is logged.
	 *
	 * @return void
	 */
	public function testCurrencyServiceUnknownCodeReturnsZeroAndLogs(): void {
		$previous_wpdb   = $GLOBALS['wpdb'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- unit test double for $wpdb.
		$GLOBALS['wpdb'] = new class() {
			/**
			 * Table prefix.
			 *
			 * @var string
			 */
			public $prefix = 'wp_';

			/**
			 * Last insert id.
			 *
			 * @var int
			 */
			public $insert_id = 0;

			/**
			 * Rows written by insert().
			 *
			 * @var array<int, array{table: string, data: array}>
			 */
			public $rows = array();

			/**
			 * Record an insert.
			 *
			 * @param string $table  Table.
			 * @param array  $data   Row.
			 * @param array  $format Formats.
			 * @return int
			 */
			public function insert( $table, $data, $format = array() ) {
				$this->rows[]    = array(
					'table' => $table,
					'data'  => $data,
				);
				$this->insert_id = count( $this->rows );
				return 1;
			}
		};

		try {
			$service = ( new \ReflectionClass( CurrencyService::class ) )->newInstanceWithoutConstructor();

			$this->assertSame( 0, $service->to_cents( 25.0, 'XYZ' ) );
			$this->assertSame( 0.0, $service->to_float( 2500, 'HRK' ) );

			$rows = $GLOBALS['wpdb']->rows;
			$this->assertCount( 2, $rows );
			$this->assertSame( 'wp_giftflow_logs', $rows[0]['table'] );
			$this->assertSame( 'warning', $rows[0]['data']['level'] );
			$this->assertSame( 'currency', $rows[0]['data']['category'] );
			$this->assertSame( 'currency.to_cents_unknown_code', $rows[0]['data']['event'] );
			$this->assertStringContainsString( '"currency":"XYZ"', (string) $rows[0]['data']['context'] );
			$this->assertStringContainsString( 'giftflow_unknown_currency', (string) $rows[0]['data']['context'] );
			$this->assertSame( 'currency.to_float_unknown_code', $rows[1]['data']['event'] );

			// The site's Default Currency is used when no code is given; a valid one converts and logs nothing.
			$this->assertSame( 2500, $service->to_cents( 25.0 ) );
			$this->assertCount( 2, $GLOBALS['wpdb']->rows );
		} finally {
			$GLOBALS['wpdb'] = $previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the test double.
		}
	}
}
