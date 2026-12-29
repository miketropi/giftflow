<?php
/**
 * Money rules shared by every donation path.
 *
 * - The currency of a donation is the currency of its campaign ({@see CheckoutMoney::campaign_currency()}), stored on
 *   the campaign when it is created ({@see CampaignCurrency}). The global "Default Currency" option
 *   ({@see CheckoutMoney::default_currency()}) only seeds new campaigns and is the fallback without a campaign.
 * - The currencies a site can use are the admin list (`giftflow_get_common_currency()`), limited to codes that
 *   exist in ISO 4217 ({@see CheckoutMoney::supported_currencies()}).
 * - Minor units follow the ISO 4217 exponent of each currency ({@see CheckoutMoney::EXPONENTS}), never an
 *   assumed two decimals: JPY has 0, USD has 2, KWD has 3.
 *
 * The donation form historically converts the submitted amount with `floatval()` before any payment code runs.
 * Checkout extensions (P2P, rewards) need exact integer minor units, so the original decimal lexeme is parsed here.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integer minor-unit arithmetic and the site currency rule.
 */
final class CheckoutMoney {

	/**
	 * Maximum accepted integer part length (13 digits ≈ 10 trillion major units).
	 *
	 * @var int
	 */
	const MAX_INTEGER_DIGITS = 13;

	/**
	 * ISO 4217 minor-unit exponents (number of decimals), the only source for minor-unit conversion.
	 *
	 * From ISO 4217 List One, published 2026-09-17 by SIX (the ISO 4217 maintenance agency). Codes whose minor unit
	 * is "N.A." (precious metals, SDR, test and bond-market units) are left out: they cannot be donated.
	 *
	 * @var array<string,int>
	 */
	const EXPONENTS = array(
		'AED' => 2,
		'AFN' => 2,
		'ALL' => 2,
		'AMD' => 2,
		'AOA' => 2,
		'ARS' => 2,
		'AUD' => 2,
		'AWG' => 2,
		'AZN' => 2,
		'BAM' => 2,
		'BBD' => 2,
		'BDT' => 2,
		'BHD' => 3,
		'BIF' => 0,
		'BMD' => 2,
		'BND' => 2,
		'BOB' => 2,
		'BOV' => 2,
		'BRL' => 2,
		'BSD' => 2,
		'BTN' => 2,
		'BWP' => 2,
		'BYN' => 2,
		'BZD' => 2,
		'CAD' => 2,
		'CDF' => 2,
		'CHE' => 2,
		'CHF' => 2,
		'CHW' => 2,
		'CLF' => 4,
		'CLP' => 0,
		'CNY' => 2,
		'COP' => 2,
		'COU' => 2,
		'CRC' => 2,
		'CUP' => 2,
		'CVE' => 2,
		'CZK' => 2,
		'DJF' => 0,
		'DKK' => 2,
		'DOP' => 2,
		'DZD' => 2,
		'EGP' => 2,
		'ERN' => 2,
		'ETB' => 2,
		'EUR' => 2,
		'FJD' => 2,
		'FKP' => 2,
		'GBP' => 2,
		'GEL' => 2,
		'GHS' => 2,
		'GIP' => 2,
		'GMD' => 2,
		'GNF' => 0,
		'GTQ' => 2,
		'GYD' => 2,
		'HKD' => 2,
		'HNL' => 2,
		'HTG' => 2,
		'HUF' => 2,
		'IDR' => 2,
		'ILS' => 2,
		'INR' => 2,
		'IQD' => 3,
		'IRR' => 2,
		'ISK' => 0,
		'JMD' => 2,
		'JOD' => 3,
		'JPY' => 0,
		'KES' => 2,
		'KGS' => 2,
		'KHR' => 2,
		'KMF' => 0,
		'KPW' => 2,
		'KRW' => 0,
		'KWD' => 3,
		'KYD' => 2,
		'KZT' => 2,
		'LAK' => 2,
		'LBP' => 2,
		'LKR' => 2,
		'LRD' => 2,
		'LSL' => 2,
		'LYD' => 3,
		'MAD' => 2,
		'MDL' => 2,
		'MGA' => 2,
		'MKD' => 2,
		'MMK' => 2,
		'MNT' => 2,
		'MOP' => 2,
		'MRU' => 2,
		'MUR' => 2,
		'MVR' => 2,
		'MWK' => 2,
		'MXN' => 2,
		'MXV' => 2,
		'MYR' => 2,
		'MZN' => 2,
		'NAD' => 2,
		'NGN' => 2,
		'NIO' => 2,
		'NOK' => 2,
		'NPR' => 2,
		'NZD' => 2,
		'OMR' => 3,
		'PAB' => 2,
		'PEN' => 2,
		'PGK' => 2,
		'PHP' => 2,
		'PKR' => 2,
		'PLN' => 2,
		'PYG' => 0,
		'QAR' => 2,
		'RON' => 2,
		'RSD' => 2,
		'RUB' => 2,
		'RWF' => 0,
		'SAR' => 2,
		'SBD' => 2,
		'SCR' => 2,
		'SDG' => 2,
		'SEK' => 2,
		'SGD' => 2,
		'SHP' => 2,
		'SLE' => 2,
		'SOS' => 2,
		'SRD' => 2,
		'SSP' => 2,
		'STN' => 2,
		'SVC' => 2,
		'SYP' => 2,
		'SZL' => 2,
		'THB' => 2,
		'TJS' => 2,
		'TMT' => 2,
		'TND' => 3,
		'TOP' => 2,
		'TRY' => 2,
		'TTD' => 2,
		'TWD' => 2,
		'TZS' => 2,
		'UAH' => 2,
		'UGX' => 0,
		'USD' => 2,
		'USN' => 2,
		'UYI' => 0,
		'UYU' => 2,
		'UYW' => 4,
		'UZS' => 2,
		'VED' => 2,
		'VES' => 2,
		'VND' => 0,
		'VUV' => 0,
		'WST' => 2,
		'XAD' => 2,
		'XAF' => 0,
		'XCD' => 2,
		'XCG' => 2,
		'XOF' => 0,
		'XPF' => 0,
		'YER' => 2,
		'ZAR' => 2,
		'ZMW' => 2,
		'ZWG' => 2,
	);

