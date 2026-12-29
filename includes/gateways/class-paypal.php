<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * PayPal Payment Gateway for GiftFlow
 *
 * This class implements PayPal payment processing using PayPal JS SDK v6
 * with support for PayPal Smart Buttons and webhooks.
 *
 * @package GiftFlow
 * @subpackage Gateways
 * @since 1.0.0
 * @version 1.0.0
 */

namespace GiftFlow\Gateways;

use GiftFlow\Core\Donations;
use GiftFlow\Core\Logger as Giftflow_Logger;
use GiftFlow\Core\Donation_Event_History;

use GiftFlow\PayPal\PayPalApiClient;
use GiftFlow\PayPal\PayPalConnectionPanel;
use GiftFlow\PayPal\PayPalConnectionRepository;
use GiftFlow\PayPal\PayPalDonationBinding;
use GiftFlow\PayPal\PayPalEnvironment;
use GiftFlow\PayPal\PayPalWebhookDispatcher;
use GiftFlow\PayPal\PayPalWebhookEventRegistry;
use GiftFlow\PayPal\PayPalWebhookProvisioner;
use GiftFlow\PayPal\PayPalWebhookReceiver;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PayPal Gateway Class
 */
class PayPal_Gateway extends Gateway_Base {

	/** Set once the monthly reward is bound to the first payment (prevents a second claim). */
	const META_REWARD_BOUND = '_paypal_reward_bound';
	/**
	 * Connection repository.
	 *
	 * @var PayPalConnectionRepository|null
	 */
	private $repository;

	/**
	 * Donation binding helper.
	 *
	 * @var PayPalDonationBinding|null
	 */
	private $binding;

	/**
	 * Shared webhook receiver.
	 *
	 * @var PayPalWebhookReceiver|null
	 */
	private $webhook_receiver;
	/**
	 * Initialize gateway properties
	 */
	protected function init_gateway() {
		$this->id = 'paypal';
		$this->title = esc_html__( 'PayPal', 'giftflow' );
		$this->description = esc_html__( 'Pay securely with PayPal', 'giftflow' );

		// SVG icon.
		$this->icon = giftflow_svg_icon( 'paypal' );

		$this->order = 15;
		$this->supports = apply_filters(
			'giftflow_paypal_gateway_supports',
			array(
				'webhooks',
				'refunds',
				'recurring',
			),
			$this
		);
	}

	/**
	 * Ready function
	 *
	 * @return void
	 */
	protected function ready() {
		$this->add_paypal_assets();
	}

	/**
	 * Connection repository.
	 *
	 * @return PayPalConnectionRepository
	 */
	public function get_repository(): PayPalConnectionRepository {
		if ( null === $this->repository ) {
			$this->repository = new PayPalConnectionRepository();
		}

		return $this->repository;
	}

	/**
	 * Active payment environment.
	 *
	 * @return string
	 */
	public function get_active_environment(): string {
		return $this->get_repository()->get_active_environment();
	}

	/**
	 * Create an API client for one environment.
	 *
	 * @param string $environment Environment id.
	 * @return PayPalApiClient|null
	 */
	public function client_for_environment( string $environment ): ?PayPalApiClient {
		$environment = PayPalEnvironment::assert_valid( $environment );
		$credentials = $this->get_repository()->get_credentials( $environment );

		if ( '' === $credentials['client_id'] || '' === $credentials['client_secret'] ) {
			return null;
		}

		return new PayPalApiClient( $environment, $credentials['client_id'], $credentials['client_secret'], $this->get_repository() );
	}

	/**
	 * Resolve a donation's PayPal environment.
	 *
	 * @param int $donation_id Donation post id.
	 * @return string
	 */
	public function resolve_donation_environment( int $donation_id ): string {
		return $this->binding()->resolve_environment( $donation_id );
	}

	/**
	 * Donation binding helper.
	 *
	 * @return PayPalDonationBinding
	 */
	public function binding(): PayPalDonationBinding {
		if ( null === $this->binding ) {
			$this->binding = new PayPalDonationBinding( $this->get_repository() );
		}

		return $this->binding;
	}

	/**
	 * Add PayPal-specific assets
	 *
	 * @return void
	 */
	private function add_paypal_assets() {
		// Add PayPal JS SDK v6 script dynamically.
		$this->add_paypal_sdk_script();

		// Custom PayPal donation script.
		$this->add_script(
			'giftflow-paypal-donation',
			array(
				'src' => GIFTFLOW_PLUGIN_URL . 'assets/js/paypal-donation.bundle.js',
				'deps' => array( 'jquery', 'giftflow-donation-forms' ),
				'version' => GIFTFLOW_VERSION,
				'frontend' => true,
				'admin' => false,
				'in_footer' => true,
				'localize' => array(
					'name' => 'giftflowPayPalDonation',
					'data' => $this->get_script_data(),
				),
			)
		);

		$css_inline = '
			#giftflow-paypal-button-container {
				width: 350px;
				max-width: 100%;
				margin: 0 auto;
			}

