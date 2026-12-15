<?php
/**
 * Donation Form v2 donor auth endpoints: nonce, login, throttling, registration and password reset.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Integration;

use GiftFlow\Frontend\Donation_Form_V2;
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
		add_filter( 'pre_http_request', array( $this, 'fake_google_tokeninfo' ), 10, 3 );
	}

	/**
	 * Claims that the fake Google tokeninfo endpoint returns. Null means the endpoint fails.
	 *
	 * @var array|null
	 */
	private $google_claims = null;

	/**
	 * Stand in for Google's tokeninfo endpoint so no test calls the network.
	 *
	 * @param mixed  $pre  Value from earlier filters.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	public function fake_google_tokeninfo( $pre, $args, $url ) {
		unset( $args );
		if ( false === strpos( $url, 'oauth2.googleapis.com/tokeninfo' ) ) {
			return $pre;
		}

		if ( null === $this->google_claims ) {
			return new \WP_Error( 'http_request_failed', 'offline' );
		}

		return array(
			'response' => array(
				'code' => 200,
				'message' => 'OK',
			),
			'body'     => wp_json_encode( $this->google_claims ),
			'headers'  => array(),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Turn Google sign-in on with a test Client ID.
	 *
	 * @return void
	 */
	private function enable_google(): void {
		update_option(
			'giftflow_options_with_api_keys_options',
			array(
				'google_login' => array(
					'google_login_enabled'   => true,
					'google_login_client_id' => 'test-client.apps.googleusercontent.com',
				),
			)
		);
	}

	/**
	 * Valid Google claims for an email, with the nonce that the button was issued.
	 *
	 * @param string $email Email in the token.
	 * @param string $nonce Nonce from the Google config.
	 * @return array
	 */
	private function google_claims_for( string $email, string $nonce ): array {
		return array(
			'aud'            => 'test-client.apps.googleusercontent.com',
			'iss'            => 'https://accounts.google.com',
			'exp'            => (string) ( time() + 600 ),
			'nonce'          => $nonce,
			'email'          => $email,
			'email_verified' => 'true',
			'given_name'     => 'Ann',
			'family_name'    => 'Lee',
		);
	}

	/**
	 * Run the Google endpoint with a credential and a nonce.
	 *
	 * @param string $nonce Nonce to send.
	 * @return array
	 */
	private function call_google( string $nonce ): array {
		return $this->call(
			Donation_Form_V2_Auth::AJAX_GOOGLE,
			array(
				'credential'   => 'header.payload.signature',
				'google_nonce' => $nonce,
			)
		);
	}

	/**
	 * Tear down: drop the POST data and the throttle state.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_google_tokeninfo' ), 10 );
		$this->google_claims = null;
		delete_option( 'giftflow_options_with_api_keys_options' );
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
	 * The nonces in the login reply must be valid for the new session, not the visitor's.
	 *
	 * The cookie is set in the same request, so the nonces are only valid if the new logged-in cookie
	 * is visible to WordPress from $_COOKIE.
	 *
	 * @return void
	 */
	public function test_login_nonces_are_bound_to_the_new_session(): void {
		$this->donor();
		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_LOGIN,
			array(
				'log' => 'donor@example.com',
				'pwd' => self::PASSWORD,
			)
		);

		$this->assertTrue( $reply['success'] );
		$this->assertNotEmpty( isset( $_COOKIE[ LOGGED_IN_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) : '' );
		$this->assertNotSame( '', wp_get_session_token() );

		$this->assertNotFalse( wp_verify_nonce( $reply['data']['nonces']['rest'], 'wp_rest' ) );
		$this->assertNotFalse( wp_verify_nonce( $reply['data']['nonces']['submit'], Donation_Form_V2::NONCE_SUBMIT ) );
		$this->assertNotFalse( wp_verify_nonce( $reply['data']['nonces']['getForm'], Donation_Form_V2::NONCE_GET_FORM ) );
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
				'pwd'         => 'long-enough-password',
				'pwd_confirm' => 'long-enough-password',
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
				'pwd'         => 'long-enough-password',
				'pwd_confirm' => 'long-enough-password',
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
	 * A confirmation that does not match is refused and no account is created.
	 *
	 * @return void
	 */
	public function test_register_rejects_mismatched_confirmation(): void {
		update_option( 'users_can_register', 1 );
		$reply = $this->call(
			Donation_Form_V2_Auth::AJAX_REGISTER,
			array(
				'email'       => 'mismatch@example.com',
				'first_name'  => 'Ann',
				'last_name'   => 'Lee',
				'pwd'         => 'long-enough-password',
				'pwd_confirm' => 'long-enough-passwore',
			)
		);

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'password_mismatch', $reply['data']['code'] );
		$this->assertFalse( get_user_by( 'email', 'mismatch@example.com' ) );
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

	/**
	 * Google sign-in is off until the switch is on and a Client ID is saved.
	 *
	 * @return void
	 */
	public function test_google_is_disabled_without_client_id(): void {
		$this->assertFalse( Donation_Form_V2_Auth::google_config()['enabled'] );

		update_option( 'giftflow_options_with_api_keys_options', array( 'google_login' => array( 'google_login_enabled' => true ) ) );
		$this->assertFalse( Donation_Form_V2_Auth::google_config()['enabled'] );
	}

	/**
	 * An existing donor signs in with a verified Google token.
	 *
	 * @return void
	 */
	public function test_google_signs_in_existing_donor(): void {
		$this->enable_google();
		$user   = $this->donor();
		$config = Donation_Form_V2_Auth::google_config();
		$this->google_claims = $this->google_claims_for( 'donor@example.com', $config['nonce'] );

		$reply = $this->call_google( $config['nonce'] );

		$this->assertTrue( $reply['success'] );
		$this->assertTrue( $reply['data']['authenticated'] );
		$this->assertSame( $user->ID, get_current_user_id() );
	}

	/**
	 * A new email creates a donor with the Google name and no password the donor chose.
	 *
	 * @return void
	 */
	public function test_google_creates_donor_for_a_new_email(): void {
		$this->enable_google();
		$config = Donation_Form_V2_Auth::google_config();
		$this->google_claims = $this->google_claims_for( 'new.donor@example.com', $config['nonce'] );

		$reply = $this->call_google( $config['nonce'] );

		$this->assertTrue( $reply['success'] );
		$user = get_user_by( 'email', 'new.donor@example.com' );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertContains( 'giftflow_donor', $user->roles );
		$this->assertSame( 'Ann', $user->first_name );
		$this->assertSame( 'Lee', $user->last_name );
		$this->assertSame( $user->ID, get_current_user_id() );
	}

	/**
	 * A staff account with the same email is refused and never linked.
	 *
	 * @return void
	 */
	public function test_google_refuses_a_staff_account(): void {
		$this->enable_google();
		self::factory()->user->create(
			array(
				'user_login' => 'editor@example.com',
				'user_email' => 'editor@example.com',
				'role'       => 'editor',
			)
		);
		$config = Donation_Form_V2_Auth::google_config();
		$this->google_claims = $this->google_claims_for( 'editor@example.com', $config['nonce'] );

		$reply = $this->call_google( $config['nonce'] );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'google_staff_account', $reply['data']['code'] );
		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * A Google nonce works once. A second use is refused.
	 *
	 * @return void
	 */
	public function test_google_nonce_is_single_use(): void {
		$this->enable_google();
		$config = Donation_Form_V2_Auth::google_config();
		$this->google_claims = $this->google_claims_for( 'new.donor@example.com', $config['nonce'] );

		$this->assertTrue( $this->call_google( $config['nonce'] )['success'] );

		wp_set_current_user( 0 );
		$this->clear_throttle();
		$reply = $this->call_google( $config['nonce'] );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'google_invalid_token', $reply['data']['code'] );
	}

	/**
	 * A token issued for another client ID is refused.
	 *
	 * @return void
	 */
	public function test_google_rejects_a_token_for_another_client(): void {
		$this->enable_google();
		$config = Donation_Form_V2_Auth::google_config();
		$claims = $this->google_claims_for( 'new.donor@example.com', $config['nonce'] );
		$claims['aud'] = 'someone-else.apps.googleusercontent.com';
		$this->google_claims = $claims;

		$reply = $this->call_google( $config['nonce'] );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'google_invalid_token', $reply['data']['code'] );
	}

	/**
	 * An unverified Google email is refused.
	 *
	 * @return void
	 */
	public function test_google_rejects_an_unverified_email(): void {
		$this->enable_google();
		$config = Donation_Form_V2_Auth::google_config();
		$claims = $this->google_claims_for( 'new.donor@example.com', $config['nonce'] );
		$claims['email_verified'] = 'false';
		$this->google_claims = $claims;

		$reply = $this->call_google( $config['nonce'] );

		$this->assertFalse( $reply['success'] );
		$this->assertSame( 'google_unverified_email', $reply['data']['code'] );
		$this->assertFalse( get_user_by( 'email', 'new.donor@example.com' ) );
	}
}
