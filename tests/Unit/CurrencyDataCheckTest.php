<?php
/**
 * Currency data check: dry run, batched apply run, idempotence and the mismatch report.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

// phpcs:disable WordPress.DB.RestrictedClasses.mysql__PDO -- reads the SQLite test double to compare snapshots.

use GiftFlow\Services\CampaignCurrency;
use GiftFlow\Services\CurrencyDataCheck;
use GiftFlow\Tests\Support\SqliteWpdbTestCase;

/**
 * Covers CurrencyDataCheck::run() on the four fixtures of the F-19 card.
 */
final class CurrencyDataCheckTest extends SqliteWpdbTestCase {

	/**
	 * Fixtures (Default Currency INR):
	 * - campaign 10: old, no currency meta; donation 101 on it: old, no currency meta.
	 * - campaign 20: USD; donation 201 on it stores EUR (mismatch); donation 202 stores USD (new, has meta).
	 *
	 * Meta writes go to the stub store and, through the write hook, to SQLite, which the check queries.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$pdo                                = $this->pdo;
		$GLOBALS['gf_stub_meta_write_hook'] = static function ( $post_id, $key, $value ) use ( $pdo ) {
			$pdo->prepare( 'DELETE FROM wp_postmeta WHERE post_id = ? AND meta_key = ?' )->execute( array( $post_id, $key ) );
			$pdo->prepare( 'INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (?, ?, ?)' )
				->execute( array( $post_id, $key, is_scalar( $value ) ? (string) $value : serialize( $value ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- options-like values in the test double.
		};

		$this->post( 10, 'campaign', array() );
		$this->donation( 101, 10, '50', null );
		$this->post( 20, 'campaign', array( CampaignCurrency::META => 'USD' ) );
		$this->donation( 201, 20, '20', 'EUR' );
		$this->donation( 202, 20, '30', 'USD' );
	}

	/**
	 * Remove the write hook.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['gf_stub_meta_write_hook'] );
		parent::tearDown();
	}

	/**
	 * Everything a run could write: the meta store, the SQLite meta rows and the options.
	 *
	 * @return array<string, mixed>
	 */
	private function snapshot(): array {
		return array(
			'meta'    => $GLOBALS['gf_stub_meta'],
			'rows'    => $this->pdo->query( 'SELECT post_id, meta_key, meta_value FROM wp_postmeta ORDER BY post_id, meta_key' )->fetchAll( \PDO::FETCH_ASSOC ),
			'options' => \GiftFlow_Test_Option_Store::$options,
		);
	}

	/**
	 * The expected mismatch row for donation 201.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function expected_mismatch(): array {
		return array(
			array(
				'donation_id'       => 201,
				'donation_currency' => 'EUR',
				'campaign_id'       => 20,
				'campaign_currency' => 'USD',
			),
		);
	}

	/**
	 * The dry run (the default) counts and lists, and writes nothing.
	 *
	 * @return void
	 */
	public function test_dry_run_counts_and_writes_nothing(): void {
		$before = $this->snapshot();
		$report = CurrencyDataCheck::run();

		$this->assertTrue( $report['dry_run'] );
		$this->assertSame( 1, $report['campaigns_without_currency'] );
		$this->assertSame( 1, $report['donations_without_currency'] );
		$this->assertSame( 1, $report['donations_mismatching_campaign'] );
		$this->assertSame( array( 10 ), $report['campaign_ids'] );
		$this->assertSame( array( 101 ), $report['donation_ids'] );
		$this->assertSame( $this->expected_mismatch(), $report['mismatches'] );
		$this->assertSame( 0, $report['campaigns_backfilled'] );
		$this->assertSame( 0, $report['donations_backfilled'] );
		$this->assertFalse( $report['done'] );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertTrue( CurrencyDataCheck::is_pending() );
	}

	/**
	 * The apply run stores only the missing values, reports the mismatch without changing it, and marks the data
	 * version done.
	 *
	 * @return void
	 */
	public function test_apply_backfills_only_missing_values(): void {
		$report = CurrencyDataCheck::run( false );

		$this->assertSame( 1, $report['campaigns_backfilled'] );
		$this->assertSame( 1, $report['donations_backfilled'] );
		$this->assertSame( 'INR', $GLOBALS['gf_stub_meta'][10][ CampaignCurrency::META ] );
		$this->assertSame( 'INR', $GLOBALS['gf_stub_meta'][101][ CampaignCurrency::DONATION_META ] );
		$this->assertSame( 'EUR', $GLOBALS['gf_stub_meta'][201][ CampaignCurrency::DONATION_META ] );
		$this->assertSame( 'USD', $GLOBALS['gf_stub_meta'][202][ CampaignCurrency::DONATION_META ] );
		$this->assertSame( 'USD', $GLOBALS['gf_stub_meta'][20][ CampaignCurrency::META ] );

		$this->assertSame( 0, $report['campaigns_without_currency'] );
		$this->assertSame( 0, $report['donations_without_currency'] );
		$this->assertSame( 1, $report['donations_mismatching_campaign'] );
		$this->assertSame( $this->expected_mismatch(), $report['mismatches'] );
		$this->assertTrue( $report['done'] );
		$this->assertSame( CurrencyDataCheck::VERSION, \GiftFlow_Test_Option_Store::$options[ CurrencyDataCheck::VERSION_OPTION ] );
		$this->assertFalse( CurrencyDataCheck::is_pending() );
	}

	/**
	 * A second apply run changes nothing.
	 *
	 * @return void
	 */
	public function test_second_apply_changes_nothing(): void {
		CurrencyDataCheck::run( false );
		CampaignCurrency::flush_cache();

		$before = $this->snapshot();
		$report = CurrencyDataCheck::run( false );

		$this->assertSame( 0, $report['campaigns_backfilled'] );
		$this->assertSame( 0, $report['donations_backfilled'] );
		$this->assertSame( 1, $report['donations_mismatching_campaign'] );
		$this->assertTrue( $report['done'] );
		$this->assertSame( $before, $this->snapshot() );
	}

	/**
	 * Batches: with a limit of 1, the first donation run leaves one donation, and the version is stored only when
	 * nothing is left.
	 *
	 * @return void
	 */
	public function test_batches_mark_done_only_when_nothing_is_left(): void {
		$this->donation( 102, 10, '60', null );

		$first = CurrencyDataCheck::run( false, 1 );

		$this->assertSame( 1, $first['campaigns_backfilled'] );
		$this->assertSame( 1, $first['donations_backfilled'] );
		$this->assertSame( 1, $first['donations_without_currency'] );
		$this->assertSame( array( 102 ), $first['donation_ids'] );
		$this->assertFalse( $first['done'] );
		$this->assertTrue( CurrencyDataCheck::is_pending() );

		$second = CurrencyDataCheck::run( false, 1 );

		$this->assertSame( 1, $second['donations_backfilled'] );
		$this->assertSame( 'INR', $GLOBALS['gf_stub_meta'][102][ CampaignCurrency::DONATION_META ] );
		$this->assertTrue( $second['done'] );
		$this->assertFalse( CurrencyDataCheck::is_pending() );
	}
}
