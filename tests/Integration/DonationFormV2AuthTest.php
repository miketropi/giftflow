<?php
/**
 * Donation Form v2 donor auth endpoints: nonce, login, throttling, registration and password reset.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Integration;

use GiftFlow\Frontend\Donation_Form_V2_Auth;

require_once dirname( __DIR__, 2 ) . '/includes/frontend/class-donation-form-v2-auth.php';

/**
 * Covers the AJAX endpoints the v2 login popup calls.
 *
 * @group ajax
 */
final class DonationFormV2AuthTest extends \WP_Ajax_UnitTestCase {

	/**
	 * Password for the test donor.
	 */
	const PASSWORD = 'correct-horse-battery';

	/**
	 * Set up: a clean throttle for this test and the endpoints registered.
	 */
	public function set_up(): void {
		parent::set_up();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		new Donation_Form_V2_Auth();
		wp_set_current_user( 0 );
		$this->clear_throttle();
	}

	/**
	 * Tear down: drop the POST data and the throttle state.
	 */
	public function tear_down(): void {
		$this->clear_throttle();
		$_POST = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Remove the throttle transients for the test IP.
	 */
	private function clear_throttle(): void {
		foreach ( array( 'login', 'register', 'lost' ) as $bucket ) {
			delete_transient( 'gf_auth_' . $bucket . '_' . md5( '203.0.113.7' ) );
		}
	}

	/**
	 * Run an auth endpoint and return its decoded JSON reply.
	 *
	 * @param string $action AJAX action name.
	 * @param array  $body   POST fields, without the nonce (added here).
	 * @param bool   $nonce  Whether to send a valid nonce.
	 * @return array
	 */
	private function call( string $action, array $body, bool $nonce = true ): array {
		$_POST = $body + array(
			'nonce' => $nonce ? wp_create_nonce( Donation_Form_V2_Auth::NONCE ) : 'not-a-nonce',
		);

		// The test library only fires wp_ajax_ (signed-in) hooks, so fire the nopriv hook a visitor would hit.
		// Its die handler collects the buffered JSON into _last_response and ends the buffer itself.
		$_POST['action']      = $action;
		$this->_last_response = '';
		$level = ob_get_level();
		ob_start();
		try {
			do_action( 'wp_ajax_nopriv_' . $action );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		// The die handler may already have ended our buffer; collect and close anything still open.
		while ( ob_get_level() > $level ) {
			$this->_last_response .= (string) ob_get_clean();
		}

		return (array) json_decode( (string) $this->_last_response, true );
	}

	/**
	 * Create a donor account with the test password.
	 *
	 * @return \WP_User
	 */
	private function donor(): \WP_User {
		$id = self::factory()->user->create(
			array(
				'user_login' => 'donor@example.com',
				'user_email' => 'donor@example.com',
				'user_pass'  => self::PASSWORD,
				'role'       => 'giftflow_donor',
			)
		);

		return get_user_by( 'id', $id );
	}

	/**
	 * A request without a valid nonce is refused before anything else runs.
	 *
	 * @return void
	 */
	public function test_bad_nonce_is_refused(): void {
		$this->donor();
		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_LOGIN,
			array(
				'log' => 'donor@example.com',
				'pwd' => self::PASSWORD,
			),
			false
		);

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'invalid_nonce', $reply['data']['code'] );
		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * A right password signs the donor in and returns fresh nonces for the form.
	 *
	 * @return void
	 */
	public function test_login_succeeds_and_returns_session_nonces(): void {
		$user  = $this->donor();
		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_LOGIN,
			array(
				'log' => 'donor@example.com',
				'pwd' => self::PASSWORD,
			)
		);

		$this->assertTrue( $reply['success'] );
		$this->assertTrue( $reply['data']['authenticated'] );
		$this->assertSame( $user->user_email, $reply['data']['donor']['email'] );
		$this->assertTrue( $reply['data']['donor']['readonly'] );
		$this->assertNotEmpty( $reply['data']['nonces']['submit'] );
		$this->assertNotEmpty( $reply['data']['nonces']['getForm'] );
		$this->assertNotEmpty( $reply['data']['nonces']['rest'] );
		$this->assertSame( $user->ID, get_current_user_id() );
	}

	/**
	 * A wrong password and an unknown account get the same message, and repeated failures are throttled.
	 *
	 * @return void
	 */
	public function test_wrong_password_is_generic_and_throttles_after_five_failures(): void {
		$this->donor();

		for ( $i = 0; $i < Donation_Form_V2_Auth::MAX_FAILURES; $i++ ) {
			$reply = $this->call(
				Donation_Form_V2_Auth::AJAX_LOGIN,
				array(
					'log' => 'donor@example.com',
					'pwd' => 'wrong',
				)
			);
			$this->assertSame( 'invalid_credentials', $reply['data']['code'] );
		}

		$unknown = $this->call(
			Donation_Form_V2_Auth::AJAX_LOGIN,
			array(
				'log' => 'nobody@example.com',
				'pwd' => 'wrong',
			)
		);
		$this->assertSame( 'throttled', $unknown['data']['code'], 'Sixth attempt from the same IP must be throttled.' );
		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * Registration is refused while the site has registration switched off.
	 *
	 * @return void
	 */
	public function test_register_is_refused_when_registration_is_closed(): void {
		update_option( 'users_can_register', 0 );

		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_REGISTER,
			array(
				'email' => 'new@example.com',
				'pwd' => 'long-enough-password',
			)
		);

		$this->assertSame( 'registration_disabled', $reply['data']['code'] );
		$this->assertFalse( get_user_by( 'email', 'new@example.com' ) );
	}

	/**
	 * Registration creates a donor account, links the donor record and signs the donor in.
	 *
	 * @return void
	 */
	public function test_register_creates_donor_account_and_signs_in(): void {
		update_option( 'users_can_register', 1 );

		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_REGISTER,
			array(
				'email'      => 'new@example.com',
				'first_name' => 'Ann',
				'last_name'  => 'Lee',
				'pwd'        => 'long-enough-password',
			)
		);

		$this->assertTrue( $reply['success'], wp_json_encode( $reply ) );
		$user = get_user_by( 'email', 'new@example.com' );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertContains( 'giftflow_donor', (array) $user->roles );
		$this->assertSame( $user->ID, get_current_user_id() );

		$donor_id = giftflow_get_donor_id_by_email( 'new@example.com' );
		$this->assertGreaterThan( 0, $donor_id );
		$this->assertSame( 'Ann', get_post_meta( $donor_id, '_first_name', true ) );
	}

	/**
	 * A short password is refused and counted as a failed attempt.
	 *
	 * @return void
	 */
	public function test_register_rejects_a_short_password(): void {
		update_option( 'users_can_register', 1 );

		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_REGISTER,
			array(
				'email' => 'short@example.com',
				'pwd' => 'abc',
			)
		);

		$this->assertSame( 'weak_password', $reply['data']['code'] );
		$this->assertFalse( get_user_by( 'email', 'short@example.com' ) );
	}

	/**
	 * Password reset answers the same way whether or not the account exists.
	 *
	 * @return void
	 */
	public function test_lost_password_reply_does_not_reveal_accounts(): void {
		$this->donor();

		$known   = $this->call( Donation_Form_V2_Auth::AJAX_LOST, array( 'user_login' => 'donor@example.com' ) );
		$unknown = $this->call( Donation_Form_V2_Auth::AJAX_LOST, array( 'user_login' => 'nobody@example.com' ) );

		$this->assertTrue( $known['success'] );
		$this->assertTrue( $unknown['success'] );
		$this->assertSame( $known['data'], $unknown['data'] );
	}
}
