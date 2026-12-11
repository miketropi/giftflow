<?php
/**
 * Donation Form v2 block: automatic campaign, accent and button options, editor preview.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Integration;

use GiftFlow\Frontend\Donation_Form_V2;

require_once dirname( __DIR__, 2 ) . '/blocks/donation-form-v2/block.php';

/**
 * Covers the block's render path and the markup it shares with the shortcode.
 */
final class DonationFormV2BlockTest extends \WP_UnitTestCase {

	/**
	 * Create an open campaign.
	 *
	 * @param string $title Campaign title.
	 * @return int Campaign ID.
	 */
	private function campaign( string $title = 'Clean water' ): int {
		return (int) $this->factory->post->create(
			array(
				'post_type'   => 'campaign',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}

	/**
	 * Accent values are limited to hex colours and theme preset references.
	 *
	 * @return void
	 */
	public function test_accent_accepts_hex_and_presets_only(): void {
		$this->assertSame( '#12ab34', Donation_Form_V2::sanitize_accent( '#12AB34' ) );
		$this->assertSame( '#abc', Donation_Form_V2::sanitize_accent( '#abc' ) );
		$this->assertSame( 'var(--wp--preset--color--primary)', Donation_Form_V2::sanitize_accent( 'primary' ) );
		$this->assertSame( 'var(--wp--preset--color--accent-1)', Donation_Form_V2::sanitize_accent( 'var(--wp--preset--color--accent-1)' ) );
		$this->assertSame( '', Donation_Form_V2::sanitize_accent( 'red; background: url(x)' ) );
		$this->assertSame( '', Donation_Form_V2::sanitize_accent( '#12' ) );
		$this->assertSame( '', Donation_Form_V2::sanitize_accent( 'javascript:alert(1)' ) );
	}

	/**
	 * Unknown button options fall back to the defaults.
	 *
	 * @return void
	 */
	public function test_button_options_fall_back_to_defaults(): void {
		$this->assertSame( 'outline', Donation_Form_V2::sanitize_button_style( 'outline' ) );
		$this->assertSame( 'solid', Donation_Form_V2::sanitize_button_style( 'neon' ) );
		$this->assertSame( 'lg', Donation_Form_V2::sanitize_button_size( 'lg' ) );
		$this->assertSame( 'md', Donation_Form_V2::sanitize_button_size( 'xl' ) );
	}

	/**
	 * Automatic campaign mode resolves to the campaign the page belongs to.
	 *
	 * @return void
	 */
	public function test_automatic_campaign_resolves_on_a_campaign_page(): void {
		$campaign_id = $this->campaign();

		global $post;
		$post = get_post( $campaign_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId' => 0,
				'display' => 'modal',
			)
		);

		wp_reset_postdata();

		$this->assertStringContainsString( 'data-campaign-id="' . $campaign_id . '"', $html );
	}

	/**
	 * Automatic mode renders nothing on the front end when no campaign is in context.
	 *
	 * @return void
	 */
	public function test_automatic_campaign_is_empty_outside_a_campaign(): void {
		$page_id = (int) $this->factory->post->create(
			array(
				'post_type' => 'page',
				'post_status' => 'publish',
			)
		);

		global $post;
		$post = get_post( $page_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId' => 0,
				'display' => 'modal',
			)
		);

		wp_reset_postdata();

		$this->assertSame( '', $html );
	}

