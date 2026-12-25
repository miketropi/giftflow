<?php
/**
 * Donation Form v2: shortcode, AJAX and submit pipeline.
 *
 * Fully separate from Forms (v1): its own AJAX actions, nonces, slots and
 * validator. It reuses only the shared backend (donation creation, gateways,
 * checkout extensions, lifecycle hooks). See docs/design/donation-form-2.
 *
 * @package GiftFlow
 * @subpackage Frontend
 */

namespace GiftFlow\Frontend;

use GiftFlow\Core\Base;
use GiftFlow\Core\Donations;
use GiftFlow\Gateways\Gateway_API;
use GiftFlow\Gateways\Gateway_Base;
use GiftFlow\Services\CheckoutExtension;
use GiftFlow\Services\CheckoutMoney;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Donation Form v2 controller.
 */
class Donation_Form_V2 extends Base {

	/**
	 * Contract version. Pro checks this before registering. Bump when a hook or JS API signature changes.
	 */
	const CONTRACT_VERSION = 1;

	const SHORTCODE        = 'giftflow_donation_form_2';
	const AJAX_GET_FORM    = 'giftflow_get_campaign_donation_form_v2';
	const AJAX_SUBMIT      = 'giftflow_donation_form_v2';
	const AJAX_CONFIRM     = 'giftflow_donation_form_v2_confirm';
	const META_SUBMISSION_KEY = '_submission_key';
	const META_APPROVAL_URL   = '_v2_paypal_approval_url';
	const META_FINGERPRINT    = '_submission_fingerprint';
	const AJAX_PAYPAL_SUBSCRIBE = 'giftflow_donation_form_v2_paypal_subscribe';
	const AJAX_PAYPAL_CREATE  = 'giftflow_donation_form_v2_paypal_create';
	const AJAX_PAYPAL_CAPTURE = 'giftflow_donation_form_v2_paypal_capture';
	const NONCE_GET_FORM   = 'giftflow_common_nonce';
	const NONCE_SUBMIT     = 'giftflow_donation_form_v2';
	const SUBMIT_HEADER    = 'HTTP_X_GIFTFLOW_NONCE';
	const SCRIPT_HANDLE    = 'giftflow-donation-form-v2';
	const TRIGGER_HANDLE   = 'giftflow-donation-form-v2-trigger';
	const SPECIAL_HANDLE = 'giftflow-donation-form-v2-special';
	const STYLE_HANDLE     = 'giftflow-donation-form-v2';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->init_hooks();
	}

	/**
	 * Register shortcode, AJAX endpoints and assets.
	 */
	private function init_hooks() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );

		add_action( 'wp_ajax_' . self::AJAX_GET_FORM, array( $this, 'ajax_get_form' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_GET_FORM, array( $this, 'ajax_get_form' ) );

		add_action( 'wp_ajax_' . self::AJAX_SUBMIT, array( $this, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_SUBMIT, array( $this, 'ajax_submit' ) );

		add_action( 'wp_ajax_' . self::AJAX_CONFIRM, array( $this, 'ajax_confirm' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_CONFIRM, array( $this, 'ajax_confirm' ) );

		add_action( 'wp_ajax_' . self::AJAX_PAYPAL_CREATE, array( $this, 'ajax_paypal_create' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_PAYPAL_CREATE, array( $this, 'ajax_paypal_create' ) );

		add_action( 'wp_ajax_' . self::AJAX_PAYPAL_SUBSCRIBE, array( $this, 'ajax_paypal_subscribe' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_PAYPAL_SUBSCRIBE, array( $this, 'ajax_paypal_subscribe' ) );
		add_action( 'wp_ajax_' . self::AJAX_PAYPAL_CAPTURE, array( $this, 'ajax_paypal_capture' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_PAYPAL_CAPTURE, array( $this, 'ajax_paypal_capture' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_everywhere' ), 20 );
	}

	/**
	 * Loads the popup on every front-end page, so third-party code can open it with the
	 * giftflow:open-donate-v2 event without a block or shortcode on the page.
	 *
	 * Off by default. Enable with: add_filter( 'giftflow_donation_form_v2_load_everywhere', '__return_true' );
	 *
	 * @return void
	 */
	public function enqueue_everywhere() {
		if ( ! apply_filters( 'giftflow_donation_form_v2_load_everywhere', false ) ) {
			return;
		}

		self::enqueue_modal_assets();
	}

	/**
	 * Loads the popup scripts and styles, the payment and spam-check scripts, and the trigger's runtime settings.
	 * Blocks that open the popup from their own buttons call this when they render.
	 *
	 * @return void
	 */
	public static function enqueue_modal_assets() {
		self::register_assets();
		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_enqueue_style( self::STYLE_HANDLE );
		wp_localize_script(
			self::TRIGGER_HANDLE,
			'giftflowDonationFormV2',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_GET_FORM ),
			)
		);
		wp_enqueue_script( self::TRIGGER_HANDLE );
		self::enqueue_recaptcha();
		self::enqueue_stripe();
	}

	/**
	 * Register (not enqueue) the v2 assets. The shortcode enqueues them when it renders.
	 */
	public static function register_assets() {
		wp_register_script(
			self::SCRIPT_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/js/donation-form-v2.bundle.js',
			array( 'wp-element' ),
			GIFTFLOW_VERSION,
			true
		);

		wp_register_style(
			self::STYLE_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/css/donation-form-v2.css',
			array(),
			GIFTFLOW_VERSION
		);

		wp_register_script(
			self::TRIGGER_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/js/donation-form-v2-trigger.bundle.js',
			array( self::SCRIPT_HANDLE ),
			GIFTFLOW_VERSION,
			true
		);

		// Motion for the special button designs (GSAP is bundled here). Loaded only when a special button renders.
		wp_register_script(
			self::SPECIAL_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/js/donation-form-v2-special.bundle.js',
			array(),
			GIFTFLOW_VERSION,
			true
		);
	}

	/**
	 * Shortcode: [giftflow_donation_form_2 campaign_id="12" display="inline|modal" button_text="Donate Now" default_amount="50" class=""].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'campaign_id'    => 0,
				'display'        => 'inline',
				'button_text'    => __( 'Donate Now', 'giftflow' ),
				'default_amount' => 0,
				'class'          => '',
				'fundraiser_id'  => 0,
				'accent'         => '',
				'button_style'   => 'solid',
				'button_size'    => 'md',
				'button_full_width' => '0',
				'button_icon'       => 'none',
				'button_icon_position' => 'before',
				'button_variant'       => 'classic',
				'button_radius'        => 'soft',
			),
			(array) $atts,
			self::SHORTCODE
		);

		/**
		 * Filters the shortcode attributes before rendering.
		 *
		 * @param array $atts        Normalized attributes.
		 * @param int   $campaign_id Campaign ID.
		 */
		$atts = apply_filters( 'giftflow_form_v2_donation_form_atts', $atts, (int) $atts['campaign_id'] );

		$campaign_id = absint( $atts['campaign_id'] );
		if ( ! $campaign_id || 'campaign' !== get_post_type( $campaign_id ) ) {
			return '';
		}

		$display = 'modal' === $atts['display'] ? 'modal' : 'inline';
		$args    = array(
			'display'          => $display,
			'default_amount'   => (float) $atts['default_amount'],
			'class'            => sanitize_html_class( (string) $atts['class'] ),
			'fundraiser_id'    => absint( $atts['fundraiser_id'] ),
			'accent'           => self::sanitize_accent( (string) $atts['accent'] ),
			'button_style'     => self::sanitize_button_style( (string) $atts['button_style'] ),
			'button_size'      => self::sanitize_button_size( (string) $atts['button_size'] ),
			'button_full_width' => in_array( (string) $atts['button_full_width'], array( '1', 'true', 'yes' ), true ),
			'button_icon'      => self::sanitize_button_icon( (string) $atts['button_icon'] ),
			'button_icon_position' => self::sanitize_icon_position( (string) $atts['button_icon_position'] ),
			'button_variant'   => self::sanitize_button_variant( (string) $atts['button_variant'] ),
			'button_radius'    => self::sanitize_button_radius( (string) $atts['button_radius'] ),
		);

		// Register here too: the shortcode can render before or after wp_enqueue_scripts.
		$this->register_assets();
		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_enqueue_style( self::STYLE_HANDLE );
		self::enqueue_recaptcha();
		self::enqueue_stripe();

		// The trigger script also listens for giftflow:open-donate-v2, so it loads on inline pages too.
		wp_localize_script(
			self::TRIGGER_HANDLE,
			'giftflowDonationFormV2',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_GET_FORM ),
			)
		);
		wp_enqueue_script( self::TRIGGER_HANDLE );

		if ( 'modal' === $display ) {
			if ( 'classic' !== $args['button_variant'] ) {
				wp_enqueue_script( self::SPECIAL_HANDLE );
			}
			return $this->render_trigger( $campaign_id, (string) $atts['button_text'], $args );
		}

		return $this->render_container( $campaign_id, $args );
	}

	/**
	 * Render the modal trigger button. Disabled when the campaign cannot take donations.
	 *
	 * @param int    $campaign_id Campaign ID.
	 * @param string $text        Button label.
	 * @param array  $args        Display arguments.
	 * @return string
	 */
	private static function render_trigger( $campaign_id, $text, array $args ) {
		$state    = self::campaign_state( $campaign_id );
		// The editor preview shows the button as configured, even when no campaign is chosen.
		$disabled = ! $state['open'] && empty( $args['preview'] );

		$variant = self::sanitize_button_variant( (string) ( $args['button_variant'] ?? '' ) );
		if ( 'classic' !== $variant ) {
			return self::render_special_trigger( $campaign_id, $text, $args, $variant, $disabled );
		}

		$classes = array(
			'donation-btn',
			'giftflow-v2-trigger',
			'gf-v2-trigger',
			'gf-v2-trigger--' . self::sanitize_button_style( (string) ( $args['button_style'] ?? '' ) ),
			'gf-v2-trigger--' . self::sanitize_button_size( (string) ( $args['button_size'] ?? '' ) ),
			'gf-v2-trigger--radius-' . self::sanitize_button_radius( (string) ( $args['button_radius'] ?? '' ) ),
		);
		if ( ! empty( $args['button_full_width'] ) ) {
			$classes[] = 'gf-v2-trigger--block';
		}
		if ( ! empty( $args['class'] ) ) {
			$classes[] = (string) $args['class'];
		}

		$icon = self::sanitize_button_icon( (string) ( $args['button_icon'] ?? '' ) );
		$pos  = self::sanitize_icon_position( (string) ( $args['button_icon_position'] ?? '' ) );

		$content = esc_html( $text );
		if ( 'none' !== $icon ) {
			$classes[] = 'gf-v2-trigger--icon-' . $pos;
			$glyph     = self::button_icon_svg( $icon );
			$content   = 'before' === $pos ? $glyph . '<span>' . $content . '</span>' : '<span>' . $content . '</span>' . $glyph;
		}

		$accent = (string) ( $args['accent'] ?? '' );

		return sprintf(
			'<button type="button" class="%1$s" aria-haspopup="dialog" data-campaign-id="%2$d" data-campaign-title="%3$s" data-preset-amount="%4$s" data-fundraiser-id="%5$d" data-accent="%6$s"%7$s%8$s>%9$s</button>',
			esc_attr( implode( ' ', $classes ) ),
			(int) $campaign_id,
			esc_attr( get_the_title( $campaign_id ) ),
			esc_attr( (string) ( $args['default_amount'] ?? 0 ) ),
			absint( $args['fundraiser_id'] ?? 0 ),
			esc_attr( $accent ),
			'' !== $accent ? ' style="' . esc_attr( '--gf-v2-accent:' . $accent ) . '"' : '',
			$disabled ? ' disabled aria-disabled="true"' : '',
			$content // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Text is escaped above; the glyph is a fixed SVG.
		);
	}

	/**
	 * Render a special button design. It ignores the classic style, size, icon and full-width options.
	 *
	 * @param int    $campaign_id Campaign ID.
	 * @param string $text        Button label.
	 * @param array  $args        Display arguments.
	 * @param string $variant     Special design slug.
	 * @param bool   $disabled    Whether the campaign is closed.
	 * @return string
	 */
	private static function render_special_trigger( $campaign_id, $text, array $args, $variant, $disabled ) {
		$classes = array(
			'donation-btn',
			'giftflow-v2-trigger',
			'gf-v2-trigger',
			'gf-v2-trigger--special',
			'gf-v2-trigger--' . $variant,
		);
		if ( ! empty( $args['class'] ) ) {
			$classes[] = (string) $args['class'];
		}

		$accent = (string) ( $args['accent'] ?? '' );

		return sprintf(
			'<button type="button" class="%1$s" aria-haspopup="dialog" data-variant="%2$s" data-campaign-id="%3$d" data-campaign-title="%4$s" data-preset-amount="%5$s" data-fundraiser-id="%6$d" data-accent="%7$s"%8$s%9$s>%10$s</button>',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $variant ),
			(int) $campaign_id,
			esc_attr( get_the_title( $campaign_id ) ),
			esc_attr( (string) ( $args['default_amount'] ?? 0 ) ),
			absint( $args['fundraiser_id'] ?? 0 ),
			esc_attr( $accent ),
			'' !== $accent ? ' style="' . esc_attr( '--gf-v2-accent:' . $accent ) . '"' : '',
			$disabled ? ' disabled aria-disabled="true"' : '',
			self::special_content( $variant, $text ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Label is escaped in special_content(); SVGs are fixed markup.
		);
	}

	/**
	 * Inner markup for a special design: the decorative element(s) plus the label.
	 *
	 * @param string $variant Special design slug.
	 * @param string $text    Button label.
	 * @return string
	 */
	private static function special_content( $variant, $text ) {
		$label = '<span class="gf-v2-special__label">' . esc_html( $text ) . '</span>';

		switch ( $variant ) {
			case 'glow':
				return '<span class="gf-v2-special__ring" aria-hidden="true"></span><span class="gf-v2-special__core" aria-hidden="true"></span>' . $label;
			case 'fly':
				return '<svg class="gf-v2-special__plane" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>' . $label;
			case 'chevron':
				$chev = '<svg class="gf-v2-special__chev" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M4 2l4 4-4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
				return $label . '<span class="gf-v2-special__chevs" aria-hidden="true">' . $chev . $chev . $chev . '</span>';
			case 'wipe':
				return '<span class="gf-v2-special__wipe" aria-hidden="true"></span>' . $label
					. '<span class="gf-v2-special__done" aria-hidden="true">' . esc_html__( 'Thanks!', 'giftflow' ) . '</span>';
		}

		return $label;
	}

	/**
	 * Render the inline container. React mounts into it with the config from data-config.
	 *
	 * @param int   $campaign_id Campaign ID.
	 * @param array $args        Display arguments.
	 * @return string
	 */
	private function render_container( $campaign_id, array $args ) {
		$config = self::build_config( $campaign_id, $args );

		ob_start();

		do_action( 'giftflow_donation_form_v2_before_form', $args );

		$accent = (string) ( $args['accent'] ?? '' );

		printf(
			'<div class="giftflow-form giftflow-form-v2 %1$s" data-campaign-id="%2$d" data-config="%3$s"%5$s><div class="gf-v2-root"></div>%4$s</div>',
			esc_attr( $args['class'] ),
			esc_attr( (string) $campaign_id ),
			esc_attr( (string) wp_json_encode( $config ) ),
			self::bridge_markup_html( $args ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup built from literals.
			'' !== $accent ? ' style="' . esc_attr( '--gf-v2-accent:' . $accent ) . '"' : ''
		);

		do_action( 'giftflow_donation_form_v2_after_form', $args );

		return (string) ob_get_clean();
	}

	/**
	 * AJAX: return the config for a campaign (used by the modal popup).
	 */
	public function ajax_get_form() {
		check_ajax_referer( self::NONCE_GET_FORM, 'nonce' );

		$campaign_id = isset( $_REQUEST['campaign_id'] ) ? absint( wp_unslash( $_REQUEST['campaign_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $campaign_id || 'campaign' !== get_post_type( $campaign_id ) ) {
			wp_send_json_error(
				array(
					'code' => 'campaign_not_found',
					'message' => __( 'Campaign not found.', 'giftflow' ),
				),
				404
			);
		}

		$state = self::campaign_state( $campaign_id );
		if ( ! $state['open'] ) {
			wp_send_json_error(
				array(
					'code' => 'campaign_closed',
					'message' => __( 'This campaign is not accepting donations.', 'giftflow' ),
				),
				409
			);
		}

		$default_amount = isset( $_REQUEST['default_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_REQUEST['default_amount'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fundraiser_id  = isset( $_REQUEST['fundraiser_id'] ) ? absint( wp_unslash( $_REQUEST['fundraiser_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$accent         = isset( $_REQUEST['accent'] ) ? self::sanitize_accent( sanitize_text_field( wp_unslash( $_REQUEST['accent'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$donation_type  = isset( $_REQUEST['donation_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['donation_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$donor_name     = isset( $_REQUEST['donor_name'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['donor_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$donor_email    = isset( $_REQUEST['donor_email'] ) ? sanitize_email( wp_unslash( $_REQUEST['donor_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		wp_send_json_success(
			array(
				'config' => self::build_config(
					$campaign_id,
					array(
						'display'        => 'modal',
						'default_amount' => $default_amount,
						'class'          => '',
						'fundraiser_id'  => $fundraiser_id,
						'accent'         => $accent,
						'donation_type' => $donation_type,
						'donor_name'     => $donor_name,
						'donor_email'    => $donor_email,
					)
				),
			)
		);
	}

	/**
	 * Check the submit nonce for the PayPal endpoints. Sends a 403 and stops when it fails.
	 *
	 * @return void
	 */
	private static function paypal_check_nonce() {
		$nonce = isset( $_SERVER[ self::SUBMIT_HEADER ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ self::SUBMIT_HEADER ] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE_SUBMIT ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_nonce',
					'message' => __( 'Your session has expired. Please reload the page.', 'giftflow' ),
				),
				403
			);
		}
	}

	/**
	 * AJAX: create a PayPal order for the v2 form. Validates the donation first, so no
	 * order is created for an invalid donation. Body: the same JSON as submit.
	 */
	public function ajax_paypal_create() {
		self::paypal_check_nonce();

		$raw = file_get_contents( 'php://input', false, null, 0, 65537 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( false === $raw || strlen( $raw ) > 65536 ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}
		$in = json_decode( (string) $raw, true );
		if ( ! is_array( $in ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}

		$fields                   = self::submission_fields( $in );
		$fields['payment_method'] = 'paypal';
		$campaign_id              = (int) ( $fields['campaign_id'] ?? 0 );
		$context                  = self::resolve_validation_context( $campaign_id );
		$result                   = Donation_Form_V2_Validator::validate( $fields, $context );

		if ( ! $result['valid'] ) {
			wp_send_json_error(
				array(
					'code' => 'validation_failed',
					'message' => self::validation_message( $result['errors'], $context['currency'] ),
					'errors' => $result['errors'],
				),
				422
			);
		}

		if ( 'recurring' === ( $fields['donation_type'] ?? '' ) ) {
			wp_send_json_error(
				array(
					'code' => 'validation_failed',
					'message' => __( 'Please check the highlighted fields.', 'giftflow' ),
					'errors' => array( 'payment_method' => 'gateway_no_recurring' ),
				),
				422
			);
		}

		if ( function_exists( 'giftflow_donation_form_validate_recaptcha' ) ) {
			giftflow_donation_form_validate_recaptcha( $fields ); // Exits with a JSON error on failure.
		}

		$fields = self::server_owned_fields( $fields, $campaign_id );

		// Same extension points as submit, in the same order.
		$fields = apply_filters( 'giftflow_donation_form_v2_fields', $fields, self::build_checkout_context( $fields ) );
		unset( $fields['_checkout_extension'] );
		$recheck_context = self::resolve_validation_context( absint( $fields['campaign_id'] ?? 0 ) );
		$recheck         = Donation_Form_V2_Validator::validate( $fields, $recheck_context );
		if ( ! $recheck['valid'] ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => self::validation_message( $recheck['errors'], $recheck_context['currency'] ),
					'errors'  => $recheck['errors'],
				),
				422
			);
		}
		do_action( 'giftflow_donation_form_v2_before_process_donation', $fields );

		// Check the gateway first, so a refusal here never leaves a reward hold behind.
		$gateway = Gateway_Base::get_gateway( 'paypal' );
		if ( ! $gateway || ! method_exists( $gateway, 'create_order_for_v2' ) ) {
			wp_send_json_error(
				array(
					'code' => 'gateway_disabled',
					'message' => __( 'This payment method is not available.', 'giftflow' ),
				),
				422
			);
		}

		// Checkout extension (reward or P2P). The same prepare step as the other gateways. The order carries it, and capture binds it.
		$extension = CheckoutExtension::prepare( $fields, self::build_checkout_context( $fields ) );
		if ( is_wp_error( $extension ) ) {
			wp_send_json_error(
				array(
					'code'    => $extension->get_error_code(),
					'message' => $extension->get_error_message(),
				),
				422
			);
		}
		if ( ! empty( $extension ) ) {
			$fields['_checkout_extension'] = $extension;
		}

		$order_id = $gateway->create_order_for_v2( $fields );
		if ( is_wp_error( $order_id ) ) {
			// No order, so no donation: release the reward hold now instead of waiting for it to expire.
			if ( ! empty( $fields['_checkout_extension'] ) ) {
				CheckoutExtension::failed( $fields['_checkout_extension'], $order_id->get_error_code(), true );
			}
			wp_send_json_error(
				array(
					'code' => $order_id->get_error_code(),
					'message' => $order_id->get_error_message(),
				),
				402
			);
		}

		wp_send_json_success( array( 'orderID' => (string) $order_id ) );
	}

	/**
	 * AJAX: start a PayPal subscription for a monthly donation. Returns the PayPal approval URL.
	 * The donor is sent to PayPal; the v1 return handler confirms the subscription when PayPal sends them back.
	 */
	public function ajax_paypal_subscribe() {
		self::paypal_check_nonce();

		$raw = file_get_contents( 'php://input', false, null, 0, 65537 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$in  = false === $raw || strlen( $raw ) > 65536 ? null : json_decode( (string) $raw, true );
		if ( ! is_array( $in ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}

		// A retry of an attempt that already created a subscription gets the same approval link back.
		// P2P on a monthly PayPal donation is not built. Refuse before anything is created. Rewards go through prepare below.
		if ( ! empty( $in['p2p_session'] ) ) {
			wp_send_json_error(
				array(
					'code'    => 'paypal_subscription_no_p2p',
					'message' => __( 'Peer-to-peer fundraising is not available with monthly PayPal yet. Choose one-time PayPal.', 'giftflow' ),
				),
				422
			);
		}

		$submission_key = self::submission_key( $in );
		$probe          = self::submission_fields( $in );
		$probe['payment_method'] = 'paypal';
		$probe['donation_type']  = 'recurring';
		$fingerprint    = self::submission_fingerprint( $probe );
		if ( '' !== $submission_key ) {
			$existing = self::submission_donation_id( $submission_key );
			$url      = $existing ? (string) get_post_meta( $existing, self::META_APPROVAL_URL, true ) : '';
			if ( $existing && '' !== $url && 'pending' === get_post_meta( $existing, '_status', true ) ) {
				self::refuse_changed_submission( $existing, $fingerprint );
				wp_send_json_success(
					array(
						'approvalUrl' => $url,
						'donation_id' => $existing,
					)
				);
			}
		}

		$fields                   = self::submission_fields( $in );
		$fields['payment_method'] = 'paypal';
		$fields['donation_type']  = 'recurring';
		$campaign_id              = (int) ( $fields['campaign_id'] ?? 0 );
		$context                  = self::resolve_validation_context( $campaign_id );
		$result                   = Donation_Form_V2_Validator::validate( $fields, $context );

		if ( ! $result['valid'] ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => self::validation_message( $result['errors'], $context['currency'] ),
					'errors'  => $result['errors'],
				),
				422
			);
		}
		self::refuse_non_preset_recurring( $fields ); // Recurring via a preset-amount gateway: preset amounts only.

		if ( function_exists( 'giftflow_donation_form_validate_recaptcha' ) ) {
			giftflow_donation_form_validate_recaptcha( $fields ); // Exits with a JSON error on failure.
		}

		$fields = self::server_owned_fields( $fields, $campaign_id );

		// Same extension points as submit, in the same order.
		$fields = apply_filters( 'giftflow_donation_form_v2_fields', $fields, self::build_checkout_context( $fields ) );
		unset( $fields['_checkout_extension'] ); // Only the prepare step below may set it.
		$recheck_context = self::resolve_validation_context( absint( $fields['campaign_id'] ?? 0 ) );
		$recheck         = Donation_Form_V2_Validator::validate( $fields, $recheck_context );
		if ( ! $recheck['valid'] ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => self::validation_message( $recheck['errors'], $recheck_context['currency'] ),
					'errors'  => $recheck['errors'],
				),
				422
			);
		}
		self::refuse_non_preset_recurring( $fields ); // Recurring via a preset-amount gateway: preset amounts only.
		do_action( 'giftflow_donation_form_v2_before_process_donation', $fields );

		$gateway = Gateway_Base::get_gateway( 'paypal' );
		if ( ! $gateway || ! method_exists( $gateway, 'create_subscription_for_v2' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'gateway_disabled',
					'message' => __( 'This payment method is not available.', 'giftflow' ),
				),
				422
			);
		}

		// Reward step (same prepare as one-time and v1 monthly): first donation only is enforced by the reward owner.
		$checkout_extension = CheckoutExtension::prepare( $fields, self::build_checkout_context( $fields ) );
		if ( is_wp_error( $checkout_extension ) ) {
			wp_send_json_error(
				array(
					'code'    => $checkout_extension->get_error_code(),
					'message' => $checkout_extension->get_error_message(),
				),
				422
			);
		}
		if ( ! empty( $checkout_extension ) ) {
			$fields['_checkout_extension'] = $checkout_extension;
		}

		$created = $gateway->create_subscription_for_v2( $fields );
		if ( is_wp_error( $created ) ) {
			// Single owner of the reward release: every refusal after prepare releases the hold exactly once.
			if ( ! empty( $checkout_extension ) ) {
				CheckoutExtension::failed( $checkout_extension, $created->get_error_code(), true );
			}
			wp_send_json_error(
				array(
					'code'    => $created->get_error_code(),
					'message' => $created->get_error_message(),
				),
				402
			);
		}

		$donation_id = (int) $created['donation_id'];
		if ( '' !== $submission_key ) {
			update_post_meta( $donation_id, self::META_SUBMISSION_KEY, $submission_key );
			update_post_meta( $donation_id, self::META_FINGERPRINT, $fingerprint );
		}
		update_post_meta( $donation_id, self::META_APPROVAL_URL, $created['approval_url'] );

		wp_send_json_success(
			array(
				'approvalUrl' => $created['approval_url'],
				'donation_id' => $donation_id,
			)
		);
	}

	/**
	 * AJAX: capture an approved PayPal order. Creates the donation (as v1 does).
	 * Body: orderID.
	 */
	public function ajax_paypal_capture() {
		self::paypal_check_nonce();

		$raw = file_get_contents( 'php://input', false, null, 0, 1025 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$in  = json_decode( (string) $raw, true );
		if ( ! is_array( $in ) || empty( $in['orderID'] ) || ! is_string( $in['orderID'] ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Order ID is required', 'giftflow' ),
				),
				400
			);
		}

		$gateway = Gateway_Base::get_gateway( 'paypal' );
		if ( ! $gateway || ! method_exists( $gateway, 'capture_order_for_v2' ) ) {
			wp_send_json_error(
				array(
					'code' => 'gateway_disabled',
					'message' => __( 'This payment method is not available.', 'giftflow' ),
				),
				422
			);
		}

		$result = $gateway->capture_order_for_v2( sanitize_text_field( $in['orderID'] ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'code' => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
				402
			);
		}

		wp_send_json_success(
			array(
				'message'     => __( 'Donation processed successfully.', 'giftflow' ),
				'donation_id' => (int) $result['donation_id'],
				'status'      => 'completed',
			)
		);
	}

	/**
	 * AJAX: finish a Stripe 3D Secure donation after the browser confirmed the challenge.
	 *
	 * Body: donation_id, payment_intent_id. Same nonce header as submit. The gateway
	 * accepts only the intent bound to that donation.
	 */
	public function ajax_confirm() {
		$nonce = isset( $_SERVER[ self::SUBMIT_HEADER ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ self::SUBMIT_HEADER ] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE_SUBMIT ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_nonce',
					'message' => __( 'Your session has expired. Please reload the page.', 'giftflow' ),
				),
				403
			);
		}

		$raw = file_get_contents( 'php://input', false, null, 0, 4097 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$in  = json_decode( (string) $raw, true );

		if ( ! is_array( $in ) || empty( $in['donation_id'] ) || empty( $in['payment_intent_id'] ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}

		$gateway = Gateway_Base::get_gateway( 'stripe' );
		if ( ! $gateway || ! method_exists( $gateway, 'confirm_donation_intent' ) ) {
			wp_send_json_error(
				array(
					'code' => 'gateway_disabled',
					'message' => __( 'This payment method is not available.', 'giftflow' ),
				),
				422
			);
		}

		$donation_id   = absint( $in['donation_id'] );
		$was_done     = 'completed' === get_post_meta( $donation_id, '_status', true );

		$status = $gateway->confirm_donation_intent( $donation_id, sanitize_text_field( (string) $in['payment_intent_id'] ) );

		if ( 'error' === $status ) {
			wp_send_json_error(
				array(
					'code' => 'confirm_failed',
					'message' => __( 'We could not confirm your payment. Please contact us if you were charged.', 'giftflow' ),
				),
				402
			);
		}

		// The 3D Secure step is finished here, so the processed action fires now (it was skipped at submit).
		// Only the request that completes the donation fires it. A repeated confirm does not. add_option() relies on
		// the unique option_name key, so two confirms that arrive together cannot both claim it.
		if ( 'succeeded' === $status && ! $was_done && add_option( 'giftflow_v2_hook_' . $donation_id, 1, '', 'no' ) ) {
			do_action( 'giftflow_donation_after_payment_processed', $donation_id, array( 'status' => 'succeeded' ) );
		}

		wp_send_json_success(
			array(
				'status'      => $status,
				'donation_id' => absint( $in['donation_id'] ),
			)
		);
	}

	/**
	 * AJAX: submit a donation. JSON body, nonce in the X-Giftflow-Nonce header.
	 *
	 * The nonce is checked before anything else. The request body is never
	 * passed to the v1 pipeline.
	 */
	public function ajax_submit() {
		$nonce = isset( $_SERVER[ self::SUBMIT_HEADER ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ self::SUBMIT_HEADER ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE_SUBMIT ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_nonce',
					'message' => __( 'Your session has expired. Please reload the page.', 'giftflow' ),
				),
				403
			);
		}

		// Cap the body before decoding. A donation form payload is a few hundred bytes.
		$raw = file_get_contents( 'php://input', false, null, 0, 65537 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( false === $raw || strlen( $raw ) > 65536 ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}
		$in = json_decode( (string) $raw, true );

		if ( ! is_array( $in ) ) {
			wp_send_json_error(
				array(
					'code' => 'invalid_body',
					'message' => __( 'Invalid donation data.', 'giftflow' ),
				),
				400
			);
		}

		$fields = self::submission_fields( $in );

		$campaign_id = (int) ( $fields['campaign_id'] ?? 0 );
		$context     = self::resolve_validation_context( $campaign_id );
		$result      = Donation_Form_V2_Validator::validate( $fields, $context );

		if ( ! $result['valid'] ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => self::validation_message( $result['errors'], $context['currency'] ),
					'errors'  => $result['errors'],
				),
				422
			);
		}
		self::refuse_non_preset_recurring( $fields ); // Recurring via a preset-amount gateway: preset amounts only.

		// PayPal pays through its own button flow (create order, then capture), never through submit.
		if ( 'paypal' === ( $fields['payment_method'] ?? '' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => __( 'Please check the highlighted fields.', 'giftflow' ),
					'errors'  => array( 'payment_method' => 'paypal_use_button' ),
				),
				422
			);
		}

		// reCAPTCHA is called directly (spec #23). The v1 hook is not used.
		if ( function_exists( 'giftflow_donation_form_validate_recaptcha' ) ) {
			giftflow_donation_form_validate_recaptcha( $fields ); // Exits with a JSON error on failure.
		}

		// Server-owned values: never taken from the browser.
		$fields = self::server_owned_fields( $fields, $campaign_id );

		$checkout_context = self::build_checkout_context( $fields );

		/**
		 * Filters the final v2 field map before the donation is created.
		 *
		 * @param array $fields  Field map.
		 * @param array $context Checkout context (gateway, currency, campaign, ...).
		 */
		$fields = apply_filters( 'giftflow_donation_form_v2_fields', $fields, $checkout_context );
		unset( $fields['_checkout_extension'] ); // Only the extension prepare step may set it.

		// Filters may change the map. Validate again so an extension cannot push an invalid donation through.
		// Rebuild the context from the final campaign_id: a filter may have changed it.
		$recheck_context = self::resolve_validation_context( absint( $fields['campaign_id'] ?? 0 ) );
		$recheck         = Donation_Form_V2_Validator::validate( $fields, $recheck_context );
		if ( ! $recheck['valid'] ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => self::validation_message( $recheck['errors'], $recheck_context['currency'] ),
					'errors'  => $recheck['errors'],
				),
				422
			);
		}
		self::refuse_non_preset_recurring( $fields ); // Recurring via a preset-amount gateway: preset amounts only.

		/**
		 * Fires before the v2 donation is processed. Reserved for integrations (e.g. reCAPTCHA by other providers).
		 *
		 * @param array $fields Field map.
		 */
		do_action( 'giftflow_donation_form_v2_before_process_donation', $fields );

		$checkout_extension = CheckoutExtension::prepare( $fields, $checkout_context );

		if ( is_wp_error( $checkout_extension ) ) {
			wp_send_json_error(
				array(
					'code'    => $checkout_extension->get_error_code(),
					'message' => $checkout_extension->get_error_message(),
				),
				422
			);
		}

		if ( ! empty( $checkout_extension ) ) {
			$fields['_checkout_extension'] = $checkout_extension;
		}

		$replay = self::replay_result( $checkout_extension );
		if ( null !== $replay ) {
			wp_send_json_success( $replay );
		}

		// A retry of an attempt that already produced a donation (network error after the server answered) gets that donation back.
		$submission_key = self::submission_key( $in );
		$fingerprint   = self::submission_fingerprint( $fields );
		if ( '' !== $submission_key ) {
			$existing = self::donation_for_submission_key( $submission_key );
			if ( $existing ) {
				self::refuse_changed_submission( $existing, $fingerprint );
				wp_send_json_success(
					array(
						'message'        => __( 'Donation processed successfully.', 'giftflow' ),
						'donation_id'    => $existing,
						'payment_result' => array(),
					)
				);
			}
		}

		// The bank reference shown to the donor must still be free. Otherwise the donor reloads for a new one.
		if ( 'direct_bank_transfer' === ( $fields['payment_method'] ?? '' ) && '' !== (string) ( $fields['reference_number'] ?? '' ) ) {
			$bank = Gateway_Base::get_gateway( 'direct_bank_transfer' );
			if ( $bank && method_exists( $bank, 'reference_number_available' ) && ! $bank->reference_number_available( (string) $fields['reference_number'] ) ) {
				wp_send_json_error(
					array(
						'code'    => 'reference_taken',
						'message' => __( 'This bank reference is no longer available. Reload the page to get a new one.', 'giftflow' ),
					),
					409
				);
			}
		}

		$donation_id = self::create_donation( $fields );

		if ( is_wp_error( $donation_id ) ) {
			CheckoutExtension::failed( $checkout_extension, $donation_id->get_error_code(), true );
			wp_send_json_error(
				array(
					'code' => 'donation_failed',
					'message' => $donation_id->get_error_message(),
				),
				500
			);
		}

		if ( '' !== $submission_key ) {
			update_post_meta( $donation_id, self::META_SUBMISSION_KEY, $submission_key );
			update_post_meta( $donation_id, self::META_FINGERPRINT, $fingerprint );
		}

		if ( ! empty( $checkout_extension ) ) {
			$bound = CheckoutExtension::bind(
				$checkout_extension,
				array(
					'donation_id' => $donation_id,
					'gateway'     => $checkout_context['gateway'],
				)
			);

			if ( is_wp_error( $bound ) ) {
				wp_send_json_error(
					array(
						'code' => $bound->get_error_code(),
						'message' => $bound->get_error_message(),
					),
					422
				);
			}
		}

		// After a 3D Secure challenge Stripe returns the browser to this page, so the form can confirm.
		$return_filter = self::stripe_return_filter( isset( $in['return_url'] ) ? (string) $in['return_url'] : '' );
		add_filter( 'giftflow_stripe_return_url', $return_filter, 10, 3 );
		// Lets the Stripe gateway return a 3D Secure step for a recurring first invoice (v2 only).
		$fields['_v2_requires_action'] = true;
		$payment_result = self::process_payment( $fields, $donation_id );
		remove_filter( 'giftflow_stripe_return_url', $return_filter, 10 );

		if ( is_wp_error( $payment_result ) ) {
			CheckoutExtension::failed( $checkout_extension, $payment_result->get_error_code(), false );
			wp_send_json_error(
				array(
					'code' => $payment_result->get_error_code(),
					'message' => $payment_result->get_error_message(),
				),
				402
			);
		}

		/**
		 * Fires after the gateway returned a non-error result. Shared with v1.
		 *
		 * @param int   $donation_id     Donation ID.
		 * @param mixed $payment_result  Gateway result.
		 */
		// A 3D Secure step is not a finished payment. Listeners run after the donor confirms it.
		if ( ! ( is_array( $payment_result ) && ! empty( $payment_result['requires_action'] ) ) ) {
			do_action( 'giftflow_donation_after_payment_processed', $donation_id, $payment_result );
		}

		wp_send_json_success(
			array(
				'message'        => __( 'Donation processed successfully.', 'giftflow' ),
				'donation_id'    => $donation_id,
				'payment_result' => $payment_result,
			)
		);
	}

	/**
	 * Build the browser-facing config for a campaign. Filter: giftflow_donation_form_v2_config.
	 *
	 * @param int   $campaign_id Campaign ID.
	 * @param array $args        Display arguments.
	 * @return array
	 */
	public static function build_config( $campaign_id, array $args = array() ) {
		$campaign_id = absint( $campaign_id );
		$currency    = CheckoutMoney::campaign_currency( $campaign_id );
		$state       = self::campaign_state( $campaign_id );
		$presets     = self::preset_amounts( $campaign_id );
		$default     = ! empty( $args['default_amount'] ) && (float) $args['default_amount'] > 0
			? (float) $args['default_amount']
			: ( ! empty( $presets ) ? $presets[0] : 10 );

		$user = is_user_logged_in() ? wp_get_current_user() : null;

		$donation_types = self::donation_types( $campaign_id );
		$requested_type = (string) ( $args['donation_type'] ?? '' );
		$initial_type   = $donation_types[0]['value'] ?? '';
		foreach ( $donation_types as $type ) {
			if ( isset( $type['value'] ) && $type['value'] === $requested_type ) {
				$initial_type = $requested_type;
				break;
			}
		}

		$config = array(
			'contractVersion' => self::CONTRACT_VERSION,
			'campaign'        => array(
				'id'     => $campaign_id,
				'title'  => get_the_title( $campaign_id ),
				'status' => $state['status'],
				'open'   => $state['open'],
				'goal'   => (float) giftflow_get_campaign_goal_amount( $campaign_id ),
				'raised' => (float) giftflow_get_campaign_raised_amount( $campaign_id ),
				'image'  => (string) get_the_post_thumbnail_url( $campaign_id, 'large' ),
			),
			// The campaign currency: stored on the campaign, submitted back and checked by the server.
			'currency'        => array(
				'code'     => $currency,
				// ISO 4217 decimals: JPY 0, USD 2, KWD 3. The form validates and converts amounts with it.
				'exponent' => self::currency_exponent( $campaign_id ),
				'unsupportedMessage' => Gateway_API::unsupported_currency_message( $currency ),
				'mismatchMessage'    => CheckoutMoney::campaign_currency_message( $currency ),
				// Stored as an HTML entity (e.g. &#36;). The browser needs the plain character.
				'symbol'   => html_entity_decode( (string) giftflow_get_currency_symbol( $currency ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			),
			'amounts'         => array(
				'presets'     => $presets,
				'allowCustom' => filter_var( get_post_meta( $campaign_id, '_allow_custom_donation_amounts', true ), FILTER_VALIDATE_BOOLEAN ),
				'default'     => $default,
				'min'         => self::min_amount(),
				'max'         => self::max_amount(),
				'step'        => (float) apply_filters( 'giftflow_donation_form_v2_amount_step', 1 / pow( 10, self::currency_exponent( $campaign_id ) ) ),
				'presetOnlyHint' => __( 'For a monthly donation, pick one of the suggested amounts.', 'giftflow' ),
				// Tooltip on the "?" icon inside the disabled custom amount input.
				'presetOnlyTip'  => __( 'Monthly donations with this payment method use one of the suggested amounts. Pick one above.', 'giftflow' ),
			),
			'donationTypes'   => $donation_types,
			'initialType'     => $initial_type,
			// Recurring is the only type the campaign takes and it cannot be offered now (no active Pro license, or no gateway): show a notice, not a one-time form.
			'unavailable'     => empty( $donation_types ) && ! get_post_meta( $campaign_id, '_one_time', true ) && get_post_meta( $campaign_id, '_recurring', true ),
			'recurring'       => array(
				'interval'      => self::campaign_interval( $campaign_id ),
				'label'         => self::interval_label( self::campaign_interval( $campaign_id ) ),
				'adverb'        => strtolower( self::interval_label( self::campaign_interval( $campaign_id ) ) ),
				'numberOfTimes' => absint( get_post_meta( $campaign_id, '_recurring_number_of_times', true ) ),
			),
			'gateways'        => self::gateways_for_config( $currency ),
			// Gateway ids that can take a monthly donation. Bank transfer is not one of them.
			'recurringGateways' => self::recurring_gateway_ids(),
			// Gateway ids whose recurring donations use a campaign preset amount (custom amount disabled).
			'presetAmountGateways' => self::preset_amount_gateway_ids(),
			'donor'           => array(
				'name'     => $user ? (string) $user->display_name : (string) ( $args['donor_name'] ?? '' ),
				'email'    => $user ? (string) $user->user_email : (string) ( $args['donor_email'] ?? '' ),
				'readonly' => (bool) $user,
			),
			'display'         => isset( $args['display'] ) ? (string) $args['display'] : 'inline',
			'accent'          => self::sanitize_accent( (string) ( $args['accent'] ?? '' ) ),
			'endpoints'       => array(
				'submit'     => add_query_arg( 'action', self::AJAX_SUBMIT, admin_url( 'admin-ajax.php' ) ),
				'confirm'    => add_query_arg( 'action', self::AJAX_CONFIRM, admin_url( 'admin-ajax.php' ) ),
				'paypalCreate'  => add_query_arg( 'action', self::AJAX_PAYPAL_CREATE, admin_url( 'admin-ajax.php' ) ),
				'paypalCapture' => add_query_arg( 'action', self::AJAX_PAYPAL_CAPTURE, admin_url( 'admin-ajax.php' ) ),
				'paypalSubscribe' => add_query_arg( 'action', self::AJAX_PAYPAL_SUBSCRIBE, admin_url( 'admin-ajax.php' ) ),
				'form'       => add_query_arg( 'action', self::AJAX_GET_FORM, admin_url( 'admin-ajax.php' ) ),
			),
			// Where "Contact Support" (error panel) points. Empty hides the button. Filterable so sites choose their own contact page.
			'supportUrl'      => (string) apply_filters( 'giftflow_donation_form_v2_support_url', '' ),
			'bridgeHtml'      => self::bridge_markup_html( $args ),
			'nonces'          => array(
				'getForm' => wp_create_nonce( self::NONCE_GET_FORM ),
				'submit'  => wp_create_nonce( self::NONCE_SUBMIT ),
			),
			'auth'            => Donation_Form_V2_Auth::config(),
			'recaptcha'       => array(
				'siteKey' => self::recaptcha_site_key(),
			),
		);

		/**
		 * Filters the v2 config handed to the React form.
		 *
		 * @param array $config      Config.
		 * @param int   $campaign_id Campaign ID.
		 * @param array $args        Display arguments.
		 */
		return apply_filters( 'giftflow_donation_form_v2_config', $config, $campaign_id, $args );
	}

	/**
	 * Hidden inputs for v1 gateway JS (PayPal and Stripe read `donation_amount` and `payment_method` from the form).
	 *
	 * @param array $args Display arguments.
	 * @return string
	 */
	public static function bridge_markup_html( array $args = array() ) {
		/**
		 * Whether to output the v1 compatibility bridge inputs.
		 *
		 * @param bool  $enabled Default true.
		 * @param array $args    Display arguments.
		 */
		if ( ! apply_filters( 'giftflow_donation_form_v2_legacy_bridge', true, $args ) ) {
			return '';
		}

		return '<input type="hidden" name="donation_amount" value="" data-giftflow-v2-bridge="amount">'
			. '<input type="hidden" name="payment_method" value="" data-giftflow-v2-bridge="method">';
	}

	/**
	 * Accent colour: a hex colour, a theme preset slug, or a var() reference to a preset. Anything else is dropped.
	 *
	 * @param string $value Raw value from the shortcode, block or request.
	 * @return string Safe CSS value, or '' for the plugin default.
	 */
	public static function sanitize_accent( $value ) {
		$value = trim( (string) $value );

		if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ) {
			return strtolower( $value );
		}

		if ( preg_match( '/^var\(--wp--preset--color--([a-z0-9-]+)\)$/', $value, $m ) ) {
			return 'var(--wp--preset--color--' . $m[1] . ')';
		}

		if ( preg_match( '/^[a-z0-9-]+$/', $value ) ) {
			return 'var(--wp--preset--color--' . $value . ')';
		}

		return '';
	}

	/**
	 * Button style: solid (filled with the accent) or outline.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_button_style( $value ) {
		return in_array( $value, array( 'solid', 'outline' ), true ) ? $value : 'solid';
	}

	/**
	 * Border radius for the classic button: square, soft (default), rounded or pill.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_button_radius( $value ) {
		return in_array( $value, array( 'square', 'soft', 'rounded', 'pill' ), true ) ? $value : 'soft';
	}

	/**
	 * Button size: sm, md or lg.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_button_size( $value ) {
		return in_array( $value, array( 'sm', 'md', 'lg' ), true ) ? $value : 'md';
	}

	/**
	 * Button design: classic (the style, size and icon options) or one of the special designs.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_button_variant( $value ) {
		return in_array( $value, array( 'classic', 'glow', 'fly', 'chevron', 'wipe' ), true ) ? $value : 'classic';
	}

	/**
	 * Button icon: none, or one of the fixed icons below.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_button_icon( $value ) {
		return in_array( $value, array( 'none', 'heart', 'gift', 'arrow', 'lock' ), true ) ? $value : 'none';
	}

	/**
	 * Icon position relative to the label: before or after.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_icon_position( $value ) {
		return 'after' === $value ? 'after' : 'before';
	}

	/**
	 * Fixed 24px line icon for the Donate button. Uses currentColor, so it follows the button text colour.
	 *
	 * @param string $name One of the icons accepted by sanitize_button_icon().
	 * @return string SVG markup, or '' for none.
	 */
	public static function button_icon_svg( $name ) {
		$paths = array(
			'heart' => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>',
			'gift'  => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12M12 8c-1.5-3-5.5-3.5-5.5-1S9 8 12 8zm0 0c1.5-3 5.5-3.5 5.5-1S15 8 12 8z"/>',
			'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'lock'  => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="gf-v2-trigger__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Static preview for the block editor. The live form needs the front-end script, which the editor does not run.
	 *
	 * @param int   $campaign_id Campaign ID, 0 when none could be resolved.
	 * @param array $args        Display arguments, as for render_trigger() and render_container().
	 * @return string
	 */
	public static function editor_preview( $campaign_id, array $args ) {
		$campaign_id = absint( $campaign_id );
		$resolved    = $campaign_id && 'campaign' === get_post_type( $campaign_id ) ? $campaign_id : 0;
		$is_button   = 'modal' === ( $args['display'] ?? 'inline' );
		$preview     = $args + array( 'preview' => true );

		if ( $is_button ) {
			// The button as configured. Without a campaign the preview is still the real button, just not disabled.
			$body = '<div class="giftflow-form-v2 gf-v2-preview gf-v2-preview--button">'
				. self::render_trigger( $resolved, (string) ( $args['button_text'] ?? __( 'Donate Now', 'giftflow' ) ), $preview )
				. '</div>';
		} else {
			$accent = (string) ( $args['accent'] ?? '' );
			$style  = '' !== $accent ? ' style="' . esc_attr( '--gf-v2-accent:' . $accent ) . '"' : '';

			// Inline template: a skeleton of the form, no content.
			$body = '<div class="giftflow-form-v2 gf-v2-preview gf-v2-preview--inline"' . $style . '>'
				. '<div class="gf-v2-preview--skeleton" aria-hidden="true">'
				. '<span class="gf-v2-skel gf-v2-skel--title"></span>'
				. '<span class="gf-v2-skel gf-v2-skel--line"></span>'
				. '<div class="gf-v2-skel__amounts"><span class="gf-v2-skel"></span><span class="gf-v2-skel"></span><span class="gf-v2-skel"></span><span class="gf-v2-skel"></span></div>'
				. '<span class="gf-v2-skel gf-v2-skel--field"></span>'
				. '<span class="gf-v2-skel gf-v2-skel--field"></span>'
				. '<span class="gf-v2-skel gf-v2-skel--cta"></span>'
				. '</div>'
				. '</div>';
		}

		return $body . self::editor_preview_note( $resolved, $is_button, ! empty( $args['auto'] ) );
	}

	/**
	 * One compact line under the editor preview: what the block does on the front end.
	 * Shown for an Automatic campaign, and when the chosen campaign cannot be found.
	 *
	 * @param int  $campaign_id Resolved campaign ID, 0 when none.
	 * @param bool $is_button   Whether the display is the button.
	 * @param bool $auto        Whether the campaign is set to Automatic.
	 * @return string
	 */
	private static function editor_preview_note( $campaign_id, $is_button, $auto ) {
		if ( $campaign_id ) {
			if ( ! $auto ) {
				return '';
			}
			$title = get_the_title( $campaign_id );
			$text  = $is_button
				/* translators: %s: campaign title. */
				? sprintf( __( 'Automatic: on the front end, this button opens the donation popup for "%s".', 'giftflow' ), $title )
				/* translators: %s: campaign title. */
				: sprintf( __( 'Automatic: on the front end, the donation form for "%s" loads here.', 'giftflow' ), $title );
		} elseif ( $auto ) {
			$text = __( 'Automatic: this block uses the campaign of the page it is on. This page has no campaign, so nothing shows on the front end.', 'giftflow' );
		} else {
			$text = __( 'The chosen campaign cannot be found. Choose another one in the block settings.', 'giftflow' );
		}

		return '<p class="giftflow-form-v2 gf-v2-preview__note-line"><span class="gf-v2-preview__note-icon" aria-hidden="true">i</span><span>' . esc_html( $text ) . '</span></p>';
	}

	/**
	 * Campaign state used by the trigger and config.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array { status: string, open: bool }
	 */
	public static function campaign_state( $campaign_id ) {
		$post   = get_post( $campaign_id );
		$status = (string) get_post_meta( $campaign_id, '_status', true );

		$open = $post
			&& 'campaign' === $post->post_type
			&& 'publish' === $post->post_status
			&& ! in_array( $status, array( 'closed', 'pending' ), true );

		return array(
			'status' => $status,
			'open'   => (bool) $open,
		);
	}

	/**
	 * Core submission fields, plus whatever the submission filter adds. Reserved keys are removed.
	 *
	 * @param array $in Raw decoded JSON body.
	 * @return array
	 */
	private static function submission_fields( array $in ) {
		$fields = self::sanitize_submission( $in );

		/**
		 * Filters the sanitized v2 submission before validation. Add-ons read their own keys from the raw body
		 * (the second argument) and must sanitize them. Core fields (amount, type, name, email, message length, gateway, Stripe token) are validated afterwards. Other keys are not.
		 *
		 * @param array $fields Sanitized core fields.
		 * @param array $in     Raw decoded JSON body.
		 */
		$filtered = apply_filters( 'giftflow_donation_form_v2_submission', $fields, $in );

		if ( ! is_array( $filtered ) ) {
			$filtered = $fields;
		}

		// Server-only keys. A filter cannot inject a prepared checkout extension.
		unset( $filtered['_checkout_extension'] );

		return $filtered;
	}

	/**
	 * Read the submitted JSON into a whitelisted, sanitized map. Unknown keys are dropped.
	 *
	 * @param array $in Decoded JSON body.
	 * @return array
	 */
	private static function sanitize_submission( array $in ) {
		$str = static function ( $key, $max = 255 ) use ( $in ) {
			return isset( $in[ $key ] ) && is_scalar( $in[ $key ] )
				? mb_substr( sanitize_text_field( (string) $in[ $key ] ), 0, $max )
				: '';
		};

		$payment_id = $str( 'payment_method_id', 255 );

		return array(
			'campaign_id'        => isset( $in['campaign_id'] ) ? absint( $in['campaign_id'] ) : 0,
			'donation_type'      => $str( 'donation_type', 20 ),
			'donation_amount'    => isset( $in['donation_amount'] ) && is_scalar( $in['donation_amount'] ) ? trim( (string) $in['donation_amount'] ) : '',
			'donor_name'         => $str( 'donor_name', 255 ),
			'donor_email'        => isset( $in['donor_email'] ) && is_string( $in['donor_email'] ) ? sanitize_email( $in['donor_email'] ) : '',
			'donor_message'      => isset( $in['donor_message'] ) && is_string( $in['donor_message'] ) ? sanitize_textarea_field( $in['donor_message'] ) : '',
			'anonymous_donation' => filter_var( $in['anonymous_donation'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			'payment_method'     => sanitize_key( $str( 'payment_method', 50 ) ),
			'payment_method_id'  => $payment_id,
			'reference_number'   => $str( 'reference_number', 32 ),
			'recaptcha_token'    => $str( 'recaptcha_token', 2048 ),
			// Currency the form was shown in. The validator compares it with the campaign currency.
			'currency'           => strtoupper( $str( 'currency', 3 ) ),
		);
	}

	/**
	 * Resolve the validation context from WordPress state.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	public static function resolve_validation_context( $campaign_id ) {
		$state    = self::campaign_state( $campaign_id );
		$currency = CheckoutMoney::campaign_currency( (int) $campaign_id );

		return array(
			'campaign_publish' => self::is_campaign_published( $campaign_id ),
			'campaign_status'  => $state['status'],
			'one_time'         => (bool) get_post_meta( $campaign_id, '_one_time', true ),
			'recurring'        => (bool) get_post_meta( $campaign_id, '_recurring', true ),
			'allow_custom'     => filter_var( get_post_meta( $campaign_id, '_allow_custom_donation_amounts', true ), FILTER_VALIDATE_BOOLEAN ),
			'presets'          => self::preset_amounts( $campaign_id ),
			'min_amount'       => self::min_amount(),
			'max_amount'       => self::max_amount(),
			'enabled_gateways' => array_keys( self::enabled_gateway_map() ),
			'recurring_gateways' => self::recurring_gateway_ids(),
			'currency'           => $currency,
			'currency_exponent'  => self::currency_exponent( $campaign_id ),
			'currency_unsupported_gateways' => self::currency_unsupported_gateway_ids( $campaign_id ),
		);
	}

	/**
	 * Top-level message for a failed validation: the currency messages when the request is in another currency
	 * or the payment method cannot take the campaign currency, otherwise the generic prompt.
	 *
	 * @param array  $errors   Error codes per field.
	 * @param string $currency Campaign currency.
	 * @return string
	 */
	private static function validation_message( array $errors, $currency = '' ) {
		$currency = '' !== (string) $currency ? (string) $currency : CheckoutMoney::default_currency();

		if ( 'currency_mismatch' === ( $errors['currency'] ?? '' ) ) {
			return CheckoutMoney::campaign_currency_message( $currency );
		}

		if ( 'gateway_currency' === ( $errors['payment_method'] ?? '' ) ) {
			return Gateway_API::unsupported_currency_message( $currency );
		}

		return __( 'Please check the highlighted fields.', 'giftflow' );
	}

	/**
	 * ISO 4217 decimals of the campaign currency (2 when the stored code is not a current ISO 4217 code).
	 *
	 * @param int $campaign_id Campaign ID (0 = the Default Currency).
	 * @return int
	 */
	public static function currency_exponent( $campaign_id = 0 ) {
		$exponent = CheckoutMoney::exponent( CheckoutMoney::campaign_currency( (int) $campaign_id ) );

		return is_wp_error( $exponent ) ? 2 : (int) $exponent;
	}

	/**
	 * Enabled gateways that do not support the campaign currency (filter giftflow_gateway_supports_currency).
	 *
	 * @param int $campaign_id Campaign ID (0 = the Default Currency).
	 * @return string[]
	 */
	public static function currency_unsupported_gateway_ids( $campaign_id = 0 ) {
		$ids      = array();
		$currency = CheckoutMoney::campaign_currency( (int) $campaign_id );

		foreach ( array_keys( self::enabled_gateway_map() ) as $id ) {
			if ( ! Gateway_API::supports_currency( (string) $id, $currency ) ) {
				$ids[] = (string) $id;
			}
		}

		return $ids;
	}

	/**
	 * Whether the campaign post is a published campaign.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	private static function is_campaign_published( $campaign_id ) {
		$post = get_post( $campaign_id );
		return $post && 'campaign' === $post->post_type && 'publish' === $post->post_status;
	}

	/**
	 * Fill the fields the browser must not decide: campaign terms come from the campaign.
	 *
	 * @param array $fields      Sanitized submission.
	 * @param int   $campaign_id Campaign ID.
	 * @return array
	 */
	private static function server_owned_fields( array $fields, $campaign_id ) {
		$amount = round( (float) $fields['donation_amount'], 2 );

		$fields['donation_amount'] = $amount;
		$fields['amount']          = number_format( $amount, 2, '.', '' ); // Read by the PayPal gateway (see spec §8b).
		$fields['campaign_id']     = $campaign_id;
		$interval = (string) get_post_meta( $campaign_id, '_recurring_interval', true );

		$fields['recurring_interval']        = '' !== $interval ? $interval : 'monthly';
		$fields['recurring_number_of_times'] = absint( get_post_meta( $campaign_id, '_recurring_number_of_times', true ) );

		// A logged-in donor's name and email come from the account, whatever the body says (the UI shows them read-only).
		$user = is_user_logged_in() ? wp_get_current_user() : null;
		if ( $user && $user->ID ) {
			$fields['donor_name']  = (string) $user->display_name;
			$fields['donor_email'] = (string) $user->user_email;
		}

		return $fields;
	}

	/**
	 * Build the checkout context handed to checkout extensions. Mirrors the v1 builder; kept separate on purpose.
	 *
	 * @param array $fields Field map.
	 * @return array
	 */
	private static function build_checkout_context( array $fields ) {
		$gateway_id = (string) $fields['payment_method'];
		$gateway    = Gateway_Base::get_gateway( $gateway_id );

		$environment      = '';
		$provider_account = '';

		if ( $gateway && method_exists( $gateway, 'get_active_environment' ) ) {
			$environment = (string) $gateway->get_active_environment();
		}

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

		// Campaign currency rule: every gateway charges in the currency of the campaign.
		$currency = Gateway_API::gateway_currency( $gateway_id, (int) $fields['campaign_id'] );

		$type = (string) $fields['donation_type'];

		return array(
			'gateway'          => $gateway_id,
			'environment'      => $environment,
			'currency'         => strtoupper( trim( $currency ) ),
			'raw_amount'       => (string) $fields['amount'],
			'donation_type'    => $type,
			'is_recurring'     => 'recurring' === $type,
			'campaign_id'      => (int) $fields['campaign_id'],
			'donor_email'      => (string) $fields['donor_email'],
			'provider_account' => $provider_account,
		);
	}

	/**
	 * Return a stored response for an already-completed identical request.
	 *
	 * @param mixed $checkout_extension Extension data or empty.
	 * @return array|null
	 */
	private static function replay_result( $checkout_extension ) {
		if ( empty( $checkout_extension ) || ! is_array( $checkout_extension ) ) {
			return null;
		}

		return ( ! empty( $checkout_extension['replay_response'] ) && is_array( $checkout_extension['replay_response'] ) )
			? $checkout_extension['replay_response']
			: null;
	}

	/**
	 * What a submission key must match on a retry: the donor's choices, not the attempt itself.
	 *
	 * @param array $fields Field map.
	 * @return string
	 */
	private static function submission_fingerprint( array $fields ) {
		return hash(
			'sha256',
			wp_json_encode(
				array(
					(int) ( $fields['campaign_id'] ?? 0 ),
					(string) ( $fields['donation_amount'] ?? '' ),
					(string) ( $fields['donation_type'] ?? '' ),
					(string) ( $fields['payment_method'] ?? '' ),
					strtolower( (string) ( $fields['donor_email'] ?? '' ) ),
				)
			)
		);
	}

	/**
	 * A retry with the same key but different details must not return the first donation.
	 *
	 * @param int    $donation_id Donation the key belongs to.
	 * @param string $fingerprint Fingerprint of the retry.
	 */
	private static function refuse_changed_submission( $donation_id, $fingerprint ) {
		if ( hash_equals( (string) get_post_meta( $donation_id, self::META_FINGERPRINT, true ), (string) $fingerprint ) ) {
			return;
		}
		wp_send_json_error(
			array(
				'code'    => 'submission_changed',
				'message' => __( 'Your details changed after the first attempt. Reload the page and try again.', 'giftflow' ),
			),
			409
		);
	}

	/**
	 * Client key for one submit attempt. Only letters, digits and dashes, 16 to 64 characters.
	 *
	 * @param array $in Decoded JSON body.
	 * @return string Empty when missing or malformed.
	 */
	private static function submission_key( array $in ) {
		$key = isset( $in['submission_key'] ) && is_string( $in['submission_key'] ) ? $in['submission_key'] : '';
		return 1 === preg_match( '/^[A-Za-z0-9-]{16,64}$/', $key ) ? $key : '';
	}

	/**
	 * The donation an earlier attempt with this key created, when a retry may safely return it.
	 * A completed donation, or a bank transfer waiting for its transfer, qualifies. A card attempt
	 * that may still be waiting for 3D Secure does not, so a retry there creates a new attempt.
	 *
	 * @param string $key Submission key.
	 * @return int Donation ID, or 0.
	 */
	private static function donation_for_submission_key( $key ) {
		$id = self::submission_donation_id( $key );
		if ( ! $id ) {
			return 0;
		}

		$status = (string) get_post_meta( $id, '_status', true );
		$method = (string) get_post_meta( $id, '_payment_method', true );

		if ( 'completed' === $status || ( 'pending' === $status && 'direct_bank_transfer' === $method ) ) {
			return $id;
		}

		return 0;
	}

	/**
	 * The donation stored with a submission key, or 0.
	 *
	 * @param string $key Submission key.
	 * @return int
	 */
	private static function submission_donation_id( $key ) {
		$ids = get_posts(
			array(
				'post_type'        => 'donation',
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_key'         => self::META_SUBMISSION_KEY,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value'       => $key,
			)
		);

		return empty( $ids ) ? 0 : (int) $ids[0];
	}

	/**
	 * Create the donation record through the shared Donations class.
	 *
	 * @param array $fields Field map.
	 * @return int|\WP_Error
	 */
	private static function create_donation( array $fields ) {
		$data = array(
			'donation_amount' => (float) $fields['donation_amount'],
			'donor_name'      => (string) $fields['donor_name'],
			'donor_email'     => (string) $fields['donor_email'],
			'payment_method'  => (string) $fields['payment_method'],
			'status'          => 'pending',
			'campaign_id'     => (int) $fields['campaign_id'],
			'donation_type'   => (string) $fields['donation_type'],
		);

		if ( ! empty( $fields['recurring_interval'] ) ) {
			$data['recurring_interval'] = (string) $fields['recurring_interval'];
		}

		if ( isset( $fields['recurring_number_of_times'] ) ) {
			$data['recurring_number_of_times'] = absint( $fields['recurring_number_of_times'] );
		}

		if ( '' !== (string) ( $fields['donor_message'] ?? '' ) ) {
			$data['donor_message'] = (string) $fields['donor_message'];
		}

		$data['anonymous_donation'] = ! empty( $fields['anonymous_donation'] ) ? 'yes' : 'no';

		if ( ! empty( $fields['_checkout_extension'] ) && is_array( $fields['_checkout_extension'] ) ) {
			$data['_checkout_extension'] = $fields['_checkout_extension'];
		}

		$donations = new Donations();
		return $donations->create( $data );
	}

	/**
	 * Hand the donation to its gateway.
	 *
	 * @param array $fields      Field map.
	 * @param int   $donation_id Donation ID.
	 * @return mixed
	 */
	private static function process_payment( array $fields, $donation_id ) {
		$gateway = Gateway_Base::get_gateway( (string) $fields['payment_method'] );

		if ( ! $gateway || ! method_exists( $gateway, 'process_payment' ) ) {
			return new \WP_Error( 'invalid_payment_method', __( 'Invalid payment method.', 'giftflow' ) );
		}

		return $gateway->process_payment( $fields, $donation_id );
	}

	/**
	 * Gateway IDs whose recurring donations use a campaign preset amount.
	 *
	 * @return string[]
	 */
	public static function preset_amount_gateway_ids() {
		/**
		 * Filters the gateways whose recurring donations must use one of the campaign's preset amounts.
		 * For these gateways the form disables the custom amount on a recurring donation and the server
		 * rejects any other amount with `amount_not_preset`.
		 *
		 * @param string[] $gateway_ids Gateway IDs. Default array( 'paypal' ).
		 */
		$ids = apply_filters( 'giftflow_donation_form_v2_preset_amount_gateways', array( 'paypal' ) );

		return array_values( array_unique( array_filter( array_map( 'strval', (array) $ids ) ) ) );
	}

	/**
	 * Whether a submission breaks the preset rule: a recurring donation through a preset-amount
	 * gateway whose amount is not one of the campaign presets. With no presets the rule does not apply.
	 *
	 * @param array    $fields   Submission fields (donation_type, payment_method, donation_amount).
	 * @param float[]  $presets  Campaign preset amounts, as returned by preset_amounts().
	 * @param string[] $gateways Gateway IDs from preset_amount_gateway_ids().
	 * @return bool
	 */
	public static function recurring_amount_not_preset( array $fields, array $presets, array $gateways ) {
		if ( 'recurring' !== (string) ( $fields['donation_type'] ?? '' ) ) {
			return false;
		}
		if ( ! in_array( (string) ( $fields['payment_method'] ?? '' ), $gateways, true ) || empty( $presets ) ) {
			return false;
		}

		$allowed = array_map(
			static function ( $preset ) {
				return round( (float) $preset, 2 );
			},
			$presets
		);

		return ! in_array( round( (float) ( $fields['donation_amount'] ?? 0 ), 2 ), $allowed, true );
	}

	/**
	 * Send a validation error and stop when a recurring amount breaks the preset rule.
	 *
	 * @param array $fields Submission fields.
	 * @return void
	 */
	private static function refuse_non_preset_recurring( array $fields ) {
		$presets = self::preset_amounts( absint( $fields['campaign_id'] ?? 0 ) );

		if ( self::recurring_amount_not_preset( $fields, $presets, self::preset_amount_gateway_ids() ) ) {
			wp_send_json_error(
				array(
					'code'    => 'validation_failed',
					'message' => __( 'Please check the highlighted fields.', 'giftflow' ),
					'errors'  => array( 'donation_amount' => 'amount_not_preset' ),
				),
				422
			);
		}
	}

	/**
	 * Preset amounts for a campaign as floats.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return float[]
	 */
	private static function preset_amounts( $campaign_id ) {
		$presets = array();

		foreach ( (array) giftflow_get_preset_donation_amounts_by_campaign( $campaign_id ) as $preset ) {
			if ( isset( $preset['amount'] ) && (float) $preset['amount'] > 0 ) {
				$presets[] = round( (float) $preset['amount'], 2 );
			}
		}

		return $presets;
	}

	/**
	 * Recurring interval of a campaign, normalised to a known key (default monthly).
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string One of daily, weekly, monthly, quarterly, yearly.
	 */
	private static function campaign_interval( $campaign_id ) {
		$interval = sanitize_key( (string) get_post_meta( $campaign_id, '_recurring_interval', true ) );

		return array_key_exists( $interval, self::interval_labels() ) ? $interval : 'monthly';
	}

	/**
	 * Translated display names for recurring intervals.
	 *
	 * @return array<string,string>
	 */
	private static function interval_labels() {
		return array(
			'daily'     => __( 'Daily', 'giftflow' ),
			'weekly'    => __( 'Weekly', 'giftflow' ),
			'monthly'   => __( 'Monthly', 'giftflow' ),
			'quarterly' => __( 'Quarterly', 'giftflow' ),
			'yearly'    => __( 'Yearly', 'giftflow' ),
		);
	}

	/**
	 * Display name of a recurring interval (falls back to monthly for unknown values).
	 *
	 * @param string $interval Interval key.
	 * @return string
	 */
	private static function interval_label( $interval ) {
		$labels = self::interval_labels();
		$key    = array_key_exists( (string) $interval, $labels ) ? (string) $interval : 'monthly';

		return $labels[ $key ];
	}

	/**
	 * Pro features need GiftFlow Pro with an active license.
	 *
	 * @return bool
	 */
	public static function pro_licensed() {
		return function_exists( 'giftflow_pro_is_license_active' ) && true === giftflow_pro_is_license_active();
	}

	/**
	 * Recurring donations need GiftFlow Pro with an active license.
	 *
	 * @return bool
	 */
	public static function recurring_licensed() {
		return self::pro_licensed();
	}

	/**
	 * Donation types available for a campaign, filterable.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	private static function donation_types( $campaign_id ) {
		$types = array();

		if ( get_post_meta( $campaign_id, '_one_time', true ) ) {
			$types[] = array(
				'value' => 'one-time',
				'label' => __( 'One-time Donation', 'giftflow' ),
			);
		}

		// Offer recurring only with an active GiftFlow Pro license, on a campaign that enables it, when an enabled v2 gateway can take it.
		if ( self::recurring_licensed() && get_post_meta( $campaign_id, '_recurring', true ) && ! empty( self::recurring_gateway_ids() ) ) {
			$types[] = array(
				'value' => 'recurring',
				/* translators: %s: recurring interval name, e.g. Monthly. */
				'label' => sprintf( __( 'Recurring Donation (%s)', 'giftflow' ), self::interval_label( self::campaign_interval( $campaign_id ) ) ),
			);
		}

		/**
		 * Filters the donation types shown in the v2 form.
		 *
		 * @param array $types       Donation types.
		 * @param int   $campaign_id Campaign ID.
		 */
		return apply_filters( 'giftflow_form_v2_donation_types', $types, $campaign_id );
	}

	/**
	 * Enabled gateways keyed by id.
	 *
	 * @return array<string, array>
	 */
	private static function enabled_gateway_map() {
		// Only gateways whose v2 flow is built. Stripe and PayPal join in phase 2 (they need their own v2 bridge).
		$supported = (array) apply_filters( 'giftflow_donation_form_v2_supported_gateways', array( 'direct_bank_transfer', 'stripe', 'paypal' ) );
		$map       = array();

		foreach ( Gateway_Base::get_registered_gateways() as $gateway ) {
			if ( method_exists( $gateway, 'is_enabled' ) && $gateway->is_enabled() && in_array( $gateway->get_id(), $supported, true ) ) {
				$map[ $gateway->get_id() ] = $gateway;
			}
		}

		return $map;
	}

	/**
	 * Site key when reCAPTCHA is fully configured, otherwise an empty string.
	 *
	 * @return string
	 */
	private static function recaptcha_site_key() {
		$recaptcha = giftflow_get_recaptcha_config();

		return $recaptcha['configured'] ? (string) $recaptcha['site_key'] : '';
	}

	/**
	 * Load Stripe.js when the Stripe gateway is enabled for v2.
	 *
	 * @return void
	 */
	private static function enqueue_stripe() {
		if ( ! isset( self::enabled_gateway_map()['stripe'] ) ) {
			return;
		}

		wp_enqueue_script( 'giftflow-stripe-js', 'https://js.stripe.com/v3/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	}

	/**
	 * Load Google reCAPTCHA v3 when the site has it configured. Same script as v1.
	 *
	 * @return void
	 */
	private static function enqueue_recaptcha() {
		$site_key = self::recaptcha_site_key();

		if ( '' === $site_key ) {
			return;
		}

		wp_enqueue_script( 'giftflow-google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $site_key ), array(), '1.0.0', true );
	}

	/**
	 * True when the URL has the same scheme, host and port as this site.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	private static function is_same_site_url( $url ) {
		$given = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );

		if ( ! is_array( $given ) || ! is_array( $home ) || empty( $given['scheme'] ) || empty( $given['host'] ) || empty( $home['scheme'] ) || empty( $home['host'] ) ) {
			return false;
		}

		return strtolower( $given['scheme'] ) === strtolower( $home['scheme'] )
			&& strtolower( $given['host'] ) === strtolower( $home['host'] )
			&& (int) ( $given['port'] ?? 0 ) === (int) ( $home['port'] ?? 0 );
	}

	/**
	 * Return URL filter for one Stripe payment: the page the donor is on, same site only.
	 *
	 * @param string $page_url Page URL sent by the browser.
	 * @return callable
	 */
	private static function stripe_return_filter( $page_url ) {
		$page_url = esc_url_raw( $page_url );

		if ( '' === $page_url || ! self::is_same_site_url( $page_url ) ) {
			return static function ( $url ) {
				return $url;
			};
		}

		return static function ( $url, $data, $donation_id ) use ( $page_url ) {
			unset( $url, $data );

			return add_query_arg(
				array(
					'giftflow_v2_return' => '1',
					'donation_id'        => (int) $donation_id,
				),
				remove_query_arg( array( 'giftflow_v2_return', 'donation_id', 'payment_intent', 'payment_intent_client_secret', 'redirect_status' ), $page_url )
			);
		};
	}

	/**
	 * Enabled gateways that can take recurring donations.
	 *
	 * A gateway qualifies when it declares the `recurring` support and its
	 * `<id>_recurring_enabled` setting is on. Same rule as the v1 UI.
	 *
	 * @return string[]
	 */
	private static function recurring_gateway_ids() {
		$ids = array();

		if ( ! self::recurring_licensed() ) {
			return $ids;
		}

		foreach ( self::enabled_gateway_map() as $id => $gateway ) {
			if ( in_array( 'recurring', (array) $gateway->get_supports(), true ) && '1' === (string) $gateway->get_setting( $id . '_recurring_enabled', '' ) ) {
				$ids[] = (string) $id;
			}
		}

		return $ids;
	}

	/**
	 * Bank transfer instructions and account details for the payment step.
	 *
	 * Only non-empty values are sent. The same values appear on the classic bank template, so they are public by design.
	 *
	 * @param object $gateway Direct bank transfer gateway.
	 * @return array{instructions: string, referenceNumber: string, details: array<int, array{label: string, value: string}>}
	 */
	private static function bank_details_for_config( $gateway ) {
		$fields = array(
			'bank_account_name'   => __( 'Account Name', 'giftflow' ),
			'bank_account_number' => __( 'Account Number', 'giftflow' ),
			'bank_routing_number' => __( 'Routing Number', 'giftflow' ),
			'bank_name'           => __( 'Bank Name', 'giftflow' ),
			'bank_iban'           => __( 'IBAN', 'giftflow' ),
			'bank_swift'          => __( 'SWIFT/BIC', 'giftflow' ),
		);

		$details = array();
		foreach ( $fields as $key => $label ) {
			$value = trim( (string) $gateway->get_setting( $key ) );
			if ( '' !== $value ) {
				$details[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}

		return array(
			'instructions'    => trim( (string) $gateway->get_setting( 'instructions' ) ),
			'referenceNumber' => method_exists( $gateway, 'issue_reference_number' ) ? (string) $gateway->issue_reference_number() : '',
			'details'         => $details,
		);
	}

	/**
	 * SVG markup of a gateway icon for the payment method card, sanitised for output.
	 *
	 * Gateways without an SVG icon return an empty string, and the card shows no icon.
	 *
	 * @param object $gateway Gateway object.
	 * @return string
	 */
	private static function gateway_icon_markup( $gateway ) {
		$icon = method_exists( $gateway, 'get_icon' ) ? (string) $gateway->get_icon() : '';

		if ( '' === trim( $icon ) || 0 !== stripos( ltrim( $icon ), '<svg' ) ) {
			return '';
		}

		return wp_kses( $icon, giftflow_allowed_svg_tags() );
	}

	/**
	 * Gateway list for the form config (id, title, description, support flags and the card icon).
	 *
	 * @param string $currency Campaign currency.
	 * @return array
	 */
	private static function gateways_for_config( $currency = '' ) {
		$list     = array();
		$currency = '' !== (string) $currency ? (string) $currency : CheckoutMoney::default_currency();

		foreach ( self::enabled_gateway_map() as $id => $gateway ) {
			$item = array(
				'id'          => (string) $id,
				'title'       => (string) $gateway->get_title(),
				'description' => (string) $gateway->get_description(),
				'supports'    => (array) $gateway->get_supports(),
				'icon'        => self::gateway_icon_markup( $gateway ),
			);

			// A gateway that cannot take the campaign currency stays listed, disabled, with the reason.
			if ( ! Gateway_API::supports_currency( (string) $id, $currency ) ) {
				$item['currencyUnsupported'] = true;
				$item['currencyReason']      = Gateway_API::unsupported_currency_message( $currency );
			}

			// Publishable key is public by design (Stripe.js needs it in the browser). Never the secret key.
			if ( 'stripe' === $id && method_exists( $gateway, 'get_publishable_key' ) ) {
				$item['publishableKey'] = (string) $gateway->get_publishable_key();
			}

			// Apple Pay and Google Pay are a Pro feature: offered only with an active Pro license and the Stripe setting on.
			// The wallet sheet needs the account country.
			if ( 'stripe' === $id && method_exists( $gateway, 'get_setting' ) ) {
				$item['wallets'] = self::pro_licensed() && (bool) $gateway->get_setting( 'stripe_apple_pay_google_pay_enabled', false );
				$item['country'] = method_exists( $gateway, 'get_country_code' ) ? (string) $gateway->get_country_code() : '';
			}

			// The same account details the classic bank template prints for donors to transfer into.
			if ( 'direct_bank_transfer' === $id && method_exists( $gateway, 'get_setting' ) ) {
				$item['bankDetails'] = self::bank_details_for_config( $gateway );
			}

			$list[] = $item;
		}

		return $list;
	}

	/**
	 * Global minimum amount (from settings, at least 1).
	 *
	 * @return float
	 */
	private static function min_amount() {
		$min = giftflow_get_options( 'min_amount', 'giftflow_general_options', 1 );
		return is_numeric( $min ) && (float) $min > 0 ? (float) $min : 1.0;
	}

	/**
	 * Global maximum amount (0 = no cap).
	 *
	 * @return float
	 */
	private static function max_amount() {
		$max = giftflow_get_options( 'max_amount', 'giftflow_general_options', '' );
		return is_numeric( $max ) && (float) $max > 0 ? (float) $max : 0.0;
	}
}
