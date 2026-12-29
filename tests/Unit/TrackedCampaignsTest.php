<?php
/**
 * Tracked campaigns: sanitizing, the unavailable list, the default order, the cap and the permission.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Services\TrackedCampaigns;
use GiftFlow\Tests\Support\SqliteWpdbTestCase;

/**
 * Covers GiftFlow\Services\TrackedCampaigns.
 */
final class TrackedCampaignsTest extends SqliteWpdbTestCase {

	/**
	 * Empty user meta and capability stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_user_meta'] = array();
		$GLOBALS['gf_stub_caps']      = array();
	}

	/**
	 * Reset the stores.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_user_meta'] = array();
		$GLOBALS['gf_stub_caps']      = array();
		parent::tearDown();
	}

	/**
	 * A published campaign with a goal and an active status.
	 *
	 * @param int    $id     Post ID.
	 * @param string $goal   Goal amount.
	 * @param string $status Campaign status meta.
	 * @param string $post_status Post status.
	 * @return void
	 */
	private function campaign( int $id, string $goal = '100', string $status = 'active', string $post_status = 'publish' ): void {
		$this->post(
			$id,
			'campaign',
			array(
				'_giftflow_campaign_currency' => 'USD',
				'_goal_amount'                => $goal,
				'_status'                     => $status,
			),
			$post_status
		);
	}

	/**
	 * IDs are made positive integers, unique, in the given order; junk is dropped.
	 *
	 * @return void
	 */
	public function testSanitizeIds(): void {
		$this->assertSame( array( 12, 5, 7 ), TrackedCampaigns::sanitize_ids( array( '12', 5, '5', 0, '-7', 'abc', array( 9 ), 12 ) ) );
		$this->assertSame( array(), TrackedCampaigns::sanitize_ids( null ) );
		$this->assertSame( array(), TrackedCampaigns::sanitize_ids( '' ) );
		$this->assertSame( array( 3 ), TrackedCampaigns::sanitize_ids( '3' ) );
	}

	/**
	 * More than six IDs is refused; six is fine.
	 *
	 * @return void
	 */
	public function testSixItemCap(): void {
		for ( $id = 1; $id <= 7; $id++ ) {
			$this->campaign( $id );
		}

		$this->assertSame( array( 1, 2, 3, 4, 5, 6 ), TrackedCampaigns::save( 9, array( 1, 2, 3, 4, 5, 6 ) ) );

		$error = TrackedCampaigns::save( 9, array( 1, 2, 3, 4, 5, 6, 7 ) );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'giftflow_tracked_campaigns_limit', $error->get_error_code() );
		$this->assertSame( array( 1, 2, 3, 4, 5, 6 ), $GLOBALS['gf_stub_user_meta'][9][ TrackedCampaigns::META ] );

