<?php
/**
 * Dashboard Widget Functions for GiftFlow

 * @package GiftFlow
 * @subpackage Admin
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get total campaigns count.

 * @return int The number of total campaigns.
 */
function giftflow_get_total_campaigns() {
	$campaigns = get_posts(
		array(
			'post_type'   => 'campaign',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	return count( $campaigns );
}

/**
 * Get active campaigns count.

 * @param string $status The status of the campaigns.
 * @return int The number of active campaigns.
 */
function giftflow_count_campaigns_by_status( $status = 'active' ) {
	$campaigns = get_posts(
		array(
			'post_type'   => 'campaign',
			'post_status' => 'publish',
			'numberposts' => -1,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'  => array(
				array(
					'key'     => '_status',
					'value'   => $status,
					'compare' => '=',
				),
			),
			'fields'      => 'ids',
		)
	);
	return count( $campaigns );
}

/**
 * Get total donations amount in the Default Currency.
 *
 * Returns the total of completed donations in the site Default Currency only. Donations in other currencies are
 * left out, never added or converted. Kept for third-party code; nothing in GiftFlow calls it.
 *
 * @deprecated 1.5.0 Use giftflow_get_total_donations_by_currency(), which returns every currency.
 *
 * @return float Total in major units of the Default Currency.
 */
function giftflow_get_total_donations_amount() {
	$default = strtoupper( (string) giftflow_get_current_currency() );
	$totals  = giftflow_get_total_donations_by_currency();

	return isset( $totals[ $default ] ) ? (float) $totals[ $default ] : 0.0;
}

/**
 * Totals of completed donations, one per currency. Amounts in different currencies are never added together
 * and never converted.
 *
 * A donation counts in its own currency: `_giftflow_payment_currency`, else its campaign's
 * `_giftflow_campaign_currency`, else the Default Currency. One query groups the sums by those two meta values;
 * the fallback is then applied here.
 *
 * @return array<string, float> Totals in major units keyed by upper-case currency code, most donations first.
 */
function giftflow_get_total_donations_by_currency() {
	return giftflow_group_donation_totals_by_currency( giftflow_query_donation_totals_rows() );
}

/**
 * Totals and donation counts of completed donations, one entry per currency (same rule and query as
 * giftflow_get_total_donations_by_currency()).
 *
 * @return array<string, array{total: float, count: int}> Keyed by currency code, most donations first.
 */
function giftflow_get_donation_totals_detail_by_currency() {
	return giftflow_group_donation_totals_detail( giftflow_query_donation_totals_rows() );
}

/**
 * The grouped query behind the per-currency totals: sums and counts by donation and campaign currency meta.
 *
 * @return array<int, array<string, mixed>> Rows with donation_currency, campaign_currency, donations and total.
 */
function giftflow_query_donation_totals_rows() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"
			SELECT dcur.meta_value AS donation_currency,
				ccur.meta_value AS campaign_currency,
				COUNT(*) AS donations,
				SUM(CAST(amount_pm.meta_value AS DECIMAL(20,4))) AS total
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} status_pm ON status_pm.post_id = p.ID
				AND status_pm.meta_key = %s
				AND status_pm.meta_value = %s
			INNER JOIN {$wpdb->postmeta} amount_pm ON amount_pm.post_id = p.ID
				AND amount_pm.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} dcur ON dcur.post_id = p.ID
				AND dcur.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} campaign_pm ON campaign_pm.post_id = p.ID
				AND campaign_pm.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} ccur ON ccur.post_id = campaign_pm.meta_value
				AND ccur.meta_key = %s
			WHERE p.post_type = %s
			AND p.post_status = %s
			GROUP BY dcur.meta_value, ccur.meta_value
			",
			'_status',
			'completed',
			'_amount',
			'_giftflow_payment_currency',
			'_campaign_id',
			'_giftflow_campaign_currency',
			'donation',
			'publish'
		),
		ARRAY_A
	);

	return is_array( $rows ) ? $rows : array();
}

/**
 * Merge grouped donation sums into one total per currency.
 *
 * @param array<int, array<string, mixed>> $rows Rows with donation_currency, campaign_currency, donations and total.
 * @return array<string, float> Totals in major units keyed by upper-case currency code, most donations first.
 */
function giftflow_group_donation_totals_by_currency( array $rows ) {
	return array_map(
		static function ( $entry ) {
			return $entry['total'];
		},
		giftflow_group_donation_totals_detail( $rows )
	);
}

