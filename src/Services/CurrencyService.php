<?php
/**
 * Currency Service — centralizes currency data and formatting.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

use GiftFlow\Core\AbstractModule;
use GiftFlow\Core\Container;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides currency lookup, symbol resolution, and amount formatting.
 */
class CurrencyService extends AbstractModule {

	/**
	 * Cached currency data.
	 *
	 * @var array|null
	 */
	private static $currencies = null;

	/**
	 * Cached currency index by code.
	 *
	 * @var array<string, array>|null
	 */
	private static $currency_index = null;

	/**
	 * No hooks needed — pure service.
	 *
	 * @return void
	 */
	public function register(): void {}

	/**
	 * Load currency data file.
	 *
	 * @return array
	 */
	private function load_currencies(): array {
		if ( null === self::$currencies ) {
			$currency_file = GIFTFLOW_PLUGIN_DIR . 'includes/currency.php';
			self::$currencies = file_exists( $currency_file )
				? require $currency_file
				: array();

			self::$currency_index = array();
			foreach ( self::$currencies as $currency ) {
				self::$currency_index[ $currency['code'] ] = $currency;
			}
		}

		return self::$currencies;
	}

	/**
	 * Get all currencies.
	 *
	 * @return array
	 */
	public function get_all(): array {
		return $this->load_currencies();
	}

	/**
	 * Get currency by code.
	 *
	 * @param string $code ISO 4217 currency code.
	 * @return array|null
	 */
	public function get_by_code( string $code ): ?array {
		$this->load_currencies();
		return self::$currency_index[ $code ] ?? null;
	}

	/**
	 * Get currency symbol by code.
	 *
	 * @param string $code ISO 4217 currency code.
	 * @return string
	 */
	public function get_symbol( string $code ): string {
		$currency = $this->get_by_code( $code );
		return $currency['symbol'] ?? '$';
	}

	/**
	 * Get currency name by code.
	 *
	 * @param string $code ISO 4217 currency code.
	 * @return string
	 */
	public function get_name( string $code ): string {
		$currency = $this->get_by_code( $code );
		return $currency['name'] ?? '';
	}

	/**
	 * Format an amount in minor units to a display string (e.g., "$25.00", "¥1000").
	 *
	 * @param int         $amount_cents  Amount in minor units of the currency (ISO 4217 exponent).
	 * @param string|null $currency_code Currency code (null = the site's Default Currency).
	 * @return string
	 */
	public function format_amount( int $amount_cents, ?string $currency_code = null ): string {
		$currency_code = $this->resolve_code( $currency_code );
		$currency      = $this->get_by_code( $currency_code );
		$symbol        = $currency['symbol'] ?? '$';
		$exponent      = CheckoutMoney::exponent( $currency_code );
		$exponent      = is_wp_error( $exponent ) ? 2 : $exponent;
		$decimal       = CheckoutMoney::from_minor( $amount_cents, $currency_code );
		$decimal       = is_wp_error( $decimal ) ? $amount_cents / 100 : (float) $decimal;

		return $symbol . number_format_i18n( $decimal, $exponent );
	}

	/**
	 * Convert an amount in minor units to a float in major units.
	 *
	 * An unknown currency code is never assumed to have two decimals: it is logged and 0.0 is returned.
	 *
	 * @param int         $amount_cents  Amount in minor units of the currency.
	 * @param string|null $currency_code Currency code (null = the site's Default Currency).
	 * @return float
	 */
	public function to_float( int $amount_cents, ?string $currency_code = null ): float {
		$code    = $this->resolve_code( $currency_code );
		$decimal = CheckoutMoney::from_minor( $amount_cents, $code );

		if ( is_wp_error( $decimal ) ) {
			$this->log_unknown_currency( 'currency.to_float_unknown_code', $code, $decimal );
			return 0.0;
		}

		return (float) $decimal;
	}

	/**
	 * Convert a major-unit amount to integer minor units (ISO 4217 exponent of the currency).
	 *
	 * An unknown currency code (or an amount that cannot be converted) is never assumed to have two decimals: it is
	 * logged with Logger::warning() and 0 is returned. A caller must treat 0 as "no valid amount" and must not
	 * charge it.
	 *
	 * @param float       $amount        Amount in major units.
	 * @param string|null $currency_code Currency code (null = the site's Default Currency).
	 * @return int Minor units, or 0 when the amount cannot be converted.
	 */
	public function to_cents( float $amount, ?string $currency_code = null ): int {
		$code  = $this->resolve_code( $currency_code );
		$minor = CheckoutMoney::to_minor( $amount, $code );

		if ( is_wp_error( $minor ) ) {
			$this->log_unknown_currency( 'currency.to_cents_unknown_code', $code, $minor );
			return 0;
		}

		return $minor;
	}

	/**
	 * Log a conversion that failed because of the currency code or the amount.
	 *
	 * @param string    $event Event name.
	 * @param string    $code  Currency code.
	 * @param \WP_Error $error Error from CheckoutMoney.
	 * @return void
	 */
	private function log_unknown_currency( string $event, string $code, \WP_Error $error ): void {
		if ( ! class_exists( '\GiftFlow\Core\Logger' ) ) {
			return;
		}

		\GiftFlow\Core\Logger::warning(
			$event,
			array(
				'currency' => $code,
				'error'    => $error->get_error_code(),
				'message'  => $error->get_error_message(),
			),
			'currency'
		);
	}

	/**
	 * Currency code to use: the given one, or the site's Default Currency.
	 *
	 * @param string|null $currency_code Currency code or null.
	 * @return string
	 */
	private function resolve_code( ?string $currency_code ): string {
		return null === $currency_code || '' === $currency_code
			? CheckoutMoney::default_currency()
			: CheckoutMoney::normalize_currency( $currency_code );
	}

	/**
	 * Get currency codes for SelectControl options.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	public function get_option_list(): array {
		$this->load_currencies();
		$options = array();

		foreach ( self::$currencies as $currency ) {
			$options[] = array(
				'label' => $currency['code'] . ' (' . $currency['symbol'] . ')',
				'value' => $currency['code'],
			);
		}

		return $options;
	}
}
