<?php
/**
 * Donation Form v2 validator tests.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Frontend\Donation_Form_V2_Validator;
use GiftFlow\Tests\Support\UnitTestCase;

// Plugin files under includes/ are loaded by hand in giftflow.php, not by the autoloader.
require_once dirname( __DIR__, 2 ) . '/includes/frontend/class-donation-form-v2-validator.php';

/**
 * The v2 validator is pure: these tests need no WordPress.
 */
class DonationFormV2ValidatorTest extends UnitTestCase {

	/**
	 * A valid one-time submission against an open campaign.
	 *
	 * @return array
	 */
	private function valid_data(): array {
		return array(
			'donation_amount' => '25.50',
			'donation_type'   => 'one-time',
			'donor_name'      => 'Alex Morgan',
			'donor_email'     => 'alex@example.com',
			'donor_message'   => 'Keep going!',
			'payment_method'  => 'paypal',
		);
	}

	/**
	 * A context for an open campaign with custom amounts allowed.
	 *
	 * @param array $overrides Keys to override.
	 * @return array
	 */
	private function context( array $overrides = array() ): array {
		return array_merge(
			array(
				'campaign_publish' => true,
				'campaign_status'  => '',
				'one_time'         => true,
				'recurring'        => true,
				'allow_custom'     => true,
				'presets'          => array( 10.0, 25.0, 50.0 ),
				'min_amount'       => 1.0,
				'max_amount'       => 0.0,
				'enabled_gateways' => array( 'paypal', 'stripe', 'direct_bank_transfer' ),
				'recurring_gateways' => array( 'paypal' ),
			),
			$overrides
		);
	}

	/**
	 * A valid submission passes.
	 *
	 * @return void
	 */
	public function test_valid_submission_passes(): void {
		$result = Donation_Form_V2_Validator::validate( $this->valid_data(), $this->context() );

		$this->assertTrue( $result['valid'] );
		$this->assertSame( array(), $result['errors'] );
	}

	/**
	 * Amounts must be plain decimals with at most two places.
	 *
	 * @return void
	 */
	public function test_amount_format_is_strict(): void {
		foreach ( array( '25.123', '1e3', '-5', 'abc', '', '1,000', ' 25' ) as $bad ) {
			$data                    = $this->valid_data();
			$data['donation_amount'] = $bad;

			$result = Donation_Form_V2_Validator::validate( $data, $this->context() );

			$this->assertFalse( $result['valid'], "amount '$bad' should fail" );
			$this->assertSame( 'amount_format', $result['errors']['donation_amount'], "amount '$bad'" );
		}
	}

	/**
	 * Zero is rejected as not positive.
	 *
	 * @return void
	 */
	public function test_zero_amount_is_not_positive(): void {
		$data                    = $this->valid_data();
		$data['donation_amount'] = '0.00';

		$result = Donation_Form_V2_Validator::validate( $data, $this->context() );

		$this->assertSame( 'amount_not_positive', $result['errors']['donation_amount'] );
	}

	/**
	 * Global min and max are enforced, and max 0 means no cap.
	 *
	 * @return void
	 */
	public function test_min_and_max_bounds(): void {
		$data                    = $this->valid_data();
		$data['donation_amount'] = '4.99';

		$below = Donation_Form_V2_Validator::validate( $data, $this->context( array( 'min_amount' => 5.0 ) ) );
		$this->assertSame( 'amount_below_min', $below['errors']['donation_amount'] );

		$data['donation_amount'] = '600.00';

		$above = Donation_Form_V2_Validator::validate( $data, $this->context( array( 'max_amount' => 500.0 ) ) );
		$this->assertSame( 'amount_above_max', $above['errors']['donation_amount'] );

		$uncapped = Donation_Form_V2_Validator::validate( $data, $this->context( array( 'max_amount' => 0.0 ) ) );
		$this->assertArrayNotHasKey( 'donation_amount', $uncapped['errors'] );
	}

	/**
	 * With custom amounts off, only presets pass (compared at two decimals).
	 *
	 * @return void
	 */
	public function test_presets_enforced_when_custom_disabled(): void {
		$context = $this->context( array( 'allow_custom' => false ) );

		$data                    = $this->valid_data();
		$data['donation_amount'] = '25';
		$this->assertTrue( Donation_Form_V2_Validator::validate( $data, $context )['valid'] );

		$data['donation_amount'] = '26';
		$this->assertSame( 'amount_not_preset', Donation_Form_V2_Validator::validate( $data, $context )['errors']['donation_amount'] );
	}