/**
 * Merge grouped donation sums into one total and one donation count per currency.
 *
 * A row counts in its donation currency, else its campaign currency, else the Default Currency.
 *
 * @param array<int, array<string, mixed>> $rows Rows with donation_currency, campaign_currency, donations and total.
 * @return array<string, array{total: float, count: int}> Keyed by upper-case currency code, most donations first.
 */
function giftflow_group_donation_totals_detail( array $rows ) {
	$default = strtoupper( (string) giftflow_get_current_currency() );
	$detail  = array();

	foreach ( $rows as $row ) {
		$row  = (array) $row;
		$code = '';

		foreach ( array( 'donation_currency', 'campaign_currency' ) as $key ) {
			$candidate = strtoupper( trim( (string) ( $row[ $key ] ?? '' ) ) );

			if ( '' !== $candidate ) {
				$code = $candidate;
				break;
			}
		}

		if ( '' === $code ) {
			$code = $default;
		}

		if ( ! isset( $detail[ $code ] ) ) {
			$detail[ $code ] = array(
				'total' => 0.0,
				'count' => 0,
			);
		}

		$detail[ $code ]['total'] += (float) ( $row['total'] ?? 0 );
		$detail[ $code ]['count'] += (int) ( $row['donations'] ?? 0 );
	}

	foreach ( $detail as $code => $entry ) {
		$exponent                 = class_exists( '\GiftFlow\Services\CheckoutMoney' )
			? \GiftFlow\Services\CheckoutMoney::exponent( $code )
			: 2;
		$detail[ $code ]['total'] = round( $entry['total'], is_int( $exponent ) ? $exponent : 2 );
	}

	uksort(
		$detail,
		static function ( $a, $b ) use ( $detail ) {
			return array( $detail[ $b ]['count'], $a ) <=> array( $detail[ $a ]['count'], $b );
		}
	);

	return $detail;
}

/**
 * Format per-currency totals as one string, each line with its own symbol, joined with " · ".
 *
 * @param array<string, float> $totals Totals keyed by currency code, as giftflow_get_total_donations_by_currency() returns them.
 * @return string For example "$12,504.00 · ₹990.00". With no totals, zero in the Default Currency.
 */
function giftflow_format_totals_by_currency( array $totals ) {
	if ( empty( $totals ) ) {
		return giftflow_render_currency_formatted_amount( 0, 2, null, '', false );
	}

	$lines = array();

	foreach ( $totals as $code => $total ) {
		$lines[] = giftflow_render_currency_formatted_amount( $total, 2, (string) $code, '', false );
	}

	return implode( ' · ', $lines );
}

/**
 * Total raised for the dashboard overview, per currency.
 *
 * @return array{total_raised: float|null, totals_by_currency: array<int, array<string, mixed>>, formatted: string}
 *   `total_raised` is the single total when every donation shares one currency (0 with no donations), else null.
 *   Each `totals_by_currency` entry has currency, total, count (completed donations) and __total.
 */
function giftflow_get_dashboard_total_raised() {
	$detail = giftflow_get_donation_totals_detail_by_currency();
	$totals = array();
	$list   = array();

	foreach ( $detail as $code => $entry ) {
		$totals[ $code ] = $entry['total'];
		$list[]          = array(
			'currency' => (string) $code,
			'total'    => $entry['total'],
			'count'    => $entry['count'],
			'__total'  => giftflow_render_currency_formatted_amount( $entry['total'], 2, (string) $code, '', false ),
		);
	}

	$count = count( $totals );

	return array(
		'total_raised'       => 0 === $count ? 0.0 : ( 1 === $count ? (float) reset( $totals ) : null ),
		'totals_by_currency' => $list,
		'formatted'          => giftflow_format_totals_by_currency( $totals ),
	);
}

/**
 * Get total donors count.

 * @return int The number of total donors.
 */
