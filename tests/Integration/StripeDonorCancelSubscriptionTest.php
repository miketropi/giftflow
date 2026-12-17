<?php
/**
 * Stripe subscription cancel from the donor side: ownership, ordering, renewals and the stale nonce.
 *
 * @package GiftFlow\Tests
 */

namespace GiftFlow\Tests\Integration;

use GiftFlow\Core\Donation_Event_History;
use GiftFlow\Gateways\Stripe_Gateway;
use GiftFlow\Vendor\Stripe\StripeClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Covers ajax_cancel_subscription() for donors, admins and stale nonces.
 *
 * @group ajax
 */
final class StripeDonorCancelSubscriptionTest extends \WP_Ajax_UnitTestCase {

	/**
	 * Subscription ids the fake Stripe client was asked to cancel.
	 *
	 * @var array<int,string>
	 */
	private static $cancelled = array();

	/**
	 * Stripe subscription id used by every donation in these tests.
	 *
	 * @var string
	 */
	private $subscription_id = 'sub_test_donor_cancel';

	/**
	 * Gateway under test, wired to the fake Stripe client.
	 *
	 * @var Stripe_Gateway
	 */
	private $gateway;

	/**
	 * Set up the gateway with a fake Stripe client and an AJAX context.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if ( ! defined( 'DOING_AJAX' ) ) {
			define( 'DOING_AJAX', true );
		}
		parent::setUp();
		add_filter( 'wp_doing_ajax', '__return_true' );
		self::$cancelled = array();

		$cancelled = &self::$cancelled;
		$client    = new class( $cancelled ) extends StripeClient {
			/**
			 * Stand-in for the Stripe subscriptions service.
			 *
			 * @var object
			 */
			public $subscriptions;

