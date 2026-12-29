<?php
/**
 * Recent donations helpers for the dashboard (gateway label, donor avatar).
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/admin/includes/dashboard-functions.php';

/**
 * Covers giftflow_get_dashboard_gateway_label() and giftflow_get_dashboard_donor_avatar_url().
 */
final class DashboardRecentDonationsTest extends TestCase {

	/**
	 * Reset the option store.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( \GiftFlow_Test_Option_Store::$options['show_avatars'] );
	}

	/**
	 * An unregistered gateway ID reads as words; an empty ID stays empty.
	 *
	 * @return void
	 */
	public function testGatewayLabelFallsBackToWords(): void {
		$this->assertSame( 'Direct Bank Transfer', giftflow_get_dashboard_gateway_label( 'direct_bank_transfer' ) );
		$this->assertSame( '', giftflow_get_dashboard_gateway_label( '' ) );
	}

	/**
	 * The avatar asks for a 404 when the donor has no image, so the browser falls back to initials.
	 *
	 * @return void
	 */
	public function testAvatarFollowsTheSiteSetting(): void {
		\GiftFlow_Test_Option_Store::$options['show_avatars'] = '1';
		$this->assertStringContainsString( 'd=404', giftflow_get_dashboard_donor_avatar_url( 5, 'jane@example.org' ) );
		$this->assertSame( '', giftflow_get_dashboard_donor_avatar_url( 5, 'not-an-email' ) );

		\GiftFlow_Test_Option_Store::$options['show_avatars'] = '';
		$this->assertSame( '', giftflow_get_dashboard_donor_avatar_url( 5, 'jane@example.org' ) );
	}
}