function giftflow_get_total_donors() {
	$donors = get_posts(
		array(
			'post_type'   => 'donor',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	return count( $donors );
}

/**
 * Get highlight campaigns (top 3 by raised amount).

 * @return array The highlight campaigns.
 */
function giftflow_get_highlight_campaigns() {
	/**
	 * Filter to allow modification of highlight campaigns query args.
	 */
	$args      = array(
		'post_type'   => 'campaign',
		'post_status' => 'publish',
		'numberposts' => 5,
		'orderby'     => 'date',
		'order'       => 'DESC',
	);
	$args      = apply_filters( 'giftflow_highlight_campaigns_query_args', $args );
	$campaigns = get_posts( $args );
	$highlight_campaigns = array();
	foreach ( $campaigns as $campaign ) {
		$goal = get_post_meta( $campaign->ID, '_goal_amount', true );
		$raised = giftflow_get_campaign_raised_amount( $campaign->ID );
		$percentage = $goal > 0 ? round( ( $raised / $goal ) * 100, 1 ) : 0;
		$highlight_campaigns[] = array(
			'id'         => $campaign->ID,
			'title'      => $campaign->post_title,
			'link'       => get_edit_post_link( $campaign->ID ),
			'goal'       => $goal,
			'raised'     => $raised,
			'percentage' => $percentage,
		);
	}
	return $highlight_campaigns;
}

/**
 * Get recent donations (last 5).

 * @return array The recent donations.
 */
function giftflow_get_recent_donations() {
	/**
	 * Filter to allow modification of recent donations query args.
	 */
	$args = array(
		'post_type'   => 'donation',
		'post_status' => 'publish',
		'numberposts' => 5,
		'orderby'     => 'date',
		'order'       => 'DESC',
	);
	$args = apply_filters( 'giftflow_recent_donations_query_args', $args );
	$donations = get_posts( $args );
	$recent_donations = array();
	foreach ( $donations as $donation ) {
		$amount = get_post_meta( $donation->ID, '_amount', true );
		$donor_id = get_post_meta( $donation->ID, '_donor_id', true );
		$campaign_id = get_post_meta( $donation->ID, '_campaign_id', true );
		$donor_name = esc_html__( '??', 'giftflow' );
		$donor_link = '#not-found';
		$donor_email = '#not-found';
		if ( $donor_id ) {
			$first_name = get_post_meta( $donor_id, '_first_name', true );
			$last_name = get_post_meta( $donor_id, '_last_name', true );
			$donor_name = trim( $first_name . ' ' . $last_name );
			$donor_link = esc_url( get_edit_post_link( $donor_id ) );
			$donor_email = get_post_meta( $donor_id, '_email', true );
		}
		$campaign_title = esc_html__( '??', 'giftflow' );
		$campaign_link = '#not-found';
		$campaign_id = $campaign_id ?? '';
		if ( $campaign_id ) {
			$campaign = get_post( $campaign_id );
			if ( $campaign ) {
				$campaign_title = $campaign->post_title;
				$campaign_link = esc_url( get_edit_post_link( $campaign_id ) );
			}
		}
		$recent_donations[] = array(
			'id'             => strval( $donation->ID ),
			'donor_name'     => $donor_name,
			'donor_id'       => $donor_id,
			'amount'         => $amount,
			'__amount'       => giftflow_render_currency_formatted_amount( $amount, 2, giftflow_get_donation_currency( $donation->ID ) ),
			'payment_method' => get_post_meta( $donation->ID, '_payment_method', true ),
			'status'         => get_post_meta( $donation->ID, '_status', true ),
			'campaign_id'    => $campaign_id,
			'campaign_title' => $campaign_title,
			'campaign_link'  => $campaign_link,
			'date'           => date_i18n( get_option( 'date_format', 'F j, Y' ), strtotime( $donation->post_date ) ),
			'date_short'     => date_i18n( 'j M, H:i', strtotime( $donation->post_date ) ),
			'gateway'        => giftflow_get_dashboard_gateway_label( (string) get_post_meta( $donation->ID, '_payment_method', true ) ),
			'avatar_url'     => giftflow_get_dashboard_donor_avatar_url( (int) $donor_id, (string) $donor_email ),
			'donor_link'     => $donor_link,
			'donor_email'    => $donor_email,
		);
	}
	return $recent_donations;
}

/**
 * Get top donors.
 *
 * Totals are grouped by donor and currency, so two currencies are never added together: a donor who gave in
 * USD and INR appears once per currency. A donation's currency is its `_giftflow_payment_currency`, else its
 * campaign's `_giftflow_campaign_currency`, else the Default Currency.

 * @return array The top donors: link, name, amount (major units) and currency.
 */
function giftflow_get_top_donors() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT
			pm1.meta_value as donor_id,
			pm2.meta_value as donor_name,
			UPPER(COALESCE(NULLIF(TRIM(dcur.meta_value), ''), NULLIF(TRIM(ccur.meta_value), ''), %s)) as currency,
			SUM(CAST(dm.meta_value AS DECIMAL(10,2))) as total_amount
			FROM {$wpdb->posts} d
			INNER JOIN {$wpdb->postmeta} dm ON d.ID = dm.post_id AND dm.meta_key = '_amount'
			LEFT JOIN {$wpdb->postmeta} pm1 ON d.ID = pm1.post_id AND pm1.meta_key = '_donor_id'
			LEFT JOIN {$wpdb->postmeta} pm2 ON pm1.meta_value = pm2.post_id AND pm2.meta_key = '_email'
			LEFT JOIN {$wpdb->postmeta} dcur ON d.ID = dcur.post_id AND dcur.meta_key = '_giftflow_payment_currency'
			LEFT JOIN {$wpdb->postmeta} cid ON d.ID = cid.post_id AND cid.meta_key = '_campaign_id'
			LEFT JOIN {$wpdb->postmeta} ccur ON cid.meta_value = ccur.post_id AND ccur.meta_key = '_giftflow_campaign_currency'
			WHERE d.post_type = 'donation'
			AND d.post_status = 'publish'
			GROUP BY donor_id, donor_name, currency
			ORDER BY total_amount DESC
			LIMIT 5",
			strtoupper( (string) giftflow_get_current_currency() )
		)
	);
	if ( $results ) {
		$top_donors = array();
		foreach ( $results as $result ) {
			$top_donors[] = array(
				'link'     => get_edit_post_link( $result->donor_id ),
				'name'     => $result->donor_name ? esc_html( $result->donor_name ) : esc_html__( 'Anonymous', 'giftflow' ),
				'amount'   => $result->total_amount,
				'currency' => (string) $result->currency,
			);
		}
		return $top_donors;
	}
	return array(
		array(
			'name'     => esc_html__( 'N/A', 'giftflow' ),
			'amount'   => 0,
			'currency' => strtoupper( (string) giftflow_get_current_currency() ),
		),
	);
}

