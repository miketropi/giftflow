<?php
/**
 * Latest donations widget: the row data built from one donation.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Dashboard\Latest_Donations;
use GiftFlow_Test_Option_Store;
use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/admin/includes/dashboard-functions.php';

/**
 * Covers the pure parts of Latest_Donations. The query and the markup are checked on the dev site.
 */
final class LatestDonationsTest extends TestCase {

	/**
	 * Input for build_row() for a complete donation, with overrides.
	 *
	 * @param array $overrides Keys to replace.
	 * @return array
	 */
	private function input( array $overrides = array() ): array {
		return array_merge(
			array(
				'donation_id'    => 42,
				'status'         => 'completed',
				'anonymous'      => 'no',
				'donor_id'       => 7,
				'donor_found'    => true,
				'first_name'     => 'Alex',
				'last_name'      => 'Morgan',
				'donor_url'      => 'https://example.test/wp-admin/post.php?post=7&action=edit',
				'campaign_found' => true,
				'campaign_title' => 'Clean Water Fund',
				'campaign_url'   => 'https://example.test/wp-admin/post.php?post=9&action=edit',
				'donation_url'   => 'https://example.test/wp-admin/post.php?post=42&action=edit',
				'gateway'        => 'Stripe',
				'amount_html'    => '<span>$120.00</span>',
				'currency'       => 'USD',
				'timestamp'      => 1767000000,
			),
			$overrides
		);
	}

	/**
	 * A complete donation shows the donor name, initials, campaign and status, with no tooltip.
	 *
	 * @return void
	 */
	public function test_known_donor_row(): void {
		$row = Latest_Donations::build_row( $this->input() );

		$this->assertSame( 'Alex Morgan', $row['name'] );
		$this->assertSame( 'AM', $row['initials'] );
		$this->assertSame( '', $row['issue'] );
		$this->assertSame( '', $row['tooltip'] );
		$this->assertFalse( $row['anonymous'] );
		$this->assertSame( 'Clean Water Fund', $row['campaign'] );
		$this->assertFalse( $row['campaign_removed'] );
		$this->assertSame( 'completed', $row['status']['key'] );
		$this->assertSame( 'green', $row['status']['tone'] );
	}

