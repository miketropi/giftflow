<?php
/**
 * Forms class for GiftFlow
 *
 * @package GiftFlow
 * @subpackage Frontend
 */

namespace GiftFlow\Frontend;

use GiftFlow\Core\Base;
use GiftFlow\Core\Donations;
use GiftFlow\Services\CheckoutExtension;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles donation form functionality
 */
class Forms extends Base {
	/**
	 * Initialize forms
	 */
	public function __construct() {
		parent::__construct();
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_giftflow_donation_form', array( $this, 'process_donation' ) );
		add_action( 'wp_ajax_nopriv_giftflow_donation_form', array( $this, 'process_donation' ) );
	}

	/**
	 * Enqueue required scripts and styles
	 */
	public function enqueue_scripts() {
		$new_css    = $this->get_plugin_dir() . 'build/frontend-common.css';
		$legacy_css = $this->get_plugin_dir() . 'assets/css/donation-form.bundle.css';

		if ( file_exists( $new_css ) ) {
			wp_enqueue_style( 'giftflow-donation-form', $this->get_plugin_url() . 'build/frontend-common.css', array(), $this->get_version() );
		} elseif ( file_exists( $legacy_css ) ) {
			wp_enqueue_style( 'giftflow-donation-form', $this->get_plugin_url() . 'assets/css/donation-form.bundle.css', array(), $this->get_version() );
		}

		// forms.bundle.js.
		wp_enqueue_script( 'giftflow-donation-forms', $this->get_plugin_url() . 'assets/js/forms.bundle.js', array( 'jquery' ), $this->get_version(), true );

		// localize script.
		wp_localize_script(
			'giftflow-donation-forms',
			'giftflowDonationForms',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'giftflow_donation_form' ),
			)
		);
	}

	/**
	 * Process donation form submission
	 *
	 * @return void
	 *
	 * Fields include:
	 * - anonymous_donation: boolean (true/false)
	 * - campaign_id: string (campaign post ID)
	 * - card_name: string (name on card)
	 * - donation_amount: string (donation amount)
	 * - donation_type: string (once/monthly/etc)
	 * - donor_email: string (email address)
	 * - donor_name: string (donor's name)
	 * - payment_method: string (payment method)
	 */
	public function process_donation() {
		// Reviewer Note: The incoming donation submission payload is intentionally left unmodified at this stage.
		// This design enables granular, field-specific validation and sanitization at the point where each value is used.
		// If you have questions about handling unsanitized inputs before later validation/sanitization, or require changes for security compliance, please let us know.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$raw_body = file_get_contents( 'php://input' );

		if ( empty( $raw_body ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid donation data', 'giftflow' ),
				)
			);
		}

		$payload = json_decode( $raw_body, true );

		if ( ! is_array( $payload ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid donation data', 'giftflow' ),
				)
			);
		}

		// sanitize data if it is an array, else sanitize the data.
		$fields = giftflow_sanitize_array( $payload, array( 'donor_message' ) );

		// The checkout extension payload is server-owned; never accept it from the browser.
		unset( $fields['_checkout_extension'] );

		// Preserve the exact decimal lexeme: `floatval()` below loses cents.
		$raw_amount = isset( $fields['donation_amount'] ) && is_scalar( $fields['donation_amount'] )
			? (string) $fields['donation_amount']
			: '';

		// convert amout to float.
		$fields['donation_amount'] = floatval( wp_unslash( isset( $fields['donation_amount'] ) ? $fields['donation_amount'] : 0 ) );

		// add filter to fields.
		$fields = apply_filters( 'giftflow_donation_form_fields', $fields );

		// giftflow_donation_form.
		check_ajax_referer( 'giftflow_donation_form', 'wp_nonce' );

		/**
		 * Hooks do_action before process donation.
		 *
		 * @see giftflow_donation_form_validate_recaptcha - 10
		 */
		do_action( 'giftflow_donation_form_before_process_donation', $fields );

		// Validate data.
		if ( ! $this->validate_donation_data( $fields ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid donation data', 'giftflow' ),
				)
			);
		}

		// Campaign currency rule: the donation is made in the campaign's currency, never in one sent by the browser.
		$campaign_currency = \GiftFlow\Services\CheckoutMoney::campaign_currency( (int) ( $fields['campaign_id'] ?? 0 ) );
		$posted_currency   = isset( $fields['currency'] ) && is_scalar( $fields['currency'] ) ? (string) $fields['currency'] : '';

		if ( '' !== trim( $posted_currency ) ) {
			$currency_check = \GiftFlow\Services\CheckoutMoney::require_campaign_currency( $posted_currency, (int) ( $fields['campaign_id'] ?? 0 ) );

			if ( is_wp_error( $currency_check ) ) {
				wp_send_json_error(
					array(
						'message' => $currency_check->get_error_message(),
						'code'    => 'currency_mismatch',
					)
				);
			}
		}

		// A payment method that cannot take the campaign currency is refused.
		if ( ! \GiftFlow\Gateways\Gateway_API::supports_currency( sanitize_text_field( (string) $fields['payment_method'] ), $campaign_currency ) ) {
			wp_send_json_error(
				array(
					'message' => \GiftFlow\Gateways\Gateway_API::unsupported_currency_message( $campaign_currency ),
				)
			);
		}

		// Let checkout extensions (e.g. Rewards) validate and own the payment intent.
		$checkout_context   = $this->build_checkout_context( $fields, $raw_amount );
		$checkout_extension = CheckoutExtension::prepare( $fields, $checkout_context );

		if ( is_wp_error( $checkout_extension ) ) {
			wp_send_json_error(
				array(
					'message' => $checkout_extension->get_error_message(),
					'code'    => $checkout_extension->get_error_code(),
				)
			);
		}

		if ( ! empty( $checkout_extension ) ) {
			// Server-owned key: kept apart from browser submitted fields.
			$fields['_checkout_extension'] = $checkout_extension;
		}

		// A replayable extension response means this exact request already
		// completed. Return the stored response instead of creating a second
		// donation or charging the provider again.
		$replay = self::replay_result( $checkout_extension );

		if ( null !== $replay ) {
			wp_send_json_success( $replay );

			return;
		}

		// Create donation record.
		$donation_id = $this->create_donation( $fields );

		if ( is_wp_error( $donation_id ) ) {
			CheckoutExtension::failed( $checkout_extension, $donation_id->get_error_code(), true );

			wp_send_json_error(
				array(
					'message' => $donation_id->get_error_message(),
				)
			);
		}

		// Bind the extension attempt to the real donation before any provider call.
		if ( ! empty( $checkout_extension ) ) {
			$bound = CheckoutExtension::bind(
				$checkout_extension,
				array(
					'donation_id' => $donation_id,
					'gateway'     => $checkout_context['gateway'],
				)
			);

			if ( is_wp_error( $bound ) ) {
				// A required extension refused the binding: the payment must not
				// start. The donation stays pending for administrator review.
				wp_send_json_error(
					array(
						'message' => $bound->get_error_message(),
						'code'    => $bound->get_error_code(),
					)
				);
			}
		}

		// Process payment.
		$payment_result = $this->process_payment( $fields, $donation_id );

		if ( is_wp_error( $payment_result ) ) {
			// The gateway reports definitive rejections itself; anything here may be uncertain.
			CheckoutExtension::failed( $checkout_extension, $payment_result->get_error_code(), false );

			wp_send_json_error(
				array(
					'message' => $payment_result->get_error_message(),
				)
			);
		}

		/**
		 * Fires after the gateway returned a non-error result.
		 *
		 * This is not proof that the payment settled: provider results such as
		 * Stripe `requires_action` arrive here too. Admin/donor notifications are
		 * registered on the donation status lifecycle instead.
		 *
		 * @see giftflow_auto_create_user_on_donation - 10
		 */
		do_action( 'giftflow_donation_after_payment_processed', $donation_id, $payment_result );

		wp_send_json_success(
			array(
				'message' => __( 'Donation processed successfully', 'giftflow' ),
				'donation_id' => $donation_id,
				'payment_result' => $payment_result,
			)
		);
	}

	/**
	 * Return a stored provider response for an already-completed identical request.
	 *
	 * The extension owns the decision: it returns the response only when the
	 * locked attempt row proves this exact request already finished. Anything
	 * else (unknown, in flight, no extension) returns `null` so Core continues
	 * normally.
	 *
	 * @param mixed $checkout_extension Validated extension data or an empty array.
	 * @return array|null
	 */
	private static function replay_result( $checkout_extension ) {
		if ( empty( $checkout_extension ) || ! is_array( $checkout_extension ) ) {
			return null;
		}

		if ( empty( $checkout_extension['replay_response'] ) || ! is_array( $checkout_extension['replay_response'] ) ) {
			return null;
		}

		return $checkout_extension['replay_response'];
	}

	/**
	 * Validate donation data

	 * @param array $data Donation data.
	 * @return bool
	 */
	private function validate_donation_data( $data ) {
		// Sanitize and validate donation amount.
		$donation_amount = isset( $data['donation_amount'] ) ? floatval( $data['donation_amount'] ) : 0;
		if ( $donation_amount <= 0 ) {
			return false;
		}

		// Sanitize and validate donor name.
		$donor_name = isset( $data['donor_name'] ) ? sanitize_text_field( $data['donor_name'] ) : '';
		$donor_email_raw = isset( $data['donor_email'] ) ? $data['donor_email'] : '';
		$donor_email = sanitize_email( $donor_email_raw );
		if ( empty( $donor_name ) || empty( $donor_email ) ) {
			return false;
		}

		// Validate email.
		if ( ! is_email( $donor_email ) ) {
			return false;
		}

		// Sanitize and validate payment method.
		$payment_method = isset( $data['payment_method'] ) ? sanitize_text_field( $data['payment_method'] ) : '';
		if ( empty( $payment_method ) ) {
			return false;
		}

		// Global amount bounds mirror the form's min/max attributes; the browser
		// hint is not a security boundary.
		$min_option = giftflow_get_options( 'min_amount', 'giftflow_general_options', 1 );
		$min_amount = is_numeric( $min_option ) && (float) $min_option > 0 ? (float) $min_option : 1;
		$max_option = giftflow_get_options( 'max_amount', 'giftflow_general_options', '' );
		$max_amount = is_numeric( $max_option ) && (float) $max_option > 0 ? (float) $max_option : 0;

		if ( $donation_amount < $min_amount ) {
			return false;
		}

		if ( $max_amount > 0 && $donation_amount > $max_amount ) {
			return false;
		}

		$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;

		if ( $campaign_id > 0 ) {
			$campaign = get_post( $campaign_id );

			// A closed, unpublished or non-campaign ID must not accept money.
			if ( ! $campaign || 'campaign' !== $campaign->post_type || 'publish' !== $campaign->post_status ) {
				return false;
			}

			if ( in_array( (string) get_post_meta( $campaign_id, '_status', true ), array( 'closed', 'pending' ), true ) ) {
				return false;
			}

			// Respect the campaign's donation-type switches.
			$donation_type = isset( $data['donation_type'] ) ? sanitize_text_field( (string) $data['donation_type'] ) : 'one-time';

			if ( 'recurring' === $donation_type && ! get_post_meta( $campaign_id, '_recurring', true ) ) {
				return false;
			}

			if ( 'recurring' !== $donation_type && ! get_post_meta( $campaign_id, '_one_time', true ) ) {
				return false;
			}

			// When custom amounts are disabled the amount must be one of the presets.
			$allow_custom = filter_var( get_post_meta( $campaign_id, '_allow_custom_donation_amounts', true ), FILTER_VALIDATE_BOOLEAN );

			if ( ! $allow_custom ) {
				$presets = giftflow_get_preset_donation_amounts_by_campaign( $campaign_id );
				$allowed = array();

				foreach ( (array) $presets as $preset ) {
					if ( isset( $preset['amount'] ) ) {
						$allowed[] = round( (float) $preset['amount'], 2 );
					}
				}

				if ( ! empty( $allowed ) && ! in_array( round( $donation_amount, 2 ), $allowed, true ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Build the server-resolved checkout context handed to checkout extensions.
	 *
	 * Everything here is derived from validated input or server state: the
	 * browser cannot supply the gateway, environment, currency or raw amount
	 * used for the extension contract.
	 *
	 * @param array  $fields     Sanitized donation fields.
	 * @param string $raw_amount Original decimal amount lexeme.
	 * @return array
	 */
	private function build_checkout_context( array $fields, $raw_amount ) {
		$gateway_id = isset( $fields['payment_method'] ) ? sanitize_text_field( (string) $fields['payment_method'] ) : '';
		$gateway    = \GiftFlow\Gateways\Gateway_Base::get_gateway( $gateway_id );

		$environment      = '';
		$provider_account = '';

		if ( $gateway && method_exists( $gateway, 'get_active_environment' ) ) {
			$environment = (string) $gateway->get_active_environment();
		}

		// Campaign currency rule: every gateway charges in the currency of the campaign.
		$currency = \GiftFlow\Gateways\Gateway_API::gateway_currency( (string) $gateway_id, isset( $fields['campaign_id'] ) ? (int) $fields['campaign_id'] : 0 );

		if ( $gateway && method_exists( $gateway, 'get_repository' ) && '' !== $environment ) {
			try {
				$profile = $gateway->get_repository()->get_profile( $environment );

				if ( is_array( $profile ) ) {
					foreach ( array( 'stripe_account_id', 'paypal_merchant_id', 'paypal_app_id' ) as $profile_key ) {
						if ( ! empty( $profile[ $profile_key ] ) ) {
							$provider_account = (string) $profile[ $profile_key ];
							break;
						}
					}
				}
			} catch ( \Throwable $e ) {
				$provider_account = '';
			}
		}

		$donation_type = isset( $fields['donation_type'] ) ? sanitize_text_field( (string) $fields['donation_type'] ) : '';

		return array(
			'gateway'          => $gateway_id,
			'environment'      => $environment,
			'currency'         => strtoupper( trim( $currency ) ),
			'raw_amount'       => (string) $raw_amount,
			'donation_type'    => $donation_type,
			'is_recurring'     => 'recurring' === $donation_type,
			'campaign_id'      => isset( $fields['campaign_id'] ) ? (int) $fields['campaign_id'] : 0,
			'donor_email'      => isset( $fields['donor_email'] ) ? sanitize_email( (string) $fields['donor_email'] ) : '',
			'provider_account' => $provider_account,
		);
	}

	/**
	 * Process payment

	 * @param array $data Donation data.
	 * @param int $donation_id ID of donation.
	 * @return mixed
	 */
	private function process_payment( $data, $donation_id ) {
		// call function based on payment method, allow 3rd party to process payment.
		// check if function exists.
		$payment_method = isset( $data['payment_method'] ) ? sanitize_text_field( $data['payment_method'] ) : '';
		if ( empty( $payment_method ) ) {
			return new \WP_Error( 'invalid_payment_method', __( 'Invalid payment method', 'giftflow' ) );
		}
		$pm_obj = \GiftFlow\Gateways\Gateway_Base::get_gateway( $payment_method );
		if ( ! $pm_obj ) {
			return new \WP_Error( 'invalid_payment_method', __( 'Invalid payment method', 'giftflow' ) );
		}

		// Process payment using the gateway class.
		if ( method_exists( $pm_obj, 'process_payment' ) ) {
			$payment_result = $pm_obj->process_payment( $data, $donation_id );
			if ( is_wp_error( $payment_result ) ) {
				return $payment_result; // Return error if payment processing fails.
			}
			return $payment_result; // Return successful payment result.
		}

		return false;
	}

	/**
	 * Get donor record by email if exists, otherwise create new donor record

	 * @param string $email Donor email.
	 * @param array $data Donation data.
	 * @return int|WP_Error
	 */

	/**
	 * Create donation record

	 * @param array $data Donation data.
	 * @param mixed $payment_result Payment processing result.
	 * @return int|WP_Error
	 */
	private function create_donation( $data, $payment_result = '' ) {
		// Prepare donation data for Donations class.
		$donation_data = array(
			'donation_amount' => isset( $data['donation_amount'] ) ? floatval( $data['donation_amount'] ) : 0,
			'donor_name' => isset( $data['donor_name'] ) ? sanitize_text_field( $data['donor_name'] ) : '',
			'donor_email' => isset( $data['donor_email'] ) ? sanitize_email( $data['donor_email'] ) : '',
			'payment_method' => isset( $data['payment_method'] ) ? sanitize_text_field( $data['payment_method'] ) : '',
			'status' => 'pending', // Default status, will be updated after payment processing.
		);

		// Optional fields.
		if ( ! empty( $data['campaign_id'] ) ) {
			$donation_data['campaign_id'] = sanitize_text_field( $data['campaign_id'] );
		}

		if ( ! empty( $data['donation_type'] ) ) {
			$donation_data['donation_type'] = sanitize_text_field( $data['donation_type'] );
		}

		if ( ! empty( $data['recurring_interval'] ) ) {
			$donation_data['recurring_interval'] = sanitize_text_field( $data['recurring_interval'] );
		}

		if ( isset( $data['recurring_number_of_times'] ) ) {
			$donation_data['recurring_number_of_times'] = absint( $data['recurring_number_of_times'] );
		}

		if ( ! empty( $data['donor_message'] ) ) {
			$donation_data['donor_message'] = sanitize_textarea_field( $data['donor_message'] );
		}

		if ( isset( $data['anonymous_donation'] ) ) {
			// A checkbox without a value attribute submits `on`, so every truthy
			// spelling a form can produce must count.
			$donation_data['anonymous_donation'] = in_array( strtolower( (string) $data['anonymous_donation'] ), array( '1', 'on', 'true', 'yes' ), true ) ? 'yes' : 'no';
		}

		// Server-owned checkout extension data (never copied from raw input).
		if ( ! empty( $data['_checkout_extension'] ) && is_array( $data['_checkout_extension'] ) ) {
			$donation_data['_checkout_extension'] = $data['_checkout_extension'];
		}

		// Use centralized Donations class to create donation.
		$donations = new Donations();
		$donation_id = $donations->create( $donation_data );

		return $donation_id;
	}
}
