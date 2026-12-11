<?php
/**
 * Checkout extension component list tests.
 *
 * @package GiftFlow
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort -- Compact property documentation is intentional in tests.

namespace GiftFlow\Tests\Unit;

use GiftFlow\Services\CheckoutExtension;
use PHPUnit\Framework\TestCase;

/**
 * Covers the component list that lets reward and peer-to-peer share one donation.
 */
final class CheckoutExtensionComponentsTest extends TestCase {

	/**
	 * Build a valid component for an owner.
	 *
	 * @param string $owner       Owner id.
	 * @param string $attempt_key Attempt key.
	 * @param int    $amount      Amount in minor units.
	 * @return array
	 */
	private function component( string $owner, string $attempt_key, int $amount = 1500 ): array {
		return array(
			'owner'        => $owner,
			'attempt_key'  => $attempt_key,
			'amount_minor' => $amount,
			'currency'     => 'USD',
			'environment'  => 'sandbox',
			'reward_id'    => 'reward' === $owner ? 4 : 0,
		);
	}

	/**
	 * Single component keeps the legacy top-level keys.
	 *
	 * @return void
	 */
	public function test_single_component_keeps_top_level_shape(): void {
		$out = CheckoutExtension::sanitize( $this->component( 'reward', 'reserve_abcdef12' ) );

		$this->assertIsArray( $out );
		$this->assertSame( 'reserve_abcdef12', $out['attempt_key'] );
		$this->assertSame( 1500, $out['amount_minor'] );
		$this->assertCount( 1, CheckoutExtension::components( $out ) );
	}

	/**
	 * Owners append; neither replaces the other.
	 *
	 * @return void
	 */
	public function test_add_component_keeps_both_owners(): void {
		$first = CheckoutExtension::add_component( array(), $this->component( 'reward', 'reserve_abcdef12' ) );
		$this->assertIsArray( $first );

		$both = CheckoutExtension::add_component( $first, $this->component( 'p2p', 'p2p:session_0001' ) );
		$this->assertIsArray( $both );

		$components = CheckoutExtension::components( $both );
		$this->assertCount( 2, $components );
		$this->assertSame( 'reward', $components[0]['owner'] );
		$this->assertSame( 'p2p', $components[1]['owner'] );
		$this->assertSame( 'reserve_abcdef12', $both['attempt_key'], 'Top-level keys mirror the first component.' );
	}

	/**
	 * A third component exceeds the cap.
	 *
	 * @return void
	 */
	public function test_third_component_is_refused(): void {
		$list = CheckoutExtension::add_component( array(), $this->component( 'reward', 'reserve_aaaaaaaa' ) );
		$list = CheckoutExtension::add_component( $list, $this->component( 'p2p', 'p2p:bbbbbbbb' ) );

		$third = CheckoutExtension::add_component( $list, $this->component( 'other', 'other_cccccccc' ) );

		$this->assertInstanceOf( \WP_Error::class, $third );
	}

	/**
	 * A repeated attempt key is refused.
	 *
	 * @return void
	 */
	public function test_duplicate_attempt_key_is_refused(): void {
		$first = CheckoutExtension::add_component( array(), $this->component( 'reward', 'reserve_aaaaaaaa' ) );

		$dup = CheckoutExtension::add_component( $first, $this->component( 'p2p', 'reserve_aaaaaaaa' ) );

		$this->assertInstanceOf( \WP_Error::class, $dup );
	}

	/**
	 * Components must agree on amount.
	 *
	 * @return void
	 */
	public function test_amount_mismatch_is_refused(): void {
		$first = CheckoutExtension::add_component( array(), $this->component( 'reward', 'reserve_aaaaaaaa', 1500 ) );

		$mismatch = CheckoutExtension::add_component( $first, $this->component( 'p2p', 'p2p:bbbbbbbb', 2000 ) );

		$this->assertInstanceOf( \WP_Error::class, $mismatch );
		$this->assertSame( 'giftflow_checkout_extension_mismatch', $mismatch->code );
	}

	/**
	 * A caller cannot submit a component already marked bound: Core starts every component pending.
	 *
	 * @return void
	 */
	public function test_component_state_is_owned_by_core(): void {
		$forged = $this->component( 'reward', 'reserve_abcdef12' ) + array( 'state' => 'bound' );

		$out = CheckoutExtension::sanitize( $forged );

		$this->assertIsArray( $out );
		$this->assertSame( 'pending', CheckoutExtension::components( $out )[0]['state'] );
	}

	/**
	 * Empty extension has no components.
	 *
	 * @return void
	 */
	public function test_components_of_empty_extension_is_empty(): void {
		$this->assertSame( array(), CheckoutExtension::components( array() ) );
	}
}