/**
 * Get new donors count (last 7 days).

 * @return int The number of new donors.
 */
function giftflow_get_new_donors_count() {
	$new_donors = get_posts(
		array(
			'post_type' => 'donor',
			'post_status' => 'publish',
			'numberposts' => -1,
			'date_query' => array(
				array(
					// Machine-readable relative date: a translated string is not
					// understood by date_create() and silently falls back to 1970.
					'after' => '-7 days',
				),
			),
			'fields' => 'ids',
		)
	);
	return count( $new_donors );
}

/**
 * Get total campaigns by status.

 * @param string $status The status of the campaigns.
 * @return int The number of campaigns by status.
 */
function giftflow_get_total_campaigns_by_status( $status = 'active' ) {
	$campaigns = get_posts(
		array(
			'post_type' => 'campaign',
			'post_status' => 'publish',
			'numberposts' => -1,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => array(
				array(
					'key' => '_status',
					'value' => $status,
					'compare' => '=',
				),
			),
			'fields' => 'ids',
		)
	);
	return count( $campaigns );
}

/**
 * Readable gateway name for a donation's `_payment_method`, as shown in the dashboard tables.
 *
 * @param string $gateway_id Gateway ID, for example "stripe" or "direct_bank_transfer".
 * @return string The registered gateway's title, else the ID in words, else an empty string.
 */
function giftflow_get_dashboard_gateway_label( $gateway_id ) {
	$gateway_id = sanitize_key( $gateway_id );

	if ( '' === $gateway_id ) {
		return '';
	}

	$gateway = class_exists( '\GiftFlow\Gateways\Gateway_Base' )
		? \GiftFlow\Gateways\Gateway_Base::get_gateway( $gateway_id )
		: null;
	$label   = is_object( $gateway ) && method_exists( $gateway, 'get_title' )
		? wp_strip_all_tags( (string) $gateway->get_title() )
		: ucwords( str_replace( array( '_', '-' ), ' ', $gateway_id ) );

	/**
	 * Filter the gateway name shown in the dashboard tables.
	 *
	 * @param string $label      Gateway name.
	 * @param string $gateway_id Gateway ID.
	 */
	return (string) apply_filters( 'giftflow_dashboard_gateway_label', $label, $gateway_id );
}

