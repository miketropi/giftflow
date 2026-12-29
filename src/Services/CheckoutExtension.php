<?php
/**
 * Checkout extension contract.
 *
 * GiftFlow Pro (Rewards) needs a server-owned hook between "the donation form
 * data is valid" and "a payment is created with the gateway". The contract is
 * deliberately narrow:
 *
 * - `prepare()` runs after the request nonce/recaptcha/required-field checks and
 *   before any provider call. Pro validates the whole request, creates a
 *   durable intent and returns the exact money/environment it wants charged.
 * - {@see \GiftFlow\Services\CheckoutExtension::bind()} runs once the Core
 *   donation record exists, so Pro can attach the attempt to a real donation.
 * - {@see \GiftFlow\Services\CheckoutExtension::failed()} reports a payment
 *   failure so Pro can release the exact hold once.
 *
 * An empty result means "no extension" and Core behaves exactly as before.
 *
 * @package GiftFlow
 * @subpackage Services
 */

namespace GiftFlow\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter/action bridge for third-party checkout extensions.
 */
final class CheckoutExtension {

	/**
	 * Filter: `apply_filters( 'giftflow_checkout_extension_prepare', array(), $fields, $context )`.
	 *
	 * @var string
	 */
	const FILTER_PREPARE = 'giftflow_checkout_extension_prepare';

	/**
	 * Action: `do_action( 'giftflow_checkout_extension_bound', $extension, $binding )`.
	 *
	 * @var string
	 */
	const ACTION_BOUND = 'giftflow_checkout_extension_bound';

	/**
	 * Action: `do_action( 'giftflow_checkout_extension_failed', $extension, $reason, $definitive )`.
	 *
	 * @var string
	 */
	const ACTION_FAILED = 'giftflow_checkout_extension_failed';

	/**
	 * Filter: `apply_filters( 'giftflow_checkout_extension_validate_binding', true, $extension, $binding )`.
	 *
	 * A required extension performs its durable work here and returns a
	 * `WP_Error` to veto the payment before any provider call.
	 *
	 * @var string
	 */
	const FILTER_VALIDATE_BINDING = 'giftflow_checkout_extension_validate_binding';

	/**
	 * Filter: `apply_filters( 'giftflow_checkout_extension_bind_component', true, $component, $binding )`.
	 *
	 * An owner reports a failed side effect here by returning a `WP_Error`. Core then keeps the
	 * component `pending` for reconcile instead of marking it bound. Returning true binds it.
	 *
	 * @var string
	 */
	const FILTER_BIND_COMPONENT = 'giftflow_checkout_extension_bind_component';

	/**
	 * Peer-to-peer fundraising contract version.
	 *
	 * Extensions that require a fail-closed preparation result and a vetoable
	 * binding step compare this value. It is incremented only when the wire
	 * behaviour of `prepare()`/`bind()` changes incompatibly.
	 *
	 * @var int
	 */
	const P2P_CONTRACT_VERSION = 2;

	/**
	 * Maximum stored provider reference length (Stripe/PayPal ids fit easily).
	 *
	 * @var int
	 */
	const MAX_PROVIDER_ID_LENGTH = 191;

	/**
	 * Maximum components on one checkout (reward and peer-to-peer).
	 *
	 * @var int
	 */
	const MAX_COMPONENTS = 2;

	/**
	 * Donation meta keys written for an extended checkout.
	 *
	 * @var string
	 */
	const META_ATTEMPT   = '_giftflow_checkout_attempt';
	const META_AMOUNT    = '_giftflow_payment_amount_minor';
	const META_CURRENCY  = '_giftflow_payment_currency';
	const META_ENVIRONMENT = '_giftflow_payment_environment';
	const META_REWARD    = '_giftflow_reward_id';
	const META_COMPONENTS = '_giftflow_checkout_components';

	/**
	 * Whether the extension result means "no extension".
	 *
	 * Only `null` and an empty array mean "no extension". A `WP_Error` is a
	 * decision, never an absent extension, so it is never reported as empty.
	 *
	 * @param mixed $extension Value returned by {@see CheckoutExtension::prepare()}.
	 * @return bool
	 */
	public static function is_empty( $extension ) {
		if ( null === $extension ) {
			return true;
		}

		if ( is_array( $extension ) ) {
			return empty( $extension );
		}

		return false;
	}

