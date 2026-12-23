<?php
/**
 * Campaign currency: stored on create, the lock, the migration, the donation snapshot and the currency checks.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Admin\PostTypes\Donation;
use GiftFlow\Frontend\Donation_Form_V2_Validator;
use GiftFlow\Services\CampaignCurrency;
use GiftFlow\Services\CheckoutExtension;
use GiftFlow\Services\CheckoutMoney;
use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/includes/core/class-base.php';
require_once $giftflow_root . '/includes/gateways/class-gateway-api.php';
require_once $giftflow_root . '/includes/frontend/class-donation-form-v2-validator.php';
require_once $giftflow_root . '/admin/includes/post-types/class-base-post-type.php';
require_once $giftflow_root . '/admin/includes/post-types/class-donation.php';

/**
 * Covers CampaignCurrency and the campaign currency checks in CheckoutMoney, the v2 validator and CheckoutExtension.
 */
final class CampaignCurrencyTest extends TestCase {

	/**
	 * Default Currency INR, empty post, meta and hook stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
		$GLOBALS['gf_stub_posts'] = array();
		\GiftFlow_Test_Option_Store::$options = array( 'giftflow_general_options' => array( 'currency' => 'INR' ) );
		CampaignCurrency::flush_cache();
		CampaignCurrency::init();
	}

	/**
	 * Reset shared state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
		$GLOBALS['gf_stub_posts'] = array();
		\GiftFlow_Test_Option_Store::$options = array();
		CampaignCurrency::flush_cache();
		parent::tearDown();
	}

	/**
	 * Add a campaign post to the store.
	 *
	 * @param int $id Post ID.
	 * @return void
	 */
	private function campaign( int $id ): void {
		$GLOBALS['gf_stub_posts'][ $id ] = array(
			'post_type'   => 'campaign',
			'post_status' => 'publish',
			'post_date'   => '2026-01-01 00:00:00',
		);
	}

	/**
	 * Add a donation post to the store.
	 *
	 * @param int         $id          Post ID.
	 * @param int         $campaign_id Campaign ID.
	 * @param string      $date        Post date.
	 * @param string|null $currency    Recorded currency, or null for none.
	 * @param string      $status      Post status.
	 * @return void
	 */
	private function donation( int $id, int $campaign_id, string $date, ?string $currency = null, string $status = 'publish' ): void {
		$GLOBALS['gf_stub_posts'][ $id ] = array(
			'post_type'   => 'donation',
			'post_status' => $status,
			'post_date'   => $date,
		);
		$GLOBALS['gf_stub_meta'][ $id ]['_campaign_id'] = (string) $campaign_id;

		if ( null !== $currency ) {
			$GLOBALS['gf_stub_meta'][ $id ][ CampaignCurrency::DONATION_META ] = $currency;
		}
	}

	/**
	 * Set the Default Currency option.
	 *
	 * @param string $code Currency code.
	 * @return void
	 */
	private function set_default( string $code ): void {
		\GiftFlow_Test_Option_Store::$options['giftflow_general_options'] = array( 'currency' => $code );
		CampaignCurrency::flush_cache();
	}

	/**
	 * Run the update_post_metadata filter the way update_metadata() does.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $value   New value.
	 * @return mixed Null to proceed, false when refused.
	 */
	private function direct_update( int $post_id, string $value ) {
		return apply_filters( 'update_post_metadata', null, $post_id, CampaignCurrency::META, $value, '' );
	}

	/**
	 * A new campaign stores the Default Currency of the moment, and a later change of the option does not move it.
	 *
	 * @return void
	 */
	public function testCreateStoresTheDefaultCurrency(): void {
		$this->campaign( 10 );
		CampaignCurrency::assign_on_create( 10, (object) array( 'post_type' => 'campaign' ), false );

		$this->assertSame( 'INR', get_post_meta( 10, CampaignCurrency::META, true ) );

		$this->set_default( 'USD' );
		$this->assertSame( 'INR', CampaignCurrency::get( 10 ) );
		$this->assertSame( 'INR', giftflow_get_campaign_currency( 10 ) );

		// A campaign created afterwards takes the new Default Currency.
		$this->campaign( 11 );
		CampaignCurrency::assign_on_create( 11, (object) array( 'post_type' => 'campaign' ), false );
		$this->assertSame( 'USD', CampaignCurrency::get( 11 ) );
	}

