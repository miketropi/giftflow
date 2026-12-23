<?php
/**
 * The currency of a campaign.
 *
 * The currency belongs to the campaign. It is taken from the Default Currency when the campaign is created and
 * stored in the campaign meta `_giftflow_campaign_currency`. Donations, checkout extensions (P2P, rewards) and the
 * donation forms read it from the campaign, never from the global option. A later change to the Default Currency
 * applies only to campaigns created afterwards.
 *
 * Lock: the currency can change only while the campaign has no donation. A donation post of any status counts,
 * so a pending checkout attempt and a recurring subscription (its parent donation) lock it too. Add-ons that keep
 * attempts elsewhere add their own reason with the `giftflow_campaign_currency_lock_reason` filter. The lock is
 * enforced on the meta itself, so the REST API, WP-CLI and other code cannot bypass it.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campaign currency: storage, lock and one-time migration.
 */
final class CampaignCurrency {

	/**
	 * Campaign meta key holding the ISO 4217 code.
	 *
	 * @var string
	 */
	const META = '_giftflow_campaign_currency';

	/**
	 * Donation meta key holding the currency the donation was made in (snapshot of the campaign currency).
	 *
	 * @var string
	 */
	const DONATION_META = '_giftflow_payment_currency';

	/**
	 * Option holding the migration state.
	 *
	 * @var string
	 */
	const MIGRATION_OPTION = 'giftflow_campaign_currency_migration';

	/**
	 * Current migration version.
	 *
	 * @var int
	 */
	const MIGRATION_VERSION = 1;

	/**
	 * Campaigns migrated per request.
	 *
	 * @var int
	 */
	const MIGRATION_BATCH = 200;

	/**
	 * Donation post statuses that count for the lock and for the migration. Auto-drafts are not donations.
	 *
	 * @var string[]
	 */
	const DONATION_STATUSES = array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' );

	/**
	 * True while this class writes the meta itself, so the meta guard lets the write through.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Per-request cache of resolved currencies, by campaign ID.
	 *
	 * @var array<int,string>
	 */
	private static $cache = array();

	/**
	 * Register the hooks: currency on create and the meta guard.
	 *
	 * The migration is registered separately ({@see CampaignCurrency::register_migration()}).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_insert_post', array( self::class, 'assign_on_create' ), 10, 3 );
		add_filter( 'update_post_metadata', array( self::class, 'guard_update' ), 10, 4 );
		add_filter( 'add_post_metadata', array( self::class, 'guard_add' ), 10, 4 );
		add_filter( 'delete_post_metadata', array( self::class, 'guard_delete' ), 10, 3 );
	}

	/**
	 * Run the one-time migration of existing campaigns on admin requests until it is complete.
	 *
	 * @return void
	 */
	public static function register_migration() {
		add_action(
			'admin_init',
			static function () {
				if ( self::needs_migration() ) {
					self::migrate();
				}
			},
			6
		);
	}

	/**
	 * The currency of a campaign.
	 *
	 * The stored meta when present. A campaign created before this rule and not migrated yet uses the migration
	 * rule without writing anything ({@see CampaignCurrency::initial_currency()}). Without a campaign, the site's
	 * Default Currency.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string Upper-case currency code.
	 */
	public static function get( $campaign_id ) {
		$campaign_id = (int) $campaign_id;

		if ( $campaign_id <= 0 ) {
			return CheckoutMoney::default_currency();
		}

		if ( isset( self::$cache[ $campaign_id ] ) ) {
			return self::$cache[ $campaign_id ];
		}

		$stored = self::stored( $campaign_id );
		$code   = '' !== $stored ? $stored : self::initial_currency( $campaign_id );

		self::$cache[ $campaign_id ] = $code;

		return $code;
	}

