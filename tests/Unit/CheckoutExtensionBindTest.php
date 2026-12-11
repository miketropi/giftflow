<?php
/**
 * Checkout extension bind, failed and stored-state tests.
 *
 * @package GiftFlow
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort -- Compact property documentation is intentional in tests.

namespace GiftFlow\Tests\Unit;

use GiftFlow\Services\CheckoutExtension;
use PHPUnit\Framework\TestCase;

/**
 * Covers per-component bind ordering, pending states, failed fan-out and the stored list.
 */
final class CheckoutExtensionBindTest extends TestCase {

	/**
	 * Reset the hook and meta stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
	}

	/**
	 * Clear the stores after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
		parent::tearDown();
	}

	/**
	 * Build a valid component for an owner.
	 *
	 * @param string $owner       Owner id.
	 * @param string $attempt_key Attempt key.
	 * @return array
	 */
	private function component( string $owner, string $attempt_key ): array {
		return array(
			'owner'        => $owner,
			'attempt_key'  => $attempt_key,
			'amount_minor' => 1500,
			'currency'     => 'USD',
			'environment'  => 'sandbox',
			'reward_id'    => 'reward' === $owner ? 4 : 0,
		);
	}

	/**
	 * Build a two-component extension with reward first and P2P second.
	 *
	 * @return array
	 */
	private function both(): array {
		$one = CheckoutExtension::add_component( array(), $this->component( 'reward', 'reserve_abcdef12' ) );
		return CheckoutExtension::add_component( $one, $this->component( 'p2p', 'p2p:session_0001' ) );
	}

	/**
	 * Register a filter that records the owner it was called with.
	 *
	 * @param string $hook   Hook name.
	 * @param array  $seen   Reference list of owners.
	 * @param mixed  $result Result to return.
	 * @return void
	 */
	private function record( string $hook, array &$seen, $result = true ): void {
		add_filter(
			$hook,
			static function ( $value, $component ) use ( &$seen, $result ) {
				$seen[] = $component['owner'];
				return $result;
			},
			10,
			3
		);
	}

	/**
	 * Both owners are validated, even when the reward is first.
	 *
	 * @return void
	 */
	public function test_validation_sees_every_component(): void {
		$seen = array();
		$this->record( CheckoutExtension::FILTER_VALIDATE_BINDING, $seen );

		$result = CheckoutExtension::bind( $this->both(), array( 'donation_id' => 99 ) );

		$this->assertTrue( $result );
		$this->assertSame( array( 'reward', 'p2p' ), $seen );
	}

