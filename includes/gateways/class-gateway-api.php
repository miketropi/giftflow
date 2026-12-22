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
	 * Currency a donation to this gateway is recorded in.
	 *
	 * Defaults to the site currency. Each gateway can change it through its own filter
	 * (`giftflow_{id}_currency`), which keeps the existing Stripe and PayPal filters working.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function gateway_currency( $gateway_id ) {
		$default = (string) giftflow_get_current_currency();
		$filter  = self::currency_filter_name( $gateway_id );

		if ( '' === $filter ) {
			return $default;
		}

		/**
		 * Filters the currency used for donations through one gateway.
		 *
		 * @param string $currency   Currency code. Defaults to the site currency.
		 * @param string $gateway_id Gateway ID.
		 */
		return (string) apply_filters( $filter, $default, self::sanitize_slug( (string) $gateway_id ) );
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
