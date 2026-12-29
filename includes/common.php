<?php
/**
 * Common functions for the plugin
 *
 * @package GiftFlow
 */

use GiftFlow\Frontend\Template;
use GiftFlow\Core\Role;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Assign donor role to user
 *
 * @param int $user_id User ID.
 * @return bool True if role was assigned, false otherwise.
 */
function giftflow_assign_donor_role( $user_id ) {
	return \GiftFlow\Core\Role::get_instance()->assign_donor_role( $user_id );
}

/**
 * Remove donor role from user
 *
 * @param int $user_id User ID.
 * @return bool True if role was removed, false otherwise.
 */
function giftflow_remove_donor_role( $user_id ) {
	return \GiftFlow\Core\Role::get_instance()->remove_donor_role( $user_id );
}

/**
 * Check if user has donor role
 *
 * @param int $user_id User ID.
 * @return bool True if user has donor role, false otherwise.
 */
function giftflow_user_has_donor_role( $user_id ) {
	return \GiftFlow\Core\Role::get_instance()->user_has_donor_role( $user_id );
}

/**
 * Get the Role instance (for advanced usage)
 *
 * @return \GiftFlow\Core\Role
 */
function giftflow_get_role_manager() {
	return \GiftFlow\Core\Role::get_instance();
}

/**
 * Get allowed SVG tags.
 *
 * @return array Allowed SVG tags.
 */
function giftflow_allowed_svg_tags() {
	return apply_filters(
		'giftflow_allowed_svg_tags',
		array(
			'svg' => array(
				'class' => true,
				'viewbox' => true,
				'aria-hidden' => true,
				'role' => true,
				'xmlns' => true,
				'width' => true,
				'height' => true,
				'fill' => true,
				'focusable' => true,
				'style' => true,
				'id' => true,
				'stroke' => true,
				'stroke-width' => true,
				'stroke-linejoin' => true,
				'stroke-linecap' => true,
			),
			'path' => array(
				'd' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'stroke-linecap' => true,
				'stroke-linejoin' => true,
				'class' => true,
				'style' => true,
				'id' => true,
			),
			'g' => array(
				'class' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'id' => true,
				'style' => true,
			),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'class' => true,
				'id' => true,
				'style' => true,
			),
			'rect' => array(
				'x' => true,
				'y' => true,
				'width' => true,
				'height' => true,
				'rx' => true,
				'ry' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'class' => true,
				'id' => true,
				'style' => true,
			),
			'title' => array(
				// text content supported.
			),
			'polygon' => array(
				'points' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'class' => true,
				'id' => true,
				'style' => true,
			),
			'line' => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
				'stroke' => true,
				'stroke-width' => true,
				'class' => true,
				'id' => true,
				'style' => true,
			),
			'ellipse' => array(
				'cx' => true,
				'cy' => true,
				'rx' => true,
				'ry' => true,
				'fill' => true,
				'stroke' => true,
				'stroke-width' => true,
				'class' => true,
				'id' => true,
				'style' => true,
			),
		)
	);
}

/**
 * Get SVG icon by name.
 *
 * @param string $name Icon name.
 * @return string SVG icon.
 */
function giftflow_svg_icon( $name ) {
	$icons = require __DIR__ . '/icons.php';
	return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
}

/**
 * Get the raised amount for a campaign
 *
 * Only completed donations in the campaign currency count. A donation's currency is its
 * `_giftflow_payment_currency`, else the campaign currency (the CampaignCurrency::for_donation() rule), so legacy
 * rows without the meta still count. Donations in another currency are left out, never added or converted.
 *
 * @param int $campaign_id The campaign ID.
 * @return float The raised amount, in the campaign currency.
 */
function giftflow_get_campaign_raised_amount( $campaign_id ) {
	global $wpdb;

	$campaign_id = absint( $campaign_id );

	if ( $campaign_id <= 0 ) {
		return 0.0;
	}

	$currency = strtoupper( (string) giftflow_get_campaign_currency( $campaign_id ) );

	// One aggregate instead of a full donation scan plus one meta read per row.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$total_amount = $wpdb->get_var(
		$wpdb->prepare(
			"
			SELECT SUM(CAST(amount_pm.meta_value AS DECIMAL(14,2)))
			FROM {$wpdb->postmeta} campaign_pm
			INNER JOIN {$wpdb->posts} donation_p
				ON donation_p.ID = campaign_pm.post_id
				AND donation_p.post_type = 'donation'
				AND donation_p.post_status = 'publish'
			INNER JOIN {$wpdb->postmeta} status_pm
				ON status_pm.post_id = campaign_pm.post_id
				AND status_pm.meta_key = '_status'
				AND status_pm.meta_value = 'completed'
			INNER JOIN {$wpdb->postmeta} amount_pm
				ON amount_pm.post_id = campaign_pm.post_id
				AND amount_pm.meta_key = '_amount'
			LEFT JOIN {$wpdb->postmeta} currency_pm
				ON currency_pm.post_id = campaign_pm.post_id
				AND currency_pm.meta_key = '_giftflow_payment_currency'
			WHERE campaign_pm.meta_key = '_campaign_id'
			AND campaign_pm.meta_value = %d
			AND UPPER(COALESCE(NULLIF(TRIM(currency_pm.meta_value), ''), %s)) = %s
			",
			$campaign_id,
			$currency,
			$currency
		)
	);
	// phpcs:enable

	$total_amount = $total_amount ? (float) $total_amount : 0.0;

	/**
	 * Filter the completed-donation total for a campaign.
	 *
	 * Core sums the completed donations in the campaign currency, across
	 * environments. Extensions that must report a single environment
	 * (peer-to-peer fundraising) narrow the result here instead of changing
	 * the default.
	 *
	 * @since 1.0.0
	 *
	 * @param float $total_amount Completed donation total in major units.
	 * @param int   $campaign_id  Campaign post ID.
	 */
	return (float) apply_filters( 'giftflow_campaign_raised_amount', $total_amount, $campaign_id );
}

/**
 * Get the goal amount for a campaign.
 *
 * @param int $campaign_id The campaign ID.
 * @return string The goal amount.
 */
function giftflow_get_campaign_goal_amount( $campaign_id ) {
	return get_post_meta( $campaign_id, '_goal_amount', true );
}

/**
 * Get the percentage of raised amount compared to goal amount
 *
 * @param int $campaign_id The campaign ID.
 * @return float The percentage (0-100).
 */
function giftflow_get_campaign_progress_percentage( $campaign_id ) {
	$raised_amount = giftflow_get_campaign_raised_amount( $campaign_id );
	$goal_amount = get_post_meta( $campaign_id, '_goal_amount', true );

	if ( ! $goal_amount || floatval( $goal_amount ) <= 0 ) {
		return 0;
	}

	$percentage = ( $raised_amount / floatval( $goal_amount ) ) * 100;

	// Ensure percentage is between 0 and 100.
	return min( 100, max( 0, (int) round( $percentage ) ) );
}

/**
 * Display the campaign progress percentage
 *
 * @param int $campaign_id The campaign ID.
 * @return string HTML formatted progress percentage.
 */
function giftflow_display_campaign_progress( $campaign_id ) {
	$percentage = giftflow_get_campaign_progress_percentage( $campaign_id );
	$raised_amount = giftflow_get_campaign_raised_amount( $campaign_id );
	$goal_amount = get_post_meta( $campaign_id, '_goal_amount', true );

	$html = sprintf(
		'<div class="campaign-progress">
			<div class="progress-bar">
				<div class="progress" style="width: %s%%"></div>
			</div>
			<div class="progress-stats">
				<span class="raised">%s</span> / <span class="goal">%s</span> (%s%%)
			</div>
		</div>',
		esc_attr( $percentage ),
		esc_html( number_format( (float) $raised_amount, 2 ) ),
		esc_html( number_format( (float) $goal_amount, 2 ) ),
		esc_html( $percentage )
	);

	return $html;
}

/**
 * Get common currencies.
 *
 * @return array Common currencies.
 */
function giftflow_get_common_currency() {
	$currencies = require __DIR__ . '/currency.php';

	// apply filter to the currencies.
	$currencies = apply_filters( 'giftflow_common_currencies', $currencies );

	return $currencies;
}

/**
 * Get current currency.
 *
 * @return string Current currency.
 */
function giftflow_get_current_currency() {
	$options = get_option( 'giftflow_general_options' );
	$currency = isset( $options['currency'] ) ? $options['currency'] : 'USD';
	return $currency;
}

/**
 * Currency of a campaign: stored on the campaign when it is created (meta `_giftflow_campaign_currency`).
 *
 * @param int $campaign_id Campaign ID. Without a campaign, the Default Currency.
 * @return string Upper-case currency code.
 */
