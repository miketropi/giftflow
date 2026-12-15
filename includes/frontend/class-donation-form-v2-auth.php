<?php
/**
 * Donor sign-in, registration and password reset for Donation Form v2.
 *
 * The form talks to these endpoints over AJAX, so a donor can log in, register or
 * reset a password without leaving the page. Every response that changes the
 * session returns fresh nonces, because WordPress ties nonces to the session that
 * created them.
 *
 * @package GiftFlow\Frontend
 */

namespace GiftFlow\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Donation Form v2 donor authentication endpoints.
 */
class Donation_Form_V2_Auth {

	const AJAX_LOGIN    = 'giftflow_donor_auth_login';
	const AJAX_REGISTER = 'giftflow_donor_auth_register';
	const AJAX_LOST     = 'giftflow_donor_auth_lost_password';

	/**
	 * AJAX action: sign in or sign up with a Google ID token.
	 */
	const AJAX_GOOGLE = 'giftflow_donor_auth_google';

	/**
	 * Transient prefix for the one-time nonce issued with the Google button.
	 */
	const GOOGLE_NONCE_PREFIX = 'gf_google_nonce_';

	/**
	 * Seconds a Google nonce stays valid after the page is built.
	 */
	const GOOGLE_NONCE_TTL = 600;

	/**
	 * Google's token check endpoint. It verifies the signature on Google's side.
	 */
	const GOOGLE_TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

	/**
	 * Nonce for the auth endpoints. Created while logged out, so it is valid for the first sign-in.
	 */
	const NONCE = 'giftflow_donor_auth';

	/**
	 * Failed attempts allowed per IP in one window.
	 */
	const MAX_FAILURES = 5;

	/**
	 * Length of the throttle window, in seconds.
	 */
	const WINDOW = 900;

	/**
	 * Minimum password length for new accounts.
	 */
	const MIN_PASSWORD_LENGTH = 8;

