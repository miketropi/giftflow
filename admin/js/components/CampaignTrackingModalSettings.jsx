import { useEffect, useMemo, useRef, useState } from 'react';
import Modal from './Modal';
import { getCampaigns } from '../ulti/api';
import { useDashboardStore } from '../stores/useDashboardStore';

const STATUS_LABELS = {
	active: 'Active',
	closed: 'Closed',
	completed: 'Completed',
	pending: 'Pending',
};

// Campaign titles come from the_title and can hold entities such as &#8217;.
function plainText( html ) {
	const doc = new window.DOMParser().parseFromString(
		String( html || '' ),
		'text/html'
	);
	return doc.body.textContent || '';
}

export default function CampaignTrackingModalSettings( {
	isOpen,
	onClose,
	tracked,
} ) {
	const saveTracked = useDashboardStore( ( state ) => state.saveTracked );
	const max = tracked?.max || 6;
	const unavailable = useMemo(
		() => tracked?.unavailable || [],
		[ tracked ]
	);
	const unavailableIds = useMemo(
		() => unavailable.map( ( item ) => Number( item.id ) ),
		[ unavailable ]
	);

	const [ campaigns, setCampaigns ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( null );
	const [ saveError, setSaveError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ search, setSearch ] = useState( '' );
	const [ selected, setSelected ] = useState( [] );
	const searchRef = useRef( null );

	// Each opening starts from the saved selection; unavailable IDs stay checked so the admin removes them.
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		setSelected( [
			...( tracked?.selection || [] ).map( Number ),
			...unavailableIds,
		] );
		setSearch( '' );
		setSaveError( null );
		setLoading( true );
		setLoadError( null );

		let cancelled = false;
		getCampaigns( { per_page: -1 } )
			.then( ( data ) => {
				if ( ! cancelled ) {
					setCampaigns( Array.isArray( data ) ? data : [] );
				}
			} )
			.catch( ( error ) => {
				if ( ! cancelled ) {
					setLoadError(
						error?.message || 'Failed to load campaigns'
					);
				}
			} )
			.finally( () => {
				if ( ! cancelled ) {
					setLoading( false );
				}
			} );

		window.setTimeout( () => searchRef.current?.focus(), 0 );

		return () => {
			cancelled = true;
		};
	}, [ isOpen, tracked, unavailableIds ] );

	// The shared Modal's Escape handler does not tell the parent, so close from here.
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		const onKeyDown = ( event ) => {
			if ( event.key === 'Escape' && ! saving ) {
				onClose();
			}
		};
		window.document.addEventListener( 'keydown', onKeyDown );
		return () =>
			window.document.removeEventListener( 'keydown', onKeyDown );
	}, [ isOpen, onClose, saving ] );

	const visible = useMemo( () => {
		const term = search.trim().toLowerCase();
		if ( ! term ) {
			return campaigns;
		}
		return campaigns.filter(
			( campaign ) =>
				plainText( campaign.title ).toLowerCase().includes( term ) ||
				String( campaign.id ) === term.replace( /^#/, '' )
		);
	}, [ campaigns, search ] );

	const toggle = ( id ) => {
		setSaveError( null );
		setSelected( ( current ) => {
			if ( current.includes( id ) ) {
				return current.filter( ( item ) => item !== id );
			}
			if ( current.length >= max ) {
				return current;
			}
			// The order of checking is the display order.
			return [ ...current, id ];
		} );
	};

	const keepsUnavailable = selected.some( ( id ) =>
		unavailableIds.includes( id )
	);

	const save = async () => {
		setSaving( true );
		setSaveError( null );
		try {
			await saveTracked( selected );
			onClose();
		} catch ( error ) {
			setSaveError( error?.message || 'Failed to save' );
		} finally {
			setSaving( false );
		}
	};

	const position = ( id ) => selected.indexOf( id ) + 1;

	return (
		<Modal
			isOpen={ isOpen }
			onClose={ onClose }
			title="Select campaigns to track"
			actions={ [
				{
					text: saving ? 'Saving…' : 'Save',
					variant: 'primary',
					disabled: saving || loading || keepsUnavailable,
					onClick: save,
				},
				{
					text: 'Cancel',
					variant: 'secondary',
					onClick: onClose,
				},
			] }
		>
			<div className="giftflow-campaigns-list__settings-container">
				<div className="giftflow-campaigns-list__toolbar">
					<label
						className="screen-reader-text"
						htmlFor="giftflow-tracking-search"
					>
						Search campaigns
					</label>
					<input
						ref={ searchRef }
						id="giftflow-tracking-search"
						type="search"
						className="giftflow-campaigns-list__search"
						placeholder="Search campaigns by title"
						value={ search }
						onChange={ ( event ) =>
							setSearch( event.target.value )
						}
					/>
					<span
						className="giftflow-campaigns-list__counter"
						aria-live="polite"
					>
						{ `${ selected.length } of ${ max } selected` }
					</span>
					<button
						type="button"
						className="giftflow-campaigns-list__clear"
						onClick={ () => {
							setSelected( [] );
							setSaveError( null );
						} }
						disabled={ selected.length === 0 }
					>
						Clear selection
					</button>
				</div>

				<p className="giftflow-campaigns-list__auto-message">
					{ selected.length === 0
						? 'No campaigns selected: the dashboard shows the 3 active campaigns with the highest progress.'
						: 'Campaigns are shown in the order you check them.' }
				</p>

				{ unavailable.length > 0 && (
					<ul className="giftflow-campaigns-list__checklist giftflow-campaigns-list__checklist--unavailable">
						{ unavailable.map( ( item ) => {
							const id = Number( item.id );
							return (
								<li key={ `unavailable-${ id }` }>
									<label
										className="giftflow-campaigns-list__check-row"
										htmlFor={ `giftflow-track-unavailable-${ id }` }
									>
										<input
											id={ `giftflow-track-unavailable-${ id }` }
											type="checkbox"
											checked={ selected.includes( id ) }
											onChange={ () => toggle( id ) }
										/>
										<span className="giftflow-campaigns-list__check-title">
											{ `#${ id } ${ plainText(
												item.title
											) }` }
										</span>
										<span className="giftflow-campaigns-list__badge giftflow-campaigns-list__badge--unavailable">
											{ `Unavailable (${ item.post_status })` }
										</span>
									</label>
								</li>
							);
						} ) }
					</ul>
				) }
				{ keepsUnavailable && (
					<p className="giftflow-campaigns-list__hint">
						Uncheck the unavailable campaigns to save.
					</p>
				) }

				{ loading && (
					<div className="giftflow-campaigns-list__modal-state giftflow-campaigns-list__modal-state--loading">
						Loading campaigns…
					</div>
				) }
				{ loadError && (
					<div
						className="giftflow-campaigns-list__modal-state giftflow-campaigns-list__modal-state--error"
						role="alert"
					>
						{ loadError }
					</div>
				) }
				{ ! loading && ! loadError && campaigns.length === 0 && (
					<div className="giftflow-campaigns-list__modal-state">
						No published campaigns yet.
					</div>
				) }
				{ ! loading &&
					! loadError &&
					campaigns.length > 0 &&
					visible.length === 0 && (
						<div className="giftflow-campaigns-list__modal-state">
							No campaigns match your search.
						</div>
					) }

				{ ! loading && visible.length > 0 && (
					<ul className="giftflow-campaigns-list__checklist">
						{ visible.map( ( campaign ) => {
							const id = Number( campaign.id );
							const checked = selected.includes( id );
							const atLimit = ! checked && selected.length >= max;
							return (
								<li key={ id }>
									<label
										className={ `giftflow-campaigns-list__check-row${
											atLimit ? ' is-disabled' : ''
										}` }
										htmlFor={ `giftflow-track-${ id }` }
									>
										<input
											id={ `giftflow-track-${ id }` }
											type="checkbox"
											checked={ checked }
											disabled={ atLimit }
											onChange={ () => toggle( id ) }
										/>
										<span className="giftflow-campaigns-list__check-order">
											{ checked ? position( id ) : '' }
										</span>
										<span className="giftflow-campaigns-list__check-title">
											{ plainText( campaign.title ) }
										</span>
										<span className="giftflow-campaigns-list__badge">
											{ STATUS_LABELS[
												campaign.status
											] ||
												campaign.status ||
												'No status' }
										</span>
										<span className="giftflow-campaigns-list__badge __monospace">
											{ campaign.currency }
										</span>
										<span className="giftflow-campaigns-list__badge __monospace">
											{ `${ campaign.percentage }%` }
										</span>
									</label>
								</li>
							);
						} ) }
					</ul>
				) }

				{ saveError && (
					<div
						className="giftflow-campaigns-list__modal-state giftflow-campaigns-list__modal-state--error"
						role="alert"
					>
						{ saveError }
					</div>
				) }
			</div>
		</Modal>
	);
}