function giftflow_get_campaign_currency( $campaign_id ) {
	return \GiftFlow\Services\CampaignCurrency::get( (int) $campaign_id );
}

/**
 * Currency of a donation: its own snapshot (`_giftflow_payment_currency`), else the currency of its campaign.
 *
 * @param int $donation_id Donation ID.
 * @return string Upper-case currency code.
 */
function giftflow_get_donation_currency( $donation_id ) {
	return \GiftFlow\Services\CampaignCurrency::for_donation( (int) $donation_id );
}

/**
 * Get options by group and option.
 *
 * @param string $option Option name.
 * @param string $group Option group.
 * @param string $value_default Default value.
 * @return string Option value.
 */
function giftflow_get_options( $option, $group = 'giftflow_general_options', $value_default = '' ) {
	$options = get_option( $group );
	return isset( $options[ $option ] ) ? $options[ $option ] : $value_default;
}

/**
 * Get symbol of currency.
 *
 * @param string $currency Currency code.
 * @return string Currency symbol.
 */
function giftflow_get_currency_symbol( $currency ) {
	$currencies = giftflow_get_common_currency();
	$_currency = array_filter(
		$currencies,
		function ( $c ) use ( $currency ) {
			return $c['code'] === $currency;
		}
	);
	$_currency = array_values( $_currency );
	return $_currency[0]['symbol'] ?? '';
}

/**
 * Get name of currency.
 *
 * @param string $currency Currency code.
 * @return string Currency name.
 */
function giftflow_get_currency_name( $currency ) {
	$currencies = giftflow_get_common_currency();
	$_currency = array_filter(
		$currencies,
		function ( $c ) use ( $currency ) {
			return $c['code'] === $currency;
		}
	);
	$_currency = array_values( $_currency );
	return $_currency[0]['name'] ?? '';
}

/**
 * Render currency formatted amount
 *
 * @param float  $amount   Amount.
 * @param int    $decimals Decimals.
 * @param string $currency Currency code.
 * @param string $template Template, default: {{currency_symbol}} {{amount}}.
 * @param bool   $wrap     Whether to wrap in <span> HTML. Default true. Pass false for API/JSON contexts.
 * @return string
 */
