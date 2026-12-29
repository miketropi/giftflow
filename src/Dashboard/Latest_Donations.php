<?php
/**
 * "Latest donations" widget on the WordPress dashboard (wp-admin/index.php).
 *
 * @package GiftFlow
 * @subpackage Dashboard
 */

namespace GiftFlow\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the five newest donations in every status, so an admin sees what came in and what needs attention.
 *
 * Visible to users who can manage options, the same capability as the GiftFlow dashboard page. It runs its own
 * query: giftflow_get_recent_donations() reads only published posts, and a donation's state is in its _status meta.
 */
final class Latest_Donations {

	/**
	 * Dashboard widget ID.
	 */
	const ID = 'giftflow_latest_donations';

	/**
	 * Style handle for the widget stylesheet.
	 */
	const STYLE_HANDLE = 'giftflow-latest-donations';

	/**
	 * Number of rows shown.
	 */
	const LIMIT = 5;

	/**
	 * Post statuses a donation can be stored with, trash left out.
	 */
	const POST_STATUSES = array( 'publish', 'pending', 'draft', 'private', 'future' );

	/**
	 * Donor issue: the donation has no _donor_id.
	 */
	const ISSUE_MISSING = 'missing';

	/**
	 * Donor issue: _donor_id is set, but the donor record is in the trash or deleted.
	 */
	const ISSUE_GONE = 'gone';

