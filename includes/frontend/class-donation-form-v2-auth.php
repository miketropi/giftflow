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
			'endpoints'   => array(
				'login'        => add_query_arg( 'action', self::AJAX_LOGIN, admin_url( 'admin-ajax.php' ) ),
				'register'     => add_query_arg( 'action', self::AJAX_REGISTER, admin_url( 'admin-ajax.php' ) ),
				'lostPassword' => add_query_arg( 'action', self::AJAX_LOST, admin_url( 'admin-ajax.php' ) ),
			),
		);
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

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			// The same message for an unknown account and a wrong password.
			$this->record_failure( 'login' );
			$this->fail( 'invalid_credentials', __( 'The email or password is not correct.', 'giftflow' ) );
		}

		// wp_signon sets the cookie, but this request still runs as the visitor until the user is set.
		wp_set_current_user( $user->ID );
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
		// A password is not sanitized: that would change characters the donor typed. It is only compared or hashed.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$password   = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '';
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

		if ( email_exists( $email ) || username_exists( $email ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'email_exists', __( 'An account with this email already exists. Log in instead.', 'giftflow' ) );
		}

		$display_name = trim( $first_name . ' ' . $last_name );
		$user_id      = wp_insert_user(
			array(
				// The email is the username, as for accounts created after a donation.
				'user_login'   => $email,
				'user_email'   => $email,
				'user_pass'    => $password,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => '' !== $display_name ? $display_name : $email,
				'role'         => 'giftflow_donor',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			$this->record_failure( 'register' );
			$this->fail( 'registration_failed', __( 'The account could not be created. Try again.', 'giftflow' ) );
		}

		// Link the donor record that matches this email, creating it if needed, so the donor sees their donations.
		$donor_id = giftflow_get_donor_id_by_email( $email );
		if ( $donor_id ) {
			if ( '' !== $first_name ) {
				update_post_meta( $donor_id, '_first_name', $first_name );
			}
			if ( '' !== $last_name ) {
				update_post_meta( $donor_id, '_last_name', $last_name );
			}
		}

		// Same welcome mail as a WordPress registration.
		wp_new_user_notification( $user_id, null, 'user' );

		$user = get_user_by( 'id', $user_id );
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, false, is_ssl() );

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
}