function giftflow_render_currency_formatted_amount( $amount, $decimals = 2, $currency = null, $template = '', $wrap = true ) {
	if ( ! $currency ) {
		$currency = giftflow_get_current_currency();
	}
	$currency_symbol = giftflow_get_currency_symbol( $currency );

	// validate & convert amount to float.
	$amount = floatval( $amount );
	if ( is_nan( $amount ) ) {
		return '';
	}

	$amount = number_format( $amount, $decimals );

	// replace array map with currency symbol and amount.
	$replace = array(
		'{{currency_symbol}}' => $currency_symbol,
		'{{amount}}' => $amount,
	);

	if ( ! $template ) {
		$template = giftflow_get_currency_template();
	}

	$formatted = str_replace( array_keys( $replace ), array_values( $replace ), $template );

	if ( ! $wrap ) {
		$formatted = html_entity_decode( $formatted, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	if ( $wrap ) {
		$formatted = '<span class="giftflow-currency-formatted-amount gfw-monofont">' . $formatted . '</span>';
	}

	$formatted = apply_filters( 'giftflow_render_currency_formatted_amount', $formatted, $currency, $decimals );
	return $formatted;
}

/**
 * Get global currency symbol.
 *
 * @return string Global currency symbol.
 */
function giftflow_get_global_currency_symbol() {
	$currency = giftflow_get_current_currency();
	$currencies = giftflow_get_common_currency();
	$_currency = array_filter(
		$currencies,
		function ( $c ) use ( $currency ) {
			return $c['code'] === $currency;
		}
	);
	$_currency = array_values( $_currency );
	return $_currency[0]['symbol'] ?? '';
}

/**
 * Get currency template.
 *
 * @return string Currency template.
 */
function giftflow_get_currency_template() {
	$options = get_option( 'giftflow_general_options' );
	$currency_template = isset( $options['currency_template'] ) ? $options['currency_template'] : '{{currency_symbol}}{{amount}}';
	return $currency_template;
}

/**
 * Get currency JS format template.
 *
 * @param string|null $currency Currency code (for example a campaign currency). Defaults to the Default Currency.
 * @return string Currency JS format template.
 */
function giftflow_get_currency_js_format_template( $currency = null ) {
	$temp = giftflow_get_currency_template();
	$symbol = $currency ? giftflow_get_currency_symbol( strtoupper( (string) $currency ) ) : giftflow_get_global_currency_symbol();
	$template = str_replace( '{{currency_symbol}}', $symbol, $temp );
	$template = str_replace( '{{amount}}', '{{value}}', $template );
	return $template;
}

/**
 * Get preset donation amounts.
 *
 * @return array Preset donation amounts.
 */
function giftflow_get_preset_donation_amounts() {
	$options = get_option( 'giftflow_general_options' );
	$preset_donation_amounts = isset( $options['preset_donation_amounts'] ) ? $options['preset_donation_amounts'] : '10, 25, 35';
	return $preset_donation_amounts;
}

/**
 * Get preset donation amounts by campaign id
 *
 * @param int $campaign_id Campaign ID.
 * @return array
 */
function giftflow_get_preset_donation_amounts_by_campaign( $campaign_id ) {
	$preset_donation_amounts = get_post_meta( $campaign_id, '_preset_donation_amounts', true );

	// unserialize if exists.
	if ( is_serialized( $preset_donation_amounts ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		$preset_donation_amounts = unserialize( $preset_donation_amounts );
	}

	// Campaigns without saved presets return '' or a plain "10, 25, 35" string.
	if ( ! is_array( $preset_donation_amounts ) ) {
		$preset_donation_amounts = array();

		foreach ( explode( ',', (string) get_post_meta( $campaign_id, '_preset_donation_amounts', true ) ) as $preset_amount ) {
			$preset_amount = trim( $preset_amount );

			if ( '' !== $preset_amount ) {
				$preset_donation_amounts[] = array( 'amount' => $preset_amount );
			}
		}
	}

	return array_map(
		function ( $item ) {
			return array(
				'amount' => (float) trim( is_array( $item ) ? (string) $item['amount'] : (string) $item ),
			);
		},
		$preset_donation_amounts
	);
}

/**
 * Get campaign days left.
 *
 * @param int $campaign_id Campaign ID.
 * @return int Campaign days left.
 */
function giftflow_get_campaign_days_left( $campaign_id ) {
	$start_date = get_post_meta( $campaign_id, '_start_date', true );
	$end_date   = get_post_meta( $campaign_id, '_end_date', true );

	if ( ! $start_date ) {
		return '';
	}

	// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
	$current_date = current_time( 'timestamp' );
	$start_timestamp = strtotime( $start_date );
	$end_timestamp   = strtotime( $end_date );

	// Campaign hasn't started yet.
	if ( $start_timestamp > $current_date ) {
		return '';
	}

	// No end date set — open-ended campaign.
	if ( ! $end_date ) {
		return '';
	}

	// Campaign has ended.
	if ( $end_timestamp < $current_date ) {
		return 0;
	}

	// Calculate remaining days.
	$days_left = (int) ceil( ( $end_timestamp - $current_date ) / DAY_IN_SECONDS );

	return $days_left;
}

/**
 * Get all donations for the campaign id.
 *
 * @param int $campaign_id Campaign ID.
 * @param array $args Arguments.
 * @param int $paged Page number.
 * @return array Donations.
 */
function giftflow_get_campaign_donations( $campaign_id, $args = array(), $paged = 1 ) {
	$args = wp_parse_args(
		$args,
		array(
			'posts_per_page' => apply_filters( 'giftflow_campaign_donations_per_page', 20 ),
			'paged' => $paged,
			'orderby' => 'date',
			'order' => 'DESC',
			'post_status' => 'publish',
			'post_type' => 'donation',
		)
	);

	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();

	// Only completed donations are public; added here so every caller agrees with
	// the AJAX pagination, which already filtered on `_status`.
	$has_status_clause = false;
	foreach ( $meta_query as $clause ) {
		if ( is_array( $clause ) && isset( $clause['key'] ) && '_status' === $clause['key'] ) {
			$has_status_clause = true;
			break;
		}
	}

	$meta_query['relation'] = 'AND';
	$meta_query[]           = array(
		'key'     => '_campaign_id',
		'value'   => $campaign_id,
		'compare' => '=',
	);

	if ( ! $has_status_clause ) {
		$meta_query[] = array(
			'key'     => '_status',
			'value'   => 'completed',
			'compare' => '=',
		);
	}

	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	$args['meta_query'] = $meta_query;
	unset( $args['meta_key'], $args['meta_value'] );

	$donations = new WP_Query( $args );

	// return donation posts, total, and pagination.
	return array(
		'posts' => array_map(
			function ( $post ) {

				$is_anonymous = get_post_meta( $post->ID, '_anonymous_donation', true );
				$donor_meta = array();
				$donor_meta['id'] = get_post_meta( $post->ID, '_donor_id', true );

				// donor name.
				$donor_full_name = trim( get_post_meta( $donor_meta['id'], '_first_name', true ) . ' ' . get_post_meta( $donor_meta['id'], '_last_name', true ) );
				if ( ! $donor_full_name ) {
					$donor_full_name = get_the_title( $donor_meta['id'] );
				}

				$donor_meta['name'] = $donor_full_name;
				$donor_meta['email'] = get_post_meta( $donor_meta['id'], '_email', true );
				$donor_meta['phone'] = get_post_meta( $donor_meta['id'], '_phone', true );
				$donor_meta['address'] = get_post_meta( $donor_meta['id'], '_address', true );
				$donor_meta['city'] = get_post_meta( $donor_meta['id'], '_city', true );
				$donor_meta['state'] = get_post_meta( $donor_meta['id'], '_state', true );
				$donor_meta['postal_code'] = get_post_meta( $donor_meta['id'], '_postal_code', true );
				$donor_meta['country'] = get_post_meta( $donor_meta['id'], '_country', true );
				$donor_meta['datetime_join'] = get_the_date( 'Y-m-d H:i:s', $donor_meta['id'] );

				if ( 'yes' === $is_anonymous ) {
					$donor_meta['name'] = esc_html__( 'Anonymous 🍀', 'giftflow' );
					$donor_meta['email'] = '';
					$donor_meta['phone'] = '';
					$donor_meta['address'] = '';
					$donor_meta['city'] = '';
					$donor_meta['state'] = '';
					$donor_meta['postal_code'] = '';
					$donor_meta['country'] = '';
				}

				return array(
					'id' => $post->ID,
					'amount' => get_post_meta( $post->ID, '_amount', true ),
					'amount_formatted' => giftflow_render_currency_formatted_amount( get_post_meta( $post->ID, '_amount', true ), 2, giftflow_get_donation_currency( $post->ID ) ),
					'payment_method' => get_post_meta( $post->ID, '_payment_method', true ),
					'status' => get_post_meta( $post->ID, '_status', true ),
					'transaction_id' => get_post_meta( $post->ID, '_transaction_id', true ),
					'donor_id' => get_post_meta( $post->ID, '_donor_id', true ),
					'donor_meta' => $donor_meta,
					'campaign_id' => get_post_meta( $post->ID, '_campaign_id', true ),
					'message' => get_post_meta( $post->ID, '_donor_message', true ),
					// anonymous.
					'is_anonymous' => get_post_meta( $post->ID, '_anonymous_donation', true ),
					'date' => get_the_date( '', $post->ID ),
					'date_gmt' => get_gmt_from_date( get_the_date( 'Y-m-d H:i:s', $post->ID ) ),
				);
			},
			$donations->posts
		),
		'total' => $donations->found_posts,
		'pagination' => $donations->max_num_pages,
	);
}

/**
 * Donation form thank you template
 *
 * @param array $args Template arguments.
 * @return void
 */
function giftflow_donation_form_thank_you_section_html( $args = array() ) {
	// load template thank you.
	$template = new Template();
	$template->load_template( 'donation-form-thank-you.php', $args );
}

/**
 * Donation form error section
 *
 * @return void
 */
function giftflow_donation_form_error_section_html() {
	// load template error.
	$template = new Template();
	$template->load_template( 'donation-form-error.php' );
}

/**
 * Render HTML attributes from array.
 *
 * @param array $attributes Associative array of attribute => value. Use true for boolean attributes.
 * @return string HTML attributes string.
 */
function giftflow_render_attributes( $attributes ) {
	$parts = array();
	foreach ( (array) $attributes as $key => $value ) {
		if ( false === $value || null === $value || '' === $value ) {
			continue;
		}
		if ( true === $value ) {
			$parts[] = esc_attr( $key );
		} else {
			$parts[] = esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
	}
	return implode( ' ', $parts );
}

/**
 * Load template
 *
 * @param string $template_name Template name.
 * @param array $args Template arguments.
 * @return void
 */
function giftflow_load_template( $template_name, $args = array() ) {
	$template = new Template();
	$template->load_template( $template_name, $args );
}

/**
 * Get donation data by donation id
 *
 * @param int $donation_id Donation ID.
 * @return object Donation data.
 */
function giftflow_get_donation_data_by_id( $donation_id ) {
	$donation_data = get_post( $donation_id );

	if ( ! $donation_data ) {
		return false;
	}

	$donation_data->donation_edit_url = get_edit_post_link( $donation_id );
	$campaign_id = get_post_meta( $donation_id, '_campaign_id', true );
	$donation_data->campaign_name = $campaign_id ? get_the_title( $campaign_id ) : esc_html__( '???', 'giftflow' );
	$donation_data->campaign_url = $campaign_id ? get_the_permalink( $campaign_id ) : '#';

	$donor_id = get_post_meta( $donation_id, '_donor_id', true );
	// donor_name = first name + last name.
	$donation_data->donor_name = $donor_id ? trim( get_post_meta( $donor_id, '_first_name', true ) . ' ' . get_post_meta( $donor_id, '_last_name', true ) ) : esc_html__( '???', 'giftflow' );
	$donation_data->donor_email = $donor_id ? get_post_meta( $donor_id, '_email', true ) : '';

	// message.
	$donation_data->message = get_post_meta( $donation_id, '_donor_message', true );
	// anonymous.
	$donation_data->anonymous = get_post_meta( $donation_id, '_anonymous_donation', true );

	$donation_data->amount = get_post_meta( $donation_id, '_amount', true );
	$donation_data->currency           = giftflow_get_donation_currency( $donation_id );
	$donation_data->__amount_formatted = giftflow_render_currency_formatted_amount( $donation_data->amount, 2, $donation_data->currency );

	$donation_data->status = get_post_meta( $donation_id, '_status', true );
	$donation_data->payment_method = get_post_meta( $donation_id, '_payment_method', true );
	$payment_methods_options = giftflow_get_payment_methods_options();
	$donation_data->payment_method_label = $payment_methods_options[ $donation_data->payment_method ] ?? $donation_data->payment_method;

	// donation type.
	$donation_data->donation_type = get_post_meta( $donation_id, '_donation_type', true );

	$donation_data->__date = get_the_date( '', $donation_id );
	$donation_data->__date_gmt = get_gmt_from_date( get_the_date( 'Y-m-d H:i:s', $donation_id ) );

	return $donation_data;
}

/**
 * Get campaigns page
 *
 * @return string Campaigns page.
 */
function giftflow_get_campaigns_page() {
	$options = get_option( 'giftflow_general_options' );
	$campaigns_page = isset( $options['campaigns_page'] ) ? $options['campaigns_page'] : '';

	// if empty please search by path 'campaigns'.
	if ( ! $campaigns_page ) {
		$campaigns_page = get_page_by_path( 'campaigns' );
		// Validate that $campaigns_page is a valid WP_Post object before accessing its ID.
		if ( $campaigns_page && is_a( $campaigns_page, 'WP_Post' ) ) {
			$campaigns_page = $campaigns_page->ID;
		} else {
			$campaigns_page = '';
		}
	}

	return $campaigns_page;
}

/**
 * Get donor account page
 *
 * @return string Donor account page.
 */
function giftflow_get_donor_account_page() {
	$options = get_option( 'giftflow_general_options' );
	$donor_account_page = isset( $options['donor_account_page'] ) ? $options['donor_account_page'] : '';

	// if empty please search by path 'donor-account'.
	if ( ! $donor_account_page ) {
		$donor_account_page = get_page_by_path( 'donor-account' );
		// Validate that $donor_account_page is a valid WP_Post object before accessing its ID.
		if ( $donor_account_page && is_a( $donor_account_page, 'WP_Post' ) ) {
			$donor_account_page = $donor_account_page->ID;
		} else {
			$donor_account_page = '';
		}
	}

	return $donor_account_page;
}

/**
 * Get thank donor page
 *
 * @return string Thank donor page.
 */
function giftflow_get_thank_donor_page() {
	$options = get_option( 'giftflow_general_options' );
	$thank_donor_page = isset( $options['thank_donor_page'] ) ? $options['thank_donor_page'] : '';

	// if empty please search by path 'thank-donor'.
	if ( ! $thank_donor_page ) {
		$thank_donor_page = get_page_by_path( 'thank-donor' );
		// Validate that $thank_donor_page is a valid WP_Post object before accessing its ID.
		if ( $thank_donor_page && is_a( $thank_donor_page, 'WP_Post' ) ) {
			$thank_donor_page = $thank_donor_page->ID;
		} else {
			$thank_donor_page = '';
		}
	}

	return $thank_donor_page;
}

/**
 * Auto create user on donation
 *
 * @param int $donation_id Donation ID.
 * @param mixed $payment_result Payment result.
 * @return void
 */
function giftflow_auto_create_user_on_donation( $donation_id, $payment_result = null ) {
	// get donor id.
	$donor_id = get_post_meta( $donation_id, '_donor_id', true );

	// get donor data.
	$donor_data = giftflow_get_donor_data_by_id( $donor_id );

	// A missing donor or an unusable address must not create an account: there
	// would be nobody to sign in as and nowhere to deliver the welcome mail.
	if ( ! is_object( $donor_data ) || ! is_string( $donor_data->email ) || ! is_email( $donor_data->email ) ) {
		return;
	}

	// check if user exists by email.
	$user = get_user_by( 'email', $donor_data->email );

	if ( $user ) {
		return;
	}

	// create new user with wp_insert_user and role giftflow_donor to avoid default role risks.
	$password = wp_generate_password();
	$user_id = wp_insert_user(
		array(
			'user_login'   => $donor_data->email,
			'user_pass'    => $password,
			'user_email'   => $donor_data->email,
			'first_name'   => $donor_data->first_name,
			'last_name'    => $donor_data->last_name,
			'role'         => 'giftflow_donor',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		return;
	}

	// add hook after create new user.
	do_action( 'giftflow_new_user_on_first_time_donation', $user_id, $payment_result );

	// get donor account url.
	$donor_account_url = get_permalink( giftflow_get_donor_account_page() );

	// load content mail template.
	ob_start();
	$new_user_email_data = array(
		'name' => trim( $donor_data->first_name . ' ' . $donor_data->last_name ),
		'username' => $donor_data->email,
		// Never email the generated credential; the donor sets a password via reset.
		'password' => '',
		'reset_url' => wp_lostpassword_url( $donor_account_url ),
		'login_url' => $donor_account_url,
	);

	// filter the data passed to the new user email template.
	$new_user_email_data = apply_filters(
		'giftflow_new_user_email_data',
		$new_user_email_data,
		$donor_data,
		$user_id,
		$donor_id
	);

	giftflow_load_template( 'email/new-user.php', $new_user_email_data );
	$content = ob_get_clean();

	// send mail to new user.
	giftflow_send_mail_template(
		array(
			'to' => $donor_data->email,
			// translators: %s: Site name for new donor welcome email subject.
			'subject' => sprintf( esc_html__( 'Welcome to %s', 'giftflow' ), get_bloginfo( 'name' ) ),
			'header' => esc_html__( '🍀 Your donor account has been created.', 'giftflow' ),
			'content' => $content,
		)
	);
}

/**
 * Get donor data by id.
 *
 * @param int $donor_id Donor ID.
 * @return object|null
 */
function giftflow_get_donor_data_by_id( $donor_id = 0 ) {
	$donor_id = absint( $donor_id );

	// get_post( 0 ) falls back to the global $post; never resolve a donor from it.
	if ( $donor_id <= 0 ) {
		return null;
	}

	$donor_data = get_post( $donor_id );

	if ( ! $donor_data || is_wp_error( $donor_data ) || 'donor' !== $donor_data->post_type ) {
		return null;
	}

	// get meta fields.
	$donor_data->email = get_post_meta( $donor_id, '_email', true );
	$donor_data->first_name = get_post_meta( $donor_id, '_first_name', true );
	$donor_data->last_name = get_post_meta( $donor_id, '_last_name', true );
	$donor_data->phone = get_post_meta( $donor_id, '_phone', true );
	$donor_data->address = get_post_meta( $donor_id, '_address', true );
	$donor_data->city = get_post_meta( $donor_id, '_city', true );
	$donor_data->state = get_post_meta( $donor_id, '_state', true );
	$donor_data->postal_code = get_post_meta( $donor_id, '_postal_code', true );
	$donor_data->country = get_post_meta( $donor_id, '_country', true );
	$donor_data->bio     = get_post_meta( $donor_id, '_bio', true );
	$donor_data->avatar_id = (int) get_post_meta( $donor_id, '_avatar_id', true );

	$donor_data->socials = array(
		'facebook'  => get_post_meta( $donor_id, '_social_facebook', true ),
		'x'         => get_post_meta( $donor_id, '_social_x', true ),
		'threads'   => get_post_meta( $donor_id, '_social_threads', true ),
		'linkedin'  => get_post_meta( $donor_id, '_social_linkedin', true ),
		'instagram' => get_post_meta( $donor_id, '_social_instagram', true ),
		'website'   => get_post_meta( $donor_id, '_social_website', true ),
	);

	return $donor_data;
}

/**
 * Get donor by email.
 *
 * @param string $email Email.
 * @return object|null
 */
function giftflow_get_donor_by_email( $email = '' ) {
	if ( empty( $email ) ) {
		return null;
	}

	// query donor by email.
	$donors = get_posts(
		array(
			'post_type' => 'donor',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_key' => '_email',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value' => $email,
			'posts_per_page' => 1,
		)
	);

	if ( empty( $donors ) ) {
		return null;
	}

	if ( ! empty( $donors ) ) {
		$donor = array();
		$donor['id'] = $donors[0]->ID;
		$donor['email'] = get_post_meta( $donor['id'], '_email', true );
		$donor['first_name'] = get_post_meta( $donor['id'], '_first_name', true );
		$donor['last_name'] = get_post_meta( $donor['id'], '_last_name', true );
		$donor['full_name'] = $donor['first_name'] . ' ' . $donor['last_name'];
		$donor['phone'] = get_post_meta( $donor['id'], '_phone', true );
		$donor['address'] = get_post_meta( $donor['id'], '_address', true );
		$donor['city'] = get_post_meta( $donor['id'], '_city', true );
		$donor['state'] = get_post_meta( $donor['id'], '_state', true );
		$donor['postal_code'] = get_post_meta( $donor['id'], '_postal_code', true );
		$donor['country'] = get_post_meta( $donor['id'], '_country', true );
		return $donor;
	}

	return null;
}

/**
 * Query donations by donor id, use wp_query
 *
 * @param string|int $donor_id Donor ID.
 * @param int        $page Page number.
 * @param int        $per_page Per page.
 * @param array      $filters Optional. Filter by date/status/payment: date_from (Y-m-d), date_to (Y-m-d), status, payment_method.
 * @return WP_Query Donations.
 */
function giftflow_query_donation_by_donor_id( $donor_id, $page = 1, $per_page = 20, $filters = array() ) {
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	$meta_query = array(
		'relation' => 'AND',
		array(
			'key'   => '_donor_id',
			'value' => $donor_id,
		),
		// _is_subscription_parent = 1
		array(
			'relation' => 'OR',
			array(
				'key'   => '_donation_type',
				'value' => 'one-time',
				'compare' => '=',
			),
			array(
				'key'   => '_is_subscription_parent',
				'value' => 1,
			),
		),
	);

	if ( ! empty( $filters['status'] ) ) {
		$meta_query[] = array(
			'key'   => '_status',
			'value' => sanitize_text_field( $filters['status'] ),
		);
	}
	if ( ! empty( $filters['payment_method'] ) ) {
		$meta_query[] = array(
			'key'   => '_payment_method',
			'value' => sanitize_text_field( $filters['payment_method'] ),
		);
	}

	$date_query = array();
	if ( ! empty( $filters['date_from'] ) || ! empty( $filters['date_to'] ) ) {
		$clause = array( 'inclusive' => true );
		if ( ! empty( $filters['date_from'] ) ) {
			$clause['after'] = sanitize_text_field( $filters['date_from'] ) . ' 00:00:00';
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$clause['before'] = sanitize_text_field( $filters['date_to'] ) . ' 23:59:59';
		}
		$date_query[] = $clause;
	}

	$query_args = array(
		'post_type'      => 'donation',
		'posts_per_page' => $per_page,
		'paged'          => $page,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'post_status'    => 'publish',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => $meta_query,
	);

	if ( ! empty( $date_query ) ) {
		$query_args['date_query'] = $date_query;
	}

	$donations = new WP_Query( $query_args );

	return $donations;
}

/**
 * Get all donations by parent donation id, with optional extra filtering.
 *
 * @param int   $parent_donation_id Parent Donation ID.
 * @param array $filters Optional. Additional meta filters (key => value).
 * @return array Array of WP_Post objects.
 */
function giftflow_get_donations_by_parent_id( $parent_donation_id, $filters = array() ) {
	$meta_query = array(
		array(
			'key'   => '_parent_donation_id',
			'value' => $parent_donation_id,
		),
	);

	// Support for optional meta filters (key => value).
	if ( ! empty( $filters ) && is_array( $filters ) ) {
		foreach ( $filters as $meta_key => $meta_value ) {
			if ( $meta_key && '' !== $meta_value ) {
				$meta_query[] = array(
					'key'   => $meta_key,
					'value' => sanitize_text_field( $meta_value ),
				);
			}
		}
	}

	$args = array(
		'post_type'      => 'donation',
		'posts_per_page' => -1, // Get all.
		'post_status'    => 'publish',
		'orderby'        => 'date',
		'order'          => 'DESC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		'meta_query'     => $meta_query,
	);

	return get_posts( $args );
}


/**
 * Get donor id by email. Creates a new donor if none exists.
 *
 * @param string $email Email.
 * @return int Donor ID, or 0 if invalid email or creation failed.
 */
function giftflow_get_donor_id_by_email( $email ) {
	$email = sanitize_email( $email );
	if ( ! is_email( $email ) ) {
		return 0;
	}

	$donors = get_posts(
		array(
			'post_type'      => 'donor',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_key'       => '_email',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value'     => $email,
			'posts_per_page' => 1,
			// any status.
			'post_status'    => 'any',
		)
	);

	if ( ! empty( $donors ) ) {

		// validate donor status.
		if ( 'publish' !== $donors[0]->post_status ) {
			return 0;
		}

		return (int) $donors[0]->ID;
	}

	// Create new donor.
	$donor_id = wp_insert_post(
		array(
			'post_title'  => $email,
			'post_type'   => 'donor',
			'post_status' => 'publish',
		)
	);

	if ( is_wp_error( $donor_id ) || ! $donor_id ) {
		return 0;
	}

	update_post_meta( $donor_id, '_email', $email );

	/**
	 * Fires after a donor is created by email lookup.
	 *
	 * @param int $donor_id Donor ID.
	 */
	do_action( 'giftflow_donor_added', $donor_id, array() );

	return (int) $donor_id;
}

/**
 * Get donations by user id.
 *
 * @param int   $user_id User ID.
 * @param int   $page Page number.
 * @param int   $per_page Per page.
 * @param array $filters Optional. Same as giftflow_query_donation_by_donor_id $filters.
 * @return WP_Query Donations.
 */
function giftflow_get_donations_by_user( $user_id, $page = 1, $per_page = 20, $filters = array() ) {
	$user_data = get_user_by( 'id', $user_id );
	if ( ! $user_data ) {
		return new WP_Query(
			array(
				'post_type' => 'donation',
				'posts_per_page' => $per_page,
				'post__in' => array( 0 ),
			)
		);
	}
	$donor_id  = giftflow_get_donor_id_by_email( $user_data->user_email );
	$donations = giftflow_query_donation_by_donor_id( $donor_id, $page, $per_page, $filters );
	return $donations;
}

/**
 * Process bar of campaign donations.
 *
 * @param int $campaign_id Campaign ID.
 * @return void
 */
function giftflow_process_bar_of_campaign_donations( $campaign_id ) {
	$progress_percentage = giftflow_get_campaign_progress_percentage( $campaign_id );

	?>
	<div class="giftflow-campaign-progress-bar" title="<?php echo esc_attr( $progress_percentage ); ?>%" style="max-wdith: 100%; margin: 0 0 .5em;"> 
		<div class="progress-bar" style="height: 3px; background-color: #f1f5f9; overflow: hidden; width: 100%; border-radius: 1px;">
			<div class="progress" style="width: <?php echo esc_attr( $progress_percentage ); ?>%; height: 100%; background: linear-gradient(90deg, #22c55e, #4ade80);"></div>
		</div>
	</div>
	<?php
}

/**
 * Get donor user information.
 *
 * @param int $user_id User ID.
 * @return array Donor user information.
 */
function giftflow_get_donor_user_information( $user_id ) {
	// get user data.
	$user_data = get_user_by( 'id', $user_id );

	if ( ! $user_data ) {
		return array(
			'user_id'     => 0,
			'first_name'  => '',
			'last_name'   => '',
			'email'       => '',
			'donor_id'    => 0,
			'phone'       => '',
			'address'     => '',
			'city'        => '',
			'state'       => '',
			'postal_code' => '',
			'country'     => '',
			'bio'         => '',
			'socials'     => array(),
			'avatar_id'   => 0,
			'avatar_url'  => '',
			'has_custom_avatar' => false,
		);
	}

	// giftflow_get_donor_id_by_email.
	$donor_id = giftflow_get_donor_id_by_email( $user_data->user_email );

	// get donor data.
	$donor_data = giftflow_get_donor_data_by_id( $donor_id );

	$donor_information = array(
		// wp user.
		'user_id' => $user_data->ID,
		'first_name' => $user_data->first_name,
		'last_name' => $user_data->last_name,
		'email' => $user_data->user_email,

		// donor.
		'donor_id' => $donor_id,
		'phone' => $donor_data ? $donor_data->phone : '',
		'address' => $donor_data ? $donor_data->address : '',
		'city' => $donor_data ? $donor_data->city : '',
		'state' => $donor_data ? $donor_data->state : '',
		'postal_code' => $donor_data ? $donor_data->postal_code : '',
		'country' => $donor_data ? $donor_data->country : '',
		'bio' => $donor_data ? (string) $donor_data->bio : '',
		'socials' => $donor_data && is_array( $donor_data->socials ) ? $donor_data->socials : array(),
		'avatar_id' => $donor_data ? (int) $donor_data->avatar_id : 0,
		'avatar_url' => get_avatar_url( $user_data->user_email, array( 'size' => 96 ) ),
		'has_custom_avatar' => $donor_data ? $donor_data->avatar_id > 0 : false,
	);

	return $donor_information;
}

/**
 * Resolve the custom avatar attachment ID for an email address.
 *
 * The user meta is authoritative when a WP user exists; donor meta covers
 * donors without an account.
 *
 * @param string $email Email address.
 * @return int Attachment ID, 0 when no custom avatar is set.
 */
function giftflow_get_donor_avatar_id( $email ) {
	$email = sanitize_email( $email );

	if ( ! is_email( $email ) ) {
		return 0;
	}

	$user = get_user_by( 'email', $email );

	if ( $user ) {
		$avatar_id = (int) get_user_meta( $user->ID, 'giftflow_avatar_id', true );

		if ( $avatar_id > 0 ) {
			return $avatar_id;
		}
	}

	$donor_id = giftflow_get_donor_id_by_email( $email );

	return $donor_id ? (int) get_post_meta( $donor_id, '_avatar_id', true ) : 0;
}

/**
 * Use the donor's uploaded avatar instead of Gravatar when one exists.
 *
 * @param array             $args        Avatar arguments.
 * @param mixed             $id_or_email User, post, comment, id or email.
 * @return array
 */
function giftflow_filter_donor_avatar_data( $args, $id_or_email ) {
	if ( ! empty( $args['force_default'] ) ) {
		return $args;
	}

	$email = '';

	if ( is_numeric( $id_or_email ) ) {
		$user  = get_userdata( (int) $id_or_email );
		$email = $user ? $user->user_email : '';
	} elseif ( $id_or_email instanceof WP_User ) {
		$email = $id_or_email->user_email;
	} elseif ( $id_or_email instanceof WP_Post ) {
		$email = (string) get_post_meta( $id_or_email->ID, '_email', true );

		if ( '' === $email ) {
			$email = (string) get_the_author_meta( 'user_email', $id_or_email->post_author );
		}
	} elseif ( $id_or_email instanceof WP_Comment ) {
		$email = (string) $id_or_email->comment_author_email;
	} elseif ( is_string( $id_or_email ) ) {
		$email = $id_or_email;
	}

	if ( ! is_email( $email ) ) {
		return $args;
	}

	$avatar_id = giftflow_get_donor_avatar_id( $email );

	if ( $avatar_id <= 0 ) {
		return $args;
	}

	$size = isset( $args['size'] ) ? (int) $args['size'] : 96;
	$url  = wp_get_attachment_image_url( $avatar_id, array( max( 1, $size ), max( 1, $size ) ) );

	if ( ! $url ) {
		return $args;
	}

	$args['url']          = $url;
	$args['found_avatar'] = true;

	return $args;
}
add_filter( 'pre_get_avatar_data', 'giftflow_filter_donor_avatar_data', 10, 2 );

/**
 * Get payment methods options
 *
 * @return array
 */
function giftflow_get_payment_methods_options() {
	/**
	 * Get registered gateways.
	 */
	$gateways = \GiftFlow\Gateways\Gateway_Base::get_registered_gateways();
	$options = array();

	foreach ( $gateways as $gateway ) {
		$options[ $gateway->get_id() ] = $gateway->get_title();
	}

	/**
	 * Allow developers to customize the payment methods options.
	 */
	return apply_filters( 'giftflow_payment_methods_options', $options );
}

/**
 * Get donation status options for filters/selects.
 *
 * @return array Status key => label.
 */
function giftflow_get_donation_status_options() {
	$options = array(
		'pending'   => __( 'Pending', 'giftflow' ),
		'completed' => __( 'Completed', 'giftflow' ),
		'failed'    => __( 'Failed', 'giftflow' ),
		'refunded'  => __( 'Refunded', 'giftflow' ),
		'cancelled' => __( 'Cancelled', 'giftflow' ),
	);
	return apply_filters( 'giftflow_donation_status_options', $options );
}

/**
 * Add recaptcha field to donation form
 */
function giftflow_donation_form_add_recaptcha_field() {
	?>
	<input type="hidden" name="recaptcha_token" id="recaptcha_token" />
	<?php
}

/**
 * Read the Google reCAPTCHA configuration.
 *
 * The integration only works when it is enabled and both keys are present; a
 * half-configured setup must neither block donations nor silently skip the check.
 *
 * @return array{enabled:bool,site_key:string,secret_key:string,configured:bool}
 */
function giftflow_get_recaptcha_config() {
	$api_options = get_option( 'giftflow_options_with_api_keys_options' );
	$settings    = isset( $api_options['google_recaptcha'] ) && is_array( $api_options['google_recaptcha'] ) ? $api_options['google_recaptcha'] : array();

	$enabled    = isset( $settings['google_recaptcha_enabled'] ) && '1' === (string) $settings['google_recaptcha_enabled'];
	$site_key   = isset( $settings['google_recaptcha_site_key'] ) ? trim( (string) $settings['google_recaptcha_site_key'] ) : '';
	$secret_key = isset( $settings['google_recaptcha_secret_key'] ) ? trim( (string) $settings['google_recaptcha_secret_key'] ) : '';

	return array(
		'enabled'    => $enabled,
		'site_key'   => $site_key,
		'secret_key' => $secret_key,
		'configured' => $enabled && '' !== $site_key && '' !== $secret_key,
	);
}

/**
 * Warn admins about an enabled but incomplete reCAPTCHA configuration.
 *
 * @return void
 */
function giftflow_recaptcha_configuration_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$recaptcha = giftflow_get_recaptcha_config();

	if ( ! $recaptcha['enabled'] || $recaptcha['configured'] ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	esc_html_e( 'GiftFlow reCAPTCHA is enabled but incomplete: both the site key and the secret key are required. Verification stays disabled until both are filled in.', 'giftflow' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'giftflow_recaptcha_configuration_notice' );
add_action( 'admin_notices', array( \GiftFlow\Gateways\Gateway_API::class, 'admin_notices' ) );

/**
 * Enqueue custom scripts for donation form
 *
 * @return void
 */
function giftflow_donation_form_enqueue_custom_scripts() {
	$recaptcha = giftflow_get_recaptcha_config();

	if ( ! $recaptcha['configured'] ) {
		return;
	}

	// enqueue google recaptcha script.
	wp_enqueue_script( 'giftflow-google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . $recaptcha['site_key'], array(), '1.0.0', true );

	// enqueue grecaptcha script.
	wp_enqueue_script( 'giftflow-grecaptcha', GIFTFLOW_PLUGIN_URL . 'assets/js/grecaptcha.bundle.js', array( 'giftflow-google-recaptcha', 'giftflow-donation-forms' ), GIFTFLOW_VERSION, true );

	// localize script.
	wp_localize_script(
		'giftflow-grecaptcha',
		'giftflowGoogleRecaptcha',
		array(
			'site_key' => $recaptcha['site_key'],
		)
	);
}

/**
 * Validate recaptcha
 *
 * @param array $fields Fields.
 * @return void
 */
function giftflow_donation_form_validate_recaptcha( $fields ) {
	$recaptcha = giftflow_get_recaptcha_config();

	// Incomplete configuration (one key missing) is treated as disabled: the
	// client never receives a token in that state, so requiring one would block
	// every donation.
	if ( ! $recaptcha['configured'] ) {
		return;
	}

	$recaptcha_token = isset( $fields['recaptcha_token'] ) ? $fields['recaptcha_token'] : '';

	if ( empty( $recaptcha_token ) ) {
		wp_send_json_error( array( 'message' => __( 'Internal error: reCAPTCHA Token is empty. Please try again!', 'giftflow' ) ) );
	}

	// verify recaptcha token.
	$response = wp_remote_post(
		'https://www.google.com/recaptcha/api/siteverify',
		array(
			'body' => array(
				'secret' => $recaptcha['secret_key'],
				'response' => $recaptcha_token,
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		// Fail open on transport errors: losing a donation because Google is
		// unreachable is worse than letting one unverified request through.
		do_action( 'giftflow_recaptcha_verification_error', $response );
		return;
	}

	// decode response body.
	$result = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $result ) || ! isset( $result['success'] ) ) {
		do_action( 'giftflow_recaptcha_verification_error', $result );
		return;
	}

	// v3 responses carry a score; v2 responses do not, so a missing score passes.
	$score = isset( $result['score'] ) ? (float) $result['score'] : 1.0;

	// if success and score is greater than 0.5, return true.
	if ( empty( $result['success'] ) || $score < 0.5 ) {
		wp_send_json_error( array( 'message' => __( 'Internal error: reCAPTCHA verification failed. Please try again!', 'giftflow' ) ) );
	}
}

/**
 * Prepare campaign status bar data
 *
 * @param int $post_id Campaign post ID.
 * @return array Campaign status bar template data.
 */
function giftflow_prepare_campaign_status_bar_data( $post_id ) {
	$post_id = intval( $post_id );

	// Prepare template data with defaults to prevent undefined key warnings.
	$template_data = array(
		'post_id'                => $post_id,
		'goal_amount'            => 0,
		'raised_amount'          => 0,
		'progress_percentage'    => 0,
		'days_left'              => '',
		'donation_count'         => 0,
		'raised_amount_formatted' => '',
		'goal_amount_formatted'  => '',
	);

	// If post_id is valid, get campaign data.
	if ( ! empty( $post_id ) ) {
		$goal_amount = get_post_meta( $post_id, '_goal_amount', true );
		$raised_amount = giftflow_get_campaign_raised_amount( $post_id );
		$progress_percentage = giftflow_get_campaign_progress_percentage( $post_id );
		$days_left = giftflow_get_campaign_days_left( $post_id );

		$template_data['goal_amount']         = $goal_amount;
		$template_data['raised_amount']       = $raised_amount;
		$template_data['progress_percentage'] = $progress_percentage;

		// Get unique donor count (not donation count).
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$donor_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT donor_pm.meta_value)
				FROM {$wpdb->postmeta} campaign_pm
				INNER JOIN {$wpdb->postmeta} status_pm ON campaign_pm.post_id = status_pm.post_id
					AND status_pm.meta_key = '_status'
					AND status_pm.meta_value = 'completed'
				INNER JOIN {$wpdb->postmeta} donor_pm ON campaign_pm.post_id = donor_pm.post_id
					AND donor_pm.meta_key = '_donor_id'
					AND donor_pm.meta_value != ''
				WHERE campaign_pm.meta_key = '_campaign_id'
				AND campaign_pm.meta_value = %d",
				$post_id
			)
		);
		// phpcs:enable
		$template_data['donation_count'] = $donor_count;
		$campaign_currency = giftflow_get_campaign_currency( $post_id );
		$template_data['raised_amount_formatted'] = giftflow_render_currency_formatted_amount( $raised_amount, 2, $campaign_currency, '', false );
		$template_data['goal_amount_formatted'] = giftflow_render_currency_formatted_amount( $goal_amount, 2, $campaign_currency, '', false );
	}

	/**
	 * Filter campaign status bar template data.
	 *
	 * @since 1.0.0
	 *
	 * @param array $template_data Template data array.
	 * @param int   $post_id Campaign post ID.
	 */
	return apply_filters( 'giftflow_campaign_status_bar_data', $template_data, $post_id );
}

/**
 * Sanitize array data recursively
 *
 * @param array $data Data to sanitize.
 * @param array $textarea_keys Keys that keep newlines (sanitize_textarea_field).
 * @return array Sanitized data.
 */
function giftflow_sanitize_array( array $data, array $textarea_keys = array() ) {
	$sanitized = array();

	foreach ( $data as $key => $value ) {
		// Sanitize key.
		$clean_key = sanitize_key( $key );

		if ( is_array( $value ) ) {
			$sanitized[ $clean_key ] = giftflow_sanitize_array( $value, $textarea_keys );
		} elseif ( is_bool( $value ) ) {
			$sanitized[ $clean_key ] = (bool) $value;
		} elseif ( is_int( $value ) ) {
			// Preserve the sign: absint(-10) would turn an invalid amount into a
			// valid positive one.
			$sanitized[ $clean_key ] = (int) $value;
		} elseif ( is_float( $value ) ) {
			$sanitized[ $clean_key ] = (float) $value;
		} else {
			// Textarea keys keep their newlines; everything else is single-line.
			$sanitized[ $clean_key ] = in_array( $clean_key, $textarea_keys, true )
				? sanitize_textarea_field( $value )
				: sanitize_text_field( $value );
		}
	}

	return $sanitized;
}

/**
 * My donations table filter form
 *
 * @param object $current_user Current user.
 * @param object $donations Donations.
 * @param int $page Page number.
 * @return void
 */
function giftflow_my_donations_filter_form( $current_user, $donations, $page ) {
	// load template donations-filter-form.php.
	giftflow_load_template(
		'block/donations-filter-form.php',
		array(
			'current_user' => $current_user,
			'donations' => $donations,
			'page' => $page,
		)
	);
}

/**
 * Render a human-friendly "time ago" string from a datetime string.
 *
 * @param string $datetime The datetime string to render.
 * @return string The human-friendly "time ago" string.
 */
function giftflow_render_time_ago( $datetime ) {
	$timestamp = strtotime( $datetime );

	if ( ! $timestamp ) {
		return __( 'Invalid datetime', 'giftflow' );
	}

	$now  = time();
	$diff = $now - $timestamp;

	if ( $diff < 0 ) {
		return __( 'Invalid datetime', 'giftflow' );
	}

	// If more than 3 days, show date format normally.
	if ( $diff > 3 * DAY_IN_SECONDS ) {
		return $datetime;
	}

	if ( $diff < 10 ) {
		return __( 'just now', 'giftflow' );
	}

	$units = array(
		'day'    => DAY_IN_SECONDS,
		'hour'   => HOUR_IN_SECONDS,
		'minute' => MINUTE_IN_SECONDS,
		'second' => 1,
	);

	foreach ( $units as $label => $seconds ) {
		$value = floor( $diff / $seconds );
		if ( $value >= 1 ) {
			return sprintf(
				/* translators: %1$s: number, %2$s: time unit */
				__( '%1$s %2$s ago', 'giftflow' ),
				$value,
				$value > 1 ? $label . __( 's', 'giftflow' ) : $label
			);
		}
	}

	return __( 'just now', 'giftflow' );
}

/**
 * Render current user info as a template tag (avatar, name, email).
 *
 * @return string HTML markup with avatar, name, and email of the current user, or empty string if not logged in.
 */
function giftflow_render_current_user_info() {
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$current_user = wp_get_current_user();
	$avatar       = get_avatar( $current_user->ID, 48 );
	$name         = trim( $current_user->first_name . ' ' . $current_user->last_name );
	if ( empty( $name ) || ' ' === $name ) {
		$name = $current_user->display_name;
	}
	$email = $current_user->user_email;

	// Attempt to get donor my account url.
	$my_account_url = giftflow_donor_account_page_url( 'my-account' );
	?>
	<div class="giftflow-user-info">
		<span class="giftflow-user-avatar"><?php echo wp_kses_post( $avatar ); ?></span>
		<div>
			<span class="giftflow-user-name"><?php echo esc_html( $name ); ?></span>
			<span class="giftflow-user-email">&lt;<?php echo esc_html( $email ); ?>&gt;</span>
		</div>
		<?php if ( $my_account_url ) : ?>
			<a href="<?php echo esc_url( $my_account_url ); ?>" class="giftflow-my-donor-profile-link">
				<?php echo wp_kses( giftflow_svg_icon( 'user' ), giftflow_allowed_svg_tags() ); ?>
				<?php esc_html_e( 'My Donor Profile', 'giftflow' ); ?>
			</a>
		<?php endif; ?>
		</div>
	<?php
}

/**
 * Labels for the recurring status of a parent donation (`_recurring_status`).
 *
 * @return array<string,string> Status value => translated label.
 */
function giftflow_get_recurring_status_labels() {
	$labels = array(
		'pending'   => __( 'Pending', 'giftflow' ),
		'active'    => __( 'Active', 'giftflow' ),
		'past_due'  => __( 'Past due', 'giftflow' ),
		'unpaid'    => __( 'Unpaid', 'giftflow' ),
		'suspended' => __( 'Suspended', 'giftflow' ),
		'cancelled' => __( 'Cancelled', 'giftflow' ),
		'expired'   => __( 'Expired', 'giftflow' ),
		'completed' => __( 'Completed', 'giftflow' ),
	);

	/**
	 * Filters the recurring status labels. Add-ons can add or replace labels.
	 *
	 * @param array<string,string> $labels Status value => label.
	 */
	return (array) apply_filters( 'giftflow_recurring_status_labels', $labels );
}

/**
 * Label for a recurring status value. Unknown values fall back to the raw value with its first letter capitalised.
 *
 * @param string $status Recurring status value.
 * @return string
 */
function giftflow_get_recurring_status_label( $status ) {
	$status = (string) $status;
	$labels = giftflow_get_recurring_status_labels();

	if ( isset( $labels[ $status ] ) && is_string( $labels[ $status ] ) && '' !== $labels[ $status ] ) {
		return $labels[ $status ];
	}

	return ucfirst( $status );
}

/**
 * Render the payment method and donation type as HTML template tags.
 *
 * @param object $d Donation data object, expects ->payment_method_label and ->donation_type.
 * @return string HTML markup for payment method and donation type.
 */
function giftflow_donation_payment_template_tags( $d ) {
	if ( empty( $d ) ) {
		return '';
	}

	$payment_method = isset( $d->payment_method_label ) ? $d->payment_method_label : '';
	$donation_type  = isset( $d->donation_type ) ? $d->donation_type : '';

	// _recurring_status.
	$recurring_status = get_post_meta( $d->ID, '_recurring_status', true );

	// _recurring_interval.
	$recurring_interval = get_post_meta( $d->ID, '_recurring_interval', true );

	ob_start();
	?>
	<div class="gfw-payment-method gfw-payment-method-<?php echo esc_attr( sanitize_title( $payment_method ) ); ?>" title="<?php echo esc_attr__( 'Payment Method', 'giftflow' ); ?>">
		<?php echo esc_html( ucfirst( $payment_method ) ); ?>
	</div>
	<?php if ( ! empty( $donation_type ) ) : ?>
		<div class="gfw-donation-type gfw-tag-status status-closed gfw-donation-type-<?php echo esc_attr( sanitize_title( $donation_type ) ); ?>" title="<?php echo esc_attr__( 'Donation Type', 'giftflow' ); ?>">
			<?php echo esc_html( ucfirst( $donation_type ) ); ?>
		</div>
	<?php endif; ?>

	<?php
	if ( ! empty( $donation_type ) && 'recurring' === $donation_type ) :
		if ( ! empty( $recurring_status ) ) :
			?>
			<div class="gfw-recurring-status gfw-tag-status status-closed gfw-recurring-status-<?php echo esc_attr( strtolower( $recurring_status ) ); ?>" title="<?php echo esc_attr__( 'Recurring Status', 'giftflow' ); ?>">
				<?php echo esc_html( giftflow_get_recurring_status_label( $recurring_status ) ); ?>
			</div>
			<?php
		endif;
		if ( ! empty( $recurring_interval ) ) :
			?>
			<div class="gfw-recurring-interval gfw-tag-status status-closed" title="<?php echo esc_attr__( 'Recurring Interval', 'giftflow' ); ?>">
				<?php echo esc_html( ucfirst( $recurring_interval ) ); ?>
			</div>
			<?php
		endif;
	endif;
	?>

	<?php
	return ob_get_clean();
}

/**
 * Get the donation type label.
 *
 * @param array $donation_types The donation types.
 * @return string The donation type label.
 */
function giftflow_donation_type_label( $donation_types = array() ) {
	if ( count( $donation_types ) === 1 ) {
		return $donation_types[0]['label'];
	} else {
		$labels = array_column( $donation_types, 'label' );
		$label = implode( ' / ', $labels );
		// translators: %s is the donation type label.
		return sprintf( esc_html__( 'Select: %s', 'giftflow' ), $label );
	}
}

/**
 * Get donation privacy policy page
 *
 * @return string The donation privacy policy page.
 */
function giftflow_get_donation_privacy_policy_page() {
	$options = get_option( 'giftflow_general_options' );
	$donation_privacy_policy_page = isset( $options['donation_privacy_policy_page'] ) ? $options['donation_privacy_policy_page'] : '';

	// if empty please search by path 'donation-privacy-policy'.
	if ( ! $donation_privacy_policy_page ) {
		$donation_privacy_policy_page = get_page_by_path( 'donation-privacy-policy' );
		// Validate that $donation_privacy_policy_page is a valid WP_Post object before accessing its ID.
		if ( $donation_privacy_policy_page && is_a( $donation_privacy_policy_page, 'WP_Post' ) ) {
			$donation_privacy_policy_page = $donation_privacy_policy_page->ID;
		} else {
			$donation_privacy_policy_page = '';
		}
	}

	return $donation_privacy_policy_page;
}

/**
 * Get donation terms & conditions page
 *
 * @return string The donation terms & conditions page.
 */
function giftflow_get_donation_terms_conditions_page() {
	$options = get_option( 'giftflow_general_options' );
	$donation_terms_conditions_page = isset( $options['donation_terms_conditions_page'] ) ? $options['donation_terms_conditions_page'] : '';

	// if empty please search by path 'donation-terms-conditions'.
	if ( ! $donation_terms_conditions_page ) {
		$donation_terms_conditions_page = get_page_by_path( 'donation-terms-conditions' );
		// Validate that $donation_terms_conditions_page is a valid WP_Post object before accessing its ID.
		if ( $donation_terms_conditions_page && is_a( $donation_terms_conditions_page, 'WP_Post' ) ) {
			$donation_terms_conditions_page = $donation_terms_conditions_page->ID;
		} else {
			$donation_terms_conditions_page = '';
		}
	}

	return $donation_terms_conditions_page;
}


/**
 * Get the file content if the file exists.
 *
 * @param string $file_path Absolute path to the file.
 * @return string File content.
 */
function giftflow_get_file_content( $file_path = '' ) {
	$_content = '';

	// if file path is empty, return empty content.
	if ( empty( $file_path ) ) {
		return $_content;
	}

	// if file exists and is readable, get the file content.
	if ( file_exists( $file_path ) && is_readable( $file_path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$_content = file_get_contents( $file_path );
	}

	// apply filters to the file content.
	return apply_filters( 'giftflow_get_file_content_filter', $_content, $file_path );
}

/**
 * Redirect to the given slug.
 *
 * @return void
 */
function giftflow_redirect_gf_direct_to() {
	// $_GET gf-direct-to.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page_slug = isset( $_GET['gf-direct-to'] ) ? sanitize_text_field( wp_unslash( $_GET['gf-direct-to'] ) ) : '';

	// validate the page slug.
	if ( empty( $page_slug ) ) {
		return;
	}

	$page = get_page_by_path( $page_slug );
	if ( $page && is_a( $page, 'WP_Post' ) ) {
		wp_safe_redirect( get_permalink( $page->ID ) );
		exit;
	}
}

/**
 * Check if the current page is the campaigns page.
 *
 * @return bool True if the current page is the campaigns page, false otherwise.
 */
function is_campaigns_page() {
	$campaigns_page = giftflow_get_campaigns_page();
	if ( $campaigns_page ) {
		return is_page( $campaigns_page );
	}
	return false;
}

/**
 * Check if the current page is the my account page.
 *
 * @return bool True if the current page is the my account page, false otherwise.
 */
function is_my_account_page() {
	$my_account_page = giftflow_get_donor_account_page();
	if ( $my_account_page ) {
		return is_page( $my_account_page );
	}
	return false;
}

/**
 * Check if the current page is the thank donor page.
 *
 * @return bool True if the current page is the thank donor page, false otherwise.
 */
function is_thank_donor_page() {
	$thank_donor_page = giftflow_get_thank_donor_page();
	if ( $thank_donor_page ) {
		return is_page( $thank_donor_page );
	}
	return false;
}

/**
 * Render the campaign content.
 *
 * @return void
 */
function giftflow_content() {

	// is singular campaign page.
	if ( is_singular( 'campaign' ) ) {
		$template = new \GiftFlow\Frontend\Template();
		$template->load_template( 'classic/single-campaign.php' );
	} else {

		// is campaigns page.
		if ( is_campaigns_page() ) {
			$template = new \GiftFlow\Frontend\Template();
			$template->load_template( 'classic/campaigns-page.php' );
		}

		// is taxonomy campaign archive page.
		if ( is_tax( 'campaign-tax' ) ) {
			$template = new \GiftFlow\Frontend\Template();
			$template->load_template( 'classic/taxonomy-campaign-archive.php' );
		}

		// is my account page.
		if ( is_my_account_page() ) {
			$template = new \GiftFlow\Frontend\Template();
			$template->load_template( 'classic/donor-account.php' );
		}

		// is thank donor page.
		if ( is_thank_donor_page() ) {
			$template = new \GiftFlow\Frontend\Template();
			$template->load_template( 'classic/thank-donor.php' );
		}
	}
}

/**
 * Donation Form v2 contract version. Pro checks this before registering its v2 integration.
 *
 * @return int
 */
function giftflow_donation_form_v2_contract_version() {
	return \GiftFlow\Frontend\Donation_Form_V2::CONTRACT_VERSION;
}

/**
 * Browser config for a Donation Form v2 campaign.
 *
 * @param int   $campaign_id Campaign ID.
 * @param array $args        Display arguments (display, default_amount, class).
 * @return array
 */
function giftflow_donation_form_v2_config( $campaign_id, array $args = array() ) {
	return \GiftFlow\Frontend\Donation_Form_V2::build_config( $campaign_id, $args );
}

/**
 * Hidden v1 bridge inputs (donation_amount, payment_method) for gateway JS.
 *
 * @param array $args Display arguments.
 * @return string
 */
function giftflow_donation_form_v2_bridge_markup( array $args = array() ) {
	return \GiftFlow\Frontend\Donation_Form_V2::bridge_markup_html( $args );
}

/**
 * Validate a v2 submission against the campaign and site state.
 *
 * Takes the sanitized field map. Returns the map on success or a WP_Error whose
 * data carries the per-field error codes.
 *
 * @param array $data Sanitized submission (see Donation_Form_V2::sanitize_submission).
 * @return array|\WP_Error
 */
function giftflow_donation_form_v2_validate( array $data ) {
	$campaign_id = isset( $data['campaign_id'] ) ? absint( $data['campaign_id'] ) : 0;
	$context     = \GiftFlow\Frontend\Donation_Form_V2::resolve_validation_context( $campaign_id );
	$result      = \GiftFlow\Frontend\Donation_Form_V2_Validator::validate( $data, $context );

	if ( ! $result['valid'] ) {
		return new \WP_Error( 'validation_failed', __( 'Please check the highlighted fields.', 'giftflow' ), array( 'errors' => $result['errors'] ) );
	}

	return $data;
}

/**
 * Donate button that opens the Donation Form v2 popup.
 *
 * Used by the single campaign template and the Pro blocks. Returns an empty string when
 * the v2 shortcode is not registered, so callers can fall back to giftflow_donation_button_block_render().
 *
 * Accepted keys in $args: buttonText, fullWidth (bool), accent (hex or theme preset),
 * defaultAmount (number), fundraiserId (int).
 *
 * @param int   $campaign_id Campaign post ID.
 * @param array $args        Button options.
 * @return string Markup wrapped in .giftflow-donation-button, or ''.
 */
function giftflow_donation_form_v2_button_html( $campaign_id, array $args = array() ) {
	$campaign_id = absint( $campaign_id );
	if ( ! $campaign_id || ! shortcode_exists( 'giftflow_donation_form_2' ) ) {
		return '';
	}

	$atts = array(
		'campaign_id'       => $campaign_id,
		'display'           => 'modal',
		'button_text'       => (string) ( $args['buttonText'] ?? __( 'Donate Now', 'giftflow' ) ),
		'button_full_width' => ! empty( $args['fullWidth'] ) ? '1' : '0',
		'accent'            => (string) ( $args['accent'] ?? '' ),
		'default_amount'    => (string) ( $args['defaultAmount'] ?? '' ),
		'fundraiser_id'     => absint( $args['fundraiserId'] ?? 0 ),
	);

	$pairs = array();
	foreach ( $atts as $name => $value ) {
		// Empty values and a zero fundraiser are left out, so the shortcode uses its own defaults.
		if ( '' === (string) $value || ( 'fundraiser_id' === $name && 0 === $value ) ) {
			continue;
		}
		$pairs[] = $name . '="' . esc_attr( (string) $value ) . '"';
	}

	return '<div class="giftflow-donation-button" data-campaign-id="' . esc_attr( (string) $campaign_id ) . '">'
		. do_shortcode( '[giftflow_donation_form_2 ' . implode( ' ', $pairs ) . ']' )
		. '</div>';
}