	/**
	 * Updates, other post types and an imported value are left alone.
	 *
	 * @return void
	 */
	public function testCreateIgnoresUpdatesOtherTypesAndImports(): void {
		CampaignCurrency::assign_on_create( 12, (object) array( 'post_type' => 'campaign' ), true );
		CampaignCurrency::assign_on_create( 13, (object) array( 'post_type' => 'donation' ), false );

		$GLOBALS['gf_stub_meta'][14][ CampaignCurrency::META ] = 'EUR';
		CampaignCurrency::assign_on_create( 14, (object) array( 'post_type' => 'campaign' ), false );

		$this->assertSame( '', get_post_meta( 12, CampaignCurrency::META, true ) );
		$this->assertSame( '', get_post_meta( 13, CampaignCurrency::META, true ) );
		$this->assertSame( 'EUR', get_post_meta( 14, CampaignCurrency::META, true ) );
	}

	/**
	 * An unlocked campaign changes currency and the change action fires.
	 *
	 * @return void
	 */
	public function testChangeWhileUnlocked(): void {
		$this->campaign( 20 );
		$GLOBALS['gf_stub_meta'][20][ CampaignCurrency::META ] = 'INR';

		$seen = array();
		add_action(
			'giftflow_campaign_currency_changed',
			static function ( $campaign_id, $currency, $previous ) use ( &$seen ) {
				$seen[] = array( $campaign_id, $currency, $previous );
			}
		);

		$this->assertTrue( CampaignCurrency::change( 20, 'eur' ) );
		$this->assertSame( 'EUR', CampaignCurrency::get( 20 ) );
		$this->assertSame( array( array( 20, 'EUR', 'INR' ) ), $seen );
		$this->assertSame( '', CampaignCurrency::lock_reason( 20 ) );
	}

	/**
	 * A code outside the admin list is refused even while unlocked.
	 *
	 * @return void
	 */
	public function testChangeRefusesUnsupportedCode(): void {
		$this->campaign( 21 );
		$GLOBALS['gf_stub_meta'][21][ CampaignCurrency::META ] = 'INR';

		$result = CampaignCurrency::change( 21, 'HRK' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'giftflow_campaign_currency_unsupported', $result->get_error_code() );
		$this->assertSame( 'INR', CampaignCurrency::get( 21 ) );
	}

	/**
	 * Lock cases: a completed donation, a pending checkout attempt, a recurring subscription parent and a trashed
	 * donation all lock the campaign.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function lockProvider(): array {
		return array(
			'completed donation'     => array( 'publish', 'completed' ),
			'pending attempt'        => array( 'publish', 'pending' ),
			'subscription parent'    => array( 'publish', 'active' ),
			'trashed donation'       => array( 'trash', 'completed' ),
		);
	}

	/**
	 * The lock blocks a change, on the API and on the meta itself.
	 *
	 * @dataProvider lockProvider
	 *
	 * @param string $post_status Donation post status.
	 * @param string $status      Donation `_status` meta.
	 * @return void
	 */
	public function testLockBlocksChange( string $post_status, string $status ): void {
		$this->campaign( 30 );
		$GLOBALS['gf_stub_meta'][30][ CampaignCurrency::META ] = 'INR';
		$this->donation( 31, 30, '2026-02-01 10:00:00', 'INR', $post_status );
		$GLOBALS['gf_stub_meta'][31]['_status'] = $status;

		if ( 'active' === $status ) {
			$GLOBALS['gf_stub_meta'][31]['_donation_type']          = 'recurring';
			$GLOBALS['gf_stub_meta'][31]['_is_subscription_parent'] = '1';
		}

		$result = CampaignCurrency::change( 30, 'USD' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'giftflow_campaign_currency_locked', $result->get_error_code() );
		$this->assertSame(
			'The currency cannot change after donations exist. Create a new campaign to use another currency.',
			$result->get_error_message()
		);
		$this->assertSame( 'INR', CampaignCurrency::get( 30 ) );

		// REST, WP-CLI or other code writing the meta directly is refused too; the same value is allowed.
		$this->assertFalse( $this->direct_update( 30, 'USD' ) );
		$this->assertNull( $this->direct_update( 30, 'INR' ) );
		$this->assertFalse( apply_filters( 'delete_post_metadata', null, 30, CampaignCurrency::META ) );
		$this->assertFalse( apply_filters( 'add_post_metadata', null, 30, CampaignCurrency::META, 'USD' ) );
	}