/**
 * Avatar image URL for a donor in the dashboard, or an empty string for initials.
 *
 * Uses the site's avatar setting: with avatars turned off, or no email, the dashboard shows initials.
 * The Gravatar URL asks for a 404 when the donor has no image, so the browser falls back to initials.
 *
 * @param int    $donor_id Donor post ID.
 * @param string $email    Donor email.
 * @return string
 */
function giftflow_get_dashboard_donor_avatar_url( $donor_id, $email ) {
	$url = '';

	if ( is_email( $email ) && get_option( 'show_avatars' ) ) {
		$url = (string) get_avatar_url(
			$email,
			array(
				'size'    => 64,
				'default' => '404',
			)
		);
	}

	/**
	 * Filter the donor avatar URL shown in the dashboard. Return an empty string for initials.
	 *
	 * @param string $url      Avatar URL.
	 * @param int    $donor_id Donor post ID.
	 * @param string $email    Donor email.
	 */
	return (string) apply_filters( 'giftflow_dashboard_donor_avatar_url', $url, $donor_id, $email );
}

/**
 * System info lines for the dashboard Help tab, copied into support requests.
 *
 * Holds versions and settings only: no keys, no URLs, no personal data.
 *
 * @return array<int, array{label: string, value: string}>
 */
function giftflow_get_dashboard_system_info() {
	$gateways = array();

	if ( class_exists( '\GiftFlow\Gateways\Gateway_Base' ) ) {
		foreach ( \GiftFlow\Gateways\Gateway_Base::get_registered_gateways() as $gateway ) {
			if ( ! is_object( $gateway ) || ! method_exists( $gateway, 'is_enabled' ) || ! $gateway->is_enabled() ) {
				continue;
			}

			$line = wp_strip_all_tags( (string) $gateway->get_title() );

			if ( method_exists( $gateway, 'get_active_environment' ) ) {
				$line .= ' (' . sanitize_key( (string) $gateway->get_active_environment() ) . ')';
			}

			$gateways[] = $line;
		}
	}

	$lines = array(
		array(
			'label' => 'GiftFlow',
			'value' => defined( 'GIFTFLOW_VERSION' ) ? (string) GIFTFLOW_VERSION : '',
		),
		array(
			'label' => 'GiftFlow Pro',
			'value' => defined( 'GIFTFLOW_PRO_VERSION' ) ? (string) GIFTFLOW_PRO_VERSION : __( 'Not active', 'giftflow' ),
		),
		array(
			'label' => 'WordPress',
			'value' => (string) get_bloginfo( 'version' ),
		),
		array(
			'label' => 'PHP',
			'value' => PHP_VERSION,
		),
		array(
			'label' => __( 'Default currency', 'giftflow' ),
			'value' => strtoupper( (string) giftflow_get_current_currency() ),
		),
		array(
			'label' => __( 'Payment gateways', 'giftflow' ),
			'value' => empty( $gateways ) ? __( 'None enabled', 'giftflow' ) : implode( ', ', $gateways ),
		),
	);

	/**
	 * Filter the system info lines shown on the dashboard Help tab.
	 *
	 * @param array<int, array{label: string, value: string}> $lines Label and value pairs.
	 */
	return apply_filters( 'giftflow_dashboard_system_info', $lines );
}

/**
 * Number of distinct donors with at least one completed donation, across all currencies.
 *
 * A donor who gave in USD and INR counts once. Donations without a donor ID are not counted.
 *
 * @return int
 */
function giftflow_get_donors_who_gave_count() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT donor_pm.meta_value)
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} status_pm ON status_pm.post_id = p.ID
				AND status_pm.meta_key = %s
				AND status_pm.meta_value = %s
			INNER JOIN {$wpdb->postmeta} donor_pm ON donor_pm.post_id = p.ID
				AND donor_pm.meta_key = %s
				AND donor_pm.meta_value <> ''
				AND donor_pm.meta_value <> '0'
			WHERE p.post_type = %s
			AND p.post_status = %s",
			'_status',
			'completed',
			'_donor_id',
			'donation',
			'publish'
		)
	);

	return (int) $count;
}

/**
 * Number of active published campaigns whose end date falls in the current month (site time zone).
 *
 * @return int
 */
