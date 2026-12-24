import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';
import { getTrackedCampaigns, saveTrackedCampaigns } from '../ulti/api';
import { toggleHidden } from '../components/chartScale';

// Browser storage used before the selection moved to the admin's account.
const LEGACY_STORAGE_KEY = 'giftflow_dashboard_store';

// Chart choices (F-22): kept in this browser, one entry per admin user.
const CHOICES_STORAGE_KEY = `giftflow_dashboard_choices_${
	parseInt( window.giftflow_admin?.user_id, 10 ) || 0
}`;
const MAX_TRACKED = 6;

/**
 * The selection kept in this browser by older versions, or null when there is none.
 *
 * @return {number[]|null} Campaign IDs.
 */
function readLegacySelection() {
	try {
		const raw = window.localStorage.getItem( LEGACY_STORAGE_KEY );
		if ( ! raw ) {
			return null;
		}
		const ids = JSON.parse( raw )?.state?.campaignsTracking;
		return Array.isArray( ids ) ? ids : [];
	} catch {
		return [];
	}
}

function removeLegacySelection() {
	try {
		window.localStorage.removeItem( LEGACY_STORAGE_KEY );
	} catch {
		// Storage is not available: nothing to remove.
	}
}

/**
 * Send the old browser selection to the account once, then forget it.
 *
 * It is sent only when the account has no selection yet, so a second browser does not replace it.
 * Campaigns the server refuses (no longer published) are dropped and the rest is sent again.
 * A network error keeps the browser copy, so the next load tries again.
 *
 * @param {Object} payload Response of getTrackedCampaigns().
 * @return {Promise<Object>} The payload to show.
 */
async function migrateLegacySelection( payload ) {
	const legacy = readLegacySelection();
	if ( null === legacy ) {
		return payload;
	}

	const hasAccountSelection =
		( payload?.selection?.length || 0 ) > 0 ||
		( payload?.unavailable?.length || 0 ) > 0;

	let ids = legacy
		.map( ( id ) => parseInt( id, 10 ) )
		.filter( ( id ) => id > 0 )
		.filter( ( id, index, list ) => list.indexOf( id ) === index )
		.slice( 0, payload?.max || MAX_TRACKED );

	if ( hasAccountSelection || ids.length === 0 ) {
		removeLegacySelection();
		return payload;
	}

	try {
		const saved = await saveTrackedCampaigns( ids );
		removeLegacySelection();
		return saved;
	} catch ( error ) {
		const refused = error?.data?.unavailable;
		if ( ! Array.isArray( refused ) ) {
			return payload;
		}
		removeLegacySelection();
		ids = ids.filter( ( id ) => ! refused.includes( id ) );
		if ( ids.length === 0 ) {
			return payload;
		}
		try {
			return await saveTrackedCampaigns( ids );
		} catch {
			return payload;
		}
	}
}

export const useDashboardStore = create(
	persist(
		( set ) => ( {
			// Legend chips switched off on the Revenue chart: currency codes and 'donors'.
			hiddenSeries: [],

			/**
			 * Show or hide a chart series. The last visible currency cannot be hidden.
			 *
			 * @param {string}   key        Currency code or 'donors'.
			 * @param {string[]} currencies Currencies of the chart.
			 */
			toggleSeries: ( key, currencies ) =>
				set( ( state ) => ( {
					hiddenSeries: toggleHidden(
						key,
						state.hiddenSeries,
						currencies
					),
				} ) ),

			// The tracked-campaign payload from the server, or null before the first load.
			tracked: null,
			status: 'idle',
			error: null,

			loadTracked: async () => {
				set( { status: 'loading', error: null } );
				try {
					const payload = await migrateLegacySelection(
						await getTrackedCampaigns()
					);
					set( { tracked: payload, status: 'ready' } );
				} catch ( error ) {
					set( {
						status: 'error',
						error: error?.message || 'Failed to load campaigns',
					} );
				}
			},

			saveTracked: async ( campaignIds ) => {
				const payload = await saveTrackedCampaigns( campaignIds );
				set( { tracked: payload, status: 'ready', error: null } );
				return payload;
			},
		} ),
		{
			name: CHOICES_STORAGE_KEY,
			storage: createJSONStorage( () => window.localStorage ),
			// Only the chart choices are kept; the campaign selection lives on the account.
			partialize: ( state ) => ( { hiddenSeries: state.hiddenSeries } ),
		}
	)
);
