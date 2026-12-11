<?php
/**
 * Donation Form v2 block.
 *
 * A thin wrapper: the front-end render calls the same shortcode renderer, so the
 * block and [giftflow_donation_form_2] produce the same markup. In the block editor
 * it renders a static preview instead, because the form script does not run there.
 *
 * @package GiftFlow
 * @since 1.0.16
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the editor script, the editor styles and the block type.
 *
 * @return void
 */
function giftflow_donation_form_v2_block_register() {
	$asset_url = GIFTFLOW_PLUGIN_URL . 'assets/js/donation-form-v2-block.bundle.js';

	wp_register_script(
		'giftflow-donation-form-v2-block',
		$asset_url,
		array(
			'wp-blocks',
			'wp-block-editor',
			'wp-components',
			'wp-element',
			'wp-i18n',
			'wp-server-side-render',
			'wp-api-fetch',
			'wp-url',
			'wp-html-entities',
		),
		GIFTFLOW_VERSION,
		true
	);
	wp_set_script_translations( 'giftflow-donation-form-v2-block', 'giftflow' );

	// Registered as an editor style: the block editor loads it inside the canvas iframe, where the preview is.
	wp_register_style(
		'giftflow-donation-form-v2-editor',
		GIFTFLOW_PLUGIN_URL . 'assets/css/donation-form-v2.css',
		array(),
		GIFTFLOW_VERSION
	);

	register_block_type(
		'giftflow/donation-form-v2',
		array(
			'api_version'     => 3,
			'title'           => __( 'Donation Form v2', 'giftflow' ),
			'category'        => 'giftflow',
			'icon'            => 'money-alt',
			'description'     => __( 'Donation form (React). Inline, or a button that opens it in a popup.', 'giftflow' ),
			'editor_script'   => 'giftflow-donation-form-v2-block',
			'editor_style'    => 'giftflow-donation-form-v2-editor',
			'render_callback' => 'giftflow_donation_form_v2_block_render',
			'supports'        => array(
				'html'  => false,
				'align' => array( 'left', 'center', 'right', 'wide', 'full' ),
			),
			'attributes'      => array(
				'campaignId'      => array(
					'type'    => 'number',
					'default' => 0,
				),
				'display'         => array(
					'type'    => 'string',
					'default' => 'inline',
				),
				'buttonText'      => array(
					'type'    => 'string',
					'default' => 'Donate Now',
				),
				'buttonStyle'     => array(
					'type'    => 'string',
					'default' => 'solid',
				),
				'buttonSize'      => array(
					'type'    => 'string',
					'default' => 'md',
				),
				'buttonFullWidth' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'accent'          => array(
					'type'    => 'string',
					'default' => '',
				),
				'buttonIcon'      => array(
					'type'    => 'string',
					'default' => 'none',
				),
				'buttonVariant' => array(
					'type'    => 'string',
					'default' => 'classic',
				),
				'buttonRadius' => array(
					'type'    => 'string',
					'default' => 'soft',
				),
				'buttonIconPosition' => array(
					'type'    => 'string',
					'default' => 'before',
				),
				'defaultAmount'   => array(
					'type'    => 'number',
					'default' => 0,
				),
			),
		)
	);
}
add_action( 'init', 'giftflow_donation_form_v2_block_register' );

/**
 * Campaign for the block. 0 means automatic: the campaign the current page belongs to.
 *
 * @param array $attributes Block attributes.
 * @return int Campaign ID, or 0 when none can be resolved.
 */
function giftflow_donation_form_v2_block_campaign_id( array $attributes ) {
	$campaign_id = isset( $attributes['campaignId'] ) ? absint( $attributes['campaignId'] ) : 0;

	if ( $campaign_id ) {
		return $campaign_id;
	}

	if ( 'campaign' === get_post_type() ) {
		return (int) get_the_ID();
	}

	return 0;
}

/**
 * Whether this render comes from the block editor (ServerSideRender sends context=edit).
 *
 * @return bool
 */
function giftflow_donation_form_v2_block_is_editor_context() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only context flag from the editor's render request.
	return defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_GET['context'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['context'] ) );
}