function giftflow_get_campaigns_ending_this_month_count() {
	$month = current_time( 'Y-m' );
	$ids   = get_posts(
		array(
			'post_type'      => 'campaign',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				array(
					'key'   => '_status',
					'value' => 'active',
				),
			),
		)
	);

	$count = 0;

	foreach ( (array) $ids as $id ) {
		// Stored as "Y-m-d\TH:i" by the campaign screen.
		if ( substr( (string) get_post_meta( (int) $id, '_end_date', true ), 0, 7 ) === $month ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Get total donors count.

 * @return int The number of total donors.
 */
function giftflow_get_total_donors_count() {
	$donors = get_posts(
		array(
			'post_type' => 'donor',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields' => 'ids',
		)
	);
	return count( $donors );
}

/**
 * Get donations stats by period (7 days, 30 days, 6 months, 1 year), one series per currency.
 *
 * Amounts in different currencies are never added together. Each completed donation counts in its own currency
 * (`_giftflow_payment_currency`, else its campaign's `_giftflow_campaign_currency`, else the Default Currency).
 * The donor count is one series for all currencies: a donor who gave in two currencies in a bucket counts once.
 * A donation without a donor ID counts as one donor.
 *
 * @param string $period Allowed values: '7d', '30d', '6m', '1y'. Default: '7d'.
 * @return array {
 *     @type string[]                 $labels              Bucket keys (Y-m-d, or Y-m for months).
 *     @type string[]                 $currencies          Currencies with donations in the range, most donations first.
 *     @type array<string, array>     $currency_formats    Per currency: symbol, template and decimals for display.
 *     @type array<string, float[]>   $donationsByCurrency Per currency, one amount per label (major units, 0 when none).
 *     @type int[]                    $donorsData          Distinct donors per label, across currencies.
 *     @type array<int, array>        $buckets             Per label: label, donation_amount_by_currency and donors_count.
 * }
 */
function giftflow_get_donations_overview_stats_by_period( $period = '30d' ) {
	global $wpdb;

	$post_type  = 'donation';

	// Determine date range and grouping.
	$today = current_time( 'Y-m-d' );
	$dates = array();

	switch ( $period ) {
		case '30d':
			$range_days = 30;
			for ( $i = $range_days - 1; $i >= 0; $i-- ) {
				$dates[] = gmdate( 'Y-m-d', strtotime( "-$i days", strtotime( $today ) ) );
			}
			break;

		case '6m':
			$range_months = 6;
			for ( $i = $range_months - 1; $i >= 0; $i-- ) {
				$dates[] = gmdate( 'Y-m', strtotime( "-$i months", strtotime( $today ) ) );
			}
			break;

		case '1y':
			$range_months = 12;
			for ( $i = $range_months - 1; $i >= 0; $i-- ) {
				$dates[] = gmdate( 'Y-m', strtotime( "-$i months", strtotime( $today ) ) );
			}
			break;

		case '7d':
		default:
			$range_days = 7;
			for ( $i = $range_days - 1; $i >= 0; $i-- ) {
				$dates[] = gmdate( 'Y-m-d', strtotime( "-$i days", strtotime( $today ) ) );
			}
			break;
	}

	// Define date range for SQL.
	$first_date = reset( $dates );
	$last_date  = end( $dates );
	$monthly    = strlen( $first_date ) === 7;
	if ( $monthly ) {
		// Monthly grouping - use proper last day of month.
		$start_date = $first_date . '-01 00:00:00';
		$end_date   = gmdate( 'Y-m-t 23:59:59', strtotime( $last_date . '-01' ) );
	} else {
		// Daily grouping.
		$start_date = $first_date . ' 00:00:00';
		$end_date   = $last_date . ' 23:59:59';
	}

	// One query: every completed donation in the range with its amount, currency meta and donor.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$donations = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_date AS donation_date,
				amount_pm.meta_value AS amount,
				dcur.meta_value AS donation_currency,
				ccur.meta_value AS campaign_currency,
				donor_pm.meta_value AS donor_id
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} status_pm ON status_pm.post_id = p.ID
				AND status_pm.meta_key = %s
				AND status_pm.meta_value = %s
			LEFT JOIN {$wpdb->postmeta} amount_pm ON amount_pm.post_id = p.ID AND amount_pm.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} dcur ON dcur.post_id = p.ID AND dcur.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} campaign_pm ON campaign_pm.post_id = p.ID AND campaign_pm.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} ccur ON ccur.post_id = campaign_pm.meta_value AND ccur.meta_key = %s
			LEFT JOIN {$wpdb->postmeta} donor_pm ON donor_pm.post_id = p.ID AND donor_pm.meta_key = %s
			WHERE p.post_type = %s
			AND p.post_status = 'publish'
			AND p.post_date BETWEEN %s AND %s",
			'_status',
			'completed',
			'_amount',
			'_giftflow_payment_currency',
			'_campaign_id',
			'_giftflow_campaign_currency',
			'_donor_id',
			$post_type,
			$start_date,
			$end_date
		),
		ARRAY_A
	);

	return giftflow_group_donation_stats_by_currency( $dates, is_array( $donations ) ? $donations : array(), $monthly );
}