	/**
	 * Button style, size, full width and accent reach the trigger markup, and the modal reads the accent.
	 *
	 * @return void
	 */
	public function test_modal_trigger_carries_button_options_and_accent(): void {
		$campaign_id = $this->campaign();

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'      => $campaign_id,
				'display'         => 'modal',
				'buttonText'      => 'Give now',
				'buttonStyle'     => 'outline',
				'buttonSize'      => 'lg',
				'buttonFullWidth' => true,
				'accent'          => '#12ab34',
			)
		);

		$this->assertStringContainsString( 'gf-v2-trigger--outline', $html );
		$this->assertStringContainsString( 'gf-v2-trigger--lg', $html );
		$this->assertStringContainsString( 'gf-v2-trigger--block', $html );
		$this->assertStringContainsString( 'data-accent="#12ab34"', $html );
		$this->assertStringContainsString( 'style="--gf-v2-accent:#12ab34"', $html );
		$this->assertStringContainsString( 'Give now', $html );
	}

	/**
	 * The inline form carries the accent on its container.
	 *
	 * @return void
	 */
	public function test_inline_form_carries_the_accent(): void {
		$campaign_id = $this->campaign();

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId' => $campaign_id,
				'display'    => 'inline',
				'accent'     => 'primary',
			)
		);

		$this->assertStringContainsString( 'giftflow-form-v2', $html );
		$this->assertStringContainsString( 'style="--gf-v2-accent:var(--wp--preset--color--primary)"', $html );
	}

	/**
	 * The editor preview: a hint when no campaign is chosen, a skeleton for the inline template,
	 * and only the button for the button template.
	 *
	 * @return void
	 */
	public function test_editor_preview_is_a_skeleton_inline_and_the_button_for_modal(): void {
		// Inline without a campaign: the skeleton, and a note because the block is set to Automatic.
		$empty_inline = Donation_Form_V2::editor_preview(
			0,
			array(
				'display' => 'inline',
				'auto' => true,
			)
		);
		$this->assertStringContainsString( 'gf-v2-preview--skeleton', $empty_inline );
		$this->assertStringContainsString( 'gf-v2-preview__note-line', $empty_inline );

		$campaign_id = $this->campaign( 'Books for schools' );

		// A chosen campaign with no note: the skeleton carries no campaign content.
		$inline = Donation_Form_V2::editor_preview( $campaign_id, array( 'display' => 'inline' ) );
		$this->assertStringContainsString( 'gf-v2-preview--skeleton', $inline );
		$this->assertStringNotContainsString( 'Books for schools', $inline );
		$this->assertStringNotContainsString( 'gf-v2-preview__note-line', $inline );

		// Automatic: the note names the campaign the form loads for.
		$auto_inline = Donation_Form_V2::editor_preview(
			$campaign_id,
			array(
				'display' => 'inline',
				'auto' => true,
			)
		);
		$this->assertStringContainsString( 'gf-v2-preview__note-line', $auto_inline );
		$this->assertStringContainsString( 'Books for schools', $auto_inline );

		$modal = Donation_Form_V2::editor_preview(
			$campaign_id,
			array(
				'display'     => 'modal',
				'button_text' => 'Give now',
			)
		);
		$this->assertStringContainsString( 'gf-v2-trigger', $modal );
		$this->assertStringContainsString( 'Give now', $modal );
		$this->assertStringNotContainsString( 'gf-v2-skel', $modal );
		$this->assertStringNotContainsString( ' disabled', $modal );

		// Button without a campaign: still the configured button, not disabled, with the Automatic note.
		$empty_modal = Donation_Form_V2::editor_preview(
			0,
			array(
				'display'     => 'modal',
				'button_text' => 'Give now',
				'auto'        => true,
			)
		);
		$this->assertStringContainsString( 'gf-v2-trigger', $empty_modal );
		$this->assertStringContainsString( 'Give now', $empty_modal );
		$this->assertStringNotContainsString( ' disabled', $empty_modal );
		$this->assertStringContainsString( 'gf-v2-preview__note-line', $empty_modal );
	}

	/**
	 * Alignment reaches the block wrapper, so left, centre, right, wide and full all apply.
	 *
	 * @return void
	 */
	public function test_alignment_is_applied_to_the_block_wrapper(): void {
		$campaign_id = $this->campaign();

		foreach ( array( 'left', 'center', 'right', 'wide', 'full' ) as $align ) {
			$html = do_blocks(
				'<!-- wp:giftflow/donation-form-v2 {"campaignId":' . $campaign_id . ',"display":"modal","align":"' . $align . '"} /-->'
			);

			$this->assertStringContainsString( 'align' . $align, $html, 'align ' . $align );
			$this->assertStringContainsString( 'wp-block-giftflow-donation-form-v2', $html );
		}
	}

	/**
	 * Icons: fixed set only, placed before or after the label.
	 *
	 * @return void
	 */
	public function test_icons_are_limited_and_placed_before_or_after_the_label(): void {
		$this->assertSame( 'lock', Donation_Form_V2::sanitize_button_icon( 'lock' ) );
		$this->assertSame( 'none', Donation_Form_V2::sanitize_button_icon( '<svg onload=x>' ) );
		$this->assertSame( 'after', Donation_Form_V2::sanitize_icon_position( 'after' ) );
		$this->assertSame( 'before', Donation_Form_V2::sanitize_icon_position( 'middle' ) );

		$campaign_id = $this->campaign();

		$before = giftflow_donation_form_v2_block_render(
			array(
				'campaignId' => $campaign_id,
				'display'    => 'modal',
				'buttonText' => 'Give',
				'buttonIcon' => 'heart',
			)
		);
		$after  = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'         => $campaign_id,
				'display'            => 'modal',
				'buttonText'         => 'Give',
				'buttonIcon'         => 'heart',
				'buttonIconPosition' => 'after',
			)
		);

		$this->assertMatchesRegularExpression( '/>\s*<svg class="gf-v2-trigger__icon".*?<\/svg><span>Give<\/span>/s', $before );
		$this->assertMatchesRegularExpression( '/<span>Give<\/span><svg class="gf-v2-trigger__icon"/', $after );
		$this->assertStringContainsString( 'gf-v2-trigger--icon-after', $after );
	}

	/**
	 * Special designs: own markup and classes, classic options ignored, label kept, script enqueued only then.
	 *
	 * @return void
	 */
	/**
	 * The popup config starts on the requested donation type when it is offered, and on the first type otherwise.
	 * Guests can pre-fill the donor; logged-in visitors always use their own account details.
	 *
	 * @return void
	 */
	public function test_config_honours_the_requested_type_and_donor_for_guests_only(): void {
		$campaign_id = $this->campaign();
		update_post_meta( $campaign_id, '_one_time', 1 );

		$config = Donation_Form_V2::build_config(
			$campaign_id,
			array(
				'donation_type' => 'one-time',
				'donor_name'    => 'Ada Donor',
				'donor_email'   => 'ada@example.com',
			)
		);
		$this->assertSame( 'one-time', $config['initialType'] );
		$this->assertSame( 'Ada Donor', $config['donor']['name'] );
		$this->assertSame( 'ada@example.com', $config['donor']['email'] );

		$fallback = Donation_Form_V2::build_config( $campaign_id, array( 'donation_type' => 'recurring' ) );
		$this->assertSame( 'one-time', $fallback['initialType'] );

		$user_id = $this->factory->user->create(
			array(
				'display_name' => 'Logged In',
				'user_email'   => 'member@example.com',
			)
		);
		wp_set_current_user( $user_id );
		$member = Donation_Form_V2::build_config(
			$campaign_id,
			array(
				'donor_name' => 'Ignored',
				'donor_email' => 'ignored@example.com',
			)
		);
		wp_set_current_user( 0 );

		$this->assertSame( 'Logged In', $member['donor']['name'] );
		$this->assertSame( 'member@example.com', $member['donor']['email'] );
		$this->assertTrue( $member['donor']['readonly'] );
	}

	/**
	 * Border radius is limited to the known values and only styles the classic button.
	 */
	public function test_border_radius_is_limited_and_applied_to_the_classic_button(): void {
		$campaign_id = $this->campaign();

		$this->assertSame( 'pill', Donation_Form_V2::sanitize_button_radius( 'pill' ) );
		$this->assertSame( 'soft', Donation_Form_V2::sanitize_button_radius( '999px; background:red' ) );

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'   => $campaign_id,
				'display'      => 'modal',
				'buttonRadius' => 'rounded',
			)
		);
		$this->assertStringContainsString( 'gf-v2-trigger--radius-rounded', $html );

		$default = giftflow_donation_form_v2_block_render(
			array(
				'campaignId' => $campaign_id,
				'display'    => 'modal',
			)
		);
		$this->assertStringContainsString( 'gf-v2-trigger--radius-soft', $default );

		$special = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'     => $campaign_id,
				'display'        => 'modal',
				'buttonVariant'  => 'glow',
				'buttonRadius'   => 'square',
			)
		);
		$this->assertStringNotContainsString( 'radius-', $special );
	}

	/**
	 * A special design replaces the classic markup and enqueues the motion script.
	 */
	public function test_special_design_replaces_classic_markup_and_enqueues_motion(): void {
		$campaign_id = $this->campaign();

		$this->assertSame( 'fly', Donation_Form_V2::sanitize_button_variant( 'fly' ) );
		$this->assertSame( 'classic', Donation_Form_V2::sanitize_button_variant( '<script>' ) );

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'   => $campaign_id,
				'display'      => 'modal',
				'buttonText'   => 'Give <b>now</b>',
				'buttonVariant' => 'chevron',
				'buttonStyle'  => 'outline',
				'buttonIcon'   => 'heart',
			)
		);

		$this->assertStringContainsString( 'gf-v2-trigger--special', $html );
		$this->assertStringContainsString( 'gf-v2-trigger--chevron', $html );
		$this->assertStringContainsString( 'data-variant="chevron"', $html );
		$this->assertStringNotContainsString( 'gf-v2-trigger--outline', $html );
		$this->assertStringNotContainsString( 'gf-v2-trigger--icon-', $html );
		$this->assertStringContainsString( 'gf-v2-special__chevs', $html );
		$this->assertStringContainsString( 'Give &lt;b&gt;now&lt;/b&gt;', $html, 'label is escaped' );
		$this->assertTrue( wp_script_is( 'giftflow-donation-form-v2-special', 'enqueued' ) );
	}

	/**
	 * Classic stays the default, and an unknown design falls back to it.
	 *
	 * @return void
	 */
	public function test_classic_and_unknown_designs_keep_the_classic_button(): void {
		$campaign_id = $this->campaign();
		wp_dequeue_script( 'giftflow-donation-form-v2-special' );

		$html = giftflow_donation_form_v2_block_render(
			array(
				'campaignId'    => $campaign_id,
				'display'       => 'modal',
				'buttonVariant' => 'fireworks',
			)
		);

		$this->assertStringContainsString( 'gf-v2-trigger--solid', $html );
		$this->assertStringNotContainsString( 'gf-v2-trigger--special', $html );
		$this->assertFalse( wp_script_is( 'giftflow-donation-form-v2-special', 'enqueued' ) );
	}
}
