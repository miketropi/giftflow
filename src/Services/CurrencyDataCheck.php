<?php
/**
 * Currency data check and upgrade backfill.
 *
 * Sites upgraded from a version before the campaign currency rule have campaigns without
 * `_giftflow_campaign_currency` and donations without `_giftflow_payment_currency`. Readers fall back correctly
 * ({@see CampaignCurrency::for_donation()}), but nothing stores the value. This check counts the records that miss
 * it and, on an apply run, stores it in batches:
 *
 * - Campaigns: {@see CampaignCurrency::migrate()} (already batched and idempotent).
 * - Donations: the currency {@see CampaignCurrency::for_donation()} resolves, only when the meta is missing.
 *
 * An existing value is never overwritten. A donation whose stored currency differs from its campaign's stored
 * currency is reported, never changed: it is a data question for the admin.
 *
 * Triggers (user decision, 2026-12-24): an apply batch runs automatically on `admin_init` (priority 7, after the
 * campaign migration) for admin requests while the data version option is below {@see CurrencyDataCheck::VERSION},
 * and stops once it is reached. No admin notice. The WP-CLI command `wp giftflow currency-check [--apply]
 * [--limit=N]` runs a dry run by default and shows the mismatch report.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts and backfills missing campaign and donation currency meta.
 */
final class CurrencyDataCheck {

	/**
	 * Option holding the data version reached (integer). Below {@see CurrencyDataCheck::VERSION} the check runs.
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'giftflow_currency_data_version';

	/**
	 * Current data version. Raise it when a later release needs the check to run again.
	 *
	 * @var int
	 */
	const VERSION = 1;

	/**
	 * Records written per apply batch, by default.
	 *
	 * @var int
	 */
	const BATCH = 200;

	/**
	 * Most IDs listed per group in a report.
	 *
	 * @var int
	 */
	const LIST_MAX = 50;

	/**
	 * Campaign post statuses checked (same as the campaign migration).
	 *
	 * @var string[]
	 */
	const CAMPAIGN_STATUSES = array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' );

	/**
	 * Register the automatic backfill on admin requests.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( self::class, 'maybe_backfill' ), 7 );
	}

	/**
	 * Whether the check still has to run on this site.
	 *
	 * @return bool
	 */
	public static function is_pending() {
		return (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION;
	}

	/**
	 * Count the records that miss a stored currency and, on an apply run, store it for one batch.
	 *
	 * The counts and ID lists describe the data after the run: on a dry run the current state, on an apply run what
	 * is left. A dry run writes nothing (no meta, no option).
	 *
	 * @param bool $dry_run True to only count and list (default).
	 * @param int  $limit   Records written per batch on an apply run.
	 * @return array{
	 *     dry_run: bool,
	 *     campaigns_without_currency: int,
	 *     donations_without_currency: int,
	 *     donations_mismatching_campaign: int,
	 *     campaign_ids: int[],
	 *     donation_ids: int[],
	 *     mismatches: array<int, array{donation_id:int, donation_currency:string, campaign_id:int, campaign_currency:string}>,
	 *     campaigns_backfilled: int,
	 *     donations_backfilled: int,
	 *     done: bool
	 * }
	 */
	public static function run( $dry_run = true, $limit = self::BATCH ) {
		$dry_run              = (bool) $dry_run;
		$limit                = max( 1, (int) $limit );
		$campaigns_backfilled = 0;
		$donations_backfilled = 0;

		if ( ! $dry_run ) {
			// Campaigns first, so donations take the campaign's stored currency.
			if ( CampaignCurrency::needs_migration() || self::count_campaigns_without_currency() > 0 ) {
				$result               = CampaignCurrency::migrate( $limit );
				$campaigns_backfilled = (int) ( $result['migrated'] ?? 0 );
			}

			// Donations wait until every campaign has a stored currency.
			if ( 0 === self::count_campaigns_without_currency() ) {
				$donations_backfilled = self::backfill_donations( $limit );
			}
		}

		$campaigns_left = self::count_campaigns_without_currency();
		$donations_left = self::count_donations_without_currency();
		$done           = 0 === $campaigns_left && 0 === $donations_left;

		if ( ! $dry_run && $done ) {
			update_option( self::VERSION_OPTION, self::VERSION, false );
		}

		return array(
			'dry_run'                        => $dry_run,
			'campaigns_without_currency'     => $campaigns_left,
			'donations_without_currency'     => $donations_left,
			'donations_mismatching_campaign' => self::count_mismatches(),
			'campaign_ids'                   => self::campaign_ids_without_currency( self::LIST_MAX ),
			'donation_ids'                   => self::donation_ids_without_currency( self::LIST_MAX ),
			'mismatches'                     => self::mismatches( self::LIST_MAX ),
			'campaigns_backfilled'           => $campaigns_backfilled,
			'donations_backfilled'           => $donations_backfilled,
			'done'                           => $done,
		);
	}

	/**
	 * On `admin_init`: one apply batch while the check is pending. The run that finds nothing left stores the data
	 * version, so later requests skip the check (one option read).
	 *
	 * @return void
	 */
	public static function maybe_backfill() {
		if ( self::is_pending() ) {
			self::run( false, self::BATCH );
		}
	}

	/**
	 * Store the resolved currency on up to `$limit` donations that miss it. Never overwrites a value.
	 *
	 * @param int $limit Donations per batch.
	 * @return int Donations written.
	 */
	private static function backfill_donations( $limit ) {
		$written = 0;

		foreach ( self::donation_ids_without_currency( $limit ) as $donation_id ) {
			$existing = CheckoutMoney::normalize_currency( get_post_meta( $donation_id, CampaignCurrency::DONATION_META, true ) );

			if ( 1 === preg_match( '/^[A-Z]{3}$/', $existing ) ) {
				continue;
			}

			$code = CampaignCurrency::for_donation( $donation_id );

			if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
				continue;
			}

			update_post_meta( $donation_id, CampaignCurrency::DONATION_META, $code );
			++$written;
		}

		return $written;
	}