	/**
	 * Closed, pending and unpublished campaigns take no money.
	 *
	 * @return void
	 */
	public function test_campaign_state_blocks_donations(): void {
		$closed = Donation_Form_V2_Validator::validate( $this->valid_data(), $this->context( array( 'campaign_status' => 'closed' ) ) );
		$this->assertSame( 'campaign_closed', $closed['errors']['campaign_id'] );

		$pending = Donation_Form_V2_Validator::validate( $this->valid_data(), $this->context( array( 'campaign_status' => 'pending' ) ) );
		$this->assertSame( 'campaign_closed', $pending['errors']['campaign_id'] );

		$draft = Donation_Form_V2_Validator::validate( $this->valid_data(), $this->context( array( 'campaign_publish' => false ) ) );
		$this->assertSame( 'campaign_unavailable', $draft['errors']['campaign_id'] );
	}

	/**
	 * A donation type the campaign has switched off is rejected.
	 *
	 * @return void
	 */
	public function test_donation_type_must_be_enabled(): void {
		$data                  = $this->valid_data();
		$data['donation_type'] = 'recurring';

		$result = Donation_Form_V2_Validator::validate( $data, $this->context( array( 'recurring' => false ) ) );
		$this->assertSame( 'type_disabled', $result['errors']['donation_type'] );

		$data['donation_type'] = 'weekly';
		$result                = Donation_Form_V2_Validator::validate( $data, $this->context() );
		$this->assertSame( 'type_invalid', $result['errors']['donation_type'] );
	}

	/**
	 * Name is required, trimmed, and capped at 100 characters.
	 *
	 * @return void
	 */
	public function test_name_rules(): void {
		$data                = $this->valid_data();
		$data['donor_name']  = '   ';
		$this->assertSame( 'name_required', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['donor_name'] );

		$data['donor_name'] = str_repeat( 'a', 101 );
		$this->assertSame( 'name_too_long', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['donor_name'] );

		$data['donor_name'] = str_repeat( 'a', 100 );
		$this->assertArrayNotHasKey( 'donor_name', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors'] );
	}

	/**
	 * Email must be valid.
	 *
	 * @return void
	 */
	public function test_email_must_be_valid(): void {
		$data                 = $this->valid_data();
		$data['donor_email']  = 'not-an-email';

		$this->assertSame( 'email_invalid', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['donor_email'] );
	}

	/**
	 * Message is capped at 500 characters.
	 *
	 * @return void
	 */
	public function test_message_length(): void {
		$data                  = $this->valid_data();
		$data['donor_message'] = str_repeat( 'x', 501 );

		$this->assertSame( 'message_too_long', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['donor_message'] );
	}

	/**
	 * Gateway must be present and enabled.
	 *
	 * @return void
	 */
	public function test_gateway_must_be_enabled(): void {
		$data                   = $this->valid_data();
		$data['payment_method'] = 'cash';

		$this->assertSame( 'gateway_disabled', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['payment_method'] );

		unset( $data['payment_method'] );
		$this->assertSame( 'gateway_required', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['payment_method'] );
	}

	/**
	 * Stripe card payments need the Elements payment method id.
	 *
	 * @return void
	 */
	public function test_stripe_requires_payment_method_id(): void {
		$data                   = $this->valid_data();
		$data['payment_method'] = 'stripe';

		$this->assertSame( 'card_token_required', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['payment_method_id'] );

		$data['payment_method_id'] = 'pm_123';
		$this->assertTrue( Donation_Form_V2_Validator::validate( $data, $this->context() )['valid'] );
	}

	/**
	 * Recurring donations need a gateway that supports recurring.
	 *
	 * @return void
	 */
	public function test_recurring_requires_recurring_capable_gateway(): void {
		$data                   = $this->valid_data();
		$data['donation_type']  = 'recurring';
		$data['payment_method'] = 'direct_bank_transfer';

		$this->assertSame( 'gateway_no_recurring', Donation_Form_V2_Validator::validate( $data, $this->context() )['errors']['payment_method'] );

		$data['payment_method'] = 'paypal';
		$this->assertTrue( Donation_Form_V2_Validator::validate( $data, $this->context() )['valid'] );
	}

	/**
	 * Every error is reported at once, not only the first.
	 *
	 * @return void
	 */
	public function test_collects_all_errors(): void {
		$result = Donation_Form_V2_Validator::validate(
			array(
				'donation_amount' => '0',
				'donation_type'   => 'x',
				'donor_name'      => '',
				'donor_email'     => '',
				'payment_method'  => '',
			),
			$this->context( array( 'campaign_status' => 'closed' ) )
		);

		$this->assertFalse( $result['valid'] );
		$this->assertSame(
			array( 'campaign_id', 'donation_amount', 'donation_type', 'donor_name', 'donor_email', 'payment_method' ),
			array_keys( $result['errors'] )
		);
	}
}