	/**
	 * The stored campaign currency, or '' when the campaign has none yet.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	public static function stored( $campaign_id ) {
		$code = CheckoutMoney::normalize_currency( get_post_meta( (int) $campaign_id, self::META, true ) );

		return self::is_code( $code ) ? $code : '';
	}

	/**
	 * Currency for a campaign that has none stored: the currency of its most recent donation that recorded one,
	 * else the currency of its history kept by an add-on (filter `giftflow_campaign_currency_history`, for example
	 * P2P attributions), else the fallback. The current Default Currency is used only as the last fallback.
	 *
	 * @param int         $campaign_id Campaign ID.
	 * @param string|null $fallback    Fallback code. Defaults to the site's Default Currency.
	 * @return string Upper-case currency code.
	 */
	public static function initial_currency( $campaign_id, $fallback = null ) {
		$campaign_id = (int) $campaign_id;
		$latest      = self::latest_donation_currency( $campaign_id );

		if ( '' !== $latest ) {
			return $latest;
		}

		/**
		 * Filters the currency of a campaign's history when none of its donations recorded a currency.
		 *
		 * Add-ons that keep payments outside donation meta (for example P2P attributions) return the currency of the
		 * most recent one. Return '' to fall back to the Default Currency.
		 *
		 * @since 1.5.0
		 *
		 * @param string $currency    Empty string.
		 * @param int    $campaign_id Campaign ID.
		 */
		$history = CheckoutMoney::normalize_currency( apply_filters( 'giftflow_campaign_currency_history', '', $campaign_id ) );

		if ( self::is_code( $history ) ) {
			return $history;
		}

		$fallback = null === $fallback ? CheckoutMoney::default_currency() : CheckoutMoney::normalize_currency( $fallback );

		return self::is_code( $fallback ) ? $fallback : CheckoutMoney::default_currency();
	}

	/**
	 * Currency recorded on the most recent donation of a campaign, or ''.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	public static function latest_donation_currency( $campaign_id ) {
		$ids = get_posts(
			array(
				'post_type'        => 'donation',
				'post_status'      => self::DONATION_STATUSES,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'   => '_campaign_id',
						'value' => (string) (int) $campaign_id,
					),
					array(
						'key'     => self::DONATION_META,
						'compare' => 'EXISTS',
					),
				),
				'orderby'          => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		if ( empty( $ids ) ) {
			return '';
		}

		$code = CheckoutMoney::normalize_currency( get_post_meta( (int) $ids[0], self::DONATION_META, true ) );

		return self::is_code( $code ) ? $code : '';
	}

	/**
	 * Currency of a donation: its own snapshot, else the currency of its campaign (donations created before this
	 * rule), else the site's Default Currency.
	 *
	 * @param int $donation_id Donation ID.
	 * @return string Upper-case currency code.
	 */
	public static function for_donation( $donation_id ) {
		$donation_id = (int) $donation_id;
		$code        = CheckoutMoney::normalize_currency( get_post_meta( $donation_id, self::DONATION_META, true ) );

		if ( self::is_code( $code ) ) {
			return $code;
		}

		return self::get( (int) get_post_meta( $donation_id, '_campaign_id', true ) );
	}

	/**
	 * Store the campaign currency on a new donation when it has none yet.
	 *
	 * @param int $donation_id Donation ID.
	 * @param int $campaign_id Campaign ID.
	 * @return string The donation's currency.
	 */
	public static function snapshot_on_donation( $donation_id, $campaign_id ) {
		$existing = CheckoutMoney::normalize_currency( get_post_meta( (int) $donation_id, self::DONATION_META, true ) );

		if ( self::is_code( $existing ) ) {
			return $existing;
		}

		$code = self::get( (int) $campaign_id );
		update_post_meta( (int) $donation_id, self::DONATION_META, $code );

		return $code;
	}

	/**
	 * On `wp_insert_post`: a new campaign takes the Default Currency of the moment.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether this is an update.
	 * @return void
	 */
	public static function assign_on_create( $post_id, $post, $update ) {
		if ( $update || ! is_object( $post ) || 'campaign' !== ( $post->post_type ?? '' ) ) {
			return;
		}

		// Imports may pass the currency in meta_input; it is already stored before this action runs.
		if ( '' !== self::stored( $post_id ) ) {
			return;
		}

		self::write( (int) $post_id, CheckoutMoney::default_currency() );
	}

	/**
	 * Donor and admin message when the currency is locked.
	 *
	 * @return string
	 */
	public static function lock_message() {
		return __( 'The currency cannot change after donations exist. Create a new campaign to use another currency.', 'giftflow' );
	}

