/**
 * Donation Form v2 block: editor side.
 *
 * Only configuration lives here. The frontend markup comes from the PHP render
 * callback, which calls the same shortcode as [giftflow_donation_form_2].
 *
 * @package
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

const h = createElement;

function Edit( { attributes, setAttributes } ) {
	const { campaignId, display, buttonText, defaultAmount } = attributes;
	const blockProps = useBlockProps();

	return h(
		'div',
		blockProps,
		h(
			InspectorControls,
			null,
			h(
				PanelBody,
				{ title: __( 'Donation form', 'giftflow' ), initialOpen: true },
				h( TextControl, {
					label: __( 'Campaign ID', 'giftflow' ),
					type: 'number',
					min: 0,
					value: campaignId || '',
					onChange: ( value ) =>
						setAttributes( {
							campaignId: parseInt( value, 10 ) || 0,
						} ),
					help: __(
						'The campaign this form donates to.',
						'giftflow'
					),
				} ),
				h( SelectControl, {
					label: __( 'Display', 'giftflow' ),
					value: display,
					options: [
						{ label: __( 'Inline', 'giftflow' ), value: 'inline' },
						{
							label: __( 'Button opens a popup', 'giftflow' ),
							value: 'modal',
						},
					],
					onChange: ( value ) => setAttributes( { display: value } ),
				} ),
				'modal' === display &&
					h( TextControl, {
						label: __( 'Button text', 'giftflow' ),
						value: buttonText,
						onChange: ( value ) =>
							setAttributes( { buttonText: value } ),
					} ),
				h( TextControl, {
					label: __( 'Default amount', 'giftflow' ),
					type: 'number',
					min: 0,
					value: defaultAmount || '',
					onChange: ( value ) =>
						setAttributes( {
							defaultAmount: parseFloat( value ) || 0,
						} ),
					help: __(
						'Optional. Pre-selects this amount when it is one of the presets.',
						'giftflow'
					),
				} )
			)
		),
		campaignId
			? h( ServerSideRender, {
					block: 'giftflow/donation-form-v2',
					attributes,
			  } )
			: h(
					'p',
					{ className: 'giftflow-block-placeholder' },
					__(
						'Enter a campaign ID in the block settings.',
						'giftflow'
					)
			  )
	);
}

registerBlockType( 'giftflow/donation-form-v2', {
	edit: Edit,
	save: () => null,
} );