		// A longer list stored by older code is cut to the first six on read.
		$GLOBALS['gf_stub_user_meta'][9][ TrackedCampaigns::META ] = array( 7, 6, 5, 4, 3, 2, 1 );
		$this->assertSame( array( 7, 6, 5, 4, 3, 2 ), TrackedCampaigns::stored( 9 ) );
	}

	/**
	 * Read keeps the admin's order, moves unpublished, trashed and deleted IDs to "unavailable", and writes nothing.
	 *
	 * @return void
	 */
	public function testReadSplitsUnavailableWithoutWriting(): void {
		$this->campaign( 20 );
		$this->campaign( 21, '100', 'active', 'draft' );
		$this->campaign( 22, '100', 'active', 'trash' );
		$this->campaign( 23 );
		$this->post( 24, 'donation', array() );

		$stored                                                    = array( 23, 21, 99, 22, 20, 24 );
		$GLOBALS['gf_stub_user_meta'][5][ TrackedCampaigns::META ] = $stored;

		$this->assertSame(
			array(
				'selection'   => array( 23, 20 ),
				'unavailable' => array( 21, 99, 22, 24 ),
			),
			TrackedCampaigns::read( 5 )
		);
		$this->assertSame( $stored, $GLOBALS['gf_stub_user_meta'][5][ TrackedCampaigns::META ] );
	}

	/**
	 * Saving an unpublished campaign is refused; an empty list clears the selection.
	 *
	 * @return void
	 */
	public function testSaveRefusesUnavailableAndClears(): void {
		$this->campaign( 30 );
		$this->campaign( 31, '100', 'active', 'draft' );

		$error = TrackedCampaigns::save( 5, array( 30, 31 ) );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'giftflow_tracked_campaigns_unavailable', $error->get_error_code() );
		$this->assertArrayNotHasKey( 5, $GLOBALS['gf_stub_user_meta'] );

		$this->assertSame( array( 30 ), TrackedCampaigns::save( 5, array( '30' ) ) );
		$this->assertSame( array( 30 ), $GLOBALS['gf_stub_user_meta'][5][ TrackedCampaigns::META ] );

		$this->assertSame( array(), TrackedCampaigns::save( 5, array() ) );
		$this->assertArrayNotHasKey( TrackedCampaigns::META, $GLOBALS['gf_stub_user_meta'][5] );

		$this->assertInstanceOf( \WP_Error::class, TrackedCampaigns::save( 0, array( 30 ) ) );
	}

	/**
	 * Selections are per user.
	 *
	 * @return void
	 */
	public function testSelectionIsPerUser(): void {
		$this->campaign( 40 );
		$this->campaign( 41 );

		TrackedCampaigns::save( 1, array( 40 ) );
		TrackedCampaigns::save( 2, array( 41, 40 ) );

		$this->assertSame( array( 40 ), TrackedCampaigns::read( 1 )['selection'] );
		$this->assertSame( array( 41, 40 ), TrackedCampaigns::read( 2 )['selection'] );
		$this->assertSame( array(), TrackedCampaigns::read( 3 )['selection'] );
	}

	/**
	 * Default: the three active published campaigns with the highest progress, ties by newest ID.
	 *
	 * @return void
	 */
	public function testDefaultOrder(): void {
		$this->campaign( 50 );
		$this->campaign( 51 );
		$this->campaign( 52 );
		$this->campaign( 53 );
		$this->campaign( 54, '100', 'closed' );
		$this->campaign( 55, '100', 'active', 'draft' );

		$this->donation( 60, 50, '10', 'USD' );
		$this->donation( 61, 51, '80', 'USD' );
		$this->donation( 62, 52, '40', 'USD' );
		$this->donation( 63, 54, '100', 'USD' );
		$this->donation( 64, 55, '100', 'USD' );

		$this->assertSame(
			array(
				'ids'   => array( 51, 52, 50 ),
				'total' => 4,
			),
			TrackedCampaigns::default_ids()
		);
	}

	/**
	 * Equal progress: the newer campaign (higher ID) comes first.
	 *
	 * @return void
	 */
	public function testDefaultOrderTieBreak(): void {
		$this->campaign( 70 );
		$this->campaign( 71 );

		$this->assertSame( array( 71, 70 ), TrackedCampaigns::default_ids()['ids'] );
	}

	/**
	 * Permission: manage_options and a valid wp_rest nonce are both needed.
	 *
	 * @return void
	 */
	public function testPermission(): void {
		$error = TrackedCampaigns::permission( 'valid-wp_rest' );
		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'rest_forbidden', $error->get_error_code() );

		$GLOBALS['gf_stub_caps'] = array( 'edit_posts' );
		$this->assertInstanceOf( \WP_Error::class, TrackedCampaigns::permission( 'valid-wp_rest' ) );

		$GLOBALS['gf_stub_caps'] = array( 'manage_options' );
		$this->assertTrue( TrackedCampaigns::permission( 'valid-wp_rest' ) );

		foreach ( array( null, '', 'bad', 'valid-other' ) as $nonce ) {
			$error = TrackedCampaigns::permission( $nonce );
			$this->assertInstanceOf( \WP_Error::class, $error );
			$this->assertSame( 'rest_cookie_invalid_nonce', $error->get_error_code() );
		}
	}
}