	/**
	 * Normalize a currency code.
	 *
	 * @param string $currency Raw currency code.
	 * @return string Upper-case three letter code, or '' when not a string.
	 */
	public static function normalize_currency( $currency ) {
		if ( ! is_string( $currency ) && ! is_numeric( $currency ) ) {
			return '';
		}

		return strtoupper( trim( (string) $currency ) );
	}

	/**
	 * The site currency: the global "Default Currency" option. Every donation path uses it.
	 *
	 * @return string Upper-case currency code.
	 */
	public static function default_currency() {
		if ( function_exists( 'giftflow_get_current_currency' ) ) {
			return self::normalize_currency( giftflow_get_current_currency() );
		}

		// Same default as giftflow_get_current_currency(), for code that runs before includes/common.php.
		$options = get_option( 'giftflow_general_options' );

		return self::normalize_currency( is_array( $options ) && isset( $options['currency'] ) ? $options['currency'] : 'USD' );
	}

	/**
	 * Check that a currency is the site currency.
	 *
	 * Kept for add-ons built on the 1.5.0 rule. Campaign checkouts use {@see CheckoutMoney::require_campaign_currency()}.
	 *
	 * @param string $currency Currency of the request.
	 * @return true|\WP_Error
	 */
	public static function require_default_currency( $currency ) {
		$currency = self::normalize_currency( $currency );
		$default  = self::default_currency();

		if ( '' !== $currency && $currency === $default ) {
			return true;
		}

		return new \WP_Error(
			'giftflow_currency_not_default',
			sprintf(
				/* translators: 1: site currency code, for example USD. 2: currency code of the request. */
				__( 'Donations on this site use %1$s only. This request used %2$s.', 'giftflow' ),
				$default,
				'' === $currency ? __( 'no currency', 'giftflow' ) : $currency
			)
		);
	}

