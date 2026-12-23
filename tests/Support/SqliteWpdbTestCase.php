<?php
/**
 * Base test case that runs plugin SQL on an in-memory SQLite copy of the posts and postmeta tables.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Support;

// phpcs:disable WordPress.DB.RestrictedClasses.mysql__PDO -- the $wpdb test double runs the plugin SQL on in-memory SQLite.

use GiftFlow\Services\CampaignCurrency;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/includes/common.php';
require_once $giftflow_root . '/admin/includes/dashboard-functions.php';

/**
 * Default Currency INR, empty stub stores, and a $wpdb backed by SQLite.
 */
abstract class SqliteWpdbTestCase extends TestCase {

	/**
	 * The $wpdb that was set before the test.
	 *
	 * @var mixed
	 */
	private $previous_wpdb;

	/**
	 * SQLite connection.
	 *
	 * @var \PDO
	 */
	protected $pdo;

	/**
	 * Next meta ID.
	 *
	 * @var int
	 */
	private $meta_id = 1;

	/**
	 * Default Currency INR, empty stores, an SQLite $wpdb.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'pdo_sqlite is required.' );
		}

		$GLOBALS['gf_stub_hooks']             = array();
		$GLOBALS['gf_stub_meta']              = array();
		$GLOBALS['gf_stub_posts']             = array();
		\GiftFlow_Test_Option_Store::$options = array( 'giftflow_general_options' => array( 'currency' => 'INR' ) );
		CampaignCurrency::flush_cache();

		$this->pdo = new \PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( \PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_date TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT)' );

		$this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- unit test double for $wpdb.
		$GLOBALS['wpdb'] = new class( $this->pdo ) {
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
			 * SQLite connection.
			 *
			 * @var \PDO
			 */
			protected $pdo;

			/**
			 * Constructor.
			 *
			 * @param \PDO $pdo SQLite connection.
			 */
			public function __construct( \PDO $pdo ) {
				$this->pdo = $pdo;
			}

			/**
			 * Fill %d and %s placeholders like wpdb::prepare().
			 *
			 * @param string $query   Query.
			 * @param mixed  ...$args Values.
			 * @return string
			 */
			public function prepare( $query, ...$args ) {
				$pdo = $this->pdo;

				return preg_replace_callback(
					'/%[ds]/',
					static function ( $placeholder ) use ( &$args, $pdo ) {
						$value = array_shift( $args );
						return '%d' === $placeholder[0] ? (string) (int) $value : $pdo->quote( (string) $value );
					},
					$query
				);
			}

			/**
			 * One value.
			 *
			 * @param string $query SQL.
			 * @return string|null
			 */
			public function get_var( $query ) {
				$this->queries[] = $query;
				$value           = $this->pdo->query( $query )->fetchColumn();
				return false === $value || null === $value ? null : (string) $value;
			}

			/**
			 * Rows as objects, or as arrays with ARRAY_A.
			 *
			 * @param string $query  SQL.
			 * @param string $output Output type.
			 * @return array<int, mixed>
			 */
			public function get_results( $query, $output = 'OBJECT' ) {
				$this->queries[] = $query;
				return $this->pdo->query( $query )->fetchAll( 'ARRAY_A' === $output ? \PDO::FETCH_ASSOC : \PDO::FETCH_OBJ );
			}
		};
	}

	/**
	 * Restore shared state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb']                      = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the test double.
		$GLOBALS['gf_stub_hooks']             = array();
		$GLOBALS['gf_stub_meta']              = array();
		$GLOBALS['gf_stub_posts']             = array();
		\GiftFlow_Test_Option_Store::$options = array();
		CampaignCurrency::flush_cache();
		parent::tearDown();
	}

	/**
	 * Add a post and its meta to SQLite (and the campaign currency to the meta stub, read by get_post_meta()).
	 *
	 * @param int                  $id     Post ID.
	 * @param string               $type   Post type.
	 * @param array<string, mixed> $meta   Meta values.
	 * @param string               $status Post status.
	 * @param string               $date   Post date (Y-m-d H:i:s).
	 * @return void
	 */
	protected function post( int $id, string $type, array $meta, string $status = 'publish', string $date = '2026-01-01 10:00:00' ): void {
		$this->pdo->prepare( 'INSERT INTO wp_posts (ID, post_type, post_status, post_date) VALUES (?, ?, ?, ?)' )->execute( array( $id, $type, $status, $date ) );
		$GLOBALS['gf_stub_posts'][ $id ] = array(
			'post_type'   => $type,
			'post_status' => $status,
			'post_date'   => $date,
			'post_title'  => ucfirst( $type ) . ' ' . $id,
		);

		foreach ( $meta as $key => $value ) {
			$this->pdo->prepare( 'INSERT INTO wp_postmeta (meta_id, post_id, meta_key, meta_value) VALUES (?, ?, ?, ?)' )
				->execute( array( $this->meta_id++, $id, $key, (string) $value ) );
			$GLOBALS['gf_stub_meta'][ $id ][ $key ] = (string) $value;
		}
	}

	/**
	 * Add a donation.
	 *
	 * @param int         $id          Post ID.
	 * @param int         $campaign_id Campaign ID.
	 * @param string      $amount      Amount.
	 * @param string|null $currency    Recorded currency, or null for none.
	 * @param string      $status      Donation status.
	 * @param int         $donor_id    Donor ID.
	 * @param string      $date        Post date (Y-m-d H:i:s).
	 * @return void
	 */
	protected function donation( int $id, int $campaign_id, string $amount, ?string $currency, string $status = 'completed', int $donor_id = 0, string $date = '2026-01-01 10:00:00' ): void {
		$meta = array(
			'_campaign_id' => $campaign_id,
			'_amount'      => $amount,
			'_status'      => $status,
		);

		if ( null !== $currency ) {
			$meta['_giftflow_payment_currency'] = $currency;
		}

		if ( $donor_id > 0 ) {
			$meta['_donor_id'] = $donor_id;
		}

		$this->post( $id, 'donation', $meta, 'publish', $date );
	}
}