			@media(max-width: 512px) {
				#giftflow-paypal-button-container {
					width: 100%;
				}
			}
		';

		// Custom inline styles for PayPal buttons container.
		$this->add_style_inline(
			'giftflow-donation-form',
			$css_inline
		);
	}

	/**
	 * Add PayPal JS SDK v6 script
	 *
	 * @return void
	 */
	private function add_paypal_sdk_script() {
		$environment = $this->get_active_environment();
		$credentials = $this->get_repository()->get_credentials( $environment );
		$client_id   = $credentials['client_id'];

		if ( empty( $client_id ) ) {
			return;
		}

		$sdk_url = add_query_arg(
			array(
				'client-id'  => $client_id,
				'currency'   => strtoupper( $this->get_currency() ),
				'intent'     => 'capture',
				'components' => 'buttons,marks',
			),
			PayPalEnvironment::sdk_base( $environment )
		);

		add_action(
			'wp_enqueue_scripts',
			function () use ( $sdk_url ) {
				if ( $this->enabled ) {
					// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
					wp_enqueue_script( 'paypal-js-sdk', $sdk_url, array(), null, false );
				}
			},
			5
		);
	}

	/**
	 * Get script localization data
	 *
	 * @return array
	 */
	private function get_script_data() {
		$environment = $this->get_active_environment();
		$credentials = $this->get_repository()->get_credentials( $environment );

		return array(
			'ajaxurl'           => admin_url( 'admin-ajax.php' ),
			'client_id'         => $credentials['client_id'],
			'mode'              => $environment,
			'currency'          => $this->get_currency(),
			'nonce'             => wp_create_nonce( 'giftflow_paypal_nonce' ),
			'recurring_enabled' => (bool) $this->get_setting( 'paypal_recurring_enabled', false ),
			'messages'          => array(
				'processing'       => __( 'Processing payment...', 'giftflow' ),
				'error'            => __( 'Payment failed. Please try again.', 'giftflow' ),
				'canceled'         => __( 'Payment was canceled.', 'giftflow' ),
				'subscribe_paypal' => __( 'Subscribe with PayPal', 'giftflow' ),
				'subscribing'      => __( 'Creating subscription...', 'giftflow' ),
			),
		);
	}

	/**
	 * Get gateway settings fields
	 *
	 * @param array $payment_fields Existing payment fields.
	 * @return array
	 */
	public function register_settings_fields( $payment_fields = array() ) {
		$payment_options = get_option( 'giftflow_payment_options' );
		$paypal_options  = isset( $payment_options['paypal'] ) && is_array( $payment_options['paypal'] ) ? $payment_options['paypal'] : array();
		$events          = PayPalWebhookEventRegistry::required_events( $this->get_repository()->is_recurring_enabled() );

		$payment_fields['paypal'] = array(
			'id' => 'giftflow_paypal',
			'name' => 'giftflow_payment_options[paypal]',
			'type' => 'accordion',
			'label' => __( 'PayPal', 'giftflow' ),
			'description' => __( 'Configure PayPal payment settings', 'giftflow' ),
			'content' => array( $this, 'render_connection_settings' ),
			'accordion_settings' => array(
				'label' => __( 'PayPal Settings', 'giftflow' ),
				'is_open' => true,
				'fields' => array(
					'paypal_enabled' => array(
						'id' => 'giftflow_paypal_enabled',
						'type' => 'switch',
						'label' => __( 'Enable PayPal', 'giftflow' ),
						'value' => isset( $paypal_options['paypal_enabled'] ) ? $paypal_options['paypal_enabled'] : false,
						'description' => __( 'Enable PayPal as a payment method', 'giftflow' ),
					),
					'paypal_webhook_enabled' => array(
						'id' => 'giftflow_paypal_webhook_enabled',
						'type' => 'switch',
						'label' => __( 'Enable Webhook', 'giftflow' ),
						'value' => isset( $paypal_options['paypal_webhook_enabled'] ) ? $paypal_options['paypal_webhook_enabled'] : false,
						'description' => sprintf(
							// translators: 1: webhook URL, 2: comma separated event names.
							__( 'Enable webhooks for payment status updates. Webhook URL: %1$s<br>Recommended PayPal events: %2$s', 'giftflow' ),
							'<code>' . esc_html( $this->get_webhook_url() ) . '</code>',
							esc_html( implode( ', ', $events ) )
						),
					),
					'paypal_recurring_enabled' => array(
						'id' => 'giftflow_paypal_recurring_enabled',
						'type' => 'switch',
						'label' => __( 'Enable Recurring Donations', 'giftflow' ),
						'value' => isset( $paypal_options['paypal_recurring_enabled'] ) ? $paypal_options['paypal_recurring_enabled'] : false,
						'description' => __( 'Allow donors to set up recurring donations via PayPal Subscriptions. Per-campaign recurring options are in Campaign Details.', 'giftflow' ),
						'pro_only' => true,
					),
				),
			),
		);

		return $payment_fields;
	}

	/** Render connection settings. @return void */
	public function render_connection_settings(): void {
		$panel = new PayPalConnectionPanel( $this->get_repository(), $this->get_active_environment(), $this->get_webhook_url() );
		$panel->render();
	}

	/**
	 * Template HTML
	 *
	 * @return void
	 */
	public function template_html() {

		giftflow_load_template(
			'payment-gateway/paypal-template.php',
			array(
				'id' => $this->id,
				'title' => $this->title,
				'icon' => $this->icon,
				'mode' => $this->get_active_environment(),
			)
		);
	}

	/**
	 * Additional hooks for PayPal gateway
	 */
	protected function init_additional_hooks() {
		// AJAX handlers for PayPal JS SDK v6.
		add_action( 'wp_ajax_giftflow_paypal_create_order', array( $this, 'ajax_create_order' ) );
		add_action( 'wp_ajax_nopriv_giftflow_paypal_create_order', array( $this, 'ajax_create_order' ) );

		add_action( 'wp_ajax_giftflow_paypal_capture_order', array( $this, 'ajax_capture_order' ) );
		add_action( 'wp_ajax_nopriv_giftflow_paypal_capture_order', array( $this, 'ajax_capture_order' ) );

		// Legacy AJAX handlers (for backward compatibility).
		add_action( 'wp_ajax_giftflow_process_paypal_payment', array( $this, 'ajax_process_payment' ) );
		add_action( 'wp_ajax_nopriv_giftflow_process_paypal_payment', array( $this, 'ajax_process_payment' ) );

		// Webhook handler.
		add_action( 'wp_ajax_giftflow_paypal_webhook', array( $this, 'handle_webhook' ) );
		add_action( 'wp_ajax_nopriv_giftflow_paypal_webhook', array( $this, 'handle_webhook' ) );

		// Recurring: subscription AJAX handler.
		add_action( 'wp_ajax_giftflow_paypal_create_subscription', array( $this, 'ajax_create_subscription' ) );
		add_action( 'wp_ajax_nopriv_giftflow_paypal_create_subscription', array( $this, 'ajax_create_subscription' ) );

		// Recurring: admin product creation.
		add_action( 'admin_notices', array( $this, 'maybe_show_product_notice' ) );
		add_action( 'wp_ajax_giftflow_paypal_create_product', array( $this, 'ajax_create_product' ) );

		// Recurring: admin subscription cancellation.
		add_action( 'wp_ajax_giftflow_paypal_cancel_subscription', array( $this, 'ajax_cancel_subscription' ) );

		// Recurring: handle return from PayPal after subscription approval.
		add_action( 'template_redirect', array( $this, 'handle_subscription_return' ) );

		// Monthly rewards are claimed when the first payment is recorded, not when the donor is sent to PayPal.
		add_action( 'giftflow_donation_status_completed', array( $this, 'bind_subscription_reward_on_first_payment' ), 10, 1 );
	}

	/**
	 * Process payment
	 *
	 * @param array $data Payment data.
	 * @param int   $donation_id Donation ID.
	 * @return mixed
	 */
	public function process_payment( $data, $donation_id = 0 ) {
	}

	/**
	 * Prepare payment data (legacy method - not used with JS SDK v6)
	 *
	 * @param array $data Payment data.
	 * @param int   $donation_id Donation ID.
	 * @return array
	 */
	private function prepare_payment_data( $data, $donation_id ) {
		$campaign_id = isset( $data['campaign_id'] ) ? intval( $data['campaign_id'] ) : 0;
		$base_return = $campaign_id ? get_permalink( $campaign_id ) : home_url();
		if ( ! $base_return ) {
			$base_return = home_url();
		}

		$return_url = add_query_arg(
			array(
				'giftflow_paypal_return' => '1',
				'donation_id' => $donation_id,
			),
			$base_return
		);

		$cancel_url = add_query_arg(
			array(
				'giftflow_paypal_cancel' => '1',
				'donation_id' => $donation_id,
			),
			$base_return
		);

		$paypal_data = array(
			'amount' => number_format( (float) $data['donation_amount'], 2, '.', '' ),
			'currency' => strtolower( $this->get_currency( (int) ( $data['campaign_id'] ?? 0 ) ) ),
			'description' => sprintf(
				// translators: 1: donor name, 2: campaign id or name.
				__( 'Donation from %1$s for campaign %2$s', 'giftflow' ),
				sanitize_text_field( $data['donor_name'] ),
				$data['campaign_id']
			),
			'returnUrl' => $return_url,
			'cancelUrl' => $cancel_url,
			'notifyUrl' => $this->get_webhook_url(),
		);

		// Add metadata.
		$paypal_data['metadata'] = array(
			'donation_id' => $donation_id,
			'campaign_id' => $data['campaign_id'],
			'donor_email' => sanitize_email( $data['donor_email'] ),
			'donor_name' => sanitize_text_field( $data['donor_name'] ),
			'site_url' => home_url(),
		);

		return apply_filters( 'giftflow_paypal_prepare_payment_data', $paypal_data, $data, $donation_id );
	}

	/**
	 * Handle payment response
	 *
	 * @param mixed $response Response from PayPal.
	 * @param int   $donation_id Donation ID.
	 * @return array|\WP_Error
	 */
	private function handle_payment_response( $response, $donation_id ) {
		if ( $response->isSuccessful() ) {
			return $this->handle_successful_payment( $response, $donation_id );
		} elseif ( $response->isRedirect() ) {
			return $this->handle_redirect_payment( $response, $donation_id );
		} else {
			return $this->handle_failed_payment( $response, $donation_id );
		}
	}

	/**
	 * Handle successful payment
	 *
	 * @param mixed $response Response from PayPal.
	 * @param int   $donation_id Donation ID.
	 * @return array
	 */
	private function handle_successful_payment( $response, $donation_id ) {
		$transaction_id = $response->getTransactionReference();
		$all_data = $response->getData();

		// Update donation meta.
		update_post_meta( $donation_id, '_transaction_id', $transaction_id );
		update_post_meta( $donation_id, '_transaction_raw_data', wp_json_encode( $all_data ) );
		update_post_meta( $donation_id, '_payment_method', 'paypal' );

		// Use centralized Donations class to update status.
		$donations_class = new Donations();
		$donations_class->update_status( $donation_id, 'completed' );

		Donation_Event_History::add(
			$donation_id,
			'payment_succeeded',
			'completed',
			'',
			array(
				'transaction_id' => $transaction_id,
				'gateway' => 'paypal',
			)
		);
		$this->log_success( $transaction_id, $donation_id );

		do_action( 'giftflow_paypal_payment_completed', $donation_id, $transaction_id, $all_data );

		return true;
	}

	/**
	 * Handle redirect payment (PayPal Express Checkout)
	 *
	 * @param mixed $response Response from PayPal.
	 * @param int   $donation_id Donation ID.
	 * @return array
	 */
	private function handle_redirect_payment( $response, $donation_id ) {
		$transaction_id = $response->getTransactionReference();

		// Store transaction reference for later verification.
		update_post_meta( $donation_id, '_paypal_transaction_id', $transaction_id );
		update_post_meta( $donation_id, '_payment_status', 'processing' );
		update_post_meta( $donation_id, '_payment_method', 'paypal' );

		return array(
			'success' => false,
			'redirect' => true,
			'redirect_url' => $response->getRedirectUrl(),
			'message' => __( 'Redirecting to PayPal...', 'giftflow' ),
		);
	}

	/**
	 * Handle failed payment
	 *
	 * @param mixed $response Response from PayPal.
	 * @param int   $donation_id Donation ID.
	 * @return \WP_Error
	 */
	private function handle_failed_payment( $response, $donation_id ) {
		$error_message = $response->getMessage() ? $response->getMessage() : esc_html__( 'Payment failed', 'giftflow' );
		$error_code = method_exists( $response, 'getCode' ) ? $response->getCode() : '';

		$this->log_error( 'payment_failed', $error_message, $donation_id, $error_code );
		Donation_Event_History::add(
			$donation_id,
			'payment_failed',
			'failed',
			$error_message,
			array(
				'error_code' => $error_code,
				'gateway' => 'paypal',
			)
		);

		update_post_meta( $donation_id, '_payment_status', 'failed' );
		update_post_meta( $donation_id, '_payment_error', $error_message );

		return new \WP_Error( 'paypal_error', $error_message );
	}

	/**
	 * AJAX handler for creating PayPal order (PayPal JS SDK v6)
	 */
	public function ajax_create_order() {
		check_ajax_referer( 'giftflow_paypal_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$data = $_POST;

		// sanitize data if it is an array, else sanitize the data.
		$data = is_array( $data ) ? giftflow_sanitize_array( $data ) : sanitize_text_field( $data );

		/**
		 * Hooks do_action before process donation.
		 *
		 * @see giftflow_donation_form_validate_recaptcha - 10
		 */
		do_action( 'giftflow_donation_form_before_process_donation', $data );

		// TODO(donation-form-2 cleanup): this reads `amount`, which only the v1 PayPal JS sends
		// (copied from `donation_amount`). Donation Form v2 sends both. When donation form v1 is
		// removed, read `donation_amount` only and delete the `amount` fallback here and in
		// create_subscription (see spec §8b).
		// Preserve the exact decimal lexeme: `floatval()` below loses cents.
		$raw_amount = isset( $data['amount'] ) && is_scalar( $data['amount'] ) ? (string) $data['amount'] : '';

		// Get donation amount - required.
		$amount = isset( $data['amount'] ) ? floatval( $data['amount'] ) : 0;
		if ( ! $amount || $amount <= 0 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Donation amount is required', 'giftflow' ),
				)
			);
		}

		// Validate required donation data.
		$donation_data = array(
			'donation_amount' => $amount,
			'donor_name' => isset( $data['donor_name'] ) ? sanitize_text_field( $data['donor_name'] ) : '',
			'donor_email' => isset( $data['donor_email'] ) ? sanitize_email( $data['donor_email'] ) : '',
			'campaign_id' => isset( $data['campaign_id'] ) ? sanitize_text_field( $data['campaign_id'] ) : '',
			'payment_method' => 'paypal',
			'donation_type' => isset( $data['donation_type'] ) ? sanitize_text_field( $data['donation_type'] ) : '',
			'recurring_interval' => isset( $data['recurring_interval'] ) ? sanitize_text_field( $data['recurring_interval'] ) : '',
			'donor_message' => isset( $data['donor_message'] ) ? sanitize_textarea_field( $data['donor_message'] ) : '',
			'anonymous_donation' => isset( $data['anonymous_donation'] ) ? sanitize_text_field( $data['anonymous_donation'] ) : '',
		);

		// Validate required fields.
		if ( empty( $donation_data['donor_name'] ) || empty( $donation_data['donor_email'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Donor name and email are required', 'giftflow' ),
				)
			);
		}

		$checkout_extension = $this->prepare_checkout_extension( $data, $raw_amount, (int) $donation_data['campaign_id'], false );

		if ( is_wp_error( $checkout_extension ) ) {
			wp_send_json_error(
				array(
					'message' => $checkout_extension->get_error_message(),
					'code'    => $checkout_extension->get_error_code(),
				)
			);
		}

		if ( ! empty( $checkout_extension ) ) {
			$donation_data['_checkout_extension'] = $checkout_extension;
		}

		try {
			$order_id = $this->create_paypal_order( $donation_data );
			Giftflow_Logger::info(
				'paypal.order.created',
				array(
					'order_id' => $order_id,
					'amount'   => $amount,
					'gateway'  => 'paypal',
				),
				'paypal'
			);
			wp_send_json_success(
				array(
					'orderID' => $order_id,
				)
			);
		} catch ( \Exception $e ) {
			$this->log_error( 'create_order_exception', $e->getMessage(), 0 );
			wp_send_json_error(
				array(
					'message' => $e->getMessage(),
				)
			);
		}
	}

	/**
	 * AJAX handler for capturing PayPal order (PayPal JS SDK v6)
	 */
	public function ajax_capture_order() {
		check_ajax_referer( 'giftflow_paypal_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_post_data = $_POST;
		$data = $raw_post_data;

		// if data not an array, return error.
		if ( ! is_array( $data ) ) {
			$this->log_error( 'capture_order_error', 'Invalid data', 0, 'Invalid data' );
			wp_send_json_error(
				array(
					'message' => __( 'Invalid data', 'giftflow' ),
				)
			);
		}

		$order_id = isset( $data['orderID'] ) ? sanitize_text_field( $data['orderID'] ) : '';

		if ( empty( $order_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Order ID is required', 'giftflow' ),
				)
			);
		}

		try {
			$result = $this->capture_paypal_order( $order_id );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error(
					array(
						'message' => $result->get_error_message(),
					)
				);
			} else {
				wp_send_json_success(
					array(
						'message' => __( 'Payment completed successfully', 'giftflow' ),
						'data' => $result,
						'donation_id' => $result['donation_id'],
					)
				);
			}
		} catch ( \Exception $e ) {
			$this->log_error( 'capture_order_exception', $e->getMessage(), 0 );
			wp_send_json_error(
				array(
					'message' => $e->getMessage(),
				)
			);
		}
	}

	/**
	 * Bind a monthly donation's reward when its first payment is recorded.
	 *
	 * Hooked to giftflow_donation_status_completed. Renewals are child donations without a stored extension, so they
	 * do nothing. A first payment that never completes leaves the reward pending, and it expires without a claim.
	 *
	 * @param int $donation_id Donation that became completed.
	 */
	public function bind_subscription_reward_on_first_payment( $donation_id ) {
		$donation_id = (int) $donation_id;
		if ( ! $donation_id || '1' !== (string) get_post_meta( $donation_id, '_is_subscription_parent', true ) ) {
			return;
		}
		if ( 'paypal' !== (string) get_post_meta( $donation_id, '_payment_method', true ) || get_post_meta( $donation_id, self::META_REWARD_BOUND, true ) ) {
			return;
		}

		$extension = \GiftFlow\Services\CheckoutExtension::from_donation( $donation_id );
		if ( empty( $extension ) ) {
			return;
		}

		$bound = \GiftFlow\Services\CheckoutExtension::bind(
			$extension,
			array(
				'donation_id' => $donation_id,
				'provider_id' => (string) get_post_meta( $donation_id, '_paypal_subscription_id', true ),
				'gateway'     => 'paypal',
			)
		);
		if ( is_wp_error( $bound ) ) {
			$this->log_error( 'subscription_reward_bind_failed', $bound->get_error_message(), $donation_id, $bound->get_error_code() );
			return;
		}

		update_post_meta( $donation_id, self::META_REWARD_BOUND, '1' );
	}

	/**
	 * Start a PayPal subscription for a v2 monthly donation. Returns the donation ID and the PayPal approval URL.
	 *
	 * Reuses the v1 plan and subscription steps. The donation is created first, because the environment binding and the
	 * v1 return handler need its ID. When PayPal refuses after that, the donation is marked failed so no pending record stays.
	 *
	 * @param array $fields Validated v2 fields. Interval comes from the campaign.
	 * @return array{donation_id: int, approval_url: string}|\WP_Error
	 */
	public function create_subscription_for_v2( array $fields ) {
		$interval = (string) ( $fields['recurring_interval'] ?? '' );
		if ( ! $this->is_recurring_donation(
			array(
				'donation_type'      => 'recurring',
				'recurring_interval' => $interval,
			)
		) ) {
			return new \WP_Error( 'gateway_no_recurring', __( 'PayPal recurring donations are not enabled.', 'giftflow' ) );
		}

		$campaign_id  = (int) ( $fields['campaign_id'] ?? 0 );
		$num_of_times = $campaign_id ? absint( get_post_meta( $campaign_id, '_recurring_number_of_times', true ) ) : 0;
		$amount       = (float) $fields['donation_amount'];
		$currency     = strtoupper( $this->get_currency( $campaign_id ) );

		$plan_id = $this->get_or_create_paypal_plan( $amount, $currency, $interval, $num_of_times );
		if ( is_wp_error( $plan_id ) ) {
			return $plan_id;
		}

		$donation_data = array(
			'donation_amount'    => $amount,
			'donor_name'         => (string) $fields['donor_name'],
			'donor_email'        => (string) $fields['donor_email'],
			'campaign_id'        => (string) $campaign_id,
			'payment_method'     => 'paypal',
			'donation_type'      => 'recurring',
			'recurring_interval' => $interval,
			'donor_message'      => (string) ( $fields['donor_message'] ?? '' ),
			'anonymous_donation' => ! empty( $fields['anonymous_donation'] ) ? 'yes' : 'no',
		);
		$extension = isset( $fields['_checkout_extension'] ) && is_array( $fields['_checkout_extension'] ) ? $fields['_checkout_extension'] : array();
		if ( ! empty( $extension ) ) {
			$donation_data['_checkout_extension'] = $extension;
		}

		$donation_id = $this->create_donation_record( $donation_data );
		if ( is_wp_error( $donation_id ) ) {
			return $donation_id;
		}
		$donation_id = (int) $donation_id;

		// Validate the reward before PayPal is called. A refusal here means no subscription. The claim is made
		// only when the first payment is recorded (bind_subscription_reward_on_first_payment).
		if ( ! empty( $extension ) ) {
			$valid = \GiftFlow\Services\CheckoutExtension::validate_binding(
				$extension,
				array(
					'donation_id' => $donation_id,
					'gateway'     => 'paypal',
				)
			);
			if ( is_wp_error( $valid ) ) {
				update_post_meta( $donation_id, '_status', 'failed' );
				return $valid;
			}
		}

		$environment = $this->get_active_environment();
		$client      = $this->client_for_environment( $environment );
		if ( ! $client ) {
			update_post_meta( $donation_id, '_status', 'failed' );
			return new \WP_Error( 'paypal_not_configured', __( 'PayPal is not properly configured.', 'giftflow' ) );
		}
		$this->binding()->persist( $donation_id, $environment, $client->app_identity() );

		$result = $this->create_paypal_subscription( $plan_id, $donation_data, $donation_id );
		if ( is_wp_error( $result ) ) {
			update_post_meta( $donation_id, '_status', 'failed' );
			return $result;
		}

		update_post_meta( $donation_id, '_paypal_subscription_id', $result['subscription_id'] );
		update_post_meta( $donation_id, '_paypal_plan_id', $plan_id );
		update_post_meta( $donation_id, '_donation_type', 'recurring' );
		update_post_meta( $donation_id, '_recurring_interval', $interval );
		update_post_meta( $donation_id, '_recurring_status', 'pending' );
		update_post_meta( $donation_id, '_is_subscription_parent', '1' );
		update_post_meta( $donation_id, '_recurring_number_of_times', $num_of_times );
		update_post_meta( $donation_id, '_transaction_raw_data', wp_json_encode( $result['raw_response'] ) );

		do_action( 'giftflow_paypal_subscription_created', $donation_id, $result['subscription_id'], $result['raw_response'] );

		return array(
			'donation_id'  => $donation_id,
			'approval_url' => (string) $result['approval_url'],
		);
	}

	/**
	 * Create a PayPal order for a Donation Form v2 one-time donation.
	 *
	 * Reuses the v1 order pipeline. The donation record is created when the order is
	 * captured, as in v1. Caller must validate the fields first.
	 *
	 * @param array $fields Validated v2 fields with server-owned amount.
	 * @return string|\WP_Error PayPal order ID.
	 */
	public function create_order_for_v2( array $fields ) {
		$donation_data = array(
			'donation_amount'    => (float) $fields['donation_amount'],
			'donor_name'         => (string) $fields['donor_name'],
			'donor_email'        => (string) $fields['donor_email'],
			'campaign_id'        => (string) $fields['campaign_id'],
			'payment_method'     => 'paypal',
			'donation_type'      => 'one-time',
			'recurring_interval' => '',
			'donor_message'      => (string) $fields['donor_message'],
			'anonymous_donation' => ! empty( $fields['anonymous_donation'] ) ? 'yes' : 'no',
		);

		// Checkout extension prepared by the v2 controller (reward or P2P). Same shape as the v1 order.
		if ( ! empty( $fields['_checkout_extension'] ) && is_array( $fields['_checkout_extension'] ) ) {
			$donation_data['_checkout_extension'] = $fields['_checkout_extension'];
		}

		try {
			return $this->create_paypal_order( $donation_data );
		} catch ( \Exception $e ) {
			$this->log_error( 'create_order_exception', $e->getMessage(), 0 );
			return new \WP_Error( 'paypal_error', $e->getMessage() );
		}
	}

	/**
	 * Capture a PayPal order for a Donation Form v2 donation. Creates the donation record (as v1 does).
	 *
	 * @param string $order_id PayPal order ID from create_order_for_v2().
	 * @return array|\WP_Error Result with donation_id, or an error.
	 */
	public function capture_order_for_v2( $order_id ) {
		try {
			// Refuse before capture if the campaign closed after the order was created. The order is not
			// captured, so the buyer is not charged.
			$snapshot    = get_transient( 'giftflow_paypal_order_' . (string) $order_id );
			$campaign_id = is_array( $snapshot ) && isset( $snapshot['donation_data']['campaign_id'] ) ? (int) $snapshot['donation_data']['campaign_id'] : 0;

			if ( $campaign_id && class_exists( '\GiftFlow\Frontend\Donation_Form_V2' ) ) {
				$state = \GiftFlow\Frontend\Donation_Form_V2::campaign_state( $campaign_id );
				if ( empty( $state['open'] ) ) {
					return new \WP_Error( 'campaign_unavailable', esc_html__( 'This campaign is no longer accepting donations. Your PayPal payment was not taken.', 'giftflow' ) );
				}
			}

			return $this->capture_paypal_order( (string) $order_id );
		} catch ( \Exception $e ) {
			$this->log_error( 'capture_order_exception', $e->getMessage(), 0 );
			return new \WP_Error( 'paypal_error', $e->getMessage() );
		}
	}

	/**
	 * Create PayPal order using PayPal Orders API v2
	 *
	 * @param array $donation_data Donation data (without donation_id).
	 * @return string PayPal order ID.
	 * @throws \Exception If order creation fails.
	 */
	private function create_paypal_order( $donation_data ) {
		$environment = $this->get_active_environment();
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			throw new \Exception( esc_html__( 'PayPal is not properly configured', 'giftflow' ) );
		}
		$extension = isset( $donation_data['_checkout_extension'] ) && is_array( $donation_data['_checkout_extension'] )
			? $donation_data['_checkout_extension']
			: array();

		if ( ! empty( $extension ) ) {
			// Extended checkouts charge the exact server-resolved integer amount.
			$purchase_currency = strtoupper( (string) $extension['currency'] );
			$purchase_value    = self::paypal_amount_value( (int) $extension['amount_minor'], $purchase_currency );
		} else {
			$purchase_currency = strtoupper( $this->get_currency( (int) ( $donation_data['campaign_id'] ?? 0 ) ) );
			$purchase_minor    = \GiftFlow\Services\CheckoutMoney::to_minor( (string) $donation_data['donation_amount'], $purchase_currency );
			$purchase_value    = is_wp_error( $purchase_minor ) ? $purchase_minor : self::paypal_amount_value( $purchase_minor, $purchase_currency );
		}

		if ( is_wp_error( $purchase_value ) ) {
			throw new \Exception( esc_html( $purchase_value->get_error_message() ) );
		}

		$purchase_unit = array(
			'amount' => array(
				'currency_code' => $purchase_currency,
				'value' => $purchase_value,
			),
			'description' => sprintf(
				// translators: 1: donor name, 2: campaign id or name.
				__( 'Donation from %1$s for campaign %2$s', 'giftflow' ),
				$donation_data['donor_name'],
				$donation_data['campaign_id']
			),
		);

		if ( ! empty( $extension ) ) {
			// `custom_id` carries the attempt token so webhooks can be reconciled
			// even when the order webhook arrives before the donation exists.
			$purchase_unit['custom_id'] = (string) $extension['attempt_key'];
		}

		$order_data = array(
			'intent' => 'CAPTURE',
			'purchase_units' => array( $purchase_unit ),
			'application_context' => array(
				'brand_name' => get_bloginfo( 'name' ),
				'landing_page' => 'NO_PREFERENCE',
				'user_action' => 'PAY_NOW',
				'return_url' => home_url(),
				'cancel_url' => home_url(),
			),
		);
		$response = $client->create_order(
			$order_data,
			empty( $extension ) ? '' : (string) $extension['attempt_key'] . ':order'
		);
		if ( ! $response['ok'] || empty( $response['body']['id'] ) ) {
			Giftflow_Logger::error(
				'paypal.order.create_failed',
				array(
					'environment' => $environment,
					'status'      => isset( $response['status'] ) ? (int) $response['status'] : 0,
					'error_code'  => isset( $response['code'] ) ? (string) $response['code'] : '',
					'issue'       => isset( $response['issue'] ) ? (string) $response['issue'] : '',
					'gateway'     => 'paypal',
				),
				'paypal'
			);

			throw new \Exception(
				esc_html( $this->describe_api_failure( __( 'Failed to create PayPal order', 'giftflow' ), $response ) )
			);
		}
		$order_id = $response['body']['id'];
		$profile = $this->get_repository()->get_profile( $environment );
		set_transient(
			'giftflow_paypal_order_' . $order_id,
			array(
				'donation_data' => $donation_data,
				'environment' => $environment,
				'paypal_app_id' => $client->app_identity(),
				'binding_fingerprint' => $profile['binding_fingerprint'],
			),
			HOUR_IN_SECONDS
		);
		return $order_id;
	}


	/**
	 * Capture PayPal order using PayPal Orders API v2
	 *
	 * @param string $order_id PayPal order ID.
	 * @return array|\WP_Error
	 */
	private function capture_paypal_order( $order_id ) {
		$transient_key = 'giftflow_paypal_order_' . $order_id;
		$snapshot = get_transient( $transient_key );
		$valid_snapshot = is_array( $snapshot ) && isset( $snapshot['donation_data'], $snapshot['environment'], $snapshot['paypal_app_id'], $snapshot['binding_fingerprint'] );
		$valid_snapshot = $valid_snapshot && is_array( $snapshot['donation_data'] ) && PayPalEnvironment::is_valid( $snapshot['environment'] );
		if ( ! $valid_snapshot ) {
			return new \WP_Error( 'paypal_error', esc_html__( 'Donation data not found. Please try again.', 'giftflow' ) );
		}
		$environment = $snapshot['environment'];
		$profile = $this->get_repository()->get_profile( $environment );
		if ( ! hash_equals( (string) $profile['binding_fingerprint'], (string) $snapshot['binding_fingerprint'] ) ) {
			return new \WP_Error( 'paypal_error', esc_html__( 'PayPal account binding has changed. Please try again.', 'giftflow' ) );
		}
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			return new \WP_Error( 'paypal_error', esc_html__( 'PayPal is not properly configured', 'giftflow' ) );
		}
		$extension = isset( $snapshot['donation_data']['_checkout_extension'] ) && is_array( $snapshot['donation_data']['_checkout_extension'] )
			? $snapshot['donation_data']['_checkout_extension']
			: array();

		$response = $client->capture_order( $order_id, empty( $extension ) ? '' : (string) $extension['attempt_key'] . ':capture' );
		if ( ! $response['ok'] ) {
			if ( ! empty( $extension ) ) {
				$status = isset( $response['status'] ) ? (int) $response['status'] : 0;

				if ( $status >= 400 && $status < 500 ) {
					// Definitive provider rejection: release the hold exactly once.
					\GiftFlow\Services\CheckoutExtension::failed( $extension, 'paypal_capture_rejected', true );
				}
			}

			delete_transient( $transient_key );

			Giftflow_Logger::error(
				'paypal.order.capture_failed',
				array(
					'order_id'    => $order_id,
					'environment' => $environment,
					'status'      => isset( $response['status'] ) ? (int) $response['status'] : 0,
					'error_code'  => isset( $response['code'] ) ? (string) $response['code'] : '',
					'issue'       => isset( $response['issue'] ) ? (string) $response['issue'] : '',
					'gateway'     => 'paypal',
				),
				'paypal'
			);

			return new \WP_Error(
				'paypal_error',
				$this->describe_api_failure( __( 'Failed to capture PayPal order', 'giftflow' ), $response )
			);
		}
		$response_body = $response['body'];

		if ( ! empty( $extension ) && ! $this->verify_capture( $response_body, $extension ) ) {
			// A capture that is not COMPLETED, or whose money does not match the
			// promised charge, is not proof of payment: never confirm a reward
			// from it. The signed webhook reconciles the attempt later.
			Giftflow_Logger::error(
				'paypal.capture.unverified',
				array(
					'order_id'    => $order_id,
					'environment' => $environment,
					'status'      => isset( $response['status'] ) ? (int) $response['status'] : 0,
					'gateway'     => 'paypal',
				),
				'paypal'
			);

			return new \WP_Error(
				'paypal_error',
				esc_html__( 'Your payment is still being reviewed. Please contact us if your receipt shows a charge.', 'giftflow' )
			);
		}

		$donation_id = $this->create_donation_record( $snapshot['donation_data'] );
		if ( is_wp_error( $donation_id ) ) {
			if ( ! empty( $extension ) ) {
				// Money moved but no donation exists: surface an unallocated exception.
				$capture_id = isset( $response_body['purchase_units'][0]['payments']['captures'][0]['id'] )
					? (string) $response_body['purchase_units'][0]['payments']['captures'][0]['id']
					: '';

				$this->observe_unallocated( 'paid', $extension, $environment, $order_id, $capture_id );
			}

			delete_transient( $transient_key );
			return new \WP_Error( 'paypal_error', esc_html__( 'Payment successful but failed to create donation record', 'giftflow' ) );
		}
		$transaction_id = isset( $response_body['purchase_units'][0]['payments']['captures'][0]['id'] ) ? $response_body['purchase_units'][0]['payments']['captures'][0]['id'] : '';
		update_post_meta( $donation_id, '_transaction_id', $transaction_id );
		update_post_meta( $donation_id, '_transaction_raw_data', wp_json_encode( $response_body ) );
		update_post_meta( $donation_id, '_paypal_order_id', $order_id );
		update_post_meta( $donation_id, '_payment_method', 'paypal' );
		$this->binding()->persist( (int) $donation_id, $environment, $snapshot['paypal_app_id'] );
		$donations_class = new Donations();
		$donations_class->update_status( $donation_id, 'completed' );
		delete_transient( $transient_key );
		Donation_Event_History::add(
			$donation_id,
			'payment_succeeded',
			'completed',
			'',
			array(
				'transaction_id' => $transaction_id,
				'order_id' => $order_id,
				'gateway' => 'paypal',
				'environment' => $environment,
			)
		);
		$this->log_success( $transaction_id, $donation_id );

		if ( ! empty( $extension ) ) {
			$bound = \GiftFlow\Services\CheckoutExtension::bind(
				$extension,
				array(
					'donation_id' => (int) $donation_id,
					'provider_id' => (string) $order_id,
					'gateway'     => 'paypal',
				)
			);

			if ( is_wp_error( $bound ) ) {
				// The capture already happened: this cannot be rolled back by
				// refusing the request. Record the failure so reconciliation can
				// retry the attribution instead of losing the donation link.
				Giftflow_Logger::error(
					'paypal.capture.bind_failed',
					array(
						'donation_id' => (int) $donation_id,
						'order_id'    => $order_id,
						'environment' => $environment,
						'error_code'  => $bound->get_error_code(),
						'gateway'     => 'paypal',
					),
					'paypal'
				);
			}
		}

		$this->emit_observation( 'paid', (int) $donation_id, $environment, $order_id, $transaction_id );

		do_action( 'giftflow_paypal_payment_completed', $donation_id, $transaction_id, $response_body );
		do_action( 'giftflow_donation_after_payment_processed', $donation_id, true );
		return array(
			'success' => true,
			'transaction_id' => $transaction_id,
			'donation_id' => $donation_id,
		);
	}

	/**
	 * Create donation record using centralized Donations class
	 *
	 * @param array $donation_data Donation data.
	 * @return int|\WP_Error Donation ID or error.
	 */
	private function create_donation_record( $donation_data ) {
		// Prepare donation data for Donations class.
		$data = array(
			'donation_amount' => isset( $donation_data['donation_amount'] ) ? floatval( $donation_data['donation_amount'] ) : 0,
			'donor_name' => isset( $donation_data['donor_name'] ) ? sanitize_text_field( $donation_data['donor_name'] ) : '',
			'donor_email' => isset( $donation_data['donor_email'] ) ? sanitize_email( $donation_data['donor_email'] ) : '',
			'payment_method' => isset( $donation_data['payment_method'] ) ? sanitize_text_field( $donation_data['payment_method'] ) : 'paypal',
			'status' => 'pending', // Initial status, will be updated to completed after payment capture.
		);

		// Optional fields.
		if ( ! empty( $donation_data['campaign_id'] ) ) {
			$data['campaign_id'] = sanitize_text_field( $donation_data['campaign_id'] );
		}

		if ( ! empty( $donation_data['donation_type'] ) ) {
			$data['donation_type'] = sanitize_text_field( $donation_data['donation_type'] );
		}

		if ( ! empty( $donation_data['recurring_interval'] ) ) {
			$data['recurring_interval'] = sanitize_text_field( $donation_data['recurring_interval'] );
		}

		if ( ! empty( $donation_data['donor_message'] ) ) {
			$data['donor_message'] = sanitize_textarea_field( $donation_data['donor_message'] );
		}

		if ( isset( $donation_data['anonymous_donation'] ) ) {
			// A checkbox without a value attribute submits `on`, so every truthy
			// spelling a form can produce must count.
			$data['anonymous_donation'] = in_array( strtolower( (string) $donation_data['anonymous_donation'] ), array( '1', 'on', 'true', 'yes' ), true ) ? 'yes' : 'no';
		}

		if ( ! empty( $donation_data['_checkout_extension'] ) && is_array( $donation_data['_checkout_extension'] ) ) {
			$data['_checkout_extension'] = $donation_data['_checkout_extension'];
		}

		// Use centralized Donations class to create donation.
		$donations = new Donations();
		$donation_id = $donations->create( $data );

		return $donation_id;
	}

	/**
	 * AJAX handler for processing payments (legacy/backward compatibility)
	 */
	public function ajax_process_payment() {
		check_ajax_referer( 'giftflow_donation_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$data = giftflow_sanitize_array( $_POST );
		$donation_id = isset( $data['donation_id'] ) ? intval( $data['donation_id'] ) : null;

		$result = $this->process_payment( $data, $donation_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				)
			);
		} else {
			wp_send_json_success( $result );
		}
	}

	/**
	 * Handle webhook notifications
	 */
	public function handle_webhook() {
		$this->webhook_receiver()->handle_request();
	}

	/**
	 * Shared webhook receiver instance.
	 *
	 * @return PayPalWebhookReceiver
	 */
	private function webhook_receiver(): PayPalWebhookReceiver {
		if ( null === $this->webhook_receiver ) {
			$repository = $this->get_repository();
			$this->webhook_receiver = new PayPalWebhookReceiver( $repository, new PayPalWebhookDispatcher( $repository ) );
		}

		return $this->webhook_receiver;
	}

	// =========================================================================
	// Recurring: Helpers
	// =========================================================================


	/**
	 * Determine if the current donation should be processed as recurring via PayPal.
	 *
	 * @param array $data Donation form data.
	 * @return bool
	 */
	private function is_recurring_donation( $data ) {
		$recurring_enabled = $this->get_setting( 'paypal_recurring_enabled', false );
		if ( ! $recurring_enabled ) {
			return false;
		}

		$donation_type = isset( $data['donation_type'] ) ? sanitize_text_field( $data['donation_type'] ) : 'once';
		$interval      = isset( $data['recurring_interval'] ) ? sanitize_text_field( $data['recurring_interval'] ) : '';

		return ( 'once' !== $donation_type && 'one-time' !== $donation_type && ! empty( $interval ) );
	}

	/**
	 * Map plugin recurring interval to PayPal billing cycle parameters.
	 *
	 * @param string $interval Plugin interval (daily, weekly, monthly, quarterly, yearly).
	 * @return array { interval_unit: string, interval_count: int }
	 */
	private function map_interval_to_paypal( $interval ) {
		$map = array(
			'daily'     => array(
				'interval_unit' => 'DAY',
				'interval_count' => 1,
			),
			'weekly'    => array(
				'interval_unit' => 'WEEK',
				'interval_count' => 1,
			),
			'monthly'   => array(
				'interval_unit' => 'MONTH',
				'interval_count' => 1,
			),
			'quarterly' => array(
				'interval_unit' => 'MONTH',
				'interval_count' => 3,
			),
			'yearly'    => array(
				'interval_unit' => 'YEAR',
				'interval_count' => 1,
			),
		);

		return isset( $map[ $interval ] ) ? $map[ $interval ] : $map['monthly'];
	}

	// =========================================================================
	// Recurring: Product (admin notice + manual creation)
	// =========================================================================

	/**
	 * Show an admin notice if the PayPal Donation Product has not been created yet.
	 */
	public function maybe_show_product_notice() {
		if ( ! $this->enabled ) {
			return;
		}

		$recurring_enabled = $this->get_setting( 'paypal_recurring_enabled', false );
		if ( ! $recurring_enabled ) {
			return;
		}

		$product_id = get_option( $this->get_repository()->product_option_key( $this->get_active_environment() ), '' );
		if ( ! empty( $product_id ) ) {
			return;
		}

		$nonce = wp_create_nonce( 'giftflow_paypal_create_product' );
		?>
		<div class="notice notice-warning is-dismissible giftflow-paypal-product-notice">
			<p>
				<strong><?php esc_html_e( 'GiftFlow — PayPal Recurring:', 'giftflow' ); ?></strong>
				<?php esc_html_e( 'PayPal Donation Product has not been created yet. You must create the product before recurring donations can work.', 'giftflow' ); ?>
			</p>
			<p>
				<button type="button" class="button button-primary giftflow-create-paypal-product">
					<?php esc_html_e( 'Create PayPal Product', 'giftflow' ); ?>
				</button>
				<span class="giftflow-product-result" style="margin-left:8px;"></span>
			</p>
			<script>
			jQuery( function( $ ) {
				$( '.giftflow-create-paypal-product' ).on( 'click', function() {
					var btn = $( this ), result = btn.siblings( '.giftflow-product-result' );
					btn.prop( 'disabled', true );
					result.text( '<?php echo esc_js( __( 'Creating product…', 'giftflow' ) ); ?>' );
					$.post( ajaxurl, {
						action: 'giftflow_paypal_create_product',
						nonce: '<?php echo esc_js( $nonce ); ?>'
					} ).done( function( r ) {
						if ( r.success ) {
							result.text( r.data.message || '<?php echo esc_js( __( 'Product created!', 'giftflow' ) ); ?>' );
							setTimeout( function() { location.reload(); }, 1500 );
						} else {
							result.text( r.data.message || '<?php echo esc_js( __( 'Error creating product.', 'giftflow' ) ); ?>' );
							btn.prop( 'disabled', false );
						}
					} ).fail( function() {
						result.text( '<?php echo esc_js( __( 'Request failed.', 'giftflow' ) ); ?>' );
						btn.prop( 'disabled', false );
					} );
				} );
			} );
			</script>
		</div>
		<?php
	}

	/**
	 * AJAX handler: create the PayPal Donation Product.
	 */
	public function ajax_create_product() {
		check_ajax_referer( 'giftflow_paypal_create_product', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'giftflow' ) ) );
		}
		$environment = $this->get_active_environment();
		$option_key = $this->get_repository()->product_option_key( $environment );
		$existing = get_option( $option_key, '' );
		if ( ! empty( $existing ) ) {
			wp_send_json_success(
				array(
					'message' => __( 'Product already exists.', 'giftflow' ),
					'product_id' => $existing,
				)
			);
		}
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			wp_send_json_error( array( 'message' => __( 'Failed to authenticate with PayPal', 'giftflow' ) ) );
		}
		$response = $client->create_product(
			array(
				'name' => __( 'Giftflow Donation', 'giftflow' ),
				'type' => 'SERVICE',
			)
		);
		if ( ! $response['ok'] || empty( $response['body']['id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to create PayPal product', 'giftflow' ) ) );
		}
		update_option( $option_key, $response['body']['id'], false );
		wp_send_json_success(
			array(
				'message' => __( 'PayPal Donation Product created successfully!', 'giftflow' ),
				'product_id' => $response['body']['id'],
			)
		);
	}

	/**
	 * Get the stored PayPal Product ID.
	 *
	 * @param string         $environment Environment id.
	 * @param PayPalApiClient $client     Environment-bound API client.
	 * @return string|\WP_Error Product ID or WP_Error if not yet created.
	 */
	private function get_paypal_product_id( $environment, $client ) {
		$option_key = $this->get_repository()->product_option_key( $environment );
		$product_id = get_option( $option_key, '' );
		if ( ! empty( $product_id ) ) {
			return $product_id;
		}
		$legacy_id = get_option( $this->get_repository()->legacy_product_option(), '' );
		if ( ! empty( $legacy_id ) ) {
			$response = $client->get_product( $legacy_id );
			if ( $response['ok'] ) {
				update_option( $option_key, $legacy_id, false );
				return $legacy_id;
			}
		}
		return new \WP_Error( 'paypal_product_missing', __( 'PayPal Donation Product has not been created yet. Please create it from the WordPress admin.', 'giftflow' ) );
	}

	// =========================================================================
	// Recurring: Plan
	// =========================================================================


	/**
	 * Get or create a PayPal billing plan for the given parameters.
	 *
	 * @param string $amount         Donation amount.
	 * @param string $currency       Currency code.
	 * @param string $interval       Plugin interval (daily, weekly, monthly, quarterly, yearly).
	 * @param int    $number_of_times Number of billing cycles (0 = infinite).
	 * @param int|null $exact_minor   Exact integer minor units (extended checkouts).
	 * @param string $request_id      Optional caller-owned PayPal-Request-Id.
	 * @return string|\WP_Error PayPal Plan ID or WP_Error.
	 */
	private function get_or_create_paypal_plan( $amount, $currency, $interval, $number_of_times = 0, $exact_minor = null, $request_id = '' ) {
		$environment = $this->get_active_environment();
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			return new \WP_Error( 'paypal_token_error', __( 'Failed to authenticate with PayPal', 'giftflow' ) );
		}
		$paypal_interval = $this->map_interval_to_paypal( $interval );
		// Minor units follow the ISO 4217 exponent of the currency (JPY 1000 stays 1000, not 100000).
		$amount_minor = null === $exact_minor ? \GiftFlow\Services\CheckoutMoney::to_minor( (string) $amount, $currency ) : (int) $exact_minor;

		if ( is_wp_error( $amount_minor ) ) {
			return $amount_minor;
		}

		$amount_value = self::paypal_amount_value( $amount_minor, $currency );

		if ( is_wp_error( $amount_value ) ) {
			return $amount_value;
		}
		$option_key = $this->get_repository()->plan_option_key( $environment, $currency, $amount_minor, $interval, (int) $number_of_times );
		$cached_plan_id = get_option( $option_key, '' );
		if ( ! empty( $cached_plan_id ) ) {
			return $cached_plan_id;
		}
		$legacy_key = $this->get_repository()->legacy_plan_option( $currency, $amount_minor, $interval );
		$legacy_id = get_option( $legacy_key, '' );
		if ( ! empty( $legacy_id ) ) {
			$legacy_response = $client->get_plan( $legacy_id );
			if ( $legacy_response['ok'] ) {
				update_option( $option_key, $legacy_id, false );
				return $legacy_id;
			}
		}
		$product_id = $this->get_paypal_product_id( $environment, $client );
		if ( is_wp_error( $product_id ) ) {
			return $product_id;
		}
		$plan_data = array(
			'product_id' => $product_id,
			'name' => sprintf(
				// translators: 1: formatted amount, 2: currency code, 3: billing interval unit.
				__( 'Donation %1$s %2$s / %3$s', 'giftflow' ),
				$amount_value,
				strtoupper( $currency ),
				strtolower( $paypal_interval['interval_unit'] )
			),
			'status' => 'ACTIVE',
			'billing_cycles' => array(
				array(
					'frequency' => $paypal_interval,
					'tenure_type' => 'REGULAR',
					'sequence' => 1,
					'total_cycles' => (int) $number_of_times,
					'pricing_scheme' => array(
						'fixed_price' => array(
							'value' => $amount_value,
							'currency_code' => strtoupper( $currency ),
						),
					),
				),
			),
			'payment_preferences' => array(
				'auto_bill_outstanding' => true,
				'payment_failure_threshold' => 3,
			),
		);
		$response = $client->create_plan( $plan_data, (string) $request_id );
		if ( ! $response['ok'] || empty( $response['body']['id'] ) ) {
			return new \WP_Error( 'paypal_plan_error', __( 'Failed to create PayPal plan', 'giftflow' ) );
		}
		update_option( $option_key, $response['body']['id'], false );
		return $response['body']['id'];
	}

	// =========================================================================
	// Recurring: Subscription
	// =========================================================================

	/**
	 * Create a PayPal subscription for a donor.
	 *
	 * @param string $plan_id     PayPal Plan ID.
	 * @param array  $data        Donation form data.
	 * @param int    $donation_id Donation post ID.
	 * @return array|\WP_Error Array with 'subscription_id' and 'approval_url', or WP_Error.
	 */
	private function create_paypal_subscription( $plan_id, $data, $donation_id ) {
		$environment = $this->resolve_donation_environment( (int) $donation_id );
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			return new \WP_Error( 'paypal_token_error', __( 'Failed to authenticate with PayPal', 'giftflow' ) );
		}
		$campaign_id = isset( $data['campaign_id'] ) ? intval( $data['campaign_id'] ) : 0;
		$base_return = $campaign_id ? get_permalink( $campaign_id ) : home_url();
		$base_return = $base_return ? $base_return : home_url();
		$token = 'giftflow_' . wp_generate_password( 32, false );
		update_post_meta( $donation_id, '_token_verification_callback_url', $token );
		$return_url = add_query_arg(
			array(
				'giftflow_paypal_subscription_return' => '1',
				'donation_id' => $donation_id,
				'token_verification' => $token,
			),
			$base_return
		);
		$cancel_url = add_query_arg(
			array(
				'giftflow_paypal_subscription_cancel' => '1',
				'donation_id' => $donation_id,
				'token_verification' => $token,
			),
			$base_return
		);
		$subscription_data = array(
			'plan_id' => $plan_id,
			'subscriber' => array(
				'name' => array( 'given_name' => sanitize_text_field( $data['donor_name'] ) ),
				'email_address' => sanitize_email( $data['donor_email'] ),
			),
			'application_context' => array(
				'brand_name' => get_bloginfo( 'name' ),
				'locale' => 'en-US',
				'user_action' => 'SUBSCRIBE_NOW',
				'payment_method' => array(
					'payer_selected' => 'PAYPAL',
					'payee_preferred' => 'IMMEDIATE_PAYMENT_REQUIRED',
				),
				'return_url' => $return_url,
				'cancel_url' => $cancel_url,
			),
			'custom_id' => (string) $donation_id,
		);
		$extension = isset( $data['_checkout_extension'] ) && is_array( $data['_checkout_extension'] )
			? $data['_checkout_extension']
			: array();

		$response = $client->create_subscription(
			$subscription_data,
			empty( $extension ) ? '' : (string) $extension['attempt_key'] . ':subscription'
		);
		if ( ! $response['ok'] || empty( $response['body']['id'] ) ) {
			return new \WP_Error( 'paypal_subscription_error', __( 'Failed to create PayPal subscription', 'giftflow' ) );
		}
		$body = $response['body'];
		$approval_url = '';
		foreach ( isset( $body['links'] ) && is_array( $body['links'] ) ? $body['links'] : array() as $link ) {
			if ( isset( $link['rel'], $link['href'] ) && 'approve' === $link['rel'] ) {
				$approval_url = $link['href'];
				break;
			}
		}
		if ( '' === $approval_url ) {
			return new \WP_Error( 'paypal_subscription_error', __( 'PayPal did not return an approval URL', 'giftflow' ) );
		}
		return array(
			'subscription_id' => $body['id'],
			'approval_url' => $approval_url,
			'raw_response' => $body,
		);
	}

	/**
	 * Get PayPal subscription details.
	 *
	 * @param string $subscription_id PayPal Subscription ID.
	 * @param int    $donation_id     Donation post id used to resolve the environment.
	 * @return array|\WP_Error Subscription data or WP_Error.
	 */
	private function get_paypal_subscription( $subscription_id, $donation_id = 0 ) {
		$environment = $donation_id ? $this->resolve_donation_environment( (int) $donation_id ) : $this->get_active_environment();
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			return new \WP_Error( 'paypal_token_error', __( 'Failed to authenticate with PayPal', 'giftflow' ) );
		}
		$response = $client->get_subscription( $subscription_id );
		return $response['ok'] ? $response['body'] : new \WP_Error( 'paypal_subscription_error', __( 'Failed to retrieve subscription', 'giftflow' ) );
	}

	// =========================================================================
	// Recurring: AJAX handler — create subscription
	// =========================================================================

	/**
	 * AJAX handler for creating a PayPal subscription.
	 */
	public function ajax_create_subscription() {
		check_ajax_referer( 'giftflow_paypal_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$data = $_POST;
		$data = is_array( $data ) ? giftflow_sanitize_array( $data ) : sanitize_text_field( $data );

		do_action( 'giftflow_donation_form_before_process_donation', $data );

		// Preserve the exact decimal lexeme before the float conversion below.
		$raw_amount = isset( $data['amount'] ) && is_scalar( $data['amount'] ) ? (string) $data['amount'] : '';

		$amount = isset( $data['amount'] ) ? floatval( $data['amount'] ) : 0;
		if ( ! $amount || $amount <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Donation amount is required', 'giftflow' ) ) );
		}

		$donation_data = array(
			'donation_amount'    => $amount,
			'donor_name'         => isset( $data['donor_name'] ) ? sanitize_text_field( $data['donor_name'] ) : '',
			'donor_email'        => isset( $data['donor_email'] ) ? sanitize_email( $data['donor_email'] ) : '',
			'campaign_id'        => isset( $data['campaign_id'] ) ? sanitize_text_field( $data['campaign_id'] ) : '',
			'payment_method'     => 'paypal',
			'donation_type'      => isset( $data['donation_type'] ) ? sanitize_text_field( $data['donation_type'] ) : '',
			'recurring_interval' => isset( $data['recurring_interval'] ) ? sanitize_text_field( $data['recurring_interval'] ) : '',
			'donor_message'      => isset( $data['donor_message'] ) ? sanitize_textarea_field( $data['donor_message'] ) : '',
			'anonymous_donation' => isset( $data['anonymous_donation'] ) ? sanitize_text_field( $data['anonymous_donation'] ) : '',
		);

		if ( empty( $donation_data['donor_name'] ) || empty( $donation_data['donor_email'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Donor name and email are required', 'giftflow' ) ) );
		}

		if ( ! $this->is_recurring_donation( $donation_data ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid recurring donation data', 'giftflow' ) ) );
		}

		$checkout_extension = $this->prepare_checkout_extension( $data, $raw_amount, (int) $donation_data['campaign_id'], true );

		if ( is_wp_error( $checkout_extension ) ) {
			wp_send_json_error(
				array(
					'message' => $checkout_extension->get_error_message(),
					'code'    => $checkout_extension->get_error_code(),
				)
			);
		}

		if ( ! empty( $checkout_extension ) ) {
			$donation_data['_checkout_extension'] = $checkout_extension;
		}

		try {
			$interval     = $donation_data['recurring_interval'];
			$campaign_id  = intval( $donation_data['campaign_id'] );
			$currency     = strtoupper( $this->get_currency( $campaign_id ) );
			$num_of_times = 0;

			if ( $campaign_id ) {
				$num_of_times = absint( get_post_meta( $campaign_id, '_recurring_number_of_times', true ) );
			}

			if ( ! empty( $checkout_extension ) ) {
				$currency = (string) $checkout_extension['currency'];
			}

			$plan_id = $this->get_or_create_paypal_plan(
				$amount,
				$currency,
				$interval,
				$num_of_times,
				empty( $checkout_extension ) ? null : (int) $checkout_extension['amount_minor'],
				empty( $checkout_extension ) ? '' : (string) $checkout_extension['attempt_key'] . ':plan'
			);
			if ( is_wp_error( $plan_id ) ) {
				wp_send_json_error( array( 'message' => $plan_id->get_error_message() ) );
			}

			$donation_data['recurring_number_of_times'] = $num_of_times;
			$donation_id = $this->create_donation_record( $donation_data );
			if ( is_wp_error( $donation_id ) ) {
				wp_send_json_error( array( 'message' => $donation_id->get_error_message() ) );
			}

			if ( ! empty( $checkout_extension ) ) {
				$bound = \GiftFlow\Services\CheckoutExtension::bind(
					$checkout_extension,
					array(
						'donation_id' => (int) $donation_id,
						'gateway'     => 'paypal',
					)
				);

				if ( is_wp_error( $bound ) ) {
					// A required extension refused this donation: no subscription
					// may be created at the provider.
					wp_send_json_error(
						array(
							'message' => $bound->get_error_message(),
							'code'    => $bound->get_error_code(),
						)
					);
				}
			}
			$environment = $this->get_active_environment();
			$client      = $this->client_for_environment( $environment );

			if ( ! $client ) {
				wp_send_json_error( array( 'message' => __( 'PayPal is not properly configured.', 'giftflow' ) ) );
			}

			$this->binding()->persist( (int) $donation_id, $environment, $client->app_identity() );

			$result = $this->create_paypal_subscription( $plan_id, $donation_data, $donation_id );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			update_post_meta( $donation_id, '_paypal_subscription_id', $result['subscription_id'] );
			update_post_meta( $donation_id, '_paypal_plan_id', $plan_id );
			update_post_meta( $donation_id, '_donation_type', 'recurring' );
			update_post_meta( $donation_id, '_recurring_interval', $interval );
			update_post_meta( $donation_id, '_recurring_status', 'pending' );
			update_post_meta( $donation_id, '_is_subscription_parent', '1' );
			update_post_meta( $donation_id, '_recurring_number_of_times', $num_of_times );
			update_post_meta( $donation_id, '_transaction_raw_data', wp_json_encode( $result['raw_response'] ) );

			if ( ! empty( $checkout_extension ) ) {
				$bound = \GiftFlow\Services\CheckoutExtension::bind(
					$checkout_extension,
					array(
						'donation_id' => (int) $donation_id,
						'provider_id' => (string) $result['subscription_id'],
						'gateway'     => 'paypal',
					)
				);

				if ( is_wp_error( $bound ) ) {
					// The subscription already exists at PayPal; record the failure
					// for reconciliation instead of pretending it did not happen.
					$this->log_error(
						'subscription_bind_failed',
						$bound->get_error_message(),
						(int) $donation_id,
						$bound->get_error_code()
					);
				}
			}

			do_action( 'giftflow_paypal_subscription_created', $donation_id, $result['subscription_id'], $result['raw_response'] );

			wp_send_json_success(
				array(
					'subscription_id' => $result['subscription_id'],
					'approval_url'    => $result['approval_url'],
					'donation_id'     => $donation_id,
				)
			);

		} catch ( \Exception $e ) {
			$this->log_error( 'subscription_exception', $e->getMessage(), 0 );
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	// =========================================================================
	// Recurring: Return URL handler (Phase 5)
	// =========================================================================

	/**
	 * Verify the token verification callback URL.
	 *
	 * @since 1.0.6
	 *
	 * @param string $token_verification Token verification.
	 * @param int    $donation_id Donation ID.
	 * @return bool True if the token verification callback URL is valid, false otherwise.
	 */
	private function verify_token_verification_callback_url( $token_verification, $donation_id ) {
		$token_verification_callback_url = get_post_meta( $donation_id, '_token_verification_callback_url', true );
		if ( empty( $token_verification_callback_url ) || $token_verification_callback_url !== $token_verification ) {
			return false;
		}

		return true;
	}

	/**
	 * Handle PayPal subscription return URL after donor approval.
	 */
	public function handle_subscription_return() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['giftflow_paypal_subscription_cancel'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token_verification = isset( $_GET['token_verification'] ) ? sanitize_text_field( wp_unslash( $_GET['token_verification'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$donation_id = isset( $_GET['donation_id'] ) ? absint( wp_unslash( $_GET['donation_id'] ) ) : 0;

			if ( ! $donation_id || ! $this->verify_token_verification_callback_url( $token_verification, $donation_id ) ) {
				// direct to home url.
				wp_safe_redirect( home_url() );
				exit;
			}

			$donations_class = new Donations();
			$donations_class->update_status( $donation_id, 'cancelled' );
			update_post_meta( $donation_id, '_recurring_status', 'cancelled' );
			delete_post_meta( $donation_id, '_token_verification_callback_url' );

			Donation_Event_History::add(
				$donation_id,
				'recurring_subscription_cancelled_by_donor',
				'cancelled',
				__( 'Donor cancelled PayPal subscription approval', 'giftflow' ),
				array(
					'gateway' => 'paypal',
					'source' => 'cancel_url',
				)
			);

			$campaign_id  = $donation_id ? absint( get_post_meta( $donation_id, '_campaign_id', true ) ) : 0;
			$redirect_url = $campaign_id ? get_permalink( $campaign_id ) : home_url();
			if ( ! $redirect_url ) {
				$redirect_url = home_url();
			}
			wp_safe_redirect( $redirect_url );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['giftflow_paypal_subscription_return'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token_verification = isset( $_GET['token_verification'] ) ? sanitize_text_field( wp_unslash( $_GET['token_verification'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$donation_id        = isset( $_GET['donation_id'] ) ? absint( $_GET['donation_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$subscription_id    = isset( $_GET['subscription_id'] ) ? sanitize_text_field( wp_unslash( $_GET['subscription_id'] ) ) : '';

		if ( ! $donation_id || ! $this->verify_token_verification_callback_url( $token_verification, $donation_id ) ) {
			// direct to home url.
			wp_safe_redirect( home_url() );
			exit;
		}

		// Only this donation's own subscription. A query parameter could name another donor's subscription.
		$subscription_id = (string) get_post_meta( $donation_id, '_paypal_subscription_id', true );

		if ( empty( $subscription_id ) ) {
			$this->log_error( 'subscription_return_no_id', 'No subscription ID found on return', $donation_id );

			// direct to home url.
			wp_safe_redirect( home_url() );
			exit;
		}

		$subscription = $this->get_paypal_subscription( $subscription_id, $donation_id );

		if ( is_wp_error( $subscription ) ) {
			$this->log_error( 'subscription_return_verify_failed', $subscription->get_error_message(), $donation_id );

			// direct to home url.
			wp_safe_redirect( home_url() );
			exit;
		}

		$status = isset( $subscription['status'] ) ? $subscription['status'] : '';

		$status_map = array(
			'APPROVAL_PENDING' => 'pending',
			'APPROVED'         => 'pending',
			'ACTIVE'           => 'active',
			'SUSPENDED'        => 'suspended',
			'CANCELLED'        => 'cancelled',
			'EXPIRED'          => 'expired',
		);

		$recurring_status = isset( $status_map[ $status ] ) ? $status_map[ $status ] : 'pending';
		update_post_meta( $donation_id, '_recurring_status', $recurring_status );

		delete_post_meta( $donation_id, '_token_verification_callback_url' );

		// Do NOT mark donation as completed here. The PAYMENT.SALE.COMPLETED and
		// BILLING.SUBSCRIPTION.ACTIVATED webhooks handle status transitions.
		// Setting completed here would cause the first SALE webhook to think
		// it is a renewal and create a duplicate child donation.
		if ( isset( $subscription['billing_info']['next_billing_time'] ) ) {
			update_post_meta(
				$donation_id,
				'_recurring_next_payment_date',
				sanitize_text_field( $subscription['billing_info']['next_billing_time'] )
			);
		}

		Donation_Event_History::add(
			$donation_id,
			'recurring_subscription_return',
			$recurring_status,
			sprintf(
				/* translators: %s: PayPal subscription status */
				__( 'Donor returned from PayPal (subscription status: %s)', 'giftflow' ),
				$status
			),
			array(
				'subscription_id' => $subscription_id,
				'gateway'         => 'paypal',
				'source'          => 'return_url',
			)
		);

		Giftflow_Logger::info(
			'paypal.subscription.return',
			array(
				'donation_id'     => $donation_id,
				'subscription_id' => $subscription_id,
				'status'          => $status,
				'gateway'         => 'paypal',
			),
			'paypal'
		);

		do_action( 'giftflow_paypal_subscription_return', $donation_id, $subscription_id, $subscription );

		// thank donor page or home url.
		$thank_donor_page = giftflow_get_thank_donor_page();
		$base_return = $thank_donor_page ? get_permalink( $thank_donor_page ) : home_url();

		$redirect_url = apply_filters(
			'giftflow_paypal_subscription_return_url',
			add_query_arg(
				array(
					'giftflow_donation_success' => '1',
					'donation_id'               => $donation_id,
				),
				$base_return
			),
			$donation_id
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	// =========================================================================
	// Recurring: Admin cancellation (Phase 9)
	// =========================================================================

	/**
	 * AJAX handler: cancel a PayPal subscription (admin or donation owner).
	 */
	public function ajax_cancel_subscription() {
		check_ajax_referer( 'giftflow_paypal_nonce', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$donation_id     = isset( $_POST['donation_id'] ) ? absint( $_POST['donation_id'] ) : 0;

		if ( ! current_user_can( 'manage_options' ) ) {
			$current_user = wp_get_current_user();
			$donor_id     = $current_user && $current_user->user_email
				? giftflow_get_donor_id_by_email( $current_user->user_email )
				: 0;
			$donation_donor_id = $donation_id ? absint( get_post_meta( $donation_id, '_donor_id', true ) ) : 0;

			if ( ! $donor_id || ! $donation_donor_id || $donor_id !== $donation_donor_id ) {
				wp_send_json_error( array( 'message' => __( 'Unauthorized', 'giftflow' ) ) );
			}
		}

		$subscription_id = get_post_meta( $donation_id, '_paypal_subscription_id', true );

		if ( empty( $subscription_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No PayPal subscription found for this donation.', 'giftflow' ) ) );
		}

		$environment = $this->resolve_donation_environment( (int) $donation_id );
		$client = $this->client_for_environment( $environment );
		if ( ! $client ) {
			wp_send_json_error( array( 'message' => __( 'Failed to authenticate with PayPal', 'giftflow' ) ) );
		}
		$response = $client->cancel_subscription( $subscription_id, __( 'Cancelled by admin via GiftFlow', 'giftflow' ) );
		if ( ! $response['ok'] ) {
			wp_send_json_error( array( 'message' => __( 'Failed to cancel subscription', 'giftflow' ) ) );
		}

		update_post_meta( $donation_id, '_recurring_status', 'cancelled' );

		$cancelled_by = current_user_can( 'manage_options' ) ? 'admin' : 'donor';

		Donation_Event_History::add(
			$donation_id,
			'recurring_subscription_cancelled',
			'cancelled',
			'admin' === $cancelled_by
				? __( 'PayPal subscription cancelled by admin.', 'giftflow' )
				: __( 'PayPal subscription cancelled by donor.', 'giftflow' ),
			array(
				'subscription_id' => $subscription_id,
				'gateway'         => 'paypal',
				'cancelled_by'    => $cancelled_by,
			)
		);

		Giftflow_Logger::info(
			'paypal.subscription.cancelled_by_' . $cancelled_by,
			array(
				'donation_id'     => $donation_id,
				'subscription_id' => $subscription_id,
				'gateway'         => 'paypal',
				'cancelled_by'    => $cancelled_by,
			),
			'paypal'
		);

		wp_send_json_success( array( 'message' => __( 'PayPal subscription cancelled successfully.', 'giftflow' ) ) );
	}

	/**
	 * Validate and prepare checkout extension data for a PayPal submission.
	 *
	 * @param array  $data        Sanitized request data.
	 * @param string $raw_amount  Original decimal amount lexeme.
	 * @param int    $campaign_id Campaign id resolved by Core.
	 * @param bool   $is_recurring Whether the submission is recurring.
	 * @return array|\WP_Error Empty array when the checkout is not extended.
	 */
	private function prepare_checkout_extension( $data, $raw_amount, $campaign_id, $is_recurring ) {
		if ( ! class_exists( '\GiftFlow\Services\CheckoutExtension' ) ) {
			return array();
		}

		$environment = $this->get_active_environment();
		$profile     = $this->get_repository()->get_profile( $environment );

		$context = array(
			'gateway'          => 'paypal',
			'environment'      => $environment,
			'currency'         => strtoupper( $this->get_currency( (int) $campaign_id ) ),
			'raw_amount'       => (string) $raw_amount,
			'donation_type'    => isset( $data['donation_type'] ) ? sanitize_text_field( $data['donation_type'] ) : '',
			'is_recurring'     => (bool) $is_recurring,
			'campaign_id'      => (int) $campaign_id,
			'donor_email'      => isset( $data['donor_email'] ) ? sanitize_email( $data['donor_email'] ) : '',
			'provider_account' => isset( $profile['paypal_app_id'] ) ? (string) $profile['paypal_app_id'] : '',
		);

		return \GiftFlow\Services\CheckoutExtension::prepare( $data, $context );
	}

	/**
	 * Verify a capture response against the promised reward charge.
	 *
	 * Requires a COMPLETED capture whose exact money matches the extension and,
	 * when present, the attempt token carried in `custom_id`.
	 *
	 * @param array $response_body Captured order body.
	 * @param array $extension     Validated extension payload.
	 * @return bool
	 */
	private function verify_capture( $response_body, $extension ) {
		if ( ! class_exists( '\GiftFlow\Services\CheckoutMoney' ) ) {
			return false;
		}

		$unit = isset( $response_body['purchase_units'][0] ) && is_array( $response_body['purchase_units'][0] )
			? $response_body['purchase_units'][0]
			: array();

		$capture = isset( $unit['payments']['captures'][0] ) && is_array( $unit['payments']['captures'][0] )
			? $unit['payments']['captures'][0]
			: array();

		$status = isset( $capture['status'] ) ? strtoupper( (string) $capture['status'] ) : '';

		if ( 'COMPLETED' !== $status ) {
			return false;
		}

		if ( isset( $unit['custom_id'] ) && '' !== (string) $unit['custom_id'] && (string) $unit['custom_id'] !== (string) $extension['attempt_key'] ) {
			return false;
		}

		$value    = isset( $capture['amount']['value'] ) ? (string) $capture['amount']['value'] : '';
		$currency = isset( $capture['amount']['currency_code'] ) ? strtoupper( (string) $capture['amount']['currency_code'] ) : '';

		$minor = \GiftFlow\Services\CheckoutMoney::parse( $value, $currency );

		if ( is_wp_error( $minor ) ) {
			return false;
		}

		return (int) $minor === (int) $extension['amount_minor'] && $currency === (string) $extension['currency'];
	}

	/**
	 * Emit a normalized payment observation for an extended checkout.
	 *
	 * @param string $kind           Observation kind.
	 * @param int    $donation_id    Donation id.
	 * @param string $environment    Environment id.
	 * @param string $subject        Stable provider order id.
	 * @param string $transaction_id Provider transaction id.
	 * @return void
	 */
	private function emit_observation( $kind, $donation_id, $environment, $subject, $transaction_id ) {
		if ( ! class_exists( '\GiftFlow\Services\PaymentObservation' ) ) {
			return;
		}

		$amount   = (string) get_post_meta( $donation_id, \GiftFlow\Services\CheckoutExtension::META_AMOUNT, true );
		$currency = (string) get_post_meta( $donation_id, \GiftFlow\Services\CheckoutExtension::META_CURRENCY, true );

		foreach ( \GiftFlow\Services\CheckoutExtension::observation_parts( (int) $donation_id ) as $part ) {
			\GiftFlow\Services\PaymentObservation::emit(
				array(
					'event_key'      => 'paypal:' . $environment . ':' . $subject . ':' . $kind . $part['suffix'],
					'gateway'        => 'paypal',
					'environment'    => $environment,
					'kind'           => $kind,
					'donation_id'    => (int) $donation_id,
					'attempt_key'    => $part['attempt_key'],
					'provider_id'    => (string) $subject,
					'transaction_id' => (string) $transaction_id,
					'amount_minor'   => '' === $amount ? null : (int) $amount,
					'currency'       => '' === $currency ? null : $currency,
					'is_initial'     => true,
					'source'         => 'sync',
				)
			);
		}
	}

	/**
	 * Emit a paid observation that has no Core donation yet.
	 *
	 * @param string $kind           Observation kind.
	 * @param array  $extension      Validated extension payload.
	 * @param string $environment    Environment id.
	 * @param string $subject        Provider order id.
	 * @param string $transaction_id Provider capture id.
	 * @return void
	 */
	private function observe_unallocated( $kind, $extension, $environment, $subject, $transaction_id = '' ) {
		if ( ! class_exists( '\GiftFlow\Services\PaymentObservation' ) ) {
			return;
		}

		// One row per component when the checkout has several; a single-component checkout keeps the legacy key.
		$parts = \GiftFlow\Services\CheckoutExtension::observation_parts_for_extension( $extension );

		if ( count( $parts ) < 2 ) {
			$parts = array(
				array(
					'suffix'      => '',
					'attempt_key' => (string) $extension['attempt_key'],
				),
			);
		}

		foreach ( $parts as $part ) {
			\GiftFlow\Services\PaymentObservation::emit(
				array(
					'event_key'      => 'paypal:' . $environment . ':' . $subject . ':' . $kind . $part['suffix'],
					'gateway'        => 'paypal',
					'environment'    => $environment,
					'kind'           => $kind,
					'donation_id'    => 0,
					'attempt_key'    => $part['attempt_key'],
					'provider_id'    => (string) $subject,
					'transaction_id' => (string) $transaction_id,
					'amount_minor'   => (int) $extension['amount_minor'],
					'currency'       => (string) $extension['currency'],
					'is_initial'     => true,
					'source'         => 'sync',
				)
			);
		}
	}

	/**
	 * Currencies PayPal accepts in whole units only, although ISO 4217 gives them two decimals.
	 *
	 * Source: https://developer.paypal.com/reference/currency-codes/ (HUF, JPY and TWD: "Zero-digit currency: no
	 * decimal places or fractions"). JPY already has no decimals in ISO 4217, so only HUF and TWD need this.
	 *
	 * @var string[]
	 */
	const WHOLE_UNIT_CURRENCIES = array( 'HUF', 'TWD' );

	/**
	 * PayPal `amount.value` text for integer ISO minor units.
	 *
	 * @param int    $minor    Integer minor units (ISO 4217 exponent of the currency).
	 * @param string $currency Currency code.
	 * @return string|\WP_Error
	 */
	public static function paypal_amount_value( $minor, $currency ) {
		$currency = strtoupper( (string) $currency );
		$minor    = (int) $minor;

		if ( in_array( $currency, self::WHOLE_UNIT_CURRENCIES, true ) ) {
			if ( 0 !== $minor % 100 ) {
				return new \WP_Error(
					'paypal_whole_amount_required',
					/* translators: %s: currency code, for example HUF. */
					sprintf( __( 'PayPal accepts whole %s amounts only. Enter an amount without decimals.', 'giftflow' ), $currency )
				);
			}

			return (string) intdiv( $minor, 100 );
		}

		return \GiftFlow\Services\CheckoutMoney::from_minor( $minor, $currency );
	}

	/**
	 * Currency code: the campaign currency (the old giftflow_paypal_currency filter is deprecated).
	 *
	 * @param int $campaign_id Campaign ID (0 = the campaign of the current page, else the Default Currency).
	 * @return string
	 */
	private function get_currency( $campaign_id = 0 ) {
		$campaign_id = (int) $campaign_id > 0 ? (int) $campaign_id : Gateway_API::page_campaign_id();

		return Gateway_API::gateway_currency( 'paypal', $campaign_id );
	}

	/**
	 * Get webhook URL
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		return PayPalWebhookProvisioner::normalize_url( admin_url( 'admin-ajax.php?action=giftflow_paypal_webhook' ) );
	}

	/**
	 * Log successful payment
	 *
	 * @param string $transaction_id Transaction ID.
	 * @param int    $donation_id Donation ID.
	 */
	private function log_success( $transaction_id, $donation_id ) {
		Giftflow_Logger::info(
			'paypal.payment.succeeded',
			array(
				'donation_id'    => $donation_id,
				'transaction_id' => $transaction_id,
				'gateway'        => 'paypal',
			),
			'paypal'
		);
	}

	/**
	 * Turn a failed PayPal API response into an actionable message.
	 *
	 * Only the stable PayPal issue/error code and the HTTP status are surfaced:
	 * the raw response body, credentials and tokens never reach the donor or the
	 * logs.
	 *
	 * @param string $fallback Base message shown when nothing else is known.
	 * @param array  $response PayPal API response envelope.
	 * @return string
	 */
	private function describe_api_failure( $fallback, array $response ) {
		$reason = isset( $response['issue'] ) && is_string( $response['issue'] ) && '' !== $response['issue']
			? strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', $response['issue'] ) )
			: '';

		if ( '' === $reason && isset( $response['code'] ) && is_string( $response['code'] ) ) {
			$reason = $response['code'];
		}

		$status = isset( $response['status'] ) ? (int) $response['status'] : 0;

		if ( '' === $reason && 0 === $status ) {
			return $fallback;
		}

		return sprintf(
			// translators: 1: base error message, 2: PayPal issue or error code, 3: HTTP status code.
			__( '%1$s (%2$s, HTTP %3$d).', 'giftflow' ),
			$fallback,
			'' === $reason ? __( 'no error code', 'giftflow' ) : $reason,
			$status
		);
	}

	/**
	 * Log error
	 *
	 * @param string $type Type of error.
	 * @param string $message Message of error.
	 * @param int    $donation_id Donation ID.
	 * @param string $code Code of error.
	 */
	private function log_error( $type, $message, $donation_id, $code = '' ) {
		Giftflow_Logger::error(
			'paypal.payment.failed',
			array(
				'type'          => $type,
				'donation_id'   => $donation_id,
				'error_message' => $message,
				'error_code'    => $code,
				'gateway'       => 'paypal',
			),
			'paypal'
		);
	}
}

// Register PayPal gateway.
add_action(
	'giftflow_register_gateways',
	function () {
		new \GiftFlow\Gateways\PayPal_Gateway();
	}
);

/**
 * Helper function to get PayPal Gateway instance
 *
 * @return PayPal_Gateway|null
 */
// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed, Squiz.Commenting.FunctionComment.Missing
function giftflow_get_paypal_gateway() {
	return Gateway_Base::get_gateway( 'paypal' );
}

/**
 * Process PayPal payment (backward compatibility)
 *
 * @param array $data Payment data.
 * @param int   $donation_id Donation ID.
 * @return mixed
 */
function giftflow_process_payment_paypal( $data = array(), $donation_id = 0 ) {
	$paypal_gateway = giftflow_get_paypal_gateway();

	if ( ! $paypal_gateway ) {
		return new \WP_Error( 'paypal_error', esc_html__( 'PayPal gateway not found', 'giftflow' ) );
	}

	return $paypal_gateway->process_payment( $data, $donation_id );
}