			/**
			 * Builds the fake client.
			 *
			 * @param array<int,string> $log Shared list of cancelled subscription ids.
			 */
			public function __construct( array &$log ) {
				parent::__construct( 'sk_test_giftflow_fake' );
				$this->subscriptions = new class( $log ) {
					/**
					 * Shared list of cancelled subscription ids.
					 *
					 * @var array<int,string>
					 */
					private $log;

					/**
					 * Keeps a reference to the shared log.
					 *
					 * @param array<int,string> $log Shared list of cancelled subscription ids.
					 */
					public function __construct( array &$log ) {
						$this->log = &$log;
					}

					/**
					 * Records the cancel instead of calling the Stripe API.
					 *
					 * @param string $id Subscription id.
					 * @return object
					 */
					public function cancel( $id ) {
						$this->log[] = $id;
						return (object) array(
							'id'     => $id,
							'status' => 'canceled',
						);
					}
				};
			}
		};

		$this->gateway = new class( $client ) extends Stripe_Gateway {
			/**
			 * Fake client returned for every environment.
			 *
			 * @var StripeClient
			 */
			private $fake;

			/**
			 * Stores the fake client and builds the gateway.
			 *
			 * @param StripeClient $fake Client returned for every environment.
			 */
			public function __construct( StripeClient $fake ) {
				$this->fake = $fake;
				parent::__construct();
			}

			/**
			 * Returns the fake client for any environment.
			 *
			 * @param string $environment Stripe environment.
			 * @return StripeClient
			 */
			public function client_for_environment( string $environment ): ?StripeClient {
				return $this->fake;
			}
		};
	}

	/**
	 * Remove the AJAX filter.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		parent::tearDown();
	}

	/**
	 * Creates a donor: a WP user with the donor role and a published donor record with the same email.
	 *
	 * @param string $email Donor email.
	 * @return array{user: int, donor: int}
	 */
	private function donor( string $email ): array {
		$user_id  = self::factory()->user->create(
			array(
				'user_email' => $email,
				'role'       => 'giftflow_donor',
			)
		);
		$donor_id = self::factory()->post->create(
			array(
				'post_type'   => 'donor',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $donor_id, '_email', $email );

		return array(
			'user'  => $user_id,
			'donor' => $donor_id,
		);
	}

	/**
	 * Creates a parent subscription donation owned by a donor.
	 *
	 * @param int $donor_id Donor record id.
	 * @return int Donation id.
	 */
	private function subscription_donation( int $donor_id ): int {
		$donation_id = self::factory()->post->create(
			array(
				'post_type'   => 'donation',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $donation_id, '_donor_id', $donor_id );
		update_post_meta( $donation_id, '_stripe_subscription_id', $this->subscription_id );
		update_post_meta( $donation_id, '_recurring_status', 'active' );

		return $donation_id;
	}

	/**
	 * Creates a renewal the way the Stripe webhook does: it copies _donor_id and the subscription id.
	 *
	 * @param int $parent_id Parent donation id.
	 * @param int $donor_id  Donor record id copied from the parent.
	 * @return int Renewal donation id.
	 */
	private function renewal_donation( int $parent_id, int $donor_id ): int {
		$renewal_id = self::factory()->post->create(
			array(
				'post_type'   => 'donation',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $renewal_id, '_donor_id', $donor_id );
		update_post_meta( $renewal_id, '_parent_donation_id', $parent_id );
		update_post_meta( $renewal_id, '_stripe_subscription_id', $this->subscription_id );

		return $renewal_id;
	}

	/**
	 * Calls the cancel handler as AJAX and decodes its JSON reply.
	 *
	 * @param int         $donation_id Donation id sent by the page.
	 * @param string|null $nonce       Nonce override; null sends a valid nonce.
	 * @return array<string,mixed>
	 */
	private function cancel( int $donation_id, ?string $nonce = null ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the handler verifies it; the test sends it.
		$_POST    = array(
			'action'      => 'giftflow_stripe_cancel_subscription',
			'donation_id' => (string) $donation_id,
			'nonce'       => null === $nonce ? wp_create_nonce( 'giftflow_stripe_nonce' ) : $nonce,
		);
		$_REQUEST = $_POST;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$die_handler = static function () {
			// An Error, not an Exception: the gateway's catch (\Exception) must not swallow the stop.
			return static function () {
				throw new \Error( 'ajax-done' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $die_handler, 100 );
		ob_start();
		try {
			$this->gateway->ajax_cancel_subscription();
		} catch ( \Error $e ) {
			unset( $e );
		}
		$body = ob_get_clean();
		remove_filter( 'wp_die_ajax_handler', $die_handler, 100 );

		$start    = strpos( $body, '{' );
		$response = false === $start ? null : json_decode( substr( $body, $start ), true );

		return is_array( $response ) ? $response : array();
	}

	/**
	 * Returns the cancel event for a donation, or null when none was logged.
	 *
	 * @param int $donation_id Donation id.
	 * @return object|null
	 */
	private function cancel_event( int $donation_id ) {
		foreach ( Donation_Event_History::get_by_donation( $donation_id ) as $row ) {
			if ( 'recurring_subscription_cancelled' === $row->event ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * A donor cancels a subscription they own; the event records that the donor did it.
	 *
	 * @return void
	 */
	public function test_donor_cancels_own_subscription(): void {
		$donor       = $this->donor( 'owner@example.test' );
		$donation_id = $this->subscription_donation( $donor['donor'] );
		wp_set_current_user( $donor['user'] );

		$reply = $this->cancel( $donation_id );

		$this->assertTrue( $reply['success'] );
		$this->assertSame( array( $this->subscription_id ), self::$cancelled );
		$this->assertSame( 'cancelled', get_post_meta( $donation_id, '_recurring_status', true ) );

		$event = $this->cancel_event( $donation_id );
		$this->assertNotNull( $event );
		$this->assertSame( 'Subscription cancelled by donor.', $event->note );
		$this->assertSame( 'donor', json_decode( $event->meta, true )['actor'] );
	}

	/**
	 * Ownership: a donor cannot cancel another donor's subscription by sending its donation id.
	 *
	 * @return void
	 */
	public function test_donor_cannot_cancel_another_donors_subscription(): void {
		$owner       = $this->donor( 'owner@example.test' );
		$intruder    = $this->donor( 'intruder@example.test' );
		$donation_id = $this->subscription_donation( $owner['donor'] );
		wp_set_current_user( $intruder['user'] );

		$reply = $this->cancel( $donation_id );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'Unauthorized', $reply['data']['message'] );
		$this->assertSame( array(), self::$cancelled );
		$this->assertSame( 'active', get_post_meta( $donation_id, '_recurring_status', true ) );
	}

	/**
	 * Ordering: a donation id of 0 is Unauthorized, and a logged-in user without a donor record is too.
	 *
	 * @return void
	 */
	public function test_missing_donation_and_user_without_donor_record_are_unauthorized(): void {
		$owner = $this->donor( 'owner@example.test' );
		$this->subscription_donation( $owner['donor'] );

		$stranger = self::factory()->user->create(
			array(
				'user_email' => 'stranger@example.test',
				'role'       => 'giftflow_donor',
			)
		);
		wp_set_current_user( $stranger );

		$zero = $this->cancel( 0 );
		$this->assertFalse( $zero['success'] );
		$this->assertSame( 'Unauthorized', $zero['data']['message'] );

		$no_record = $this->cancel( $this->subscription_donation( $owner['donor'] ) );
		$this->assertFalse( $no_record['success'] );
		$this->assertSame( 'Unauthorized', $no_record['data']['message'] );

		$this->assertSame( array(), self::$cancelled );
	}

	/**
	 * Renewals copy _donor_id from the parent: the owner can cancel through a renewal id, another donor cannot.
	 *
	 * @return void
	 */
	public function test_renewal_resolves_to_the_owning_donor(): void {
		$owner    = $this->donor( 'owner@example.test' );
		$intruder = $this->donor( 'intruder@example.test' );
		$parent   = $this->subscription_donation( $owner['donor'] );
		$renewal  = $this->renewal_donation( $parent, $owner['donor'] );

		wp_set_current_user( $intruder['user'] );
		$refused = $this->cancel( $renewal );
		$this->assertFalse( $refused['success'] );
		$this->assertSame( array(), self::$cancelled );

		wp_set_current_user( $owner['user'] );
		$allowed = $this->cancel( $renewal );
		$this->assertTrue( $allowed['success'] );
		$this->assertSame( array( $this->subscription_id ), self::$cancelled );
	}

	/**
	 * Admins can still cancel, and the event records that an admin did it.
	 *
	 * @return void
	 */
	public function test_admin_cancel_is_unchanged_and_logged_as_admin(): void {
		$owner       = $this->donor( 'owner@example.test' );
		$donation_id = $this->subscription_donation( $owner['donor'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$reply = $this->cancel( $donation_id );

		$this->assertTrue( $reply['success'] );
		$event = $this->cancel_event( $donation_id );
		$this->assertNotNull( $event );
		$this->assertSame( 'Subscription cancelled by admin.', $event->note );
		$this->assertSame( 'admin', json_decode( $event->meta, true )['actor'] );
	}

	/**
	 * A stale nonce returns a JSON error the page can show, not WordPress's bare "-1".
	 *
	 * @return void
	 */
	public function test_stale_nonce_returns_json_error(): void {
		$owner       = $this->donor( 'owner@example.test' );
		$donation_id = $this->subscription_donation( $owner['donor'] );
		wp_set_current_user( $owner['user'] );

		$reply = $this->cancel( $donation_id, 'stale-nonce' );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'Your session has expired. Reload the page and try again.', $reply['data']['message'] );
		$this->assertSame( array(), self::$cancelled );
	}
}