	/**
	 * Add-ons lock a campaign with their own attempts through the lock filter.
	 *
	 * @return void
	 */
	public function testLockFilterForAddOnAttempts(): void {
		$this->campaign( 40 );
		$GLOBALS['gf_stub_meta'][40][ CampaignCurrency::META ] = 'INR';

		add_filter(
			'giftflow_campaign_currency_lock_reason',
			static function ( $reason, $campaign_id ) {
				return 40 === $campaign_id ? CampaignCurrency::lock_message() : $reason;
			}
		);

		$this->assertTrue( CampaignCurrency::is_locked( 40 ) );
		$this->assertInstanceOf( \WP_Error::class, CampaignCurrency::change( 40, 'USD' ) );
	}

	/**
	 * The meta guard accepts the first value and an unlocked change to a supported code, never an unknown code.
	 *
	 * @return void
	 */
	public function testMetaGuardWhileUnlocked(): void {
		$this->campaign( 41 );

		$this->assertNull( $this->direct_update( 41, 'USD' ) );
		$this->assertFalse( $this->direct_update( 41, 'XYZ' ) );

		$GLOBALS['gf_stub_meta'][41][ CampaignCurrency::META ] = 'USD';
		$this->assertNull( $this->direct_update( 41, 'EUR' ) );
		$this->assertFalse( $this->direct_update( 41, 'HRK' ) );
		$this->assertNull( apply_filters( 'update_post_metadata', null, 41, '_goal_amount', '100', '' ) );
	}

	/**
	 * Migration: a campaign with donations takes its latest recorded donation currency; one without takes the
	 * Default Currency at upgrade time; a campaign that already has a currency keeps it.
	 *
	 * @return void
	 */
	public function testMigrationPicksLatestDonationCurrencyAndFallsBack(): void {
		$this->campaign( 50 );
		$this->donation( 51, 50, '2026-03-01 10:00:00', 'EUR' );
		$this->donation( 52, 50, '2026-04-01 10:00:00', 'GBP' );
		$this->donation( 53, 50, '2026-05-01 10:00:00' ); // Newest, but no recorded currency.

		$this->campaign( 60 ); // No donations.

		$this->campaign( 70 );
		$GLOBALS['gf_stub_meta'][70][ CampaignCurrency::META ] = 'JPY';

		$this->assertTrue( CampaignCurrency::needs_migration() );

		$result = CampaignCurrency::migrate();

		$this->assertTrue( $result['done'] );
		$this->assertSame( 2, $result['migrated'] );
		$this->assertSame( 'INR', $result['fallback'] );
		$this->assertSame( 'GBP', get_post_meta( 50, CampaignCurrency::META, true ) );
		$this->assertSame( 'INR', get_post_meta( 60, CampaignCurrency::META, true ) );
		$this->assertSame( 'JPY', get_post_meta( 70, CampaignCurrency::META, true ) );
		$this->assertFalse( CampaignCurrency::needs_migration() );
	}