	/**
	 * The currency of a campaign ({@see CampaignCurrency::get()}). Without a campaign, the site's Default Currency.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return string Upper-case currency code.
	 */
	public static function campaign_currency( $campaign_id ) {
		return CampaignCurrency::get( (int) $campaign_id );
	}

	/**
	 * Message for a request whose currency differs from the campaign.
	 *
	 * @param string $campaign_currency Currency of the campaign.
	 * @return string
	 */
	public static function campaign_currency_message( $campaign_currency ) {
		/* translators: %s: currency code of the campaign, for example USD. */
		return sprintf( __( 'This campaign accepts donations in %s only.', 'giftflow' ), self::normalize_currency( $campaign_currency ) );
	}

	/**
	 * Check that a currency is the currency of the campaign. Forms, gateways and checkout extensions (P2P,
	 * rewards) call this so that a request never chooses its own currency.
	 *
	 * @param string $currency    Currency of the request.
	 * @param int    $campaign_id Campaign ID.
	 * @return true|\WP_Error
	 */
	public static function require_campaign_currency( $currency, $campaign_id ) {
		$currency = self::normalize_currency( $currency );
		$expected = self::campaign_currency( $campaign_id );

		if ( '' !== $currency && $currency === $expected ) {
			return true;
		}

		return new \WP_Error( 'giftflow_currency_not_campaign', self::campaign_currency_message( $expected ) );
	}

