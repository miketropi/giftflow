import { useEffect, useRef, useState } from 'react';
import { Wrench } from 'lucide-react';
import CampaignTrackingModalSettings from './CampaignTrackingModalSettings';
import { useDashboardStore } from '../stores/useDashboardStore';

const CampaignTracking = () => {
	const { tracked, status, error, loadTracked } = useDashboardStore();
	const [ isModalOpen, setIsModalOpen ] = useState( false );
	const settingsButtonRef = useRef( null );

	useEffect( () => {
		loadTracked();
	}, [ loadTracked ] );

	const closeModal = () => {
		setIsModalOpen( false );
		// Give focus back to the button that opened the modal.
		window.setTimeout( () => settingsButtonRef.current?.focus(), 0 );
	};

	const ready = status === 'ready' && tracked;
	const campaigns = ready ? tracked.campaigns || [] : [];
	const unavailableCount = ready ? ( tracked.unavailable || [] ).length : 0;

	let summary = null;
	if ( ready && campaigns.length > 0 ) {
		summary = tracked.is_default ? (
			<a
				className="giftflow-campaigns-list__summary"
				href={ tracked.campaigns_url }
			>
				{ `Top ${ campaigns.length } of ${ tracked.total_active }` }
			</a>
		) : (
			<span className="giftflow-campaigns-list__summary">
				{ `Tracking ${ campaigns.length }` }
			</span>
		);
	}

	return (
		<>
			<section
				className="giftflow-overview__widget giftflow-overview__widget--tracking"
				aria-labelledby="giftflow-tracking-title"
			>
				<div className="giftflow-overview__widget-header">
					<h3
						id="giftflow-tracking-title"
						className="giftflow-overview__widget-title"
					>
						Campaign tracking
					</h3>
					{ summary }
					<button
						ref={ settingsButtonRef }
						type="button"
						className="giftflow-overview__widget-header-btn"
						onClick={ () => setIsModalOpen( true ) }
						disabled={ ! ready }
						aria-label="Choose campaigns to track"
						title="Choose campaigns to track"
					>
						<Wrench size={ 16 } aria-hidden="true" />
					</button>
				</div>

				{ ( status === 'idle' || status === 'loading' ) && (
					<div className="giftflow-campaigns-list__loading">
						Loading...
					</div>
				) }

				{ status === 'error' && (
					<div
						className="giftflow-campaigns-list__error"
						role="alert"
					>
						<p>Error: { error }</p>
						<button
							type="button"
							className="giftflow-campaigns-list__retry"
							onClick={ () => loadTracked() }
						>
							Retry
						</button>
					</div>
				) }

				{ unavailableCount > 0 && (
					<p className="giftflow-campaigns-list__notice">
						{ unavailableCount === 1
							? '1 tracked campaign is no longer published. Open the settings to remove it.'
							: `${ unavailableCount } tracked campaigns are no longer published. Open the settings to remove them.` }
					</p>
				) }

				{ ready && campaigns.length === 0 && (
					<div className="giftflow-campaigns-list__empty">
						<p>No active campaigns to track yet.</p>
						<a href={ tracked.campaigns_url }>View campaigns</a>
					</div>
				) }

				{ ready && campaigns.length > 0 && (
					<div className="giftflow-campaigns-list">
						<ul className="giftflow-campaigns-list__ul">
							{ campaigns.map( ( campaign ) => (
								<CampaignRow
									key={ campaign.id }
									campaign={ campaign }
								/>
							) ) }
						</ul>
					</div>
				) }

				{ ready && tracked.campaigns_url && (
					<a
						className="giftflow-campaigns-list__view-all"
						href={ tracked.campaigns_url }
					>
						View all campaigns
					</a>
				) }
			</section>
			{ ready && (
				<CampaignTrackingModalSettings
					isOpen={ isModalOpen }
					onClose={ closeModal }
					tracked={ tracked }
				/>
			) }
		</>
	);
};

// Plain text of a title the server sends as HTML (for the tooltip of a truncated title).
function plainText( html ) {
	return (
		new window.DOMParser().parseFromString(
			String( html || '' ),
			'text/html'
		).body.textContent || ''
	);
}

// One row per the mockup: title (one line, ellipsis) and percent, then an 8px bar.
// Goal and raised are formatted on the server in the campaign's own currency; screen readers get them.
function CampaignRow( { campaign } ) {
	const percent = Math.max( 0, Number( campaign.percentage ) || 0 );
	const title = plainText( campaign.title );

	return (
		<li className="giftflow-campaigns-list__item">
			<div className="giftflow-campaigns-list__row">
				<a
					href={ campaign.link }
					target="_blank"
					rel="noopener noreferrer"
					className="giftflow-campaigns-list__title-link"
					title={ title }
				>
					<span
						className="giftflow-campaigns-list__title"
						dangerouslySetInnerHTML={ { __html: campaign.title } }
					/>
				</a>
				<span className="giftflow-campaigns-list__percentage __monospace">
					{ `${ percent }%` }
				</span>
			</div>
			<div
				className="giftflow-campaigns-list__progress-bar"
				role="progressbar"
				aria-label={ title }
				aria-valuemin={ 0 }
				aria-valuemax={ 100 }
				aria-valuenow={ Math.min( percent, 100 ) }
				aria-valuetext={ `${ percent }% funded` }
			>
				<div
					className="giftflow-campaigns-list__progress-fill"
					style={ { width: `${ Math.min( percent, 100 ) }%` } }
				/>
			</div>
			<span className="screen-reader-text">
				Raised{ ' ' }
				<span
					dangerouslySetInnerHTML={ {
						__html: campaign.__raised_amount,
					} }
				/>{ ' ' }
				of{ ' ' }
				<span
					dangerouslySetInnerHTML={ {
						__html: campaign.__goal_amount,
					} }
				/>
			</span>
		</li>
	);
}

export default CampaignTracking;
