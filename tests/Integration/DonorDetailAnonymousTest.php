<?php
/**
 * Donor account donation detail: the Anonymous row must follow the stored yes/no value.
 *
 * @package GiftFlow\Tests
 */

namespace GiftFlow\Tests\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the donor account donation detail template for stored 'yes' and 'no' values.
 */
final class DonorDetailAnonymousTest extends \WP_UnitTestCase {

	/**
	 * Renders the detail template for a donation with the given anonymous value and returns the Anonymous row answer.
	 *
	 * @param string $anonymous Stored _anonymous_donation value ('yes' or 'no').
	 * @return string The text shown in the Anonymous row ('Yes' or 'No'), or an empty string if the row is missing.
	 */
	private function anonymous_row_answer( string $anonymous ): string {
		$donor_id = self::factory()->post->create(
			array(
				'post_type'   => 'donor',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $donor_id, '_email', 'donor-anon@example.test' );
		update_post_meta( $donor_id, '_first_name', 'Test' );
		update_post_meta( $donor_id, '_last_name', 'Donor' );

		$donation_id = self::factory()->post->create(
			array(
				'post_type'   => 'donation',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $donation_id, '_donor_id', $donor_id );
		update_post_meta( $donation_id, '_amount', 25 );
		update_post_meta( $donation_id, '_status', 'completed' );
		update_post_meta( $donation_id, '_anonymous_donation', $anonymous );

		$donation = giftflow_get_donation_data_by_id( $donation_id );

		ob_start();
		giftflow_load_template(
			'block/donor-account--my-donations--detail.php',
			array(
				'current_user' => wp_get_current_user(),
				'id'           => $donation_id,
				'donation'     => $donation,
			)
		);
		$html = (string) ob_get_clean();

		if ( ! preg_match( '#Anonymous</dt>\s*<dd[^>]*>\s*(Yes|No)\s*</dd>#', $html, $matches ) ) {
			return '';
		}

		return $matches[1];
	}

	/**
	 * A donation stored as 'yes' shows Yes in the Anonymous row.
	 *
	 * @return void
	 */
	public function test_anonymous_yes_shows_yes(): void {
		$this->assertSame( 'Yes', $this->anonymous_row_answer( 'yes' ) );
	}

	/**
	 * A donation stored as 'no' shows No, not Yes. The string 'no' is truthy in PHP, which caused issue #100.
	 *
	 * @return void
	 */
	public function test_anonymous_no_shows_no(): void {
		$this->assertSame( 'No', $this->anonymous_row_answer( 'no' ) );
	}

	/**
	 * A legacy value written with capital letters still shows Yes.
	 *
	 * @return void
	 */
	public function test_legacy_capitalised_yes_shows_yes(): void {
		$this->assertSame( 'Yes', $this->anonymous_row_answer( 'Yes' ) );
	}

	/**
	 * A legacy value with surrounding spaces still shows Yes.
	 *
	 * @return void
	 */
	public function test_legacy_padded_yes_shows_yes(): void {
		$this->assertSame( 'Yes', $this->anonymous_row_answer( ' yes ' ) );
	}

	/**
	 * A legacy numeric flag '1' is not a 'yes' value, so it shows No.
	 *
	 * @return void
	 */
	public function test_legacy_numeric_one_shows_no(): void {
		$this->assertSame( 'No', $this->anonymous_row_answer( '1' ) );
	}

	/**
	 * A missing or empty stored value shows No.
	 *
	 * @return void
	 */
	public function test_empty_value_shows_no(): void {
		$this->assertSame( 'No', $this->anonymous_row_answer( '' ) );
	}
}
