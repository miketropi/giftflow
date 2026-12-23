import { create } from 'zustand';
import { getTrackedCampaigns, saveTrackedCampaigns } from '../ulti/api';

// Browser storage used before the selection moved to the admin's account.
const LEGACY_STORAGE_KEY = 'giftflow_dashboard_store';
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

export const useDashboardStore = create( ( set ) => ( {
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
} ) );
