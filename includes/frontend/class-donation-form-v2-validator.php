<?php
/**
 * Donation Form v2 validator (pure, no WordPress calls).
 *
 * Kept free of WordPress so the rules can be unit tested. The caller resolves
 * the campaign and gateway state and passes it in as $context.
 *
 * @package GiftFlow
 * @subpackage Frontend
 */

namespace GiftFlow\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates a sanitized Donation Form v2 submission.
 */
class Donation_Form_V2_Validator {

	const MAX_NAME_LENGTH    = 100;
	const MAX_MESSAGE_LENGTH = 500;
	const MAX_AMOUNT         = 999999999;

	/**
	 * Validate a sanitized submission against server-resolved context.
	 *
	 * Expected $data keys: donation_amount (string), donation_type, donor_name,
	 * donor_email, donor_message, payment_method, campaign_id, currency (optional).
	 *
	 * Expected $context keys:
	 *  - campaign_publish (bool), campaign_status (string), one_time (bool),
	 *    recurring (bool), allow_custom (bool), presets (float[]),
	 *    min_amount (float), max_amount (float, 0 = no cap),
	 *    enabled_gateways (string[]), recurring_gateways (string[]),
	 *    currency (string, the campaign currency; a submitted `currency` that differs is refused),
	 *    currency_exponent (int, ISO 4217 decimals of the campaign currency, default 2),
	 *    currency_unsupported_gateways (string[], gateways that cannot take the campaign currency).
	 *
	 * @param array $data    Sanitized submission.
	 * @param array $context Server-resolved state.
	 * @return array { valid: bool, errors: array<string, string> } Error codes per field.
	 */
	public static function validate( array $data, array $context ) {
		$errors = array();
		$type_is_recurring = 'recurring' === ( $data['donation_type'] ?? '' );

		// Campaign state first: nothing else matters if the campaign cannot take money.
		if ( empty( $context['campaign_publish'] ) ) {
			$errors['campaign_id'] = 'campaign_unavailable';
		} elseif ( in_array( (string) ( $context['campaign_status'] ?? '' ), array( 'closed', 'pending' ), true ) ) {
			$errors['campaign_id'] = 'campaign_closed';
		}

		// Currency: the form submits the currency it was shown in. One that differs from the campaign is refused
		// (a stale form after the campaign currency changed, or a forged request).
		$submitted_currency = strtoupper( trim( (string) ( $data['currency'] ?? '' ) ) );
		$campaign_currency  = strtoupper( trim( (string) ( $context['currency'] ?? '' ) ) );

		if ( '' !== $submitted_currency && '' !== $campaign_currency && $submitted_currency !== $campaign_currency ) {
			$errors['currency'] = 'currency_mismatch';
		}

		// Amount: a plain decimal string with at most as many places as the site currency has (ISO 4217 exponent:
		// JPY 0, USD 2, KWD 3). No floats from the browser.
		$amount_raw = isset( $data['donation_amount'] ) ? (string) $data['donation_amount'] : '';
		$amount     = null;
		$exponent   = isset( $context['currency_exponent'] ) ? max( 0, (int) $context['currency_exponent'] ) : 2;
		$pattern    = 0 === $exponent ? '/^\d{1,9}$/' : '/^\d{1,9}(\.\d{1,' . $exponent . '})?$/';

		if ( ! preg_match( $pattern, $amount_raw ) ) {
			$errors['donation_amount'] = 'amount_format';
		} else {
			$amount = round( (float) $amount_raw, $exponent );

			if ( $amount <= 0 ) {
				$errors['donation_amount'] = 'amount_not_positive';
			} elseif ( $amount < (float) ( $context['min_amount'] ?? 1 ) ) {
				$errors['donation_amount'] = 'amount_below_min';
			} elseif ( ! empty( $context['max_amount'] ) && $amount > (float) $context['max_amount'] ) {
				$errors['donation_amount'] = 'amount_above_max';
			} elseif ( $amount > self::MAX_AMOUNT ) {
				$errors['donation_amount'] = 'amount_above_max';
			}
		}

		// Donation type must be enabled on the campaign.
		$type = isset( $data['donation_type'] ) ? (string) $data['donation_type'] : '';

		if ( 'recurring' === $type ) {
			if ( empty( $context['recurring'] ) ) {
				$errors['donation_type'] = 'type_disabled';
			}
		} elseif ( 'one-time' === $type ) {
			if ( empty( $context['one_time'] ) ) {
				$errors['donation_type'] = 'type_disabled';
			}
		} else {
			$errors['donation_type'] = 'type_invalid';
		}

		// When custom amounts are off, the amount must be one of the presets.
		if ( null !== $amount && empty( $context['allow_custom'] ) && ! empty( $context['presets'] ) ) {
			$allowed = array_map(
				static function ( $preset ) use ( $exponent ) {
					return round( (float) $preset, $exponent );
				},
				(array) $context['presets']
			);

			if ( ! in_array( $amount, $allowed, true ) ) {
				$errors['donation_amount'] = 'amount_not_preset';
			}
		}

		// Donor identity.
		$name = isset( $data['donor_name'] ) ? trim( (string) $data['donor_name'] ) : '';

		if ( '' === $name ) {
			$errors['donor_name'] = 'name_required';
		} elseif ( mb_strlen( $name ) > self::MAX_NAME_LENGTH ) {
			$errors['donor_name'] = 'name_too_long';
		}

		$email = isset( $data['donor_email'] ) ? (string) $data['donor_email'] : '';

		if ( '' === $email || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$errors['donor_email'] = 'email_invalid';
		}

		$message = isset( $data['donor_message'] ) ? (string) $data['donor_message'] : '';

		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LENGTH ) {
			$errors['donor_message'] = 'message_too_long';
		}

		// Gateway must be enabled on this site.
		$gateway = isset( $data['payment_method'] ) ? (string) $data['payment_method'] : '';

		if ( '' === $gateway ) {
			$errors['payment_method'] = 'gateway_required';
		} elseif ( ! in_array( $gateway, (array) ( $context['enabled_gateways'] ?? array() ), true ) ) {
			$errors['payment_method'] = 'gateway_disabled';
		} elseif ( in_array( $gateway, (array) ( $context['currency_unsupported_gateways'] ?? array() ), true ) ) {
			// The gateway cannot take the campaign currency (filter giftflow_gateway_supports_currency).
			$errors['payment_method'] = 'gateway_currency';
		} elseif ( $type_is_recurring && ! in_array( $gateway, (array) ( $context['recurring_gateways'] ?? array() ), true ) ) {
			// Recurring needs a gateway that supports it and has it switched on.
			$errors['payment_method'] = 'gateway_no_recurring';
		} elseif ( 'stripe' === $gateway && '' === trim( (string) ( $data['payment_method_id'] ?? '' ) ) ) {
			// Card payments need the Stripe Elements payment method id.
			$errors['payment_method_id'] = 'card_token_required';
		}

		return array(
			'valid'  => empty( $errors ),
			'errors' => $errors,
		);
	}
}