	/**
	 * Migration is idempotent: a second run changes nothing, even after the Default Currency changed.
	 *
	 * @return void
	 */
	public function testMigrationIsIdempotent(): void {
		$this->campaign( 80 );
		CampaignCurrency::migrate();
		$this->assertSame( 'INR', get_post_meta( 80, CampaignCurrency::META, true ) );

		$state_after_first = get_option( CampaignCurrency::MIGRATION_OPTION );

		$this->set_default( 'USD' );
		$second = CampaignCurrency::migrate();

		$this->assertSame( 0, $second['migrated'] );
		$this->assertSame( 'INR', get_post_meta( 80, CampaignCurrency::META, true ) );
		$this->assertSame( $state_after_first, get_option( CampaignCurrency::MIGRATION_OPTION ) );
	}

	/**
	 * Batches keep the Default Currency of the first run as the fallback.
	 *
	 * @return void
	 */
	public function testMigrationBatchesKeepTheFirstFallback(): void {
		$this->campaign( 90 );
		$this->campaign( 91 );

		$first = CampaignCurrency::migrate( 1 );
		$this->assertFalse( $first['done'] );
		$this->assertTrue( CampaignCurrency::needs_migration() );

		$this->set_default( 'USD' );
		$second = CampaignCurrency::migrate( 1 );
		$third  = CampaignCurrency::migrate( 1 );

		$this->assertSame( 'INR', get_post_meta( 90, CampaignCurrency::META, true ) );
		$this->assertSame( 'INR', get_post_meta( 91, CampaignCurrency::META, true ) );
		$this->assertSame( 'INR', $second['fallback'] );
		$this->assertTrue( $third['done'] );
		$this->assertFalse( CampaignCurrency::needs_migration() );
	}

	/**
	 * Without recorded donation currencies, the add-on history (P2P attributions) decides before the fallback.
	 *
	 * @return void
	 */
	public function testMigrationUsesAddOnHistory(): void {
		$this->campaign( 100 );
		$this->donation( 101, 100, '2026-03-01 10:00:00' );

		add_filter(
			'giftflow_campaign_currency_history',
			static function ( $currency, $campaign_id ) {
				return 100 === $campaign_id ? 'aud' : $currency;
			}
		);

		CampaignCurrency::migrate();

		$this->assertSame( 'AUD', get_post_meta( 100, CampaignCurrency::META, true ) );
	}

	/**
	 * Before the migration ran, a campaign reads the same rule without writing anything.
	 *
	 * @return void
	 */
	public function testUnmigratedCampaignReadsTheRuleWithoutWriting(): void {
		$this->campaign( 110 );
		$this->donation( 111, 110, '2026-03-01 10:00:00', 'EUR' );

		$this->assertSame( 'EUR', CampaignCurrency::get( 110 ) );
		$this->assertSame( '', get_post_meta( 110, CampaignCurrency::META, true ) );
	}

	/**
	 * A donation stores the campaign currency at creation and keeps it; an old donation uses the campaign currency.
	 *
	 * @return void
	 */
	public function testDonationSnapshotAndFallback(): void {
		$this->campaign( 120 );
		$GLOBALS['gf_stub_meta'][120][ CampaignCurrency::META ] = 'EUR';

		$this->donation( 121, 120, '2026-03-01 10:00:00' );
		$this->assertSame( 'EUR', giftflow_get_donation_currency( 121 ) ); // Old donation, no snapshot.

		$this->assertSame( 'EUR', CampaignCurrency::snapshot_on_donation( 121, 120 ) );
		$this->assertSame( 'EUR', get_post_meta( 121, CampaignCurrency::DONATION_META, true ) );

		// An existing snapshot is never overwritten.
		$this->donation( 122, 120, '2026-03-02 10:00:00', 'USD' );
		$this->assertSame( 'USD', CampaignCurrency::snapshot_on_donation( 122, 120 ) );
		$this->assertSame( 'USD', giftflow_get_donation_currency( 122 ) );
	}

