import QuickActions from './QuickActions';
import CampaignTracking from './CampaignTracking';
import useBasedata from '../hooks/useBasedata';
import KpiRow from './KpiRow';
import RecentDonations from './RecentDonations';
import DonationsOverviewChart from './DonationsOverviewChart';

// Mockup order: KPIs, then the chart beside the sidebar, then recent donations.
const OverView = () => {
	const { basedata, loading } = useBasedata();

	return (
		<div className="giftflow-overview">
			<KpiRow basedata={ basedata } loading={ loading } />

			<div className="giftflow-overview__row">
				<section
					className="giftflow-overview__card giftflow-overview__chart"
					aria-label="Revenue chart"
				>
					<DonationsOverviewChart />
				</section>

				<div className="giftflow-overview__sidebar">
					<QuickActions />
					<CampaignTracking />
				</div>
			</div>

			<section
				className="giftflow-overview__card giftflow-overview__recent-activity"
				aria-label="Recent donations"
			>
				<RecentDonations donations={ basedata?.recent_donations } />
			</section>
		</div>
	);
};

export default OverView;