	/**
	 * Why the currency of a campaign cannot change, or '' when it can.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string
	 */
	public static function lock_reason( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$reason      = self::has_donations( $campaign_id ) ? self::lock_message() : '';

		/**
		 * Filters why the currency of a campaign cannot change. Return a non-empty message to lock it.
		 *
		 * Core locks a campaign that has any donation (a pending attempt and a subscription are donations too).
		 * Add-ons that keep attempts or subscriptions elsewhere return their own message, or the core one
		 * ({@see CampaignCurrency::lock_message()}).
		 *
		 * @since 1.5.0
		 *
		 * @param string $reason      Empty when unlocked.
		 * @param int    $campaign_id Campaign ID.
		 */
		$reason = apply_filters( 'giftflow_campaign_currency_lock_reason', $reason, $campaign_id );

		return is_string( $reason ) ? trim( $reason ) : '';
	}

	/**
	 * Whether the currency of a campaign is locked.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	public static function is_locked( $campaign_id ) {
		return '' !== self::lock_reason( $campaign_id );
	}

	/**
	 * Whether a campaign has at least one donation, in any status.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	public static function has_donations( $campaign_id ) {
		if ( (int) $campaign_id <= 0 ) {
			return false;
		}

		$ids = get_posts(
			array(
				'post_type'        => 'donation',
				'post_status'      => self::DONATION_STATUSES,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'       => array(
					array(
						'key'   => '_campaign_id',
						'value' => (string) (int) $campaign_id,
					),
				),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		return ! empty( $ids );
	}

	/**
	 * Change the currency of a campaign. Refused when the code is not supported or the campaign is locked.
	 *
	 * @param int    $campaign_id Campaign ID.
	 * @param string $currency    New currency code.
	 * @return true|\WP_Error
	 */
	public static function change( $campaign_id, $currency ) {
		$campaign_id = (int) $campaign_id;
		$currency    = CheckoutMoney::normalize_currency( $currency );

		if ( $campaign_id <= 0 ) {
			return new \WP_Error( 'giftflow_campaign_currency_invalid', __( 'The campaign could not be found.', 'giftflow' ) );
		}

		if ( ! CheckoutMoney::is_supported_currency( $currency ) ) {
			return new \WP_Error( 'giftflow_campaign_currency_unsupported', __( 'This currency is not supported.', 'giftflow' ) );
		}

		$stored  = self::stored( $campaign_id );
		$current = '' !== $stored ? $stored : self::get( $campaign_id );

		if ( $currency === $current ) {
			if ( '' === $stored ) {
				self::write( $campaign_id, $currency );
			}

			return true;
		}

		$reason = self::lock_reason( $campaign_id );

		if ( '' !== $reason ) {
			return new \WP_Error( 'giftflow_campaign_currency_locked', $reason );
		}

		self::write( $campaign_id, $currency );

		/**
		 * Fires after the currency of an unlocked campaign changed.
		 *
		 * Add-ons update the records that follow the campaign currency (for example P2P fundraisers) here.
		 *
		 * @since 1.5.0
		 *
		 * @param int    $campaign_id Campaign ID.
		 * @param string $currency    New currency code.
		 * @param string $previous    Previous currency code.
		 */
		do_action( 'giftflow_campaign_currency_changed', $campaign_id, $currency, $current );

		return true;
	}

	/**
	 * Meta guard on `update_post_metadata`: a direct write of the campaign currency (REST, WP-CLI, other code) is
	 * refused when the campaign is locked or the code is not supported. The first value is always accepted.
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value New value.
	 * @return null|bool
	 */
	public static function guard_update( $check, $object_id, $meta_key, $meta_value ) {
		if ( self::META !== $meta_key || self::$writing ) {
			return $check;
		}

		return self::allow_direct_write( (int) $object_id, $meta_value ) ? $check : false;
	}

	/**
	 * Meta guard on `add_post_metadata`: a second row is never added, and the first one follows the update rule.
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value New value.
	 * @return null|bool
	 */
	public static function guard_add( $check, $object_id, $meta_key, $meta_value ) {
		if ( self::META !== $meta_key || self::$writing ) {
			return $check;
		}

		if ( '' !== self::stored( (int) $object_id ) ) {
			return false;
		}

		return self::allow_direct_write( (int) $object_id, $meta_value ) ? $check : false;
	}

	/**
	 * Meta guard on `delete_post_metadata`: a locked campaign keeps its currency.
	 *
	 * @param null|bool $check     Short-circuit value.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return null|bool
	 */
	public static function guard_delete( $check, $object_id, $meta_key ) {
		if ( self::META !== $meta_key || self::$writing ) {
			return $check;
		}

		return self::is_locked( (int) $object_id ) ? false : $check;
	}