	/**
	 * Campaigns without the currency meta (the rule the campaign migration uses).
	 *
	 * @return int
	 */
	private static function count_campaigns_without_currency() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		return (int) $wpdb->get_var( $wpdb->prepare( self::campaigns_sql( 'COUNT(*)' ), ...self::campaigns_args() ) );
	}

	/**
	 * IDs of campaigns without the currency meta, lowest first.
	 *
	 * @param int $limit Most IDs.
	 * @return int[]
	 */
	private static function campaign_ids_without_currency( $limit ) {
		global $wpdb;

		$args   = self::campaigns_args();
		$args[] = (int) $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		$rows = $wpdb->get_results( $wpdb->prepare( self::campaigns_sql( 'p.ID AS id' ) . ' ORDER BY p.ID ASC LIMIT %d', ...$args ), ARRAY_A );

		return array_map( 'intval', array_column( (array) $rows, 'id' ) );
	}

	/**
	 * Donations without a non-empty currency meta.
	 *
	 * @return int
	 */
	private static function count_donations_without_currency() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		return (int) $wpdb->get_var( $wpdb->prepare( self::donations_sql( 'COUNT(*)' ), ...self::donations_args() ) );
	}

	/**
	 * IDs of donations without a non-empty currency meta, lowest first.
	 *
	 * @param int $limit Most IDs.
	 * @return int[]
	 */
	private static function donation_ids_without_currency( $limit ) {
		global $wpdb;

		$args   = self::donations_args();
		$args[] = (int) $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		$rows = $wpdb->get_results( $wpdb->prepare( self::donations_sql( 'p.ID AS id' ) . ' ORDER BY p.ID ASC LIMIT %d', ...$args ), ARRAY_A );

		return array_map( 'intval', array_column( (array) $rows, 'id' ) );
	}

	/**
	 * Donations whose stored currency differs from their campaign's stored currency.
	 *
	 * @return int
	 */
	private static function count_mismatches() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		return (int) $wpdb->get_var( $wpdb->prepare( self::mismatch_sql( 'COUNT(DISTINCT p.ID)' ), ...self::mismatch_args() ) );
	}

	/**
	 * Mismatching donations, lowest ID first.
	 *
	 * @param int $limit Most rows.
	 * @return array<int, array{donation_id:int, donation_currency:string, campaign_id:int, campaign_currency:string}>
	 */
	private static function mismatches( $limit ) {
		global $wpdb;

		$args   = self::mismatch_args();
		$args[] = (int) $limit;
		$select = 'p.ID AS donation_id, dcur.meta_value AS donation_currency, cpm.meta_value AS campaign_id, ccur.meta_value AS campaign_currency';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the SQL comes from the *_sql() builders below, with one %s per status.
		$rows = $wpdb->get_results( $wpdb->prepare( self::mismatch_sql( $select ) . ' ORDER BY p.ID ASC LIMIT %d', ...$args ), ARRAY_A );

		return array_map(
			static function ( $row ) {
				return array(
					'donation_id'       => (int) $row['donation_id'],
					'donation_currency' => CheckoutMoney::normalize_currency( (string) $row['donation_currency'] ),
					'campaign_id'       => (int) $row['campaign_id'],
					'campaign_currency' => CheckoutMoney::normalize_currency( (string) $row['campaign_currency'] ),
				);
			},
			(array) $rows
		);
	}

	/**
	 * `%s, %s, …` for a list.
	 *
	 * @param array<int, mixed> $values Values.
	 * @return string
	 */
	private static function placeholders( array $values ) {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}

	/**
	 * Campaigns without a currency row.
	 *
	 * @param string $select Select list.
	 * @return string SQL with placeholders.
	 */
	private static function campaigns_sql( $select ) {
		global $wpdb;

		return "SELECT {$select} FROM {$wpdb->posts} p
			WHERE p.post_type = %s
			AND p.post_status IN (" . self::placeholders( self::CAMPAIGN_STATUSES ) . ")
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s
			)";
	}

	/**
	 * Values for {@see CurrencyDataCheck::campaigns_sql()}.
	 *
	 * @return array<int, mixed>
	 */
	private static function campaigns_args() {
		return array_merge( array( 'campaign' ), self::CAMPAIGN_STATUSES, array( CampaignCurrency::META ) );
	}

	/**
	 * Donations without a non-empty currency row.
	 *
	 * @param string $select Select list.
	 * @return string SQL with placeholders.
	 */
	private static function donations_sql( $select ) {
		global $wpdb;

		return "SELECT {$select} FROM {$wpdb->posts} p
			WHERE p.post_type = %s
			AND p.post_status IN (" . self::placeholders( CampaignCurrency::DONATION_STATUSES ) . ")
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> ''
			)";
	}

	/**
	 * Values for {@see CurrencyDataCheck::donations_sql()}.
	 *
	 * @return array<int, mixed>
	 */
	private static function donations_args() {
		return array_merge( array( 'donation' ), CampaignCurrency::DONATION_STATUSES, array( CampaignCurrency::DONATION_META ) );
	}

	/**
	 * Donations whose stored currency differs from the stored currency of their campaign.
	 *
	 * @param string $select Select list.
	 * @return string SQL with placeholders.
	 */
	private static function mismatch_sql( $select ) {
		global $wpdb;

		return "SELECT {$select} FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} dcur ON dcur.post_id = p.ID AND dcur.meta_key = %s AND dcur.meta_value <> ''
			INNER JOIN {$wpdb->postmeta} cpm ON cpm.post_id = p.ID AND cpm.meta_key = %s
			INNER JOIN {$wpdb->postmeta} ccur ON ccur.post_id = cpm.meta_value AND ccur.meta_key = %s AND ccur.meta_value <> ''
			WHERE p.post_type = %s
			AND p.post_status IN (" . self::placeholders( CampaignCurrency::DONATION_STATUSES ) . ')
			AND UPPER(TRIM(dcur.meta_value)) <> UPPER(TRIM(ccur.meta_value))';
	}

	/**
	 * Values for {@see CurrencyDataCheck::mismatch_sql()}.
	 *
	 * @return array<int, mixed>
	 */
	private static function mismatch_args() {
		return array_merge(
			array( CampaignCurrency::DONATION_META, '_campaign_id', CampaignCurrency::META, 'donation' ),
			CampaignCurrency::DONATION_STATUSES
		);
	}
}
