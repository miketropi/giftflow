<?php
/**
 * Dashboard totals per currency: grouping, the campaign fallback and the formatted string.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/admin/includes/dashboard-functions.php';
require_once $giftflow_root . '/src/Functions/helpers.php';

/**
 * Covers giftflow_get_total_donations_by_currency(), giftflow_format_totals_by_currency() and
 * giftflow_get_dashboard_total_raised().
 */
final class DashboardTotalsTest extends TestCase {

	/**
	 * The $wpdb that was set before the test.
	 *
	 * @var mixed
	 */
	private $previous_wpdb;

	/**
	 * Default Currency INR, symbol-first template.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->previous_wpdb                  = $GLOBALS['wpdb'] ?? null;
		\GiftFlow_Test_Option_Store::$options = array(
			'giftflow_general_options' => array(
				'currency'          => 'INR',
				'currency_template' => '{{currency_symbol}}{{amount}}',
			),
		);
	}

	/**
	 * Restore shared state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb']                      = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the test double.
		\GiftFlow_Test_Option_Store::$options = array();
		parent::tearDown();
	}

	/**
	 * A $wpdb whose grouped query returns the given rows and records every query.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows as MySQL returns them (strings and nulls).
	 * @return object
	 */
	private function wpdb( array $rows ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- unit test double for $wpdb.
		$GLOBALS['wpdb'] = new class( $rows ) {
			/**
			 * Posts table.
			 *
			 * @var string
			 */
			public $posts = 'wp_posts';

			/**
			 * Postmeta table.
			 *
			 * @var string
			 */
			public $postmeta = 'wp_postmeta';

			/**
			 * Queries run.
			 *
			 * @var array<int, string>
			 */
			public $queries = array();

			/**
			 * Rows to return.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			private $rows;

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows Rows to return.
			 */
			public function __construct( array $rows ) {
				$this->rows = $rows;
			}

			/**
			 * Fill placeholders, quoted, like wpdb::prepare().
			 *
			 * @param string $query Query with %s placeholders.
			 * @param mixed  ...$args Values.
			 * @return string
			 */
			public function prepare( $query, ...$args ) {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}

			/**
			 * Record the query and return the rows.
			 *
			 * @param string $query  SQL.
			 * @param string $output Output type.
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( $query, $output = 'OBJECT' ) {
				$this->queries[] = $query;
				return 'ARRAY_A' === $output ? $this->rows : array();
			}
		};

		return $GLOBALS['wpdb'];
	}

	/**
	 * A grouped row.
	 *
	 * @param string|null $donation_currency Donation meta, or null for none.
	 * @param string|null $campaign_currency Campaign meta, or null for none.
	 * @param int         $donations         Number of donations.
	 * @param string      $total             Sum as MySQL returns it.
	 * @return array<string, mixed>
	 */
	private function row( ?string $donation_currency, ?string $campaign_currency, int $donations, string $total ): array {
		return array(
			'donation_currency' => $donation_currency,
			'campaign_currency' => $campaign_currency,
			'donations'         => (string) $donations,
			'total'             => $total,
		);
	}

	/**
	 * One currency: one total, kept as total_raised, in a single query grouped by the two currency meta values.
	 *
	 * @return void
	 */
	public function testOneCurrency(): void {
		$wpdb = $this->wpdb(
			array(
				$this->row( 'USD', 'USD', 3, '30.5000' ),
				$this->row( 'usd', null, 1, '10.0000' ),
			)
		);

		$this->assertSame( array( 'USD' => 40.5 ), giftflow_get_total_donations_by_currency() );
		$this->assertCount( 1, $wpdb->queries );
		$this->assertStringContainsString( 'GROUP BY dcur.meta_value, ccur.meta_value', $wpdb->queries[0] );
		$this->assertStringContainsString( "'_giftflow_payment_currency'", $wpdb->queries[0] );
		$this->assertStringContainsString( "'_giftflow_campaign_currency'", $wpdb->queries[0] );
		$this->assertStringContainsString( "'completed'", $wpdb->queries[0] );

		$raised = giftflow_get_dashboard_total_raised();
		$this->assertSame( 40.5, $raised['total_raised'] );
		$this->assertSame(
			array(
				array(
					'currency' => 'USD',
					'total'    => 40.5,
					'count'    => 4,
					'__total'  => '$40.50',
				),
			),
			$raised['totals_by_currency']
		);
		$this->assertSame( '$40.50', $raised['formatted'] );
	}

	/**
	 * Two currencies: two totals, total_raised null, no number adds them.
	 *
	 * @return void
	 */
	public function testTwoCurrencies(): void {
		$this->wpdb(
			array(
				$this->row( 'INR', 'INR', 16, '990.0000' ),
				$this->row( 'USD', 'USD', 199, '12504.0000' ),
			)
		);

		$totals = giftflow_get_total_donations_by_currency();
		$this->assertSame(
			array(
				'USD' => 12504.0,
				'INR' => 990.0,
			),
			$totals
		);

		$raised = giftflow_get_dashboard_total_raised();
		$this->assertNull( $raised['total_raised'] );
		$this->assertSame( array( 199, 16 ), array_column( $raised['totals_by_currency'], 'count' ) );
		$this->assertSame( array( 'USD', 'INR' ), array_column( $raised['totals_by_currency'], 'currency' ) );
		$this->assertStringNotContainsString( '13,494', $raised['formatted'] );
	}

	/**
	 * A donation without currency meta counts in its campaign's currency; with neither, the Default Currency.
	 *
	 * @return void
	 */
	public function testMissingDonationCurrencyFallsBackToTheCampaign(): void {
		$this->wpdb(
			array(
				$this->row( 'USD', 'USD', 2, '20.0000' ),
				$this->row( null, 'USD', 3, '45.0000' ),
				$this->row( '', 'usd', 1, '5.0000' ),
				$this->row( null, null, 4, '400.0000' ),
				$this->row( 'EUR', 'USD', 1, '7.0000' ),
			)
		);

		$this->assertSame(
			array(
				'USD' => 70.0,
				'INR' => 400.0,
				'EUR' => 7.0,
			),
			giftflow_get_total_donations_by_currency()
		);
	}

	/**
	 * Totals are rounded to each currency's own decimals.
	 *
	 * @return void
	 */
	public function testTotalsRoundToTheCurrencyExponent(): void {
		$this->wpdb(
			array(
				$this->row( 'JPY', 'JPY', 1, '1000.4000' ),
				$this->row( 'KWD', 'KWD', 1, '1.2345' ),
			)
		);

		$this->assertSame(
			array(
				'JPY' => 1000.0,
				'KWD' => 1.235,
			),
			giftflow_get_total_donations_by_currency()
		);
	}

	/**
	 * The formatted string: one line per currency, each with its own symbol, joined with " · ".
	 *
	 * @return void
	 */
	public function testFormattedStringWithTwoLines(): void {
		$formatted = giftflow_format_totals_by_currency(
			array(
				'USD' => 12504.0,
				'INR' => 990.0,
			)
		);

		$this->assertSame( '$12,504.00 · ₹990.00', $formatted );
	}

	/**
	 * Legacy helpers: only the Default Currency total, never USD and INR added together.
	 *
	 * @return void
	 */
	public function testLegacyTotalReturnsOnlyTheDefaultCurrency(): void {
		$this->wpdb(
			array(
				$this->row( 'USD', 'USD', 199, '12504.0000' ),
				$this->row( 'INR', 'INR', 16, '990.0000' ),
				$this->row( null, 'INR', 2, '10.5000' ),
			)
		);

		$this->assertSame( 1000.5, giftflow_get_total_donations_amount() );
		$this->assertSame( 1000.5, \GiftFlow\Functions\get_total_donations_amount() );

		\GiftFlow_Test_Option_Store::$options['giftflow_general_options']['currency'] = 'EUR';
		$this->assertSame( 0.0, giftflow_get_total_donations_amount() );
	}

	/**
	 * No completed donations: total_raised 0 and zero in the Default Currency.
	 *
	 * @return void
	 */
	public function testNoDonations(): void {
		$this->wpdb( array() );

		$raised = giftflow_get_dashboard_total_raised();
		$this->assertSame( 0.0, $raised['total_raised'] );
		$this->assertSame( array(), $raised['totals_by_currency'] );
		$this->assertSame( '₹0.00', $raised['formatted'] );
	}
}
