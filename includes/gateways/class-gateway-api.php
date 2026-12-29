<?php
/**
 * Gateway API contract shared with GiftFlow add-ons.
 *
 * Add-ons such as GiftFlow Pro register payment gateways through the
 * `giftflow_register_gateways` action and the `giftflow_donation_form_v2_supported_gateways`
 * filter. This class publishes the API version those extension points follow, lets an
 * add-on declare the minimum version it needs, and tells the admin when that minimum is
 * not met.
 *
 * @package GiftFlow
 * @subpackage Gateways
 */

namespace GiftFlow\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned extension contract for payment gateway add-ons.
 */
final class Gateway_API {

	/**
	 * Filter: add-ons declare the minimum Gateway API version they need.
	 *
	 * Each entry is keyed by the add-on slug and holds `name` (string) and `min` (int).
	 * Example: `$list['giftflow-pro'] = array( 'name' => 'GiftFlow Pro', 'min' => 1 );`
	 */
	const FILTER_REQUIREMENTS = 'giftflow_gateway_api_requirements';

	/**
	 * Installed Gateway API version.
	 *
	 * @return int
	 */
	public static function version() {
		return defined( 'GIFTFLOW_GATEWAY_API_VERSION' ) ? (int) GIFTFLOW_GATEWAY_API_VERSION : 1;
	}

	/**
	 * Declared requirements, sanitized and keyed by add-on slug.
	 *
	 * @return array<string, array{name: string, min: int}>
	 */
	public static function requirements() {
		$raw   = apply_filters( self::FILTER_REQUIREMENTS, array() );
		$clean = array();

		if ( ! is_array( $raw ) ) {
			return $clean;
		}

		foreach ( $raw as $slug => $requirement ) {
			if ( ! is_array( $requirement ) ) {
				continue;
			}

			$key = self::sanitize_slug( (string) $slug );
			$min = isset( $requirement['min'] ) ? absint( $requirement['min'] ) : 0;

			if ( '' === $key || $min < 1 ) {
				continue;
			}

			$clean[ $key ] = array(
				'name' => isset( $requirement['name'] ) ? sanitize_text_field( (string) $requirement['name'] ) : $key,
				'min'  => $min,
			);
		}

		return $clean;
	}

	/**
	 * Requirements that the installed version does not meet.
	 *
	 * Pure function, so it can be tested without WordPress.
	 *
	 * @param array<string, array{name: string, min: int}> $requirements Declared requirements.
	 * @param int                                          $version      Installed API version.
	 * @return array<string, array{name: string, min: int}>
	 */
	public static function find_incompatible( array $requirements, $version ) {
		$unmet = array();

		foreach ( $requirements as $slug => $requirement ) {
			if ( isset( $requirement['min'] ) && (int) $requirement['min'] > (int) $version ) {
				$unmet[ $slug ] = $requirement;
			}
		}

		return $unmet;
	}

	/**
	 * Currency filter name for a gateway, for example `giftflow_stripe_currency`.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string Empty when the ID has no usable characters.
	 */
	public static function currency_filter_name( $gateway_id ) {
		$key = self::sanitize_slug( (string) $gateway_id );

		return '' === $key ? '' : 'giftflow_' . $key . '_currency';
	}

	/**
	 * Currency a donation to this gateway is charged in: the currency of the campaign. Without a campaign (page-level
	 * scripts outside a campaign), the site's Default Currency.
	 *
	 * The per-gateway filters (`giftflow_{id}_currency`, including `giftflow_stripe_currency` and
	 * `giftflow_paypal_currency`) are deprecated since 1.5.0 and no longer change the currency: a campaign has one
	 * currency, and a gateway that cannot take it is turned off through `giftflow_gateway_supports_currency`
	 * instead. A callback still hooked to an old filter gets a notice.
	 *
	 * @param string $gateway_id  Gateway ID.
	 * @param int    $campaign_id Campaign ID (0 = no campaign).
	 * @return string Upper-case currency code.
	 */
	public static function gateway_currency( $gateway_id, $campaign_id = 0 ) {
		$filter = self::currency_filter_name( $gateway_id );

		if ( '' !== $filter && function_exists( 'has_filter' ) && has_filter( $filter ) && function_exists( '_deprecated_hook' ) ) {
			_deprecated_hook(
				esc_html( $filter ),
				'1.5.0',
				'giftflow_gateway_supports_currency',
				esc_html__( 'GiftFlow uses the Default Currency for every gateway. This filter no longer changes the currency.', 'giftflow' )
			);
		}

		return \GiftFlow\Services\CheckoutMoney::campaign_currency( (int) $campaign_id );
	}

	/**
	 * Campaign shown on the current page: the queried campaign on a single campaign page, else 0. Page-level
	 * gateway scripts (for example the PayPal SDK, which takes one currency per page) use its currency.
	 *
	 * @return int
	 */
	public static function page_campaign_id() {
		if ( ! function_exists( 'is_singular' ) || ! is_singular( 'campaign' ) ) {
			return 0;
		}

		return (int) get_queried_object_id();
	}

	/**
	 * Whether a gateway can take payments in a currency.
	 *
	 * @param string      $gateway_id Gateway ID.
	 * @param string|null $currency   Currency code. Defaults to the site's Default Currency.
	 * @return bool
	 */
	public static function supports_currency( $gateway_id, $currency = null ) {
		$currency = null === $currency
			? \GiftFlow\Services\CheckoutMoney::default_currency()
			: \GiftFlow\Services\CheckoutMoney::normalize_currency( $currency );

		/**
		 * Filters whether a gateway supports a currency. Gateways that cannot take the campaign currency return
		 * false: donation form v2 then disables them with a message, and the server refuses them.
		 *
		 * @since 1.5.0
		 *
		 * @param bool   $supported  Default true.
		 * @param string $gateway_id Gateway ID.
		 * @param string $currency   Upper-case currency code.
		 */
		return (bool) apply_filters( 'giftflow_gateway_supports_currency', true, self::sanitize_slug( (string) $gateway_id ), $currency );
	}

	/**
	 * Donor message for a gateway that does not support the currency.
	 *
	 * @param string|null $currency Currency code. Defaults to the site's Default Currency.
	 * @return string
	 */
	public static function unsupported_currency_message( $currency = null ) {
		$currency = null === $currency
			? \GiftFlow\Services\CheckoutMoney::default_currency()
			: \GiftFlow\Services\CheckoutMoney::normalize_currency( $currency );

		/* translators: %s: currency code, for example JPY. */
		return sprintf( __( 'This payment method does not support %s.', 'giftflow' ), $currency );
	}

	/**
	 * Admin notices for add-ons whose minimum API version is not met.
	 *
	 * Shown to users who can manage options, on the Dashboard and Plugins screens only.
	 *
	 * @return void
	 */
	public static function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}

		$installed = self::version();

		foreach ( self::find_incompatible( self::requirements(), $installed ) as $requirement ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: add-on name, 2: required Gateway API version, 3: installed Gateway API version. */
						__( '%1$s needs GiftFlow Gateway API version %2$d or higher, but version %3$d is installed. Some of its payment features stay off until you update GiftFlow.', 'giftflow' ),
						$requirement['name'],
						$requirement['min'],
						$installed
					)
				)
			);
		}
	}

	/**
	 * Lowercase slug limited to letters, digits, dashes and underscores.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_slug( $value ) {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
	}
}
