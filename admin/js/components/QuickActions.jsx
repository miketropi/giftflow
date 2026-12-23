import { useState } from 'react';
import { FileDown, FilePlus, Settings } from 'lucide-react';
import Modal from './Modal';
import useCampaign from '../hooks/useCampaign';
import SelectSearch from './SelectSearch';

// Quick actions (F-18): three links in this order: Create campaign, Export donations (CSV), Go to Settings.
export default function QuickActions() {
	const [ isExportOpen, setIsExportOpen ] = useState( false );
	const admin = window.giftflow_admin || {};
	const newCampaignUrl = `${
		admin.admin_url || ''
	}post-new.php?post_type=campaign`;
	const settingsUrl = `${
		admin.admin_url || ''
	}admin.php?page=giftflow-settings`;

	return (
		<>
			<section
				className="giftflow-overview__widget giftflow-overview__widget--actions"
				aria-labelledby="giftflow-quick-actions-title"
			>
				<h3
					id="giftflow-quick-actions-title"
					className="giftflow-overview__widget-title"
				>
					Quick actions
				</h3>
				<ul className="giftflow-overview__action-list">
					<li>
						<a
							className="giftflow-overview__action-link"
							href={ newCampaignUrl }
						>
							<FilePlus size={ 16 } aria-hidden="true" />
							Create campaign
						</a>
					</li>
					<li>
						<button
							className="giftflow-overview__action-link"
							type="button"
							aria-haspopup="dialog"
							onClick={ () => setIsExportOpen( true ) }
						>
							<FileDown size={ 16 } aria-hidden="true" />
							Export donations (CSV)
						</button>
					</li>
					<li>
						<a
							className="giftflow-overview__action-link"
							href={ settingsUrl }
						>
							<Settings size={ 16 } aria-hidden="true" />
							Go to Settings
						</a>
					</li>
				</ul>
			</section>

			<ExportDonationsModal
				isOpen={ isExportOpen }
				onClose={ () => setIsExportOpen( false ) }
			/>
		</>
	);
}

// Exports the donations of one campaign (GET giftflow/v1/campaign/csv-export).
const ExportDonationsModal = ( { isOpen, onClose } ) => {
	const { campaigns, loading, error } = useCampaign( { per_page: -1 } );
	const [ selectedCampaign, setSelectedCampaign ] = useState( null );
	const [ errorMsg, setErrorMsg ] = useState( null );

	const exportCsv = async () => {
		if ( ! selectedCampaign ) {
			setErrorMsg( 'Select a campaign to export.' );
			return;
		}

		try {
			const res = await window.fetch(
				`/wp-json/giftflow/v1/campaign/csv-export?campaign_id=${ encodeURIComponent(
					selectedCampaign
				) }`,
				{
					method: 'GET',
					headers: {
						'X-WP-Nonce': window.giftflow_admin?.rest_nonce || '',
					},
				}
			);

			if ( ! res.ok ) {
				const errorText = await res.text();
				throw new Error( errorText || 'Failed to export donations' );
			}

			const blob = await res.blob();
			const url = window.URL.createObjectURL( blob );
			const link = window.document.createElement( 'a' );
			const title =
				campaigns.find(
					( campaign ) =>
						String( campaign.id ) === String( selectedCampaign )
				)?.title || 'campaign';
			link.href = url;
			link.download = `${ title }_donations_${ new Date().toISOString() }.csv`;
			window.document.body.appendChild( link );
			link.click();
			link.remove();
			window.URL.revokeObjectURL( url );
			onClose();
		} catch ( exportError ) {
			setErrorMsg(
				exportError?.message || 'The export failed. Please try again.'
			);
		}
	};

	return (
		<Modal
			size="medium"
			isOpen={ isOpen }
			onClose={ onClose }
			title="Export donations (CSV)"
			actions={ [
				{ text: 'Export', variant: 'primary', onClick: exportCsv },
				{ text: 'Close', variant: 'secondary', onClick: onClose },
			] }
		>
			<div className="giftflow-export-campaign__select-container">
				<label
					htmlFor="export-campaign-select"
					className="giftflow-export-campaign__label"
				>
					Campaign
				</label>
				{ loading && (
					<div className="giftflow-export-campaign__loading">
						Loading campaigns...
					</div>
				) }
				{ error && (
					<div className="giftflow-export-campaign__error">
						Error: { error.message || String( error ) }
					</div>
				) }
				{ ! loading && ! error && (
					<SelectSearch
						options={ campaigns.map( ( campaign ) => ( {
							value: campaign.id,
							label: `#${ campaign.id } — ${ campaign.title } (${ campaign.status })`,
						} ) ) }
						value={ selectedCampaign }
						onChange={ ( value ) => {
							setSelectedCampaign( value );
							setErrorMsg( null );
						} }
					/>
				) }

				<p>
					The CSV lists every donation of the selected campaign: date,
					amount, status, donor, campaign and payment method.
				</p>

				{ errorMsg && (
					<div className="giftflow-export-campaign__error">
						{ errorMsg }
					</div>
				) }
			</div>
		</Modal>
	);
};
