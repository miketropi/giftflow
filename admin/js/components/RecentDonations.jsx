import { useState } from 'react';

const STATUS_LABELS = {
	completed: 'Completed',
	pending: 'Pending',
	failed: 'Failed',
	refunded: 'Refunded',
	cancelled: 'Cancelled',
};

function initials( name ) {
	const words = String( name || '' )
		.trim()
		.split( /\s+/ )
		.filter( ( word ) => /\p{L}|\p{N}/u.test( word ) );
	if ( words.length === 0 ) {
		return '?';
	}
	const first = Array.from( words[ 0 ] )[ 0 ];
	const last = words.length > 1 ? Array.from( words.at( -1 ) )[ 0 ] : '';
	return ( first + last ).toUpperCase();
}

// The donor's image when one exists, otherwise initials (the image URL 404s when there is none).
function Avatar( { name, url } ) {
	const [ failed, setFailed ] = useState( false );

	return (
		<span className="giftflow-recent-donations__avatar" aria-hidden="true">
			{ url && ! failed ? (
				<img
					src={ url }
					alt=""
					width="32"
					height="32"
					loading="lazy"
					onError={ () => setFailed( true ) }
				/>
			) : (
				initials( name )
			) }
		</span>
	);
}

// Recent donations (v3): Donor, Campaign, Gateway, Amount, Date, Status.
// Under 782px each row is laid out as one card (see _recent-donations.scss).
export default function RecentDonations( { donations = [] } ) {
	const base = window.giftflow_admin?.admin_url || '';
	const allUrl = `${ base }edit.php?post_type=donation`;
	const rows = Array.isArray( donations ) ? donations : [];

	return (
		<div className="giftflow-recent-donations">
			<div className="giftflow-recent-donations__header">
				<h3
					id="giftflow-recent-donations-title"
					className="giftflow-recent-donations__title"
				>
					Recent donations
				</h3>
				<a
					href={ allUrl }
					className="giftflow-recent-donations__view-all"
				>
					View all
				</a>
			</div>

			{ rows.length === 0 ? (
				<div className="giftflow-recent-donations__empty">
					<p className="giftflow-recent-donations__empty-text">
						No donations yet
					</p>
					<p className="giftflow-recent-donations__empty-subtext">
						Donations appear here once they start coming in.
					</p>
				</div>
			) : (
				<table
					className="giftflow-recent-donations__table"
					aria-labelledby="giftflow-recent-donations-title"
				>
					<thead>
						<tr>
							<th scope="col">Donor</th>
							<th scope="col">Campaign</th>
							<th scope="col">Gateway</th>
							<th scope="col" className="is-amount">
								Amount
							</th>
							<th scope="col">Date</th>
							<th scope="col">Status</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( donation ) => (
							<DonationRow
								key={ donation.id }
								donation={ donation }
								base={ base }
							/>
						) ) }
					</tbody>
				</table>
			) }
		</div>
	);
}

function DonationRow( { donation, base } ) {
	const name = donation.donor_name || '';
	const email =
		donation.donor_email && donation.donor_email !== '#not-found'
			? donation.donor_email
			: '';
	const statusKey = String( donation.status || '' ).toLowerCase();
	const statusLabel = STATUS_LABELS[ statusKey ] || donation.status || '—';
	const donorUrl = donation.donor_id
		? `${ base }post.php?post=${ donation.donor_id }&action=edit`
		: '';
	const campaignUrl = donation.campaign_id
		? `${ base }post.php?post=${ donation.campaign_id }&action=edit`
		: '';

	return (
		<tr>
			<td className="giftflow-recent-donations__donor-cell">
				<span className="giftflow-recent-donations__donor">
					<Avatar name={ name } url={ donation.avatar_url } />
					<span className="giftflow-recent-donations__donor-text">
						{ donorUrl ? (
							<a
								href={ donorUrl }
								className="giftflow-recent-donations__donor-name"
							>
								{ name }
							</a>
						) : (
							<span className="giftflow-recent-donations__donor-name">
								{ name }
							</span>
						) }
						{ email && (
							<span className="giftflow-recent-donations__email">
								{ email }
							</span>
						) }
					</span>
				</span>
			</td>
			<td className="giftflow-recent-donations__campaign-cell">
				{ campaignUrl ? (
					<a href={ campaignUrl } title={ donation.campaign_title }>
						{ donation.campaign_title }
					</a>
				) : (
					donation.campaign_title
				) }
			</td>
			<td className="giftflow-recent-donations__gateway-cell">
				{ donation.gateway || '—' }
			</td>
			<td className="is-amount giftflow-recent-donations__amount-cell __monospace">
				<span
					dangerouslySetInnerHTML={ { __html: donation.__amount } }
				/>
			</td>
			<td className="giftflow-recent-donations__date-cell __monospace">
				{ donation.date_short || donation.date }
			</td>
			<td className="giftflow-recent-donations__status-cell">
				<span
					className={ `giftflow-recent-donations__status giftflow-recent-donations__status--${
						statusKey || 'unknown'
					}` }
				>
					{ statusLabel }
				</span>
			</td>
		</tr>
	);
}