/**
 * Group donation rows into chart series: one amount series per currency and one donor series.
 *
 * @param string[]                         $dates   Bucket keys, in order.
 * @param array<int, array<string, mixed>> $rows    Rows with ID, donation_date, amount, donation_currency,
 *                                                  campaign_currency and donor_id.
 * @param bool                             $monthly True when the buckets are months (Y-m).
 * @return array Chart data, as giftflow_get_donations_overview_stats_by_period() returns it.
 */
function giftflow_group_donation_stats_by_currency( array $dates, array $rows, $monthly ) {
	$default = strtoupper( (string) giftflow_get_current_currency() );
	$amounts = array();
	$counts  = array();
	$donors  = array_fill_keys( $dates, array() );

	foreach ( $rows as $row ) {
		$row = (array) $row;
		$key = substr( (string) ( $row['donation_date'] ?? '' ), 0, $monthly ? 7 : 10 );

		if ( ! isset( $donors[ $key ] ) ) {
			continue;
		}

		$code = '';
		foreach ( array( 'donation_currency', 'campaign_currency' ) as $field ) {
			$candidate = strtoupper( trim( (string) ( $row[ $field ] ?? '' ) ) );
			if ( '' !== $candidate ) {
				$code = $candidate;
				break;
			}
		}
		if ( '' === $code ) {
			$code = $default;
		}

		$amounts[ $code ][ $key ] = ( $amounts[ $code ][ $key ] ?? 0.0 ) + (float) ( $row['amount'] ?? 0 );
		$counts[ $code ]          = ( $counts[ $code ] ?? 0 ) + 1;

		$donor_id                       = absint( $row['donor_id'] ?? 0 );
		$donor_key                      = $donor_id > 0 ? 'donor:' . $donor_id : 'donation:' . absint( $row['ID'] ?? 0 );
		$donors[ $key ][ $donor_key ] = true;
	}

	// Most donations first, then by code, so colors and legend items keep their order.
	$currencies = array_keys( $counts );
	usort(
		$currencies,
		static function ( $a, $b ) use ( $counts ) {
			return array( $counts[ $b ], $a ) <=> array( $counts[ $a ], $b );
		}
	);

	$series  = array();
	$formats = array();
	foreach ( $currencies as $code ) {
		$exponent = class_exists( '\GiftFlow\Services\CheckoutMoney' ) ? \GiftFlow\Services\CheckoutMoney::exponent( $code ) : 2;
		$exponent = is_int( $exponent ) ? $exponent : 2;

		$series[ $code ] = array();
		foreach ( $dates as $date ) {
			$series[ $code ][] = round( $amounts[ $code ][ $date ] ?? 0.0, $exponent );
		}

		$formats[ $code ] = array(
			'symbol'   => html_entity_decode( (string) giftflow_get_currency_symbol( $code ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'template' => (string) giftflow_get_currency_template(),
			'decimals' => $exponent,
		);
	}

	$donors_data = array();
	$buckets     = array();
	foreach ( array_values( $dates ) as $index => $date ) {
		$donors_data[] = count( $donors[ $date ] );
		$by_currency   = array();
		foreach ( $currencies as $code ) {
			$by_currency[ $code ] = $series[ $code ][ $index ];
		}
		$buckets[] = array(
			'label'                       => $date,
			'donation_amount_by_currency' => $by_currency,
			'donors_count'                => $donors_data[ $index ],
		);
	}

	return array(
		'labels'              => array_values( $dates ),
		'currencies'          => $currencies,
		'currency_formats'    => $formats,
		'donationsByCurrency' => $series,
		'donorsData'          => $donors_data,
		'buckets'             => $buckets,
	);
}
