import { Plus } from 'lucide-react';

// Page header (v3): page title (28px), today's date (12px, monospace) on the overview,
// and either the primary "New campaign" button or the tab's own controls (`actions`).
const Welcome = ( {
	title = 'Overview',
	showDate = true,
	showNewCampaign = true,
	actions = null,
} ) => {
	const admin = window.giftflow_admin || {};
	const newCampaignUrl = `${
		admin.admin_url || ''
	}post-new.php?post_type=campaign`;
	const today = new Date().toLocaleDateString( undefined, {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
		year: 'numeric',
	} );

	return (
		<header
			className="giftflow-dashboard-view__header"
			aria-labelledby="giftflow-dashboard-heading"
		>
			<div className="giftflow-dashboard-view__header-main">
				<h2
					id="giftflow-dashboard-heading"
					className="giftflow-dashboard-view__header-title"
				>
					{ title }
				</h2>
				{ showDate && (
					<p className="giftflow-dashboard-view__header-date __monospace">
						{ today }
					</p>
				) }
			</div>
			{ actions }
			{ showNewCampaign && (
				<a
					className="giftflow-btn giftflow-btn--primary"
					href={ newCampaignUrl }
				>
					<Plus size={ 16 } strokeWidth={ 2 } aria-hidden="true" />
					New campaign
				</a>
			) }
		</header>
	);
};

export default Welcome;