	/**
	 * Run the extension preparation filter and validate the result.
	 *
	 * @param array $fields  Sanitized donation form fields (already validated by Core).
	 * @param array $context Server-resolved checkout context.
	 * @return array|\WP_Error Validated extension data, or empty array when unused.
	 */
	public static function prepare( array $fields, array $context ) {
		if ( ! function_exists( 'apply_filters' ) ) {
			return array();
		}

		/**
		 * Filter the checkout extension data for the current submission.
		 *
		 * @param array $extension Empty extension data.
		 * @param array $fields    Sanitized donation form fields.
		 * @param array $context   Server-resolved context: gateway, environment, currency (the campaign currency), raw_amount, donation_type, campaign_id, provider_account, is_recurring.
		 */
		$extension = apply_filters( self::FILTER_PREPARE, array(), $fields, $context );

		// An extension that refuses the checkout must stop it. `empty()` reports a
		// WP_Error as empty, which previously turned a refusal into an ordinary,
		// attribution-less checkout.
		if ( $extension instanceof \WP_Error ) {
			return $extension;
		}

		if ( self::is_empty( $extension ) ) {
			return array();
		}

		if ( ! is_array( $extension ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned invalid data.', 'giftflow' ) );
		}

		$sanitized = self::sanitize( $extension );

		if ( $sanitized instanceof \WP_Error ) {
			return $sanitized;
		}

		// Campaign currency rule: P2P, rewards and every other extension charge in the currency of the campaign,
		// never in a currency chosen by the request. Components already agree on one currency.
		$campaign_check = CheckoutMoney::require_campaign_currency( $sanitized['currency'], (int) ( $context['campaign_id'] ?? 0 ) );

		if ( is_wp_error( $campaign_check ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', $campaign_check->get_error_message() );
		}

		return $sanitized;
	}

	/**
	 * Validate and normalize extension data.
	 *
	 * @param array $extension Extension data from the filter.
	 * @return array|\WP_Error
	 */
	/**
	 * Validate and normalize extension data.
	 *
	 * Accepts the single-component shape (top-level keys) or a `components` list of at most two
	 * components. The top-level keys mirror the first component, so gateway callers that read
	 * `attempt_key`, `amount_minor` and `reward_id` keep working for a single component.
	 *
	 * @param array $extension Extension data from the filter.
	 * @return array|\WP_Error
	 */
	public static function sanitize( array $extension ) {
		$raw_components = isset( $extension['components'] ) && is_array( $extension['components'] )
			? array_values( $extension['components'] )
			: array( $extension );

		if ( count( $raw_components ) < 1 || count( $raw_components ) > self::MAX_COMPONENTS ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension has an invalid number of components.', 'giftflow' ) );
		}

		$components = array();
		$keys       = array();

		foreach ( $raw_components as $raw ) {
			if ( ! is_array( $raw ) ) {
				return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned invalid data.', 'giftflow' ) );
			}

			$component = self::sanitize_component( $raw );

			if ( $component instanceof \WP_Error ) {
				return $component;
			}

			if ( in_array( $component['attempt_key'], $keys, true ) ) {
				return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension has a duplicate attempt key.', 'giftflow' ) );
			}

			$keys[]       = $component['attempt_key'];
			$components[] = $component;
		}

		$first = $components[0];

		if ( count( $components ) > 1 && false === wp_json_encode( self::stored_components( $components ) ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout components could not be stored.', 'giftflow' ) );
		}

		foreach ( $components as $component ) {
			if ( $component['amount_minor'] !== $first['amount_minor'] || $component['currency'] !== $first['currency'] || $component['environment'] !== $first['environment'] ) {
				return new \WP_Error( 'giftflow_checkout_extension_mismatch', __( 'Checkout components must agree on amount, currency and environment.', 'giftflow' ) );
			}
		}

		$top = $first;
		unset( $top['owner'], $top['state'] );

		return array_merge(
			$top,
			array(
				'owner'      => $first['owner'],
				'state'      => $first['state'],
				'components' => $components,
			)
		);
	}

	/**
	 * Add a component to an extension. Owners call this from `giftflow_checkout_extension_prepare`.
	 *
	 * An owner never replaces the list. A component that repeats an attempt key or exceeds the cap is refused.
	 *
	 * @param array $extension Current extension data (empty array when none).
	 * @param array $component Component data with `owner` and the fields {@see sanitize_component()} reads.
	 * @return array|\WP_Error
	 */
	public static function add_component( array $extension, array $component ) {
		$current = self::is_empty( $extension ) ? array() : $extension;
		$list    = isset( $current['components'] ) && is_array( $current['components'] )
			? $current['components']
			: ( self::is_empty( $current ) ? array() : array( $current ) );

		$list[] = $component;

		return self::sanitize( array( 'components' => $list ) );
	}

	/**
	 * Stored shape of a component list (donation meta).
	 *
	 * @param array<int,array> $components Validated components.
	 * @return array<int,array>
	 */
	private static function stored_components( array $components ) {
		return array_map(
			static function ( $component ) {
				return array(
					'attempt_key' => (string) $component['attempt_key'],
					'owner'       => (string) $component['owner'],
					'state'       => (string) $component['state'],
					'reward_id'   => (int) ( $component['reward_id'] ?? 0 ),
				);
			},
			$components
		);
	}

	/**
	 * Observation parts for a donation: one per stored component, or one legacy part.
	 *
	 * Each part carries the event-key suffix and the attempt key that observation rows must
	 * record. A donation without a component list keeps the exact legacy key (empty suffix),
	 * so existing events still deduplicate.
	 *
	 * A component list that cannot be read falls back to one legacy row for the donation. The
	 * donation-level event is still recorded, but the other component gets no row of its own.
	 * Reconcile treats that donation as needing review (fail closed).
	 *
	 * @param int $donation_id Donation post ID (0 when no donation exists yet).
	 * @return array<int,array{suffix:string,attempt_key:?string}>
	 */
	public static function observation_parts( $donation_id ) {
		$donation_id = (int) $donation_id;
		$legacy      = array(
			array(
				'suffix'      => '',
				'attempt_key' => null,
			),
		);

		if ( $donation_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return $legacy;
		}

		$attempt = (string) get_post_meta( $donation_id, self::META_ATTEMPT, true );
		$legacy[0]['attempt_key'] = '' === $attempt ? null : $attempt;

		if ( '' === (string) get_post_meta( $donation_id, self::META_COMPONENTS, true ) ) {
			return $legacy;
		}

		$parts = self::observation_parts_for_extension( self::from_donation( $donation_id ) );

		return empty( $parts ) ? $legacy : $parts;
	}

	/**
	 * Observation parts for an extension that is not yet stored on a donation.
	 *
	 * @param array $extension Validated extension data.
	 * @return array<int,array{suffix:string,attempt_key:?string}> Empty when there are no components.
	 */
	public static function observation_parts_for_extension( array $extension ) {
		$parts = array();

		foreach ( self::components( $extension ) as $component ) {
			if ( empty( $component['attempt_key'] ) ) {
				continue;
			}

			$parts[] = array(
				'suffix'      => '|' . substr( hash( 'sha256', (string) $component['attempt_key'] ), 0, 16 ),
				'attempt_key' => (string) $component['attempt_key'],
			);
		}

		return $parts;
	}

	/**
	 * Components of a validated extension, as a list. A single-component extension returns one item.
	 *
	 * @param array $extension Validated extension data.
	 * @return array<int,array>
	 */
	public static function components( array $extension ) {
		if ( self::is_empty( $extension ) ) {
			return array();
		}

		return isset( $extension['components'] ) && is_array( $extension['components'] ) ? array_values( $extension['components'] ) : array( $extension );
	}

	/**
	 * Validate one component against the per-field rules.
	 *
	 * @param array $extension Component data.
	 * @return array|\WP_Error
	 */
	private static function sanitize_component( array $extension ) {
		$attempt_key = isset( $extension['attempt_key'] ) ? $extension['attempt_key'] : '';

		if ( ! is_string( $attempt_key ) || ! preg_match( '/^[A-Za-z0-9_.:\-]{8,191}$/', $attempt_key ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension is missing a valid attempt key.', 'giftflow' ) );
		}

		$amount_minor = isset( $extension['amount_minor'] ) ? $extension['amount_minor'] : null;

		if ( ! is_int( $amount_minor ) || $amount_minor <= 0 ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension is missing a valid amount.', 'giftflow' ) );
		}

		$currency = CheckoutMoney::normalize_currency( isset( $extension['currency'] ) ? $extension['currency'] : '' );

		if ( ! CheckoutMoney::is_supported_currency( $currency ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned an unsupported currency.', 'giftflow' ) );
		}

		$environment = isset( $extension['environment'] ) ? strtolower( (string) $extension['environment'] ) : '';

		if ( ! in_array( $environment, array( 'live', 'sandbox' ), true ) ) {
			return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned an invalid payment environment.', 'giftflow' ) );
		}

		$donation_id = null;

		if ( isset( $extension['donation_id'] ) && null !== $extension['donation_id'] && '' !== $extension['donation_id'] ) {
			$donation_id = (int) $extension['donation_id'];

			if ( $donation_id <= 0 ) {
				return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned an invalid donation reference.', 'giftflow' ) );
			}
		}

		$provider_id = null;

		if ( isset( $extension['provider_id'] ) && null !== $extension['provider_id'] && '' !== $extension['provider_id'] ) {
			if ( ! is_scalar( $extension['provider_id'] ) ) {
				return new \WP_Error( 'giftflow_checkout_extension_invalid', __( 'Checkout extension returned an invalid provider reference.', 'giftflow' ) );
			}

			$provider_id = substr( sanitize_text_field( (string) $extension['provider_id'] ), 0, self::MAX_PROVIDER_ID_LENGTH );

			if ( '' === $provider_id ) {
				$provider_id = null;
			}
		}

		$replay_response = null;

		if ( isset( $extension['replay_response'] ) && is_array( $extension['replay_response'] ) ) {
			$replay_response = $extension['replay_response'];
		}

		$owner = isset( $extension['owner'] ) ? sanitize_key( (string) $extension['owner'] ) : '';

		return array(
			'owner'           => '' !== $owner ? $owner : 'legacy',
			'state'           => 'pending', // Core owns the state. Only bind() and failed() move it.
			'attempt_key'     => $attempt_key,
			'amount_minor'    => $amount_minor,
			'currency'        => $currency,
			'environment'     => $environment,
			'donation_id'     => $donation_id,
			'provider_id'     => $provider_id,
			'replay_response' => $replay_response,
			'reward_id'       => isset( $extension['reward_id'] ) ? (int) $extension['reward_id'] : 0,
		);
	}

	/**
	 * Read a stored extension attempt from a donation.
	 *
	 * @param int $donation_id Donation post ID.
	 * @return array Empty array when the donation has no extension attempt.
	 */
	public static function from_donation( $donation_id ) {
		$donation_id = (int) $donation_id;

		if ( ! $donation_id || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}

		$attempt = (string) get_post_meta( $donation_id, self::META_ATTEMPT, true );

		if ( '' === $attempt ) {
			return array();
		}

		$legacy = array(
			'attempt_key'  => $attempt,
			'amount_minor' => (int) get_post_meta( $donation_id, self::META_AMOUNT, true ),
			'currency'     => (string) get_post_meta( $donation_id, self::META_CURRENCY, true ),
			'environment'  => (string) get_post_meta( $donation_id, self::META_ENVIRONMENT, true ),
			'reward_id'    => (int) get_post_meta( $donation_id, self::META_REWARD, true ),
		);

		// Donations written before components existed have no list: they keep the single-component shape.
		$stored = (string) get_post_meta( $donation_id, self::META_COMPONENTS, true );
		$list   = '' !== $stored ? json_decode( $stored, true ) : null;

		if ( '' === $stored ) {
			return $legacy;
		}

		$components = array();

		foreach ( (array) $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['attempt_key'] ) ) {
				continue;
			}

			$owner = isset( $item['owner'] ) ? sanitize_key( (string) $item['owner'] ) : '';
			$state = isset( $item['state'] ) ? (string) $item['state'] : '';

			$components[] = array_merge(
				$legacy,
				array(
					'attempt_key' => (string) $item['attempt_key'],
					'owner'       => '' !== $owner ? $owner : 'legacy',
					'state'       => in_array( $state, array( 'pending', 'bound', 'released' ), true ) ? $state : 'pending',
					'reward_id'   => isset( $item['reward_id'] ) ? (int) $item['reward_id'] : 0,
				)
			);
		}

		// Fail closed: a stored list that does not parse, or lost an item, is not read as a shorter list.
		// The flag tells reconcile and the observers to stop, instead of dropping the missing component.
		if ( ! is_array( $list ) || empty( $components ) || count( $components ) !== count( $list ) ) {
			return array_merge(
				$legacy,
				array(
					'components' => array(),
					'components_error' => 'giftflow_checkout_components_corrupt',
				)
			);
		}

		return array_merge( $components[0], array( 'components' => $components ) );
	}

	/**
	 * Donation meta values to persist for an extended checkout.
	 *
	 * @param array $extension Validated extension data.
	 * @return array<string,string|int>
	 */
	public static function donation_meta( array $extension ) {
		if ( self::is_empty( $extension ) || empty( $extension['attempt_key'] ) ) {
			return array();
		}

		$meta = array(
			self::META_ATTEMPT     => (string) $extension['attempt_key'],
			self::META_AMOUNT      => (int) $extension['amount_minor'],
			self::META_CURRENCY    => (string) $extension['currency'],
			self::META_ENVIRONMENT => (string) $extension['environment'],
		);

		$components = self::components( $extension );

		$reward_id = 0;

		foreach ( $components as $component ) {
			if ( ! empty( $component['reward_id'] ) ) {
				$reward_id = (int) $component['reward_id'];
			}
		}

		if ( $reward_id > 0 ) {
			$meta[ self::META_REWARD ] = $reward_id;
		}

		if ( count( $components ) > 1 ) {
			$meta[ self::META_COMPONENTS ] = wp_json_encode( self::stored_components( $components ) );
		}

		return $meta;
	}

	/**
	 * Run the owners' validation only, with no side effects. Used before a provider call so a refusal
	 * happens before anything is created. A later bind() still runs the side effects.
	 *
	 * @param array $extension Validated extension data.
	 * @param array $binding   Binding facts: donation_id, provider_id (optional), gateway (optional).
	 * @return true|\WP_Error
	 */
	public static function validate_binding( array $extension, array $binding ) {
		if ( self::is_empty( $extension ) ) {
			return true;
		}

		foreach ( self::components( $extension ) as $component ) {
			// Same filter as bind() phase 1.
			$result = apply_filters( self::FILTER_VALIDATE_BINDING, true, $component, $binding );
			if ( $result instanceof \WP_Error ) {
				return $result;
			}
			if ( true !== $result ) {
				return new \WP_Error( 'giftflow_checkout_extension_binding_invalid', __( 'The checkout extension rejected this payment.', 'giftflow' ) );
			}
		}

		return true;
	}

	/**
	 * Validate and bind an extension attempt to a Core donation.
	 *
	 * A required extension performs its durable binding work in the
	 * `giftflow_checkout_extension_validate_binding` filter and returns a
	 * `WP_Error` to veto the payment. Every caller must therefore check the
	 * result *before* touching the payment provider: a `WP_Error` means the
	 * payment must not start.
	 *
	 * @param array $extension Validated extension data.
	 * @param array $binding   Binding facts: donation_id, provider_id (optional), gateway (optional).
	 * @return true|\WP_Error True when binding succeeded or no extension is active.
	 */
	public static function bind( array $extension, array $binding ) {
		if ( self::is_empty( $extension ) ) {
			return true;
		}

		$binding['donation_id'] = isset( $binding['donation_id'] ) ? (int) $binding['donation_id'] : 0;

		if ( $binding['donation_id'] <= 0 ) {
			return new \WP_Error( 'giftflow_checkout_extension_binding_invalid', __( 'The checkout could not be bound to a donation.', 'giftflow' ) );
		}

		if ( isset( $binding['provider_id'] ) ) {
			$binding['provider_id'] = null === $binding['provider_id'] ? null : substr( (string) $binding['provider_id'], 0, self::MAX_PROVIDER_ID_LENGTH );
		}

		// A stored list that could not be read is never bound as if it were complete.
		if ( ! empty( $extension['components_error'] ) ) {
			return new \WP_Error( 'giftflow_checkout_components_corrupt', __( 'The checkout components could not be read.', 'giftflow' ) );
		}

		$components = self::components( $extension );

		// Phase 1: every owner validates its own component. No side effects happen here, so a veto leaves nothing behind.
		foreach ( $components as $component ) {
			/**
			 * Filter whether one component may be bound to this donation.
			 *
			 * Called once per component. Owners that record durable attribution do it inside the request
			 * that creates the donation, and return a `WP_Error` to stop the checkout before the provider call.
			 *
			 * @param true|\WP_Error $result    Validation result.
			 * @param array          $component Validated component data (owner, attempt_key, amount_minor, ...).
			 * @param array          $binding   Binding facts.
			 */
			$result = apply_filters( self::FILTER_VALIDATE_BINDING, true, $component, $binding );

			if ( $result instanceof \WP_Error ) {
				return $result;
			}

			if ( true !== $result ) {
				return new \WP_Error( 'giftflow_checkout_extension_binding_invalid', __( 'The checkout extension rejected this payment.', 'giftflow' ) );
			}
		}

		// Phase 2: side effects, one component at a time, in order. A component whose owner reports
		// a failure stays pending for reconcile; the donation still proceeds because the donor has paid.
		foreach ( $components as $index => $component ) {
			/**
			 * Filter whether one component's side effects succeeded.
			 *
			 * @param true|\WP_Error $result    Result of the owner's bind work.
			 * @param array          $component Component data.
			 * @param array          $binding   Binding facts.
			 */
			$result = apply_filters( self::FILTER_BIND_COMPONENT, true, $component, $binding );

			if ( true !== $result ) {
				$components[ $index ]['state'] = 'pending';
				continue;
			}

			/**
			 * Fires when one component of an extended checkout is bound to a Core donation.
			 *
			 * @param array $component Component data.
			 * @param array $binding   Binding facts.
			 */
			do_action( self::ACTION_BOUND, $component, $binding );

			$components[ $index ]['state'] = 'bound';
		}

		self::store_states( $binding['donation_id'], $components );

		return true;
	}

	/**
	 * Write the component states to donation meta. Single-component checkouts have no list to update.
	 *
	 * @param int   $donation_id Donation post ID.
	 * @param array $components  Components with their current states.
	 * @return void
	 */
	private static function store_states( $donation_id, array $components ) {
		if ( count( $components ) < 2 || ! function_exists( 'update_post_meta' ) ) {
			return;
		}

		$encoded = wp_json_encode( self::stored_components( $components ) );

		if ( false !== $encoded ) {
			update_post_meta( (int) $donation_id, self::META_COMPONENTS, $encoded );
		}
	}

	/**
	 * Notify extension owners that the payment attempt failed.
	 *
	 * @param array  $extension  Validated extension data.
	 * @param string $reason     Machine readable reason code.
	 * @param bool   $definitive True when the provider definitively rejected the attempt.
	 * @return void
	 */
	public static function failed( array $extension, $reason, $definitive = true ) {
		if ( self::is_empty( $extension ) ) {
			return;
		}

		// Each component is reported on its own, so every owner releases what it holds.
		foreach ( self::components( $extension ) as $component ) {
			/**
			 * Fires when an extended checkout attempt failed.
			 *
			 * Called once per component. Each owner acts only on the component it owns.
			 *
			 * @param array  $component  Component data.
			 * @param string $reason     Machine readable reason code.
			 * @param bool   $definitive Whether the failure is definitive.
			 */
			do_action( self::ACTION_FAILED, $component, (string) $reason, (bool) $definitive );
		}
	}
}
