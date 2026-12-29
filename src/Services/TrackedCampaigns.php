<?php
/**
 * Campaigns an admin tracks on the dashboard, stored per user.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and saves the tracked-campaign selection (user meta `giftflow_tracked_campaigns`).
 *
 * The selection is an ordered list of at most six published campaign IDs. With no selection the dashboard shows
 * the three active campaigns with the highest progress.
 */
final class TrackedCampaigns {

	/**
	 * User meta key.
	 */
	const META = 'giftflow_tracked_campaigns';

	/**
	 * Most campaigns one admin can track.
	 */
	const MAX = 6;

	/**
	 * Campaigns shown when nothing is selected.
	 */
	const DEFAULT_COUNT = 3;

	/**
	 * Capability needed to read or change the selection.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Check the capability and the REST nonce (`wp_rest`, sent as X-WP-Nonce).
	 *
	 * @param string|null $nonce Nonce from the request.
	 * @return true|\WP_Error
	 */
	public static function permission( $nonce ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to manage tracked campaigns.', 'giftflow' ),
				array( 'status' => function_exists( 'rest_authorization_required_code' ) ? rest_authorization_required_code() : 403 )
			);
		}

		if ( ! is_string( $nonce ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'rest_cookie_invalid_nonce',
				__( 'Your session has expired. Reload the page and try again.', 'giftflow' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Turn raw input into an ordered list of unique positive IDs.
	 *
	 * @param mixed $raw IDs as an array (or one ID).
	 * @return int[]|\WP_Error The IDs, or an error when there are more than MAX.
	 */
	public static function sanitize_ids( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return array();
		}

		$ids = array();

		foreach ( (array) $raw as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$id = absint( $value );

			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		if ( count( $ids ) > self::MAX ) {
			return new \WP_Error(
				'giftflow_tracked_campaigns_limit',
				/* translators: %d: most campaigns that can be tracked. */
				sprintf( __( 'You can track up to %d campaigns.', 'giftflow' ), self::MAX ),
				array( 'status' => 400 )
			);
		}

		return $ids;
	}

	/**
	 * Whether a campaign can be tracked: a published `campaign` post.
	 *
	 * @param int $campaign_id Post ID.
	 * @return bool
	 */
	public static function is_trackable( $campaign_id ) {
		$campaign_id = absint( $campaign_id );

		return $campaign_id > 0
			&& 'campaign' === get_post_type( $campaign_id )
			&& 'publish' === get_post_status( $campaign_id );
	}

	/**
	 * The stored selection, in the admin's order, without checking the posts.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function stored( $user_id ) {
		$ids = self::sanitize_ids( get_user_meta( absint( $user_id ), self::META, true ) );

		// A value stored by older code may be longer than the cap: keep the first MAX.
		if ( is_wp_error( $ids ) ) {
			$raw = array_values( array_filter( array_map( 'absint', (array) get_user_meta( absint( $user_id ), self::META, true ) ) ) );
			$ids = array_slice( array_values( array_unique( $raw ) ), 0, self::MAX );
		}

		return $ids;
	}

	/**
	 * The selection split into campaigns that can be shown and IDs that are no longer published.
	 *
	 * Reading never writes: unavailable IDs stay stored until the admin saves, so the modal can show them.
	 *
	 * @param int $user_id User ID.
	 * @return array{selection: int[], unavailable: int[]}
	 */
	public static function read( $user_id ) {
		$selection   = array();
		$unavailable = array();

		foreach ( self::stored( $user_id ) as $id ) {
			if ( self::is_trackable( $id ) ) {
				$selection[] = $id;
			} else {
				$unavailable[] = $id;
			}
		}

		return array(
			'selection'   => $selection,
			'unavailable' => $unavailable,
		);
	}

	/**
	 * Save a selection. An empty list removes it, so the default list is shown again.
	 *
	 * @param int   $user_id User ID.
	 * @param mixed $raw     IDs in display order.
	 * @return int[]|\WP_Error The saved IDs.
	 */
	public static function save( $user_id, $raw ) {
		$user_id = absint( $user_id );

		if ( $user_id <= 0 ) {
			return new \WP_Error( 'giftflow_tracked_campaigns_user', __( 'No user is signed in.', 'giftflow' ), array( 'status' => 401 ) );
		}

		$ids = self::sanitize_ids( $raw );

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$refused = array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return ! self::is_trackable( $id );
				}
			)
		);

		if ( ! empty( $refused ) ) {
			return new \WP_Error(
				'giftflow_tracked_campaigns_unavailable',
				/* translators: %s: comma-separated campaign IDs. */
				sprintf( __( 'Only published campaigns can be tracked. Remove: #%s.', 'giftflow' ), implode( ', #', $refused ) ),
				array(
					'status'      => 400,
					'unavailable' => $refused,
				)
			);
		}

		if ( empty( $ids ) ) {
			delete_user_meta( $user_id, self::META );
		} else {
			update_user_meta( $user_id, self::META, $ids );
		}

		return $ids;
	}

	/**
	 * The default list: published campaigns with status active, highest progress first, then newest ID.
	 *
	 * @return array{ids: int[], total: int} The first DEFAULT_COUNT IDs and the number of active campaigns.
	 */
	public static function default_ids() {
		$ids = get_posts(
			array(
				'post_type'      => 'campaign',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => '_status',
						'value' => 'active',
					),
				),
			)
		);

		$progress = array();

		foreach ( (array) $ids as $id ) {
			$id              = (int) $id;
			$progress[ $id ] = (float) giftflow_get_campaign_progress_percentage( $id );
		}

		uksort(
			$progress,
			static function ( $a, $b ) use ( $progress ) {
				return array( $progress[ $b ], $b ) <=> array( $progress[ $a ], $a );
			}
		);

		return array(
			'ids'   => array_slice( array_keys( $progress ), 0, self::DEFAULT_COUNT ),
			'total' => count( $progress ),
		);
	}
}