	/**
	 * Constructor. Registers the endpoints for visitors who are not logged in.
	 */
	public function __construct() {
		add_action( 'wp_ajax_nopriv_' . self::AJAX_LOGIN, array( $this, 'ajax_login' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_REGISTER, array( $this, 'ajax_register' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_LOST, array( $this, 'ajax_lost_password' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_GOOGLE, array( $this, 'ajax_google' ) );
	}

	/**
	 * Config block for the front end: endpoints, the nonce and whether registration is open.
	 *
	 * @return array
	 */
	public static function config() {
		return array(
			'canRegister' => (bool) get_option( 'users_can_register' ),
			'nonce'       => wp_create_nonce( self::NONCE ),
			'google'      => self::google_config(),
			'endpoints'   => array(
				'login'        => add_query_arg( 'action', self::AJAX_LOGIN, admin_url( 'admin-ajax.php' ) ),
				'register'     => add_query_arg( 'action', self::AJAX_REGISTER, admin_url( 'admin-ajax.php' ) ),
				'lostPassword' => add_query_arg( 'action', self::AJAX_LOST, admin_url( 'admin-ajax.php' ) ),
				'google'       => add_query_arg( 'action', self::AJAX_GOOGLE, admin_url( 'admin-ajax.php' ) ),
			),
		);
	}

	/**
	 * Google sign-in config for the front end. Disabled unless the switch is on and a Client ID is saved.
	 *
	 * Each call issues a one-time nonce. The token must carry it, so a token cannot be replayed.
	 *
	 * @return array
	 */
	public static function google_config() {
		$client_id = self::google_client_id();

		if ( '' === $client_id ) {
			return array( 'enabled' => false );
		}

		$nonce = wp_generate_password( 32, false );
		set_transient( self::GOOGLE_NONCE_PREFIX . $nonce, 1, self::GOOGLE_NONCE_TTL );

		return array(
			'enabled'  => true,
			'clientId' => $client_id,
			'nonce'    => $nonce,
		);
	}

	/**
	 * The saved Google Client ID, or an empty string when Google sign-in is off.
	 *
	 * @return string
	 */
	private static function google_client_id() {
		$options = get_option( 'giftflow_options_with_api_keys_options', array() );
		$login   = isset( $options['google_login'] ) && is_array( $options['google_login'] ) ? $options['google_login'] : array();

		if ( empty( $login['google_login_enabled'] ) || empty( $login['google_login_client_id'] ) ) {
			return '';
		}

		return trim( (string) $login['google_login_client_id'] );
	}

	/**
	 * AJAX: sign in with username or email and password.
	 */
	public function ajax_login() {
		$this->check_nonce();
		$this->check_throttle( 'login' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by check_nonce().
		$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
		// A password is not sanitized: that would change characters the donor typed. It is only compared or hashed.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '';
		$remember = ! empty( $_POST['remember'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $login || '' === $password ) {
			$this->fail( 'missing_fields', __( 'Enter your email or username and your password.', 'giftflow' ) );
		}

		$user = wp_authenticate( $login, $password );

		if ( is_wp_error( $user ) ) {
			// The same message for an unknown account and a wrong password.
			$this->record_failure( 'login' );
			$this->fail( 'invalid_credentials', __( 'The email or password is not correct.', 'giftflow' ) );
		}

		$this->sign_in_user( $user, $remember );
		$this->clear_failures( 'login' );
		wp_send_json_success( $this->session_payload( $user ) );
	}

	/**
	 * AJAX: create a donor account and sign the donor in.
	 */
	public function ajax_register() {
		$this->check_nonce();

		if ( ! get_option( 'users_can_register' ) ) {
			$this->fail( 'registration_disabled', __( 'Registration is not open on this site.', 'giftflow' ) );
		}

		$this->check_throttle( 'register' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by check_nonce().
		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		// Passwords are not sanitized: that would change characters the donor typed. They are only compared or hashed.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password   = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$confirm    = isset( $_POST['pwd_confirm'] ) ? (string) wp_unslash( $_POST['pwd_confirm'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $email || '' === $password ) {
			$this->fail( 'missing_fields', __( 'Enter your email and a password.', 'giftflow' ) );
		}

		if ( ! is_email( $email ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'invalid_email', __( 'Enter a valid email address.', 'giftflow' ) );
		}

		if ( strlen( $password ) < self::MIN_PASSWORD_LENGTH ) {
			$this->record_failure( 'register' );
			$this->fail(
				'weak_password',
				sprintf(
					/* translators: %d: minimum password length. */
					__( 'Use at least %d characters for the password.', 'giftflow' ),
					self::MIN_PASSWORD_LENGTH
				)
			);
		}

		if ( ! hash_equals( $password, $confirm ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'password_mismatch', __( 'The passwords do not match.', 'giftflow' ) );
		}

		if ( email_exists( $email ) || username_exists( $email ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'email_exists', __( 'An account with this email already exists. Log in instead.', 'giftflow' ) );
		}

		$user_id = $this->create_donor_account( $email, $first_name, $last_name, $password );

		if ( is_wp_error( $user_id ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'registration_failed', __( 'The account could not be created. Try again.', 'giftflow' ) );
		}

		$this->link_donor_record( $email, $first_name, $last_name );

		// Same welcome mail as a WordPress registration.
		wp_new_user_notification( $user_id, null, 'user' );

		$user = get_user_by( 'id', $user_id );
		$this->sign_in_user( $user, false );

		$this->clear_failures( 'register' );
		wp_send_json_success( $this->session_payload( $user ) );
	}

	/**
	 * AJAX: send a password reset link. The reply is the same whether or not the account exists.
	 */
	public function ajax_lost_password() {
		$this->check_nonce();
		$this->check_throttle( 'lost' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by check_nonce().
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';

		if ( '' === $login ) {
			$this->fail( 'missing_fields', __( 'Enter your email or username.', 'giftflow' ) );
		}

		// Counted on every attempt, so the form cannot be used to send mail in bulk.
		$this->record_failure( 'lost' );
		retrieve_password( $login );

		wp_send_json_success(
			array(
				'message' => __( 'If an account matches that email or username, a reset link is on its way.', 'giftflow' ),
			)
		);
	}

	/**
	 * Payload sent after a session changes: who is signed in, and nonces that work for that session.
	 *
	 * @param \WP_User $user Signed-in user.
	 * @return array
	 */
	/**
	 * Create the WordPress account for a donor. The email is the username, as for accounts created after a donation.
	 *
	 * @param string $email      Verified email address.
	 * @param string $first_name First name, may be empty.
	 * @param string $last_name  Last name, may be empty.
	 * @param string $password   Password to set.
	 * @return int|\WP_Error User ID, or the error from wp_insert_user().
	 */
	private function create_donor_account( $email, $first_name, $last_name, $password ) {
		$display_name = trim( $first_name . ' ' . $last_name );

		return wp_insert_user(
			array(
				'user_login'   => $email,
				'user_email'   => $email,
				'user_pass'    => $password,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => '' !== $display_name ? $display_name : $email,
				'role'         => 'giftflow_donor',
			)
		);
	}

	/**
	 * Link the donor record that matches this email, so the donor sees their donations.
	 *
	 * @param string $email      Email address.
	 * @param string $first_name First name, may be empty.
	 * @param string $last_name  Last name, may be empty.
	 * @return void
	 */
	private function link_donor_record( $email, $first_name, $last_name ) {
		$donor_id = giftflow_get_donor_id_by_email( $email );

		if ( ! $donor_id ) {
			return;
		}

		if ( '' !== $first_name ) {
			update_post_meta( $donor_id, '_first_name', $first_name );
		}

		if ( '' !== $last_name ) {
			update_post_meta( $donor_id, '_last_name', $last_name );
		}
	}

	/**
	 * AJAX: sign in or sign up with a Google ID token.
	 *
	 * Existing donor: signed in. Existing staff or other account: refused, never linked. No account: a donor is created with no password.
	 */
	public function ajax_google() {
		$this->check_nonce();
		$this->check_throttle( 'login' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by check_nonce().
		$credential = isset( $_POST['credential'] ) ? sanitize_text_field( wp_unslash( $_POST['credential'] ) ) : '';
		$nonce      = isset( $_POST['google_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['google_nonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The nonce is single use: consume it before the token is checked.
		$nonce_key = self::GOOGLE_NONCE_PREFIX . $nonce;
		$issued    = '' !== $nonce && false !== get_transient( $nonce_key );
		delete_transient( $nonce_key );

		if ( '' === $credential || ! $issued ) {
			$this->record_failure( 'login' );
			$this->fail_google( 'google_invalid_token', __( 'Google sign-in failed. Try again.', 'giftflow' ) );
		}

		$claims = $this->verify_google_token( $credential, $nonce );

		if ( is_wp_error( $claims ) ) {
			$this->record_failure( 'login' );
			$this->fail_google( $claims->get_error_code(), $claims->get_error_message() );
		}

		$email      = sanitize_email( $claims['email'] );
		$first_name = isset( $claims['given_name'] ) ? sanitize_text_field( $claims['given_name'] ) : '';
		$last_name  = isset( $claims['family_name'] ) ? sanitize_text_field( $claims['family_name'] ) : '';
		$existing   = get_user_by( 'email', $email );

		if ( $existing ) {
			if ( ! in_array( 'giftflow_donor', (array) $existing->roles, true ) ) {
				// Staff and other accounts are never linked to Google. The message does not count as a failed attempt.
				$this->fail_google( 'google_staff_account', __( 'This email is used for a staff account. Log in with your password.', 'giftflow' ) );
			}

			$user = $existing;
		} else {
			$user_id = $this->create_donor_account( $email, $first_name, $last_name, wp_generate_password( 32, true, true ) );

			if ( is_wp_error( $user_id ) ) {
				$this->record_failure( 'login' );
				$this->fail_google( 'registration_failed', __( 'The account could not be created. Try again.', 'giftflow' ) );
			}

			$this->link_donor_record( $email, $first_name, $last_name );
			// Same welcome mail as a password sign-up. It includes a link to set a password.
			wp_new_user_notification( $user_id, null, 'user' );
			$user = get_user_by( 'id', $user_id );
		}

		$this->sign_in_user( $user, false );
		$this->clear_failures( 'login' );
		wp_send_json_success( $this->session_payload( $user ) );
	}

	/**
	 * Check a Google ID token with Google and return its claims.
	 *
	 * @param string $credential The ID token from Google Identity Services.
	 * @param string $nonce      The one-time nonce issued with the button.
	 * @return array|\WP_Error Verified claims, or an error with a code the form shows.
	 */
	private function verify_google_token( $credential, $nonce ) {
		$client_id = self::google_client_id();

		if ( '' === $client_id ) {
			return new \WP_Error( 'google_disabled', __( 'Google sign-in is not available.', 'giftflow' ) );
		}

		$response = wp_remote_get(
			add_query_arg( 'id_token', $credential, self::GOOGLE_TOKENINFO_URL ),
			array( 'timeout' => 10 )
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'google_invalid_token', __( 'Google sign-in failed. Try again.', 'giftflow' ) );
		}

		$claims = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $claims ) || empty( $claims['email'] ) || ! is_email( $claims['email'] ) ) {
			return new \WP_Error( 'google_invalid_token', __( 'Google sign-in failed. Try again.', 'giftflow' ) );
		}

		$issuers = array( 'accounts.google.com', 'https://accounts.google.com' );
		$valid   = isset( $claims['aud'] ) && $claims['aud'] === $client_id
			&& isset( $claims['iss'] ) && in_array( $claims['iss'], $issuers, true )
			&& isset( $claims['exp'] ) && (int) $claims['exp'] > time()
			&& isset( $claims['nonce'] ) && hash_equals( $nonce, (string) $claims['nonce'] );

		if ( ! $valid ) {
			return new \WP_Error( 'google_invalid_token', __( 'Google sign-in failed. Try again.', 'giftflow' ) );
		}

		if ( ! filter_var( $claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return new \WP_Error( 'google_unverified_email', __( 'Your Google email is not verified.', 'giftflow' ) );
		}

		return $claims;
	}

	/**
	 * Sign the user in for this request and the next ones.
	 *
	 * WordPress sets the logged-in cookie in the response, but this request still reads the old
	 * $_COOKIE. The REST and form nonces created afterwards take their session from $_COOKIE, so they
	 * would be bound to the visitor's session and fail on the next call. The hook copies the new cookie
	 * value into $_COOKIE before those nonces are created.
	 *
	 * @param WP_User $user     The user to sign in.
	 * @param bool    $remember Keep the session across browser restarts.
	 */
	private function sign_in_user( $user, $remember ) {
		$sync_cookie = static function ( $logged_in_cookie ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in_cookie;
		};

		add_action( 'set_logged_in_cookie', $sync_cookie, 10, 1 );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		remove_action( 'set_logged_in_cookie', $sync_cookie, 10 );
	}

	/**
	 * Build the session payload: donor details and the nonces for the signed-in donor.
	 *
	 * @param WP_User $user The signed-in user.
	 * @return array
	 */
	private function session_payload( $user ) {
		return array(
			'authenticated' => true,
			'donor'         => array(
				'name'     => (string) $user->display_name,
				'email'    => (string) $user->user_email,
				'readonly' => true,
			),
			'nonces'        => array(
				'getForm' => wp_create_nonce( Donation_Form_V2::NONCE_GET_FORM ),
				'submit'  => wp_create_nonce( Donation_Form_V2::NONCE_SUBMIT ),
				// REST cookie auth: add-on blocks (rewards) that call the REST API need this for the signed-in user.
				'rest'    => wp_create_nonce( 'wp_rest' ),
			),
		);
	}

	/**
	 * Check the auth nonce. Sends an error and stops when it fails.
	 */
	private function check_nonce() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the check itself.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			$this->fail( 'invalid_nonce', __( 'Your session has expired. Reload the page and try again.', 'giftflow' ), 403 );
		}
	}

	/**
	 * Stop when this IP has too many recent failures for the bucket.
	 *
	 * @param string $bucket Bucket name: login, register or lost.
	 */
	private function check_throttle( $bucket ) {
		if ( (int) get_transient( $this->throttle_key( $bucket ) ) >= self::MAX_FAILURES ) {
			$this->fail( 'throttled', __( 'Too many attempts. Wait a few minutes and try again.', 'giftflow' ), 429 );
		}
	}

	/**
	 * Count one failed attempt for this IP.
	 *
	 * @param string $bucket Bucket name.
	 */
	private function record_failure( $bucket ) {
		$key = $this->throttle_key( $bucket );
		set_transient( $key, (int) get_transient( $key ) + 1, self::WINDOW );
	}

	/**
	 * Forget the failures for this IP after a success.
	 *
	 * @param string $bucket Bucket name.
	 */
	private function clear_failures( $bucket ) {
		delete_transient( $this->throttle_key( $bucket ) );
	}

	/**
	 * Transient key for a bucket and the client IP.
	 *
	 * @param string $bucket Bucket name.
	 * @return string
	 */
	private function throttle_key( $bucket ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return 'gf_auth_' . sanitize_key( $bucket ) . '_' . md5( $ip );
	}

	/**
	 * Send a JSON error and stop.
	 *
	 * @param string $code    Machine-readable code for the form.
	 * @param string $message Message for the donor.
	 * @param int    $status  HTTP status.
	 */
	private function fail( $code, $message, $status = 400 ) {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * Send a Google error. The reply carries a fresh one-time nonce, because the nonce just used is spent.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message for the donor.
	 * @return void
	 */
	private function fail_google( $code, $message ) {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => $message,
				'google'  => self::google_config(),
			),
			400
		);
	}
}
