/**
 * Donation Form v2 block: editor side.
 *
 * Only configuration lives here. The editor shows a static preview rendered by PHP
 * (the form script does not run in the editor); the live form is rendered on the page.
 *
 * @package
 */
/* @jsxRuntime classic */
/* @jsx h */
import { registerBlockType } from '@wordpress/blocks';
import {
	InspectorControls,
	useBlockProps,
	useSettings,
} from '@wordpress/block-editor';
import {
	BaseControl,
	ColorPalette,
	ComboboxControl,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import {
	createElement as h,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { decodeEntities } from '@wordpress/html-entities';
import ServerSideRender from '@wordpress/server-side-render';

const AUTOMATIC = '0';

function campaignLabel( campaign ) {
	const title = decodeEntities( campaign.title?.rendered || '' );
	return `${ title || __( 'Untitled campaign', 'giftflow' ) } (#${
		campaign.id
	})`;
}

/**
 * Debounce a value, so the campaign search does not request on every keystroke.
 *
 * @param {*}      value Value to debounce.
 * @param {number} delay Milliseconds to wait.
 * @return {*} The debounced value.
 */
function useDebounced( value, delay ) {
	const [ debounced, setDebounced ] = useState( value );

	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );

	return debounced;
}

/**
 * Campaign options for the combobox: the search results, plus the selected campaign
 * so its name shows even when it is not in the current results.
 *
 * @param {number} campaignId Selected campaign ID, 0 for automatic.
 * @param {string} search     Search text.
 * @return {Array} Combobox options.
 */
function useCampaignOptions( campaignId, search ) {
	const [ options, setOptions ] = useState( [] );
	const [ selected, setSelected ] = useState( null );

	useEffect( () => {
		let active = true;

		apiFetch( {
			path: addQueryArgs( '/wp/v2/campaign', {
				search,
				per_page: 20,
				status: 'publish',
				orderby: 'title',
				order: 'asc',
				_fields: 'id,title',
			} ),
		} )
			.then( ( items ) => {
				if ( active ) {
					setOptions(
						items.map( ( item ) => ( {
							value: String( item.id ),
							label: campaignLabel( item ),
						} ) )
					);
				}
			} )
			.catch( () => {
				if ( active ) {
					setOptions( [] );
				}
			} );

		return () => {
			active = false;
		};
	}, [ search ] );

	useEffect( () => {
		let active = true;

		if ( ! campaignId ) {
			setSelected( null );
			return undefined;
		}

		apiFetch( {
			path: addQueryArgs( `/wp/v2/campaign/${ campaignId }`, {
				_fields: 'id,title',
			} ),
		} )
			.then( ( item ) => {
				if ( active ) {
					setSelected( {
						value: String( item.id ),
						label: campaignLabel( item ),
					} );
				}
			} )
			.catch( () => {
				if ( active ) {
					setSelected( null );
				}
			} );

		return () => {
			active = false;
		};
	}, [ campaignId ] );

	const merged = [ ...options ];
	if (
		selected &&
		! merged.some( ( option ) => option.value === selected.value )
	) {
		merged.unshift( selected );
	}

	return merged;
}

function Edit( { attributes, setAttributes } ) {
	const {
		campaignId,
		display,
		buttonText,
		buttonStyle,
		buttonSize,
		buttonFullWidth,
		buttonIcon,
		buttonIconPosition,
		buttonVariant,
		buttonRadius,
		accent,
		defaultAmount,
	} = attributes;
	const blockProps = useBlockProps();

	const [ search, setSearch ] = useState( '' );
	const debouncedSearch = useDebounced( search, 250 );
	const campaignOptions = useCampaignOptions( campaignId, debouncedSearch );

	// Theme palette first (theme.json), then the core defaults.
	const paletteSettings = useSettings( 'color.palette' );
	const [ , themePalette, defaultPalette ] = Array.isArray( paletteSettings )
		? paletteSettings
		: [];
	const palette =
		( themePalette && themePalette.length && themePalette ) ||
		defaultPalette ||
		[];

	const accentHex =
		accent && accent.startsWith( '#' )
			? accent
			: palette.find( ( color ) => color.slug === accent )?.color;

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Campaign', 'giftflow' ) }
					initialOpen={ true }
				>
					<ComboboxControl
						label={ __( 'Campaign', 'giftflow' ) }
						value={ String( campaignId || AUTOMATIC ) }
						options={ [
							{
								value: AUTOMATIC,
								label: __(
									'Automatic: the campaign this page belongs to',
									'giftflow'
								),
							},
							...campaignOptions,
						] }
						onFilterValueChange={ setSearch }
						onChange={ ( value ) =>
							setAttributes( {
								campaignId: parseInt( value, 10 ) || 0,
							} )
						}
						help={ __(
							'Search by campaign name. Automatic works inside a campaign template.',
							'giftflow'
						) }
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Display', 'giftflow' ) }
					initialOpen={ true }
				>
					<SelectControl
						label={ __( 'Display', 'giftflow' ) }
						value={ display }
						options={ [
							{
								label: __( 'Inline form', 'giftflow' ),
								value: 'inline',
							},
							{
								label: __(
									'Button that opens a popup',
									'giftflow'
								),
								value: 'modal',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { display: value } )
						}
					/>

					{ 'modal' === display && (
						<>
							<TextControl
								label={ __( 'Button text', 'giftflow' ) }
								value={ buttonText }
								onChange={ ( value ) =>
									setAttributes( { buttonText: value } )
								}
							/>
							<SelectControl
								label={ __( 'Button design', 'giftflow' ) }
								value={ buttonVariant }
								options={ [
									{
										label: __( 'Classic', 'giftflow' ),
										value: 'classic',
									},
									{
										label: __( 'Glow', 'giftflow' ),
										value: 'glow',
									},
									{
										label: __( 'Fly', 'giftflow' ),
										value: 'fly',
									},
									{
										label: __( 'Chevron', 'giftflow' ),
										value: 'chevron',
									},
									{
										label: __( 'Wipe', 'giftflow' ),
										value: 'wipe',
									},
								] }
								help={ __(
									'Special designs use the accent colour and their own motion. Only the button text can be changed.',
									'giftflow'
								) }
								onChange={ ( value ) =>
									setAttributes( { buttonVariant: value } )
								}
							/>
							{ 'classic' === buttonVariant && (
								<>
									<SelectControl
										label={ __(
											'Button style',
											'giftflow'
										) }
										value={ buttonStyle }
										options={ [
											{
												label: __(
													'Solid',
													'giftflow'
												),
												value: 'solid',
											},
											{
												label: __(
													'Outline',
													'giftflow'
												),
												value: 'outline',
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												buttonStyle: value,
											} )
										}
									/>
									<SelectControl
										label={ __(
											'Button size',
											'giftflow'
										) }
										value={ buttonSize }
										options={ [
											{
												label: __(
													'Small',
													'giftflow'
												),
												value: 'sm',
											},
											{
												label: __(
													'Medium',
													'giftflow'
												),
												value: 'md',
											},
											{
												label: __(
													'Large',
													'giftflow'
												),
												value: 'lg',
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												buttonSize: value,
											} )
										}
									/>
									<SelectControl
										label={ __(
											'Border radius',
											'giftflow'
										) }
										value={ buttonRadius }
										options={ [
											{
												label: __(
													'Square',
													'giftflow'
												),
												value: 'square',
											},
											{
												label: __(
													'Soft (default)',
													'giftflow'
												),
												value: 'soft',
											},
											{
												label: __(
													'Rounded',
													'giftflow'
												),
												value: 'rounded',
											},
											{
												label: __( 'Pill', 'giftflow' ),
												value: 'pill',
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												buttonRadius: value,
											} )
										}
									/>
									<SelectControl
										label={ __(
											'Button icon',
											'giftflow'
										) }
										value={ buttonIcon }
										options={ [
											{
												label: __( 'None', 'giftflow' ),
												value: 'none',
											},
											{
												label: __(
													'Heart',
													'giftflow'
												),
												value: 'heart',
											},
											{
												label: __( 'Gift', 'giftflow' ),
												value: 'gift',
											},
											{
												label: __(
													'Arrow',
													'giftflow'
												),
												value: 'arrow',
											},
											{
												label: __(
													'Lock (secure)',
													'giftflow'
												),
												value: 'lock',
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												buttonIcon: value,
											} )
										}
									/>
									{ 'none' !== buttonIcon && (
										<SelectControl
											label={ __(
												'Icon position',
												'giftflow'
											) }
											value={ buttonIconPosition }
											options={ [
												{
													label: __(
														'Before the text',
														'giftflow'
													),
													value: 'before',
												},
												{
													label: __(
														'After the text',
														'giftflow'
													),
													value: 'after',
												},
											] }
											onChange={ ( value ) =>
												setAttributes( {
													buttonIconPosition: value,
												} )
											}
										/>
									) }
									<ToggleControl
										label={ __( 'Full width', 'giftflow' ) }
										checked={ buttonFullWidth }
										onChange={ ( value ) =>
											setAttributes( {
												buttonFullWidth: value,
											} )
										}
									/>
								</>
							) }
						</>
					) }
				</PanelBody>

				<PanelBody
					title={ __( 'Appearance', 'giftflow' ) }
					initialOpen={ true }
				>
					<BaseControl
						id="gf-donation-form-v2-accent"
						label={ __( 'Accent colour', 'giftflow' ) }
						help={ __(
							'Theme palette colours first. Choose a custom colour if you need one. Clear it to use the plugin default.',
							'giftflow'
						) }
					>
						<ColorPalette
							colors={ palette.map( ( { name, color } ) => ( {
								name,
								color,
							} ) ) }
							value={ accentHex }
							clearable={ true }
							onChange={ ( hex ) => {
								if ( ! hex ) {
									setAttributes( { accent: '' } );
									return;
								}
								const match = palette.find(
									( color ) =>
										color.color.toLowerCase() ===
										hex.toLowerCase()
								);
								setAttributes( {
									accent: match ? match.slug : hex,
								} );
							} }
						/>
					</BaseControl>
				</PanelBody>

				<PanelBody
					title={ __( 'Defaults', 'giftflow' ) }
					initialOpen={ false }
				>
					<TextControl
						label={ __( 'Default amount', 'giftflow' ) }
						type="number"
						min={ 0 }
						value={ defaultAmount || '' }
						onChange={ ( value ) =>
							setAttributes( {
								defaultAmount: parseFloat( value ) || 0,
							} )
						}
						help={ __(
							'Optional. Pre-selects this amount when it is one of the presets.',
							'giftflow'
						) }
					/>
				</PanelBody>
			</InspectorControls>

			<ServerSideRender
				block="giftflow/donation-form-v2"
				attributes={ attributes }
			/>
		</div>
	);
}

registerBlockType( 'giftflow/donation-form-v2', {
	edit: Edit,
	save: () => null,
} );