/**
 * Render the block through the shortcode, so both always produce the same markup.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function giftflow_donation_form_v2_block_render( $attributes ) {
	if ( ! class_exists( '\GiftFlow\Frontend\Donation_Form_V2' ) ) {
		return '';
	}

	$campaign_id = giftflow_donation_form_v2_block_campaign_id( (array) $attributes );

	$display = isset( $attributes['display'] ) && 'modal' === $attributes['display'] ? 'modal' : 'inline';
	$args    = array(
		'display'           => $display,
		'button_text'       => isset( $attributes['buttonText'] ) ? (string) $attributes['buttonText'] : __( 'Donate Now', 'giftflow' ),
		'default_amount'    => isset( $attributes['defaultAmount'] ) ? (float) $attributes['defaultAmount'] : 0,
		'accent'            => \GiftFlow\Frontend\Donation_Form_V2::sanitize_accent( isset( $attributes['accent'] ) ? (string) $attributes['accent'] : '' ),
		'button_style'      => \GiftFlow\Frontend\Donation_Form_V2::sanitize_button_style( isset( $attributes['buttonStyle'] ) ? (string) $attributes['buttonStyle'] : '' ),
		'button_size'       => \GiftFlow\Frontend\Donation_Form_V2::sanitize_button_size( isset( $attributes['buttonSize'] ) ? (string) $attributes['buttonSize'] : '' ),
		'button_full_width' => ! empty( $attributes['buttonFullWidth'] ),
		'button_icon'       => \GiftFlow\Frontend\Donation_Form_V2::sanitize_button_icon( isset( $attributes['buttonIcon'] ) ? (string) $attributes['buttonIcon'] : '' ),
		'button_icon_position' => \GiftFlow\Frontend\Donation_Form_V2::sanitize_icon_position( isset( $attributes['buttonIconPosition'] ) ? (string) $attributes['buttonIconPosition'] : '' ),
		'button_variant'       => \GiftFlow\Frontend\Donation_Form_V2::sanitize_button_variant( isset( $attributes['buttonVariant'] ) ? (string) $attributes['buttonVariant'] : '' ),
		'button_radius'        => \GiftFlow\Frontend\Donation_Form_V2::sanitize_button_radius( isset( $attributes['buttonRadius'] ) ? (string) $attributes['buttonRadius'] : '' ),
	);

	if ( giftflow_donation_form_v2_block_is_editor_context() ) {
		$args['auto'] = empty( $attributes['campaignId'] );
		return giftflow_donation_form_v2_block_wrap( \GiftFlow\Frontend\Donation_Form_V2::editor_preview( $campaign_id, $args ) );
	}

	if ( ! $campaign_id ) {
		return '';
	}

	return giftflow_donation_form_v2_block_wrap(
		do_shortcode(
			sprintf(
				'[giftflow_donation_form_2 campaign_id="%1$d" display="%2$s" button_text="%3$s" default_amount="%4$s" accent="%5$s" button_style="%6$s" button_size="%7$s" button_full_width="%8$s" button_icon="%9$s" button_icon_position="%10$s" button_variant="%11$s" button_radius="%12$s"]',
				$campaign_id,
				esc_attr( $args['display'] ),
				esc_attr( str_replace( '"', '', $args['button_text'] ) ),
				esc_attr( (string) $args['default_amount'] ),
				esc_attr( $args['accent'] ),
				esc_attr( $args['button_style'] ),
				esc_attr( $args['button_size'] ),
				$args['button_full_width'] ? '1' : '0',
				esc_attr( $args['button_icon'] ),
				esc_attr( $args['button_icon_position'] ),
				esc_attr( $args['button_variant'] ),
				esc_attr( $args['button_radius'] )
			)
		)
	);
}

/**
 * Wrap the block output so the block's alignment classes (left, center, right, wide, full) apply.
 *
 * @param string $html Inner markup.
 * @return string
 */
function giftflow_donation_form_v2_block_wrap( $html ) {
	if ( '' === $html ) {
		return '';
	}

	return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes come from get_block_wrapper_attributes(); the markup is built by the escaped renderer.
}