	/**
	 * Whether a write that did not go through this class may proceed.
	 *
	 * @param int   $campaign_id Campaign ID.
	 * @param mixed $value       New value.
	 * @return bool
	 */
	private static function allow_direct_write( $campaign_id, $value ) {
		$value  = CheckoutMoney::normalize_currency( is_scalar( $value ) ? (string) $value : '' );
		$stored = self::stored( $campaign_id );

		if ( '' !== $stored && $value === $stored ) {
			return true;
		}

		if ( ! CheckoutMoney::is_supported_currency( $value ) ) {
			return false;
		}

		if ( '' !== $stored && self::is_locked( $campaign_id ) ) {
			return false;
		}

		unset( self::$cache[ $campaign_id ] );

		return true;
	}

	/**
	 * Whether the one-time migration of existing campaigns still has to run.
	 *
	 * @return bool
	 */
	public static function needs_migration() {
		$state = get_option( self::MIGRATION_OPTION, array() );

		return (int) ( is_array( $state ) ? ( $state['version'] ?? 0 ) : 0 ) < self::MIGRATION_VERSION;
	}

	/**
	 * Store a currency on every campaign that has none, in batches. Idempotent: a campaign that already has a
	 * currency is never changed, and the Default Currency used as the fallback is the one of the first run.
	 *
	 * @param int $limit Campaigns per call.
	 * @return array{done:bool,migrated:int,fallback:string}
	 */
	public static function migrate( $limit = self::MIGRATION_BATCH ) {
		$state = get_option( self::MIGRATION_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		if ( empty( $state['fallback'] ) || ! self::is_code( (string) $state['fallback'] ) ) {
			// The Default Currency at the time of the upgrade, kept for every later batch.
			$state['fallback']   = CheckoutMoney::default_currency();
			$state['started_at'] = current_time( 'mysql' );
		}

		$fallback = (string) $state['fallback'];
		$migrated = 0;

		$ids = get_posts(
			array(
				'post_type'        => 'campaign',
				'post_status'      => array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'       => array(
					array(
						'key'     => self::META,
						'compare' => 'NOT EXISTS',
					),
				),
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'posts_per_page'   => max( 1, (int) $limit ),
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $ids as $campaign_id ) {
			if ( '' !== self::stored( (int) $campaign_id ) ) {
				continue;
			}

			self::write( (int) $campaign_id, self::initial_currency( (int) $campaign_id, $fallback ) );
			++$migrated;
		}

		$done = count( (array) $ids ) < max( 1, (int) $limit );

		$already_complete = (int) ( $state['version'] ?? 0 ) >= self::MIGRATION_VERSION;

		// A run after completion that found nothing leaves the stored state exactly as it was.
		if ( $already_complete && 0 === $migrated ) {
			return array(
				'done'     => true,
				'migrated' => 0,
				'fallback' => $fallback,
			);
		}

		$state['migrated'] = (int) ( $state['migrated'] ?? 0 ) + $migrated;

		if ( $done ) {
			$state['version']      = self::MIGRATION_VERSION;
			$state['completed_at'] = current_time( 'mysql' );
		}

		update_option( self::MIGRATION_OPTION, $state, false );

		return array(
			'done'     => $done,
			'migrated' => $migrated,
			'fallback' => $fallback,
		);
	}

	/**
	 * Forget the per-request cache (tests, and after a write by other code).
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = array();
	}

	/**
	 * Write the meta, bypassing the guard.
	 *
	 * @param int    $campaign_id Campaign ID.
	 * @param string $currency    Currency code.
	 * @return void
	 */
	private static function write( $campaign_id, $currency ) {
		self::$writing = true;

		try {
			update_post_meta( $campaign_id, self::META, CheckoutMoney::normalize_currency( $currency ) );
		} finally {
			self::$writing = false;
		}

		unset( self::$cache[ $campaign_id ] );
	}

	/**
	 * Whether a value looks like a currency code.
	 *
	 * @param string $code Upper-case code.
	 * @return bool
	 */
	private static function is_code( $code ) {
		return is_string( $code ) && 1 === preg_match( '/^[A-Z]{3}$/', $code );
	}
}
