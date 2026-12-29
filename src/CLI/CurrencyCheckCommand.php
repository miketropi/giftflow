<?php
/**
 * WP-CLI: `wp giftflow currency-check`.
 *
 * @package GiftFlow
 * @subpackage CLI
 */

namespace GiftFlow\CLI;

use GiftFlow\Services\CurrencyDataCheck;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks the stored campaign and donation currencies, and backfills the missing ones.
 */
final class CurrencyCheckCommand {

	/**
	 * Count campaigns and donations without a stored currency, and donations whose currency differs from their
	 * campaign. With --apply, store the missing values in batches until none is left. Existing values and
	 * mismatches are never changed.
	 *
	 * ## OPTIONS
	 *
	 * [--apply]
	 * : Store the missing currencies. Without it, nothing is written (dry run).
	 *
	 * [--limit=<number>]
	 * : Records written per batch.
	 * ---
	 * default: 200
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp giftflow currency-check
	 *     wp giftflow currency-check --apply --limit=500
	 *
	 * @param array<int, string>    $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$apply = isset( $assoc_args['apply'] );
		$limit = max( 1, (int) ( $assoc_args['limit'] ?? CurrencyDataCheck::BATCH ) );

		if ( ! $apply ) {
			$report = CurrencyDataCheck::run( true, $limit );
			$this->print_report( $report );
			\WP_CLI::success( 'Dry run: nothing was changed. Run with --apply to store the missing currencies.' );
			return;
		}

		$campaigns = 0;
		$donations = 0;
		$batch     = 0;

		do {
			$report = CurrencyDataCheck::run( false, $limit );
			++$batch;
			$campaigns += $report['campaigns_backfilled'];
			$donations += $report['donations_backfilled'];

			\WP_CLI::log(
				sprintf(
					'Batch %d: %d campaigns and %d donations stored; %d campaigns and %d donations left.',
					$batch,
					$report['campaigns_backfilled'],
					$report['donations_backfilled'],
					$report['campaigns_without_currency'],
					$report['donations_without_currency']
				)
			);

			$progress = $report['campaigns_backfilled'] + $report['donations_backfilled'] > 0;
		} while ( ! $report['done'] && $progress );

		$this->print_report( $report );

		if ( ! $report['done'] ) {
			\WP_CLI::warning( 'Some records could not be backfilled (no valid currency could be resolved). The IDs are listed above.' );
			return;
		}

		\WP_CLI::success( sprintf( 'Stored %d campaign and %d donation currencies. Nothing is left.', $campaigns, $donations ) );
	}

	/**
	 * Print the counts, the IDs left and the mismatches.
	 *
	 * @param array<string, mixed> $report Report from {@see CurrencyDataCheck::run()}.
	 * @return void
	 */
	private function print_report( array $report ) {
		\WP_CLI::log( sprintf( 'Campaigns without a stored currency: %d', $report['campaigns_without_currency'] ) );

		if ( ! empty( $report['campaign_ids'] ) ) {
			\WP_CLI::log( '  IDs: ' . implode( ', ', $report['campaign_ids'] ) . $this->more( $report['campaigns_without_currency'], count( $report['campaign_ids'] ) ) );
		}

		\WP_CLI::log( sprintf( 'Donations without a stored currency: %d', $report['donations_without_currency'] ) );

		if ( ! empty( $report['donation_ids'] ) ) {
			\WP_CLI::log( '  IDs: ' . implode( ', ', $report['donation_ids'] ) . $this->more( $report['donations_without_currency'], count( $report['donation_ids'] ) ) );
		}

		\WP_CLI::log( sprintf( 'Donations whose currency differs from their campaign (not changed): %d', $report['donations_mismatching_campaign'] ) );

		if ( ! empty( $report['mismatches'] ) ) {
			\WP_CLI\Utils\format_items( 'table', $report['mismatches'], array( 'donation_id', 'donation_currency', 'campaign_id', 'campaign_currency' ) );
		}
	}

	/**
	 * " (and N more)" when a list is cut.
	 *
	 * @param int $total  Total count.
	 * @param int $listed Listed count.
	 * @return string
	 */
	private function more( $total, $listed ) {
		return $total > $listed ? sprintf( ' (and %d more)', $total - $listed ) : '';
	}
}
