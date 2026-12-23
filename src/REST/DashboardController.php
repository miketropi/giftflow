<?php
/**
 * Dashboard REST API Controller.
 *
 * @package GiftFlow
 * @subpackage REST
 */

namespace GiftFlow\REST;

use GiftFlow\Services\TrackedCampaigns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles dashboard overview and statistics REST routes.
 */
class DashboardController extends \WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'giftflow/v2';
		$this->rest_base = 'dashboard';
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/overview',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_overview' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
				),
				'schema' => array( $this, 'get_overview_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/tracked-campaigns',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_tracked_campaigns' ),
					'permission_callback' => array( $this, 'tracked_permissions_check' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_tracked_campaigns' ),
					'permission_callback' => array( $this, 'tracked_permissions_check' ),
					'args'                => array(
						'campaign_ids' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'default'     => array(),
							'description' => __( 'Campaign IDs in display order, at most 6. Empty for the default list.', 'giftflow' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/charts',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_charts' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
					'args'                => array(
						'period' => array(
							'type'        => 'string',
							'default'     => '30d',
							'enum'        => array( '7d', '30d', '90d', '12m', 'all' ),
							'description' => __( 'Time period for chart data.', 'giftflow' ),
						),
					),
				),
			)
		);
	}

	/**
	 * GET /dashboard/tracked-campaigns: the admin's selection, or the default list.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_tracked_campaigns(): \WP_REST_Response {
		return rest_ensure_response( $this->tracked_payload( get_current_user_id() ) );
	}

	/**
	 * POST /dashboard/tracked-campaigns: save the selection (`campaign_ids`, in display order; empty for the default).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_tracked_campaigns( \WP_REST_Request $request ) {
		$saved = TrackedCampaigns::save( get_current_user_id(), $request->get_param( 'campaign_ids' ) );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return rest_ensure_response( $this->tracked_payload( get_current_user_id() ) );
	}

	/**
	 * Permission for the tracked-campaign routes: manage_options and the REST nonce.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return true|\WP_Error
	 */
	public function tracked_permissions_check( \WP_REST_Request $request ) {
		return TrackedCampaigns::permission( $request->get_header( 'X-WP-Nonce' ) );
	}

	/**
	 * Response for the tracked-campaign routes.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	private function tracked_payload( $user_id ): array {
		$read       = TrackedCampaigns::read( $user_id );
		$is_default = empty( $read['selection'] );
		$default    = $is_default ? TrackedCampaigns::default_ids() : null;
		$ids        = $is_default ? $default['ids'] : $read['selection'];

		$unavailable = array();
		foreach ( $read['unavailable'] as $id ) {
			$title         = get_post_type( $id ) ? get_the_title( $id ) : '';
			$unavailable[] = array(
				'id'          => $id,
				'title'       => '' !== $title ? $title : sprintf( '#%d', $id ),
				'post_status' => get_post_status( $id ) ? get_post_status( $id ) : 'deleted',
			);
		}

		return array(
			'selection'       => $read['selection'],
			'unavailable'     => $unavailable,
			'is_default'      => $is_default,
			'campaigns'       => array_map( array( $this, 'campaign_row' ), $ids ),
			'total_active'    => $is_default ? $default['total'] : null,
			'max'             => TrackedCampaigns::MAX,
			'campaigns_url'   => admin_url( 'edit.php?post_type=campaign' ),
		);
	}

	/**
	 * One campaign for the tracking widget. Amounts are formatted in the campaign's own currency.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	private function campaign_row( $campaign_id ): array {
		$currency = giftflow_get_campaign_currency( $campaign_id );
		$goal     = (float) get_post_meta( $campaign_id, '_goal_amount', true );
		$raised   = (float) giftflow_get_campaign_raised_amount( $campaign_id );

		return array(
			'id'              => (string) $campaign_id,
			'title'           => get_the_title( $campaign_id ),
			'link'            => get_permalink( $campaign_id ),
			'status'          => (string) get_post_meta( $campaign_id, '_status', true ),
			'currency'        => $currency,
			'start_date'      => get_post_meta( $campaign_id, '_start_date', true ),
			'end_date'        => get_post_meta( $campaign_id, '_end_date', true ),
			'percentage'      => giftflow_get_campaign_progress_percentage( $campaign_id ),
			'goal_amount'     => $goal,
			'raised_amount'   => $raised,
			'__goal_amount'   => giftflow_render_currency_formatted_amount( $goal, 2, $currency, '', false ),
			'__raised_amount' => giftflow_render_currency_formatted_amount( $raised, 2, $currency, '', false ),
		);
	}

	/**
	 * Get dashboard overview stats.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_overview(): \WP_REST_Response {
		// One total per currency: total_raised is null as soon as two currencies exist.
		$raised = function_exists( 'giftflow_get_dashboard_total_raised' )
			? giftflow_get_dashboard_total_raised()
			: array(
				'total_raised'       => 0.0,
				'totals_by_currency' => array(),
				'formatted'          => giftflow_render_currency_formatted_amount( 0, 2, null, '', false ),
			);

		$total_campaigns = function_exists( 'giftflow_get_total_campaigns_by_status' )
			? giftflow_get_total_campaigns_by_status( 'active' )
			: 0;

		$total_donors = function_exists( 'giftflow_get_total_donors_count' )
			? giftflow_get_total_donors_count()
			: 0;

		$recent_donations = function_exists( 'giftflow_get_recent_donations' )
			? giftflow_get_recent_donations()
			: array();

		$data = array(
			'total_raised'            => $raised['total_raised'],
			'totals_by_currency'      => $raised['totals_by_currency'],
			'total_raised_formatted'  => $raised['formatted'],
			'total_active_campaigns'  => $total_campaigns,
			'total_donors'            => $total_donors,
			'recent_donations'        => $recent_donations,
		);

		return rest_ensure_response( $data );
	}

	/**
	 * Get dashboard chart data.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_charts( \WP_REST_Request $request ): \WP_REST_Response {
		$period = $request->get_param( 'period' );

		$donations_overview = function_exists( 'giftflow_get_donations_overview_stats_by_period' )
			? giftflow_get_donations_overview_stats_by_period( $period )
			: array();

		return rest_ensure_response(
			array(
				'donations_overview' => $donations_overview,
				'period'             => $period,
			)
		);
	}

	/**
	 * Check permissions.
	 *
	 * @return bool|\WP_Error
	 */
	public function get_permissions_check() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to view dashboard data.', 'giftflow' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Overview response schema.
	 *
	 * @return array
	 */
	public function get_overview_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'giftflow_dashboard_overview',
			'type'       => 'object',
			'properties' => array(
				'total_raised'            => array(
					'type'        => array( 'number', 'null' ),
					'description' => __( 'Total raised in major units when every donation shares one currency, else null.', 'giftflow' ),
				),
				'totals_by_currency'      => array(
					'type'        => 'array',
					'description' => __( 'Total raised per currency, never converted.', 'giftflow' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'currency' => array( 'type' => 'string' ),
							'total'    => array( 'type' => 'number' ),
							'__total'  => array( 'type' => 'string' ),
						),
					),
				),
				'total_raised_formatted'  => array(
					'type'        => 'string',
					'description' => __( 'Formatted total raised: one line per currency, joined with " · ".', 'giftflow' ),
				),
				'total_active_campaigns'  => array(
					'type'        => 'integer',
					'description' => __( 'Number of active campaigns.', 'giftflow' ),
				),
				'total_donors'            => array(
					'type'        => 'integer',
					'description' => __( 'Total unique donors.', 'giftflow' ),
				),
				'recent_donations'        => array(
					'type'        => 'array',
					'description' => __( 'Recent donations list.', 'giftflow' ),
				),
			),
		);
	}
}