	/**
	 * No _donor_id: "Unknown donor", "?" avatar, no link, the "not linked" tooltip.
	 *
	 * @return void
	 */
	public function test_unknown_donor_without_record(): void {
		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'donor_id'    => 0,
					'donor_found' => false,
					'first_name'  => '',
					'last_name'   => '',
					'donor_url'   => '',
				)
			)
		);

		$this->assertSame( 'Unknown donor', $row['name'] );
		$this->assertSame( '?', $row['initials'] );
		$this->assertSame( Latest_Donations::ISSUE_MISSING, $row['issue'] );
		$this->assertSame( 'No donor record is linked to this donation. Open the donation to check it.', $row['tooltip'] );
		$this->assertSame( '', $row['donor_url'] );
	}

	/**
	 * _donor_id is set but the donor post is in the trash or deleted: its own tooltip, not "not linked".
	 *
	 * @return void
	 */
	public function test_unknown_donor_trashed_or_deleted(): void {
		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'donor_found' => false,
					'first_name'  => '',
					'last_name'   => '',
					'donor_url'   => '',
				)
			)
		);

		$this->assertSame( 'Unknown donor', $row['name'] );
		$this->assertSame( '?', $row['initials'] );
		$this->assertSame( Latest_Donations::ISSUE_GONE, $row['issue'] );
		$this->assertSame( 'The donor record was moved to the trash or deleted. Open the donation to check it.', $row['tooltip'] );
		$this->assertSame( '', $row['donor_url'] );

		$this->assertSame( Latest_Donations::ISSUE_MISSING, Latest_Donations::donor_issue( 0, false, '', '' ) );
		$this->assertSame( Latest_Donations::ISSUE_GONE, Latest_Donations::donor_issue( 7, false, 'Alex', 'Morgan' ) );
		$this->assertSame( Latest_Donations::ISSUE_UNNAMED, Latest_Donations::donor_issue( 7, true, '', ' ' ) );
		$this->assertSame( '', Latest_Donations::donor_issue( 7, true, 'Alex', '' ) );
	}

	/**
	 * A donor record with empty names: "Unknown donor" with the "no name" tooltip.
	 *
	 * @return void
	 */
	public function test_unknown_donor_with_empty_names(): void {
		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'first_name' => '  ',
					'last_name'  => '',
				)
			)
		);

		$this->assertSame( 'Unknown donor', $row['name'] );
		$this->assertSame( Latest_Donations::ISSUE_UNNAMED, $row['issue'] );
		$this->assertSame( 'The donor record has no name. Open the donor to add one.', $row['tooltip'] );
		$this->assertSame( '', $row['donor_url'] );
	}

	/**
	 * One name is enough to show the donor.
	 *
	 * @return void
	 */
	public function test_one_name_is_enough(): void {
		$row = Latest_Donations::build_row( $this->input( array( 'last_name' => '' ) ) );

		$this->assertSame( 'Alex', $row['name'] );
		$this->assertSame( 'A', $row['initials'] );
		$this->assertSame( '', $row['issue'] );
	}

	/**
	 * The Anonymous tag shows for the stored "yes" next to a known name, never for "no" or an unknown donor.
	 *
	 * @return void
	 */
	public function test_anonymous_tag_flag(): void {
		$this->assertTrue( Latest_Donations::build_row( $this->input( array( 'anonymous' => 'yes' ) ) )['anonymous'] );
		$this->assertFalse( Latest_Donations::build_row( $this->input( array( 'anonymous' => 'no' ) ) )['anonymous'] );
		$this->assertFalse( Latest_Donations::build_row( $this->input( array( 'anonymous' => '' ) ) )['anonymous'] );
		$this->assertFalse(
			Latest_Donations::build_row(
				$this->input(
					array(
						'anonymous'   => 'yes',
						'donor_found' => false,
					)
				)
			)['anonymous']
		);

		$this->assertTrue( Latest_Donations::is_anonymous( '1' ) );
		$this->assertTrue( Latest_Donations::is_anonymous( true ) );
		$this->assertFalse( Latest_Donations::is_anonymous( '0' ) );
	}

	/**
	 * Status tones; an empty status falls back to pending; an unknown value is shown in words, in grey.
	 *
	 * @return void
	 */
	public function test_status_fallback(): void {
		$this->assertSame( 'amber', Latest_Donations::status_tag( 'pending' )['tone'] );
		$this->assertSame( 'red', Latest_Donations::status_tag( 'failed' )['tone'] );
		$this->assertSame( 'grey', Latest_Donations::status_tag( 'refunded' )['tone'] );
		$this->assertSame( 'grey', Latest_Donations::status_tag( 'cancelled' )['tone'] );
		$this->assertSame( 'Expired', Latest_Donations::status_tag( 'expired' )['label'] );

		$empty = Latest_Donations::status_tag( '' );
		$this->assertSame( 'pending', $empty['key'] );
		$this->assertSame( 'Pending', $empty['label'] );

		$odd = Latest_Donations::status_tag( 'on_hold' );
		$this->assertSame( 'on_hold', $odd['key'] );
		$this->assertSame( 'On hold', $odd['label'] );
		$this->assertSame( 'grey', $odd['tone'] );

		$this->assertSame( 'pending', Latest_Donations::build_row( $this->input( array( 'status' => '' ) ) )['status']['key'] );
	}

	/**
	 * A missing _status (no key in the input at all) also shows as Pending, in amber.
	 *
	 * @return void
	 */
	public function test_empty_status_defaults_to_pending(): void {
		$in = $this->input();
		unset( $in['status'] );
		$status = Latest_Donations::build_row( $in )['status'];

		$this->assertSame( 'pending', $status['key'] );
		$this->assertSame( 'Pending', $status['label'] );
		$this->assertSame( 'amber', $status['tone'] );
	}

	/**
	 * Without manage_options, render() prints nothing; with it, the card (here the empty state) is printed.
	 *
	 * @return void
	 */
	public function test_render_needs_manage_options(): void {
		$caps  = $GLOBALS['gf_stub_caps'] ?? null;
		$posts = $GLOBALS['gf_stub_posts'] ?? null;
		$GLOBALS['gf_stub_posts'] = array();

		try {
			$GLOBALS['gf_stub_caps'] = array();
			ob_start();
			Latest_Donations::render();
			$this->assertSame( '', ob_get_clean() );

			$GLOBALS['gf_stub_caps'] = array( 'manage_options' );
			ob_start();
			Latest_Donations::render();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'No donations yet.', $html );
			$this->assertStringContainsString( 'post-new.php?post_type=campaign', $html );
			$this->assertStringContainsString( 'edit.php?post_type=donation', $html );
		} finally {
			$GLOBALS['gf_stub_caps']  = $caps;
			$GLOBALS['gf_stub_posts'] = $posts;
		}
	}

	/**
	 * Print one row through the private render_row().
	 *
	 * @param array $row Result of build_row().
	 * @return string
	 */
	private function row_html( array $row ): string {
		$method = new \ReflectionMethod( Latest_Donations::class, 'render_row' );
		$method->setAccessible( true );
		ob_start();
		$method->invoke( null, $row );
		return (string) ob_get_clean();
	}

	/**
	 * A donor name, campaign and gateway with markup and quotes are printed escaped, never as markup.
	 *
	 * @return void
	 */
	public function test_row_escapes_names_and_quotes(): void {
		$html = $this->row_html(
			Latest_Donations::build_row(
				$this->input(
					array(
						'first_name'     => '<script>alert(1)</script>',
						'last_name'      => 'O"Brien \'x\'',
						'campaign_title' => '<b>Fund</b> "A"',
						'gateway'        => '<img src=x onerror=alert(1)>',
						'timestamp'      => 0,
					)
				)
			)
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt; O&quot;Brien &#039;x&#039;', $html );
		$this->assertStringContainsString( '&lt;b&gt;Fund&lt;/b&gt; &quot;A&quot;', $html );
	}

	/**
	 * The row carries the donation edit URL, and the time links to it, escaped, with the full date as its title.
	 *
	 * @return void
	 */
	public function test_time_links_to_the_donation(): void {
		$url = 'https://example.test/wp-admin/post.php?post=42&action=edit';
		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'donation_url' => $url,
					'timestamp'    => time() - 720,
				)
			)
		);

		$this->assertSame( $url, $row['donation_url'] );

		$html = $this->row_html( $row );
		$this->assertMatchesRegularExpression(
			'#<span class="gf-latest__time"><a class="gf-latest__link" href="https://example\.test/wp-admin/post\.php\?post=42&amp;action=edit" title="[^"]+">12 mins ago</a></span>#',
			$html
		);
	}

	/**
	 * A donation URL with markup or quotes is escaped in the time link.
	 *
	 * @return void
	 */
	public function test_donation_url_is_escaped(): void {
		$html = $this->row_html(
			Latest_Donations::build_row(
				$this->input(
					array(
						'donation_url' => 'https://example.test/?a="><script>x</script>',
						'timestamp'    => time() - 60,
					)
				)
			)
		);

		$this->assertStringNotContainsString( '"><script>', $html );
		$this->assertStringContainsString( 'href="https://example.test/?a=&quot;&gt;&lt;script&gt;x&lt;/script&gt;"', $html );
	}

	/**
	 * Donor, campaign and time are links with the shared link class; Unknown donor and Campaign removed are not.
	 *
	 * @return void
	 */
	public function test_links_and_non_links(): void {
		$html = $this->row_html( Latest_Donations::build_row( $this->input( array( 'timestamp' => time() - 60 ) ) ) );
		$this->assertSame( 3, substr_count( $html, 'class="gf-latest__name gf-latest__link"' ) + substr_count( $html, 'class="gf-latest__campaign gf-latest__link"' ) + substr_count( $html, '<a class="gf-latest__link"' ) );

		$html = $this->row_html(
			Latest_Donations::build_row(
				$this->input(
					array(
						'donor_id'       => 0,
						'donor_found'    => false,
						'campaign_found' => false,
						'timestamp'      => time() - 60,
					)
				)
			)
		);
		$this->assertStringNotContainsString( 'gf-latest__name gf-latest__link', $html );
		$this->assertStringNotContainsString( 'gf-latest__campaign gf-latest__link', $html );
		$this->assertStringContainsString( '<span class="gf-latest__campaign gf-latest__campaign--removed">Campaign removed</span>', $html );
		$this->assertSame( 1, substr_count( $html, '<a ' ) );
	}

	/**
	 * Run a callback with stub meta, options and filters set, and restore them after.
	 *
	 * @param array    $meta    Post meta by post ID.
	 * @param array    $options Options.
	 * @param callable $run     Callback.
	 * @return void
	 */
	private function with_stubs( array $meta, array $options, callable $run ): void {
		$saved_meta    = $GLOBALS['gf_stub_meta'] ?? null;
		$saved_hooks   = $GLOBALS['gf_stub_hooks'] ?? null;
		$saved_options = GiftFlow_Test_Option_Store::$options;

		$GLOBALS['gf_stub_meta']             = $meta;
		GiftFlow_Test_Option_Store::$options = array_merge( $saved_options, $options );

		try {
			$run();
		} finally {
			$GLOBALS['gf_stub_meta']             = $saved_meta;
			$GLOBALS['gf_stub_hooks']            = $saved_hooks;
			GiftFlow_Test_Option_Store::$options = $saved_options;
		}
	}

	/**
	 * A donor record with an email gets its URL from giftflow_get_dashboard_donor_avatar_url(); its filter can
	 * replace it; no record, no valid email or avatars off give ''.
	 *
	 * @return void
	 */
	public function test_avatar_url_comes_from_the_dashboard_helper(): void {
		$this->with_stubs(
			array(
				7 => array( '_email' => 'alex@example.test' ),
				8 => array( '_email' => 'not-an-email' ),
			),
			array( 'show_avatars' => '1' ),
			function () {
				$this->assertSame( giftflow_get_dashboard_donor_avatar_url( 7, 'alex@example.test' ), Latest_Donations::avatar_url( 7, true ) );
				$this->assertStringContainsString( 'd=404', Latest_Donations::avatar_url( 7, true ) );
				$this->assertSame( '', Latest_Donations::avatar_url( 8, true ) );
				$this->assertSame( '', Latest_Donations::avatar_url( 0, false ) );
				$this->assertSame( '', Latest_Donations::avatar_url( 7, false ) );

				add_filter(
					'giftflow_dashboard_donor_avatar_url',
					static function ( $url, $donor_id ) {
						return 7 === $donor_id ? 'https://cdn.example.test/a.png' : $url;
					},
					10,
					2
				);
				$this->assertSame( 'https://cdn.example.test/a.png', Latest_Donations::avatar_url( 7, true ) );
			}
		);

		$this->with_stubs(
			array( 7 => array( '_email' => 'alex@example.test' ) ),
			array( 'show_avatars' => '' ),
			function () {
				$this->assertSame( '', Latest_Donations::avatar_url( 7, true ) );
			}
		);
	}

	/**
	 * With a URL the avatar holds an escaped img over the initials; without a donor record or a URL, initials only.
	 *
	 * @return void
	 */
	public function test_avatar_image_markup(): void {
		$html = $this->row_html(
			Latest_Donations::build_row(
				$this->input(
					array(
						'avatar_url' => 'https://avatar.test/abc?s=64&d=404"><script>x</script>',
						'timestamp'  => 0,
					)
				)
			)
		);
		$this->assertStringContainsString( '<span class="gf-latest__avatar" aria-hidden="true">AM<img class="gf-latest__avatar-img" src="https://avatar.test/abc?s=64&amp;d=404&quot;&gt;&lt;script&gt;x&lt;/script&gt;" width="32" height="32" loading="lazy" alt="" data-initials="AM" /></span>', $html );
		$this->assertStringNotContainsString( '"><script>', $html );

		$html = $this->row_html( Latest_Donations::build_row( $this->input( array( 'timestamp' => 0 ) ) ) );
		$this->assertStringContainsString( '<span class="gf-latest__avatar" aria-hidden="true">AM</span>', $html );
		$this->assertStringNotContainsString( '<img', $html );

		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'donor_id'    => 0,
					'donor_found' => false,
					'avatar_url'  => 'https://avatar.test/x',
					'timestamp'   => 0,
				)
			)
		);
		$this->assertSame( '', $row['avatar_url'] );
		$html = $this->row_html( $row );
		$this->assertStringContainsString( '<span class="gf-latest__avatar" aria-hidden="true">?</span>', $html );
		$this->assertStringNotContainsString( '<img', $html );

		$gone = Latest_Donations::build_row(
			$this->input(
				array(
					'donor_found' => false,
					'avatar_url'  => 'https://avatar.test/x',
				)
			)
		);
		$this->assertSame( '', $gone['avatar_url'] );
	}

	/**
	 * The "!" for an unknown donor: focusable, role img with a name, described by the tooltip in the same wrapper.
	 *
	 * @return void
	 */
	public function test_unknown_donor_icon_markup(): void {
		$html = $this->row_html(
			Latest_Donations::build_row(
				$this->input(
					array(
						'donor_id'    => 0,
						'donor_found' => false,
						'timestamp'   => 0,
					)
				)
			)
		);

		$this->assertStringContainsString( 'class="gf-latest__hint" tabindex="0" role="img" aria-label="Warning" aria-describedby="gf-latest-tip-42"', $html );
		$this->assertStringContainsString( 'id="gf-latest-tip-42" role="tooltip">No donor record is linked', $html );
		$this->assertMatchesRegularExpression( '#<span class="gf-latest__hint-wrap">.*gf-latest__hint".*gf-latest__tooltip.*</span></span>#s', $html );
	}

	/**
	 * A missing campaign shows "Campaign removed" with no link.
	 *
	 * @return void
	 */
	public function test_campaign_removed(): void {
		$row = Latest_Donations::build_row(
			$this->input(
				array(
					'campaign_found' => false,
					'campaign_title' => '',
					'campaign_url'   => '',
				)
			)
		);

		$this->assertSame( 'Campaign removed', $row['campaign'] );
		$this->assertTrue( $row['campaign_removed'] );
		$this->assertSame( '', $row['campaign_url'] );
	}
}
