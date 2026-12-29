<?php
/**
 * Help tab system info.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/admin/includes/dashboard-functions.php';

/**
 * Covers giftflow_get_dashboard_system_info().
 */
final class DashboardSystemInfoTest extends TestCase {

	/**
	 * Lines hold versions and the Default Currency, in a fixed order.
	 *
	 * @return void
	 */
	public function testListsVersionsAndCurrency(): void {
		\GiftFlow_Test_Option_Store::$options['giftflow_general_options'] = array( 'currency' => 'inr' );

		$lines  = giftflow_get_dashboard_system_info();
		$labels = array_column( $lines, 'label' );
		$values = array_column( $lines, 'value', 'label' );

		$this->assertSame(
			array( 'GiftFlow', 'GiftFlow Pro', 'WordPress', 'PHP', 'Default currency', 'Payment gateways' ),
			$labels
		);
		$this->assertSame( PHP_VERSION, $values['PHP'] );
		$this->assertSame( 'INR', $values['Default currency'] );
	}
}
