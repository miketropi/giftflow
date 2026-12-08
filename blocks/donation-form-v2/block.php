<?php
/**
 * Donation Form v2 block (phase 2 of the donation form v2 spec).
 *
 * A thin wrapper: the render callback calls the same shortcode renderer, so the
 * block and [giftflow_donation_form_2] always produce the same markup.
 *
 * @package GiftFlow
 * @since 1.0.16
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the editor script and the block type.
 *
 * @return void
 */
function giftflow_donation_form_v2_block_register() {
	$asset_url = GIFTFLOW_PLUGIN_URL . 'assets/js/donation-form-v2-block.bundle.js';

	wp_register_script(
		'giftflow-donation-form-v2-block',
		$asset_url,
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
		GIFTFLOW_VERSION,
		true
	);
	wp_set_script_translations( 'giftflow-donation-form-v2-block', 'giftflow' );

	register_block_type(
		'giftflow/donation-form-v2',
		array(
			'api_version'     => 3,
			'title'           => __( 'Donation Form v2', 'giftflow' ),
			'category'        => 'giftflow',
			'icon'            => 'money-alt',
			'description'     => __( 'Donation form (React). Inline or as a button that opens it in a popup.', 'giftflow' ),
			'editor_script'   => 'giftflow-donation-form-v2-block',
			'render_callback' => 'giftflow_donation_form_v2_block_render',
			'supports'        => array(
				'html'  => false,
				'align' => array( 'wide', 'full' ),
			),
			'attributes'      => array(
				'campaignId'    => array(
					'type'    => 'number',
					'default' => 0,
				),
				'display'       => array(
					'type'    => 'string',
					'default' => 'inline',
				),
				'buttonText'    => array(
					'type'    => 'string',
					'default' => 'Donate Now',
				),
				'defaultAmount' => array(
					'type'    => 'number',
					'default' => 0,
				),
			),
		)
	);
}
add_action( 'init', 'giftflow_donation_form_v2_block_register' );

/**
 * Render the block through the shortcode, so both always produce the same markup.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function giftflow_donation_form_v2_block_render( $attributes ) {
	$campaign_id = isset( $attributes['campaignId'] ) ? absint( $attributes['campaignId'] ) : 0;
	if ( ! $campaign_id ) {
		return '';
	}

	$display        = isset( $attributes['display'] ) && 'modal' === $attributes['display'] ? 'modal' : 'inline';
	$button_text    = isset( $attributes['buttonText'] ) ? str_replace( '"', '', (string) $attributes['buttonText'] ) : '';
	$default_amount = isset( $attributes['defaultAmount'] ) ? (float) $attributes['defaultAmount'] : 0;

	return do_shortcode(
		sprintf(
			'[giftflow_donation_form_2 campaign_id="%d" display="%s" button_text="%s" default_amount="%s"]',
			$campaign_id,
			esc_attr( $display ),
			esc_attr( $button_text ),
			esc_attr( (string) $default_amount )
		)
	);
}