	/**
	 * Currencies a site can use: the admin list (filter `giftflow_common_currencies`), limited to ISO 4217 codes.
	 *
	 * @return string[] Upper-case codes, in admin list order, without duplicates.
	 */
	public static function supported_currencies() {
		if ( function_exists( 'giftflow_get_common_currency' ) ) {
			$list = giftflow_get_common_currency();
		} else {
			$list = require dirname( __DIR__, 2 ) . '/includes/currency.php';
		}

		$codes = array();

		foreach ( (array) $list as $currency ) {
			$code = self::normalize_currency( is_array( $currency ) && isset( $currency['code'] ) ? $currency['code'] : '' );

			if ( isset( self::EXPONENTS[ $code ] ) && ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}

		return $codes;
	}

	/**
	 * Whether a currency is in the admin list (and in ISO 4217).
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public static function is_supported_currency( $currency ) {
		return in_array( self::normalize_currency( $currency ), self::supported_currencies(), true );
	}

	/**
	 * ISO 4217 minor-unit exponent of a currency.
	 *
	 * @param string $currency Currency code.
	 * @return int|\WP_Error Number of decimals (0, 2, 3 or 4). An unknown code is an error, never two decimals.
	 */
	public static function exponent( $currency ) {
		$code = self::normalize_currency( $currency );

		if ( ! isset( self::EXPONENTS[ $code ] ) ) {
			return self::unknown_currency_error( $code );
		}

		return self::EXPONENTS[ $code ];
	}

	/**
	 * Convert a major-unit amount to integer minor units with string arithmetic (no float drift).
	 *
	 * Digits beyond the currency's exponent are rounded half away from zero, as round() did for the old
	 * `round( $amount * 100 )` conversions. For two-decimal currencies the result is the same as before.
	 *
	 * @param string|int|float $amount   Amount in major units, for example "25", "19.99", 1000 or 1.5.
	 * @param string           $currency Currency code.
	 * @return int|\WP_Error Integer minor units.
	 */
	public static function to_minor( $amount, $currency ) {
		$exponent = self::exponent( $currency );

		if ( is_wp_error( $exponent ) ) {
			return $exponent;
		}

		$decimal = self::decimal_lexeme( $amount );

		if ( null === $decimal || ! preg_match( '/^(-?)([0-9]+)(?:\.([0-9]*))?$/', $decimal, $matches ) ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Invalid donation amount.', 'giftflow' ) );
		}

		$integer_part = self::trim_leading_zeros( $matches[2] );

		if ( self::MAX_INTEGER_DIGITS < strlen( $integer_part ) ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Donation amount is too large.', 'giftflow' ) );
		}

		$fraction = isset( $matches[3] ) ? $matches[3] : '';
		$kept     = substr( str_pad( $fraction, $exponent, '0' ), 0, $exponent );
		$rest     = (string) substr( $fraction, $exponent );
		$digits   = self::trim_leading_zeros( $integer_part . $kept );
		$minor    = (int) $digits;

		if ( (string) $minor !== $digits ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Donation amount is too large.', 'giftflow' ) );
		}

		if ( '' !== $rest && $rest[0] >= '5' ) {
			++$minor;
		}

		return ( '-' === $matches[1] && 0 !== $minor ) ? -$minor : $minor;
	}

	/**
	 * Convert integer minor units to a plain decimal string in major units.
	 *
	 * @param int|string $minor    Integer minor units, for example 2550 (USD) or 1000 (JPY).
	 * @param string     $currency Currency code.
	 * @return string|\WP_Error Decimal string such as "25.50", "1000" or "1.250".
	 */
	public static function from_minor( $minor, $currency ) {
		$exponent = self::exponent( $currency );

		if ( is_wp_error( $exponent ) ) {
			return $exponent;
		}

		if ( is_string( $minor ) && preg_match( '/^-?[0-9]+$/', trim( $minor ) ) ) {
			$minor = (int) trim( $minor );
		}

		if ( ! is_int( $minor ) ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Invalid donation amount.', 'giftflow' ) );
		}

		$sign   = $minor < 0 ? '-' : '';
		$digits = ltrim( (string) $minor, '-' );

		if ( 0 === $exponent ) {
			return $sign . $digits;
		}

		$digits = str_pad( $digits, $exponent + 1, '0', STR_PAD_LEFT );

		return $sign . substr( $digits, 0, -$exponent ) . '.' . substr( $digits, -$exponent );
	}

	/**
	 * Parse a decimal amount into integer minor units, strictly.
	 *
	 * Rejects exponent notation, signs, group separators, internal whitespace, more fractional digits than the
	 * currency's ISO 4217 exponent, and integer overflow. Never rounds.
	 *
	 * @param string $decimal  Decimal amount as submitted, e.g. "60", "60.5", "60.50".
	 * @param string $currency Currency the amount is denominated in.
	 * @return int|\WP_Error Integer minor units on success.
	 */
	public static function parse( $decimal, $currency ) {
		$currency = self::normalize_currency( $currency );

		if ( ! self::is_supported_currency( $currency ) ) {
			return new \WP_Error(
				'giftflow_unsupported_currency',
				__( 'This currency is not supported.', 'giftflow' )
			);
		}

		$exponent = self::EXPONENTS[ $currency ];

		if ( is_int( $decimal ) ) {
			$decimal = (string) $decimal;
		}

		if ( ! is_string( $decimal ) ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Invalid donation amount.', 'giftflow' ) );
		}

		$decimal = trim( $decimal );

		if ( '' === $decimal ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Invalid donation amount.', 'giftflow' ) );
		}

		// A zero-decimal currency still accepts "60." or "60.00", but not "60.5".
		$fraction_rule = 0 === $exponent ? '(0*)' : '([0-9]{1,' . $exponent . '})?';

		if ( ! preg_match( '/^([0-9]+)(?:\.' . $fraction_rule . ')?$/', $decimal, $matches ) ) {
			return new \WP_Error(
				'giftflow_invalid_amount',
				0 === $exponent
					? __( 'Donation amount must be a whole number.', 'giftflow' )
					: sprintf(
						/* translators: %d: number of decimal places allowed by the currency. */
						_n( 'Donation amount must be a plain number with at most %d decimal place.', 'Donation amount must be a plain number with at most %d decimal places.', $exponent, 'giftflow' ),
						$exponent
					)
			);
		}

		$integer_part = self::trim_leading_zeros( $matches[1] );

		if ( self::MAX_INTEGER_DIGITS < strlen( $integer_part ) ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Donation amount is too large.', 'giftflow' ) );
		}

		$fraction_part = 0 === $exponent ? '' : str_pad( isset( $matches[2] ) ? $matches[2] : '', $exponent, '0' );
		$digits        = self::trim_leading_zeros( $integer_part . $fraction_part );
		$minor         = (int) $digits;

		// Defensive overflow guard: the recomputed digits must round-trip.
		if ( 0 > $minor || $digits !== (string) $minor ) {
			return new \WP_Error( 'giftflow_invalid_amount', __( 'Donation amount is too large.', 'giftflow' ) );
		}

		return $minor;
	}

	/**
	 * Format integer minor units back into a plain decimal string.
	 *
	 * @param int         $minor    Integer minor units.
	 * @param string|null $currency Currency code. Defaults to the site currency.
	 * @return string Decimal string such as "60.50" (USD) or "6050" (JPY).
	 */
	public static function format( $minor, $currency = null ) {
		$currency  = null === $currency ? self::default_currency() : $currency;
		$formatted = self::from_minor( (int) $minor, $currency );

		if ( ! is_wp_error( $formatted ) ) {
			return $formatted;
		}

		// Not reachable for a supported currency (is_supported_currency() requires an ISO 4217 code). Kept so a
		// caller that only needs a string still gets one: the legacy two-decimal output.
		$minor = (int) $minor;
		$sign  = $minor < 0 ? '-' : '';
		$minor = abs( $minor );

		return $sign . intdiv( $minor, 100 ) . '.' . str_pad( (string) ( $minor % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/**
	 * Compare two amounts expressed in minor units.
	 *
	 * @param int $left  Left amount.
	 * @param int $right Right amount.
	 * @return int -1, 0 or 1.
	 */
	public static function compare( $left, $right ) {
		$left  = (int) $left;
		$right = (int) $right;

		if ( $left === $right ) {
			return 0;
		}

		return $left < $right ? -1 : 1;
	}

	/**
	 * Error for a currency code that is not in ISO 4217.
	 *
	 * @param string $code Currency code.
	 * @return \WP_Error
	 */
	private static function unknown_currency_error( $code ) {
		return new \WP_Error(
			'giftflow_unknown_currency',
			sprintf(
				/* translators: %s: currency code. */
				__( 'Unknown currency code: %s.', 'giftflow' ),
				'' === $code ? '-' : $code
			)
		);
	}

	/**
	 * Plain decimal text for an amount, or null when it cannot be one.
	 *
	 * Floats use PHP's shortest round-trip text (19.99 stays "19.99"), not a binary expansion.
	 *
	 * @param mixed $amount Amount.
	 * @return string|null
	 */
	private static function decimal_lexeme( $amount ) {
		if ( is_int( $amount ) ) {
			return (string) $amount;
		}

		if ( is_float( $amount ) ) {
			return is_finite( $amount ) ? (string) $amount : null;
		}

		if ( is_string( $amount ) ) {
			return trim( $amount );
		}

		return null;
	}

	/**
	 * Remove leading zeros from a digit string, keeping one zero.
	 *
	 * @param string $digits Digits only.
	 * @return string
	 */
	private static function trim_leading_zeros( $digits ) {
		$trimmed = ltrim( (string) $digits, '0' );

		return '' === $trimmed ? '0' : $trimmed;
	}
}