	/**
	 * Donor issue: the donor record exists but has no first or last name.
	 */
	const ISSUE_UNNAMED = 'unnamed';

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_dashboard_setup', array( self::class, 'add_widget' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the widget for users who can manage GiftFlow, in the side column, so it sits beside the GiftFlow
	 * donations widget (which is in the main column). A user's own arrangement of the boxes still wins.
	 *
	 * @return void
	 */
	public static function add_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::ID,
			__( 'Latest donations', 'giftflow' ),
			array( self::class, 'render' ),
			null,
			null,
			'side',
			'high'
		);
	}

	/**
	 * Load the widget stylesheet on the dashboard only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/css/admin-latest-donations.css',
			array(),
			GIFTFLOW_VERSION
		);
	}

	/**
	 * Widget body: the caption, then the rows or the empty state, then the footer link.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$donations = get_posts(
			array(
				'post_type'        => 'donation',
				'post_status'      => self::POST_STATUSES,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'posts_per_page'   => self::LIMIT,
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		echo '<div class="gf-latest">';

		if ( empty( $donations ) ) {
			self::render_empty();
		} else {
			echo '<p class="gf-latest__meta">' . esc_html__( 'The five newest donations, newest first.', 'giftflow' ) . '</p>';
			echo '<ul class="gf-latest__list">';
			foreach ( $donations as $donation ) {
				self::render_row( self::build_row( self::collect( $donation ) ) );
			}
			echo '</ul>';
		}

		echo '<div class="gf-latest__footer">';
		echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=donation' ) ) . '">' . esc_html__( 'View all', 'giftflow' ) . '</a>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Read what one row needs from a donation and the records it links to. Never reads the donor email.
	 *
	 * @param \WP_Post $donation Donation post.
	 * @return array Input for build_row().
	 */
	private static function collect( \WP_Post $donation ): array {
		$id = (int) $donation->ID;

		$donor_id    = absint( get_post_meta( $id, '_donor_id', true ) );
		$donor       = $donor_id ? get_post( $donor_id ) : null;
		$donor_found = $donor instanceof \WP_Post && 'donor' === $donor->post_type && 'trash' !== $donor->post_status;

		$campaign_id    = absint( get_post_meta( $id, '_campaign_id', true ) );
		$campaign       = $campaign_id ? get_post( $campaign_id ) : null;
		$campaign_found = $campaign instanceof \WP_Post && 'campaign' === $campaign->post_type && 'trash' !== $campaign->post_status;

		// Drafts can have an empty GMT date: fall back to the local date converted to GMT.
		$gmt = (string) $donation->post_date_gmt;
		if ( '' === $gmt || '0000-00-00 00:00:00' === $gmt ) {
			$gmt = get_gmt_from_date( $donation->post_date );
		}
		$timestamp = (int) strtotime( $gmt . ' UTC' );

		$currency = (string) giftflow_get_donation_currency( $id );

		return array(
			'donation_id'    => $id,
			'status'         => (string) get_post_meta( $id, '_status', true ),
			'anonymous'      => (string) get_post_meta( $id, '_anonymous_donation', true ),
			'donor_id'       => $donor_id,
			'donor_found'    => $donor_found,
			'first_name'     => $donor_found ? (string) get_post_meta( $donor_id, '_first_name', true ) : '',
			'last_name'      => $donor_found ? (string) get_post_meta( $donor_id, '_last_name', true ) : '',
			'donor_url'      => $donor_found ? (string) get_edit_post_link( $donor_id, 'raw' ) : '',
			'avatar_url'     => self::avatar_url( $donor_id, $donor_found ),
			'campaign_found' => $campaign_found,
			'campaign_title' => $campaign_found ? (string) get_the_title( $campaign ) : '',
			'campaign_url'   => $campaign_found ? (string) get_edit_post_link( $campaign_id, 'raw' ) : '',
			'donation_url'   => (string) get_edit_post_link( $id, 'raw' ),
			'gateway'        => (string) giftflow_get_dashboard_gateway_label( (string) get_post_meta( $id, '_payment_method', true ) ),
			'amount_html'    => (string) giftflow_render_currency_formatted_amount( get_post_meta( $id, '_amount', true ), 2, $currency ),
			'currency'       => strtoupper( $currency ),
			'timestamp'      => $timestamp,
		);
	}

	/**
	 * Turn the data read for one donation into what the row shows. No WordPress reads here, so it is unit tested.
	 *
	 * @param array $in Result of collect(), or the same keys in a test.
	 * @return array{donation_id: int, name: string, initials: string, avatar_url: string, issue: string, tooltip: string, anonymous: bool,
	 *               donor_url: string, campaign: string, campaign_url: string, campaign_removed: bool,
	 *               donation_url: string, gateway: string, amount_html: string, currency: string, timestamp: int,
	 *               status: array{key: string, label: string, tone: string}}
	 */
	public static function build_row( array $in ): array {
		$found = ! empty( $in['donor_found'] );
		$first = trim( (string) ( $in['first_name'] ?? '' ) );
		$last  = trim( (string) ( $in['last_name'] ?? '' ) );
		$issue = self::donor_issue( (int) ( $in['donor_id'] ?? 0 ), $found, $first, $last );
		$name  = '' === $issue ? trim( $first . ' ' . $last ) : __( 'Unknown donor', 'giftflow' );

		$campaign_found = ! empty( $in['campaign_found'] );

		return array(
			'donation_id'      => (int) ( $in['donation_id'] ?? 0 ),
			'name'             => $name,
			'initials'         => '' === $issue ? self::initials( $first, $last ) : '?',
			'avatar_url'       => self::ISSUE_MISSING !== $issue && self::ISSUE_GONE !== $issue ? (string) ( $in['avatar_url'] ?? '' ) : '',
			'issue'            => $issue,
			'tooltip'          => self::donor_tooltip( $issue ),
			'anonymous'        => '' === $issue && self::is_anonymous( $in['anonymous'] ?? '' ),
			'donor_url'        => '' === $issue ? (string) ( $in['donor_url'] ?? '' ) : '',
			'campaign'         => $campaign_found ? (string) ( $in['campaign_title'] ?? '' ) : __( 'Campaign removed', 'giftflow' ),
			'campaign_url'     => $campaign_found ? (string) ( $in['campaign_url'] ?? '' ) : '',
			'campaign_removed' => ! $campaign_found,
			'donation_url'     => (string) ( $in['donation_url'] ?? '' ),
			'gateway'          => (string) ( $in['gateway'] ?? '' ),
			'amount_html'      => (string) ( $in['amount_html'] ?? '' ),
			'currency'         => (string) ( $in['currency'] ?? '' ),
			'timestamp'        => (int) ( $in['timestamp'] ?? 0 ),
			'status'           => self::status_tag( (string) ( $in['status'] ?? '' ) ),
		);
	}

	/**
	 * Avatar image URL for a donor record, from giftflow_get_dashboard_donor_avatar_url() and the record's _email.
	 * The email is only passed to that helper, never printed.
	 *
	 * @param int  $donor_id Donor post ID.
	 * @param bool $found    Whether that donor record exists and is not in the trash.
	 * @return string The URL, or '' for initials (no record, no valid email, avatars off, or the helper's filter).
	 */
	public static function avatar_url( int $donor_id, bool $found ): string {
		if ( $donor_id <= 0 || ! $found || ! function_exists( 'giftflow_get_dashboard_donor_avatar_url' ) ) {
			return '';
		}

		return (string) giftflow_get_dashboard_donor_avatar_url( $donor_id, (string) get_post_meta( $donor_id, '_email', true ) );
	}

	/**
	 * Why the donor cannot be named, or '' when the name can be shown.
	 *
	 * @param int    $donor_id The donation's _donor_id, 0 when not set.
	 * @param bool   $found    Whether that donor record exists and is not in the trash.
	 * @param string $first    First name.
	 * @param string $last     Last name.
	 * @return string '', self::ISSUE_MISSING, self::ISSUE_GONE or self::ISSUE_UNNAMED.
	 */
	public static function donor_issue( int $donor_id, bool $found, string $first, string $last ): string {
		if ( $donor_id <= 0 ) {
			return self::ISSUE_MISSING;
		}

		if ( ! $found ) {
			return self::ISSUE_GONE;
		}

		return '' === trim( $first ) && '' === trim( $last ) ? self::ISSUE_UNNAMED : '';
	}

	/**
	 * Tooltip text for a donor issue.
	 *
	 * @param string $issue Result of donor_issue().
	 * @return string The reason, or '' when there is no issue.
	 */
	public static function donor_tooltip( string $issue ): string {
		if ( self::ISSUE_MISSING === $issue ) {
			return __( 'No donor record is linked to this donation. Open the donation to check it.', 'giftflow' );
		}

		if ( self::ISSUE_GONE === $issue ) {
			return __( 'The donor record was moved to the trash or deleted. Open the donation to check it.', 'giftflow' );
		}

		if ( self::ISSUE_UNNAMED === $issue ) {
			return __( 'The donor record has no name. Open the donor to add one.', 'giftflow' );
		}

		return '';
	}

	/**
	 * Whether the stored _anonymous_donation value means anonymous. The forms store "yes" or "no".
	 *
	 * @param mixed $value Stored meta value.
	 * @return bool
	 */
	public static function is_anonymous( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( trim( (string) $value ) ), array( 'yes', '1', 'true', 'on' ), true );
	}

	/**
	 * Status tag for a _status value: its label and colour tone. An empty value is pending, the default the
	 * donation code writes; any other unknown value is shown in words, in grey.
	 *
	 * @param string $status Stored _status value.
	 * @return array{key: string, label: string, tone: string} Tone is green, amber, red or grey.
	 */
	public static function status_tag( string $status ): array {
		$known = array(
			'completed' => array( __( 'Completed', 'giftflow' ), 'green' ),
			'pending'   => array( __( 'Pending', 'giftflow' ), 'amber' ),
			'failed'    => array( __( 'Failed', 'giftflow' ), 'red' ),
			'refunded'  => array( __( 'Refunded', 'giftflow' ), 'grey' ),
			'cancelled' => array( __( 'Cancelled', 'giftflow' ), 'grey' ),
			'expired'   => array( __( 'Expired', 'giftflow' ), 'grey' ),
		);

		$key = sanitize_key( $status );
		if ( '' === $key ) {
			$key = 'pending';
		}

		if ( isset( $known[ $key ] ) ) {
			return array(
				'key'   => $key,
				'label' => $known[ $key ][0],
				'tone'  => $known[ $key ][1],
			);
		}

		return array(
			'key'   => $key,
			'label' => ucfirst( str_replace( array( '_', '-' ), ' ', $key ) ),
			'tone'  => 'grey',
		);
	}

	/**
	 * Initials for the avatar circle: first letters of the first and last name, upper case.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return string One or two letters.
	 */
	public static function initials( string $first, string $last ): string {
		$letters = '';
		foreach ( array( $first, $last ) as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$letters .= function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 );
			}
		}

		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $letters ) : strtoupper( $letters );
	}

	/**
	 * One row: avatar, then donor, campaign and time, gateway; amount and status tag on the right.
	 *
	 * @param array $row Result of build_row().
	 * @return void
	 */
	private static function render_row( array $row ): void {
		$tip_id = 'gf-latest-tip-' . (int) $row['donation_id'];

		echo '<li class="gf-latest__row">';
		// The initials stay under the image. A sized image that fails (the Gravatar URL asks for a 404) shows the
		// browser's broken-image icon, so the image also carries the initials for its CSS fallback (::after).
		echo '<span class="gf-latest__avatar" aria-hidden="true">' . esc_html( $row['initials'] );
		if ( '' !== $row['avatar_url'] ) {
			echo '<img class="gf-latest__avatar-img" src="' . esc_url( $row['avatar_url'] ) . '" width="32" height="32" loading="lazy" alt="" data-initials="' . esc_attr( $row['initials'] ) . '" />';
		}
		echo '</span>';

		echo '<div class="gf-latest__main">';

		// Line 1: donor name (link), or "Unknown donor" with the "!" icon. Anonymous tag after a known name.
		echo '<p class="gf-latest__donor">';
		if ( '' !== $row['issue'] ) {
			echo '<span class="gf-latest__name gf-latest__name--unknown">' . esc_html( $row['name'] ) . '</span>';
			// The wrapper holds the icon and its tooltip, so the tooltip stays open while the pointer is on it.
			echo '<span class="gf-latest__hint-wrap">';
			echo '<span class="gf-latest__hint" tabindex="0" role="img" aria-label="' . esc_attr__( 'Warning', 'giftflow' ) . '" aria-describedby="' . esc_attr( $tip_id ) . '">';
			echo '<span class="gf-latest__icon" aria-hidden="true">!</span>';
			echo '</span>';
			// A sibling of the icon, so its text is the icon's description and not part of its name.
			echo '<span class="gf-latest__tooltip" id="' . esc_attr( $tip_id ) . '" role="tooltip">' . esc_html( $row['tooltip'] ) . '</span>';
			echo '</span>';
		} elseif ( '' !== $row['donor_url'] ) {
			echo '<a class="gf-latest__name gf-latest__link" href="' . esc_url( $row['donor_url'] ) . '">' . esc_html( $row['name'] ) . '</a>';
		} else {
			echo '<span class="gf-latest__name">' . esc_html( $row['name'] ) . '</span>';
		}
		if ( $row['anonymous'] ) {
			echo '<span class="gf-latest__tag gf-latest__tag--grey">' . esc_html__( 'Anonymous', 'giftflow' ) . '</span>';
		}
		echo '</p>';

		// Line 2: campaign (cut first when space runs out) and the time, which stays visible.
		echo '<p class="gf-latest__meta gf-latest__where">';
		if ( $row['campaign_removed'] ) {
			echo '<span class="gf-latest__campaign gf-latest__campaign--removed">' . esc_html( $row['campaign'] ) . '</span>';
		} elseif ( '' !== $row['campaign_url'] ) {
			echo '<a class="gf-latest__campaign gf-latest__link" href="' . esc_url( $row['campaign_url'] ) . '">' . esc_html( $row['campaign'] ) . '</a>';
		} else {
			echo '<span class="gf-latest__campaign">' . esc_html( $row['campaign'] ) . '</span>';
		}
		if ( $row['timestamp'] > 0 ) {
			$ago   = sprintf(
				/* translators: %s: time since the donation, for example 12 minutes. */
				__( '%s ago', 'giftflow' ),
				human_time_diff( $row['timestamp'] )
			);
			$title = self::full_date( $row['timestamp'] );

			// The time links to the donation's edit screen, with the full date as its title.
			echo '<span class="gf-latest__time">';
			if ( '' !== $row['donation_url'] ) {
				echo '<a class="gf-latest__link" href="' . esc_url( $row['donation_url'] ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $ago ) . '</a>';
			} else {
				echo '<span title="' . esc_attr( $title ) . '">' . esc_html( $ago ) . '</span>';
			}
			echo '</span>';
		}
		echo '</p>';

		// Line 3: gateway.
		if ( '' !== $row['gateway'] ) {
			echo '<p class="gf-latest__meta gf-latest__gateway">' . esc_html( $row['gateway'] ) . '</p>';
		}

		echo '</div>';

		// Right column: amount with its currency code, the status tag under it.
		echo '<div class="gf-latest__side">';
		echo '<span class="gf-latest__amount">' . wp_kses_post( $row['amount_html'] );
		if ( '' !== $row['currency'] ) {
			echo ' <span class="gf-latest__code">' . esc_html( $row['currency'] ) . '</span>';
		}
		echo '</span>';
		echo '<span class="gf-latest__tag gf-latest__tag--' . esc_attr( $row['status']['tone'] ) . '">' . esc_html( $row['status']['label'] ) . '</span>';
		echo '</div>';

		echo '</li>';
	}

	/**
	 * Full date and time in the site's formats and time zone, for the time's title attribute.
	 *
	 * @param int $timestamp Unix timestamp (UTC).
	 * @return string
	 */
	private static function full_date( int $timestamp ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Empty state: no donations stored yet (in any status except trash).
	 *
	 * @return void
	 */
	private static function render_empty(): void {
		echo '<div class="gf-latest__empty">';
		echo '<p class="gf-latest__message">' . esc_html__( 'No donations yet.', 'giftflow' ) . '</p>';
		echo '<p class="gf-latest__meta">' . esc_html__( 'Create a campaign to start collecting donations.', 'giftflow' ) . '</p>';
		echo '<p class="gf-latest__cta"><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=campaign' ) ) . '">' . esc_html__( 'Create campaign', 'giftflow' ) . '</a></p>';
		echo '</div>';
	}
}
