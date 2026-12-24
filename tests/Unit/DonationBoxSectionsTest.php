<?php
/**
 * Transaction Details box: the shared `giftflow_donation_box_sections` hook and Free's gateway sections on it.
 *
 * @package GiftFlow
 */

namespace GiftFlow\Tests\Unit;

use GiftFlow\Admin\MetaBoxes\Donation_Transaction_Meta;
use PHPUnit\Framework\TestCase;

$giftflow_root = dirname( __DIR__, 2 );
require_once $giftflow_root . '/admin/includes/meta-boxes/class-base-meta-box.php';
require_once $giftflow_root . '/admin/includes/meta-boxes/class-donation-transaction-meta.php';

/**
 * Covers the section hook and the Stripe and PayPal recurring sections.
 */
final class DonationBoxSectionsTest extends TestCase {

	/**
	 * Empty hook and meta stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
	}

	/**
	 * Reset shared state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$GLOBALS['gf_stub_hooks'] = array();
		$GLOBALS['gf_stub_meta']  = array();
		parent::tearDown();
	}

	/**
	 * The box without its fields (they need the field renderer), so the test sees the sections only.
	 *
	 * @return Donation_Transaction_Meta
	 */
	private function box(): Donation_Transaction_Meta {
		return new class() extends Donation_Transaction_Meta {
			/**
			 * No fields.
			 *
			 * @return array
			 */
			protected function get_fields() {
				return array();
			}
		};
	}

	/**
	 * A donation post object.
	 *
	 * @param int                  $id   Post ID.
	 * @param array<string, mixed> $meta Meta values.
	 * @return \stdClass
	 */
	private function donation( int $id, array $meta = array() ): \stdClass {
		$GLOBALS['gf_stub_meta'][ $id ] = $meta;
		$post                           = new \stdClass();
		$post->ID                       = $id;
		$post->post_type                = 'donation';

		return $post;
	}

	/**
	 * Render the box and return its HTML.
	 *
	 * @param Donation_Transaction_Meta $box  Box.
	 * @param \stdClass                 $post Donation.
	 * @return string
	 */
	private function render( Donation_Transaction_Meta $box, \stdClass $post ): string {
		ob_start();
		$box->render_meta_box( $post );

		return (string) ob_get_clean();
	}

	/**
	 * The box registers Free's two sections on the hook, Stripe first.
	 *
	 * @return void
	 */
	public function test_box_registers_free_sections_on_the_hook(): void {
		$this->box();

		$this->assertSame(
			array(
				array( Donation_Transaction_Meta::class, 'render_stripe_recurring_section' ),
				array( Donation_Transaction_Meta::class, 'render_paypal_recurring_section' ),
			),
			$GLOBALS['gf_stub_hooks']['giftflow_donation_box_sections']
		);
	}

	/**
	 * The box fires the hook once, with the donation post, and a section's output lands inside the box.
	 *
	 * @return void
	 */
	public function test_hook_receives_the_donation_post(): void {
		$box   = $this->box();
		$post  = $this->donation( 501 );
		$calls = array();

		add_action(
			'giftflow_donation_box_sections',
			static function ( $received ) use ( &$calls ) {
				$calls[] = $received;
				echo '<div class="giftflow-test-section"></div>';
			}
		);

		$html = $this->render( $box, $post );

		$this->assertCount( 1, $calls );
		$this->assertSame( $post, $calls[0] );
		$this->assertStringContainsString( 'giftflow-test-section', $html );
		$this->assertStringNotContainsString( 'giftflow-recurring-details', $html );
	}

	/**
	 * The Stripe section still renders its details and the AJAX cancel button on a Stripe subscription parent.
	 *
	 * @return void
	 */
	public function test_stripe_section_renders_for_a_stripe_subscription(): void {
		$html = $this->render(
			$this->box(),
			$this->donation(
				502,
				array(
					'_is_subscription_parent' => '1',
					'_stripe_subscription_id' => 'sub_123',
					'_recurring_status'       => 'active',
					'_recurring_interval'     => 'monthly',
				)
			)
		);

		$this->assertStringContainsString( 'Recurring (Stripe)', $html );
		$this->assertStringContainsString( 'https://dashboard.stripe.com/subscriptions/sub_123', $html );
		$this->assertStringContainsString( 'class="button giftflow-cancel-subscription" data-donation-id="502"', $html );
		$this->assertStringContainsString( "action: 'giftflow_stripe_cancel_subscription'", $html );
		$this->assertStringNotContainsString( 'Recurring (PayPal)', $html );
	}

	/**
	 * The PayPal section still renders on a PayPal subscription parent, and only there.
	 *
	 * @return void
	 */
	public function test_paypal_section_renders_only_for_its_own_donation(): void {
		$meta = array(
			'_is_subscription_parent' => '1',
			'_paypal_subscription_id' => 'I-ABC',
			'_paypal_plan_id'         => 'P-1',
			'_payment_method'         => 'paypal',
			'_recurring_status'       => 'active',
		);

		$html = $this->render( $this->box(), $this->donation( 503, $meta ) );

		$this->assertStringContainsString( 'Recurring (PayPal)', $html );
		$this->assertStringContainsString( '<code>I-ABC</code>', $html );
		$this->assertStringContainsString( '<code>P-1</code>', $html );
		$this->assertStringContainsString( 'class="button giftflow-cancel-paypal-subscription" data-donation-id="503"', $html );
		$this->assertStringContainsString( "action: 'giftflow_paypal_cancel_subscription'", $html );
		$this->assertStringNotContainsString( 'Recurring (Stripe)', $html );

		$meta['_payment_method'] = 'stripe';
		$other                   = $this->render( $this->box(), $this->donation( 504, $meta ) );

		$this->assertStringNotContainsString( 'Recurring (PayPal)', $other );
	}
}