	/**
	 * The donation list amount column formats with the donation's own currency, not the Default Currency.
	 *
	 * @return void
	 */
	public function testListColumnFormatsWithDonationCurrency(): void {
		$this->set_default( 'INR' );
		$this->campaign( 130 );
		$GLOBALS['gf_stub_meta'][130][ CampaignCurrency::META ] = 'USD';
		$this->donation( 131, 130, '2026-03-01 10:00:00', 'USD' );
		$GLOBALS['gf_stub_meta'][131]['_amount'] = '25';

		\GiftFlow_Test_Option_Store::$options['giftflow_general_options']['currency_template'] = '{{currency_symbol}}{{amount}}';

		$column = ( new \ReflectionClass( Donation::class ) )->newInstanceWithoutConstructor();

		ob_start();
		$column->render_custom_columns( 'amount', 131 );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( giftflow_get_currency_symbol( 'USD' ) . '25.00', $html );
		$this->assertStringNotContainsString( giftflow_get_currency_symbol( 'INR' ), $html );
	}

	/**
	 * A request in another currency is refused with the campaign message.
	 *
	 * @return void
	 */
	public function testRequireCampaignCurrency(): void {
		$this->campaign( 140 );
		$GLOBALS['gf_stub_meta'][140][ CampaignCurrency::META ] = 'USD';

		$this->assertTrue( CheckoutMoney::require_campaign_currency( 'usd', 140 ) );

		$error = CheckoutMoney::require_campaign_currency( 'INR', 140 );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'giftflow_currency_not_campaign', $error->get_error_code() );
		$this->assertSame( 'This campaign accepts donations in USD only.', $error->get_error_message() );

		$this->assertInstanceOf( \WP_Error::class, CheckoutMoney::require_campaign_currency( '', 140 ) );
	}

	/**
	 * The v2 validator refuses a submitted currency that differs from the campaign; none submitted is accepted.
	 *
	 * @return void
	 */
	public function testValidatorRefusesMismatchedCurrency(): void {
		$data = array(
			'campaign_id'     => 150,
			'donation_type'   => 'one-time',
			'donation_amount' => '25',
			'donor_name'      => 'Jane Doe',
			'donor_email'     => 'jane@example.org',
			'donor_message'   => '',
			'payment_method'  => 'direct_bank_transfer',
			'currency'        => 'INR',
		);

		$context = array(
			'campaign_publish'   => true,
			'campaign_status'    => 'active',
			'one_time'           => true,
			'recurring'          => false,
			'allow_custom'       => true,
			'presets'            => array( 25.0 ),
			'min_amount'         => 1,
			'max_amount'         => 0,
			'enabled_gateways'   => array( 'direct_bank_transfer' ),
			'recurring_gateways' => array(),
			'currency'           => 'USD',
			'currency_exponent'  => 2,
		);

		$result = Donation_Form_V2_Validator::validate( $data, $context );
		$this->assertFalse( $result['valid'] );
		$this->assertSame( 'currency_mismatch', $result['errors']['currency'] );

		$data['currency'] = 'usd';
		$this->assertTrue( Donation_Form_V2_Validator::validate( $data, $context )['valid'] );

		unset( $data['currency'] );
		$this->assertTrue( Donation_Form_V2_Validator::validate( $data, $context )['valid'] );
	}

	/**
	 * Checkout extensions (P2P, rewards) are checked against the campaign currency, not the Default Currency.
	 *
	 * @return void
	 */
	public function testCheckoutExtensionUsesCampaignCurrency(): void {
		$this->campaign( 160 );
		$GLOBALS['gf_stub_meta'][160][ CampaignCurrency::META ] = 'USD'; // Default Currency is INR.

		$currency = 'USD';
		add_filter(
			CheckoutExtension::FILTER_PREPARE,
			static function () use ( &$currency ) {
				return array(
					'owner'        => 'p2p',
					'attempt_key'  => 'attempt-key-0001',
					'amount_minor' => 2500,
					'currency'     => $currency,
					'environment'  => 'sandbox',
				);
			}
		);

		$context = array(
			'campaign_id' => 160,
			'currency'    => 'USD',
		);

		$ok = CheckoutExtension::prepare( array(), $context );
		$this->assertIsArray( $ok );
		$this->assertSame( 'USD', $ok['currency'] );

		$currency = 'INR'; // The site's Default Currency, but not the campaign's.
		$refused  = CheckoutExtension::prepare( array(), $context );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'This campaign accepts donations in USD only.', $refused->get_error_message() );
	}
}