	/**
	 * A veto from the second component leaves no side effect behind.
	 *
	 * @return void
	 */
	public function test_veto_on_second_component_fires_no_bound_action(): void {
		$bound = array();
		add_action(
			CheckoutExtension::ACTION_BOUND,
			static function ( $component ) use ( &$bound ) {
				$bound[] = $component['owner'];
			},
			10,
			2
		);
		add_filter(
			CheckoutExtension::FILTER_VALIDATE_BINDING,
			static function ( $value, $component ) {
				return 'p2p' === $component['owner'] ? new \WP_Error( 'giftflow_p2p_refused', 'refused' ) : $value;
			},
			10,
			3
		);

		$result = CheckoutExtension::bind( $this->both(), array( 'donation_id' => 99 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $bound );
	}

	/**
	 * A failed side effect on one component keeps it pending and binds the other.
	 *
	 * @return void
	 */
	public function test_failed_component_stays_pending_and_sibling_binds(): void {
		add_filter(
			CheckoutExtension::FILTER_BIND_COMPONENT,
			static function ( $value, $component ) {
				return 'p2p' === $component['owner'] ? new \WP_Error( 'giftflow_attribution_failed', 'failed' ) : $value;
			},
			20,
			3
		);

		$result = CheckoutExtension::bind( $this->both(), array( 'donation_id' => 99 ) );

		$this->assertTrue( $result, 'The donor has paid, so the donation still proceeds.' );

		$stored = json_decode( (string) $GLOBALS['gf_stub_meta'][99][ CheckoutExtension::META_COMPONENTS ], true );
		$this->assertSame( 'bound', $stored[0]['state'] );
		$this->assertSame( 'pending', $stored[1]['state'] );
	}

	/**
	 * A component that cannot be read blocks the bind.
	 *
	 * @return void
	 */
	public function test_corrupt_components_block_bind(): void {
		$result = CheckoutExtension::bind(
			array(
				'components_error' => 'giftflow_checkout_components_corrupt',
				'components' => array(),
			),
			array( 'donation_id' => 99 )
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Failure is reported once per component, each with its owner.
	 *
	 * @return void
	 */
	public function test_failed_reports_each_component(): void {
		$owners = array();
		add_action(
			CheckoutExtension::ACTION_FAILED,
			static function ( $component ) use ( &$owners ) {
				$owners[] = $component['owner'];
			},
			10,
			3
		);

		CheckoutExtension::failed( $this->both(), 'p2p_refused', true );

		$this->assertSame( array( 'reward', 'p2p' ), $owners );
	}

	/**
	 * A stored list that loses an item is reported as corrupt, not read as shorter.
	 *
	 * @return void
	 */
	public function test_truncated_stored_list_fails_closed(): void {
		$GLOBALS['gf_stub_meta'][7] = array(
			CheckoutExtension::META_ATTEMPT     => 'reserve_abcdef12',
			CheckoutExtension::META_AMOUNT      => 1500,
			CheckoutExtension::META_CURRENCY    => 'USD',
			CheckoutExtension::META_ENVIRONMENT => 'sandbox',
			CheckoutExtension::META_COMPONENTS  => '[{"attempt_key":"reserve_abcdef12","owner":"reward"},"junk"]',
		);

		$out = CheckoutExtension::from_donation( 7 );

		$this->assertSame( 'giftflow_checkout_components_corrupt', $out['components_error'] );
		$this->assertSame( array(), CheckoutExtension::components( $out ) );
	}

	/**
	 * Stored owner and state are whitelisted on read.
	 *
	 * @return void
	 */
	public function test_stored_owner_and_state_are_whitelisted(): void {
		$GLOBALS['gf_stub_meta'][8] = array(
			CheckoutExtension::META_ATTEMPT     => 'reserve_abcdef12',
			CheckoutExtension::META_AMOUNT      => 1500,
			CheckoutExtension::META_CURRENCY    => 'USD',
			CheckoutExtension::META_ENVIRONMENT => 'sandbox',
			CheckoutExtension::META_COMPONENTS  => '[{"attempt_key":"reserve_abcdef12","owner":"Re ward!","state":"forged"},{"attempt_key":"p2p:session_0001","owner":"p2p","state":"bound"}]',
		);

		$components = CheckoutExtension::components( CheckoutExtension::from_donation( 8 ) );

		$this->assertSame( 'reward', $components[0]['owner'], 'Owner is sanitized on read.' );
		$this->assertSame( 'pending', $components[0]['state'] );
		$this->assertSame( 'bound', $components[1]['state'] );
	}

	/**
	 * A donation without a component list keeps the legacy event key (empty suffix).
	 *
	 * @return void
	 */
	public function test_legacy_donation_keeps_legacy_observation_key(): void {
		$GLOBALS['gf_stub_meta'][11] = array(
			CheckoutExtension::META_ATTEMPT => 'reserve_abcdef12',
		);

		$parts = CheckoutExtension::observation_parts( 11 );

		$this->assertCount( 1, $parts );
		$this->assertSame( '', $parts[0]['suffix'] );
		$this->assertSame( 'reserve_abcdef12', $parts[0]['attempt_key'] );
	}

	/**
	 * Each component gets its own suffix, so two rows for one payment do not collide.
	 *
	 * @return void
	 */
	public function test_components_get_distinct_suffixes_within_key_limit(): void {
		$one  = CheckoutExtension::add_component(
			array(),
			array(
				'owner' => 'reward',
				'attempt_key' => 'reserve_abcdef12',
				'amount_minor' => 1500,
				'currency' => 'USD',
				'environment' => 'sandbox',
				'reward_id' => 4,
			)
		);
		$both = CheckoutExtension::add_component(
			$one,
			array(
				'owner' => 'p2p',
				'attempt_key' => 'p2p:session_0001',
				'amount_minor' => 1500,
				'currency' => 'USD',
				'environment' => 'sandbox',
			)
		);

		$parts = CheckoutExtension::observation_parts_for_extension( $both );

		$this->assertCount( 2, $parts );
		$this->assertNotSame( $parts[0]['suffix'], $parts[1]['suffix'] );
		$this->assertMatchesRegularExpression( '/^\|[0-9a-f]{16}$/', $parts[0]['suffix'] );
		$this->assertSame( 'p2p:session_0001', $parts[1]['attempt_key'] );
		$this->assertLessThanOrEqual( 191, strlen( 'stripe:sandbox:' . str_repeat( 'x', 120 ) . ':paid' . $parts[0]['suffix'] ) );
	}
}
