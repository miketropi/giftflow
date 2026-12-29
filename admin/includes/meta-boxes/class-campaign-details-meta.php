<?php
/**
 * Campaign Details Meta Box Class
 *
 * @package GiftFlow
 * @subpackage Admin
 */

namespace GiftFlow\Admin\MetaBoxes;

use GiftFlow\Services\CampaignCurrency;
use GiftFlow\Services\CheckoutMoney;
use GiftFlow_Field;

/**
 * Campaign Details Meta Box Class
 */
class Campaign_Details_Meta extends Base_Meta_Box {
	/**
	 * Initialize the meta box
	 */
	public function __construct() {
		$this->id        = 'campaign_details';
		$this->title     = esc_html__( 'Campaign Details', 'giftflow' );
		$this->post_type = 'campaign';
		parent::__construct();

		add_action( 'admin_notices', array( $this, 'currency_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Handle for the campaign currency picker script.
	 */
	const SCRIPT_HANDLE = 'giftflow-campaign-currency';

	/**
	 * Load the searchable currency picker and the live symbol update on the campaign edit screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || 'campaign' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			self::SCRIPT_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/admin/campaign-currency.css',
			array(),
			GIFTFLOW_VERSION
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			GIFTFLOW_PLUGIN_URL . 'assets/admin/campaign-currency.js',
			array(),
			GIFTFLOW_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'giftflowCampaignCurrency',
			array(
				'symbols' => self::currency_symbols(),
			)
		);
	}

	/**
	 * Currency details from the common list, keyed by code.
	 *
	 * @return array<string, array{name:string,symbol:string,countries:string[]}>
	 */
	private static function currency_details() {
		$details = array();

		if ( ! function_exists( 'giftflow_get_common_currency' ) ) {
			return $details;
		}

		foreach ( (array) giftflow_get_common_currency() as $currency ) {
			if ( empty( $currency['code'] ) ) {
				continue;
			}

			$details[ (string) $currency['code'] ] = array(
				'name'      => isset( $currency['name'] ) ? (string) $currency['name'] : '',
				'symbol'    => isset( $currency['symbol'] ) ? html_entity_decode( (string) $currency['symbol'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '',
				'countries' => isset( $currency['countries'] ) ? array_values( array_map( 'strval', (array) $currency['countries'] ) ) : array(),
			);
		}

		return $details;
	}

	/**
	 * Symbol for each supported currency, for the live update of the amount fields.
	 *
	 * @return array<string, string>
	 */
	private static function currency_symbols() {
		$symbols = array();

		foreach ( self::currency_details() as $code => $detail ) {
			$symbols[ $code ] = '' !== $detail['symbol'] ? $detail['symbol'] : $code;
		}

		return $symbols;
	}

	/**
	 * Symbol shown next to the amount fields for a campaign currency.
	 *
	 * @param string $code Currency code.
	 * @return string
	 */
	private static function symbol_for( $code ) {
		$symbols = self::currency_symbols();

		return isset( $symbols[ $code ] ) ? $symbols[ $code ] : $code;
	}

	/**
	 * Field name of the campaign currency select.
	 *
	 * @var string
	 */
	const CURRENCY_FIELD = 'campaign_currency';

	/**
	 * Arguments of the campaign currency field: editable while the campaign has no donation, read-only with the
	 * reason once it is locked.
	 *
	 * @param \WP_Post $post Campaign.
	 * @return array
	 */
	private function currency_field_args( $post ) {
		$current = CampaignCurrency::get( $post->ID );
		$reason  = CampaignCurrency::lock_reason( $post->ID );
		$options = array();
		$details = self::currency_details();

		foreach ( CheckoutMoney::supported_currencies() as $code ) {
			$detail = isset( $details[ $code ] ) ? $details[ $code ] : array(
				'name'      => '',
				'symbol'    => '',
				'countries' => array(),
			);

			// Name (CODE) · symbol · countries, so the picker can be searched by any of them.
			$parts = array( '' !== $detail['name'] ? sprintf( '%1$s (%2$s)', $detail['name'], $code ) : $code );

			if ( '' !== $detail['symbol'] ) {
				$parts[] = $detail['symbol'];
			}

			if ( ! empty( $detail['countries'] ) ) {
				$parts[] = implode( ', ', $detail['countries'] );
			}

			$options[ $code ] = implode( ' · ', $parts );
		}

		if ( ! isset( $options[ $current ] ) ) {
			/* translators: %s: currency code that is no longer in the currency list. */
			$options = array( $current => sprintf( __( '%s (no longer supported)', 'giftflow' ), $current ) ) + $options;
		}

		return array(
			'label'       => esc_html__( 'Currency', 'giftflow' ),
			'type'        => 'select',
			'options'     => $options,
			'value'       => $current,
			'disabled'    => '' !== $reason,
			'description' => '' !== $reason
				? esc_html( $reason )
				: esc_html__( 'Donations to this campaign are made in this currency. It is locked once the campaign has a donation.', 'giftflow' ),
		);
	}

	/**
	 * Show the reason when a currency change was refused on save.
	 *
	 * @return void
	 */
	public function currency_notice() {
		$key     = 'giftflow_campaign_currency_error_' . get_current_user_id();
		$message = get_transient( $key );

		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $key );
		printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Get meta box fields
	 *
	 * @return array
	 */
	protected function get_fields() {
		$preset_donation_amounts = explode( ',', giftflow_get_preset_donation_amounts() );
		$preset_donation_amounts = array_map(
			function ( $amount ) {
				return array(
					'amount' => (int) trim( $amount ),
				);
			},
			$preset_donation_amounts
		);

		return array(
			'regular'  => array(
				'goal_amount'        => array(
					'label'       => esc_html__( 'Goal Amount', 'giftflow' ),
					'type'        => 'currency',
					'step'        => '1',
					'min'         => '0',
					// description.
					'description' => esc_html__( 'Enter the goal amount for the campaign', 'giftflow' ),
				),
				'start_date'         => array(
					'label'       => esc_html__( 'Start Date', 'giftflow' ),
					'type'        => 'datetime',
					'description' => esc_html__( 'Select the start date for the campaign 📅.', 'giftflow' ),
				),
				'end_date'           => array(
					'label'       => esc_html__( 'End Date', 'giftflow' ),
					'type'        => 'datetime',
					'description' => esc_html__( 'Select the end date for the campaign 📅, If empty, the campaign will be active indefinitely ♾️', 'giftflow' ),
				),
				'status'             => array(
					'label'       => esc_html__( 'Status', 'giftflow' ),
					'type'        => 'select',
					'options'     => array(
						'active'    => esc_html__( 'Active', 'giftflow' ),
						'completed' => esc_html__( 'Completed', 'giftflow' ),
						// closed.
						'closed'    => esc_html__( 'Closed', 'giftflow' ),
						// pending.
						'pending'   => esc_html__( 'Pending', 'giftflow' ),
					),
					'description' => '
						<p>' . esc_html__( 'Select the status for the campaign donations:', 'giftflow' ) . '</p>
						<ul>
								<li><strong>' . esc_html__( 'Active', 'giftflow' ) . '</strong> 🟢: ' . esc_html__( 'Campaign is open for donations', 'giftflow' ) . ' 💰</li>
								<li><strong>' . esc_html__( 'Completed', 'giftflow' ) . '</strong> 🏆: ' . esc_html__( 'Campaign is closed and all donations are collected  ✅, but donations are still allowed.', 'giftflow' ) . '</li>
								<li><strong>' . esc_html__( 'Closed', 'giftflow' ) . '</strong> 🔒: ' . esc_html__( 'Campaign is closed and no more donations are allowed', 'giftflow' ) . ' ⛔</li>
								<li><strong>' . esc_html__( 'Pending', 'giftflow' ) . '</strong> ⏳: ' . esc_html__( 'Campaign has not started yet; donations are blocked until an administrator sets the status to Active.', 'giftflow' ) . ' 📅</li>
						</ul>',
				),
				// on / off one-time donation.
				'one_time'           => array(
					'label'       => esc_html__( 'One-Time', 'giftflow' ),
					'type'        => 'switch',
					'description' => esc_html__( 'Allow one-time donations', 'giftflow' ),
					'default'     => 1,
				),
				// on / off recurring.
				'recurring'          => array(
					'label'       => esc_html__( 'Recurring', 'giftflow' ),
					'type'        => 'switch',
					'description' => esc_html__( 'Allow recurring donations', 'giftflow' ),
					'default'     => 0,
					'pro_only'    => true,
				),
				// select recurring interval.
				'recurring_interval' => array(
					'label'       => esc_html__( 'Recurring Interval', 'giftflow' ),
					'type'        => 'select',
					'options'     => array(
						'daily'     => esc_html__( 'Daily', 'giftflow' ),
						'weekly'    => esc_html__( 'Weekly', 'giftflow' ),
						'monthly'   => esc_html__( 'Monthly', 'giftflow' ),
						'quarterly' => esc_html__( 'Quarterly', 'giftflow' ),
						'yearly'    => esc_html__( 'Yearly', 'giftflow' ),
					),
					'description' => esc_html__( 'Select the recurring interval for recurring donations', 'giftflow' ),
					'default'     => 'monthly',
					'pro_only'    => true,
				),
				// number of times (e.g. 12 = monthly for 12 months). 0 = ongoing.
				'recurring_number_of_times' => array(
					'label'       => esc_html__( 'Recurring Number of Payments', 'giftflow' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 1,
					'description' => esc_html__( 'How many times to charge (e.g. 12 for monthly donations over 12 months). Leave 0 for ongoing until cancelled.', 'giftflow' ),
					'default'     => 0,
					'pro_only'    => true,
				),

			),
			'advanced' => array(
				'preset_donation_amounts'       => array(
					'label'             => esc_html__( 'Preset Donation Amounts', 'giftflow' ),
					'type'              => 'repeater',
					'default'           => $preset_donation_amounts,
					'description'       => esc_html__( 'Enter the preset donation amounts for the campaign', 'giftflow' ),
					'repeater_settings' => array(
						'fields' => array(
							'amount' => array(
								'label'       => esc_html__( 'Amount', 'giftflow' ),
								'type'        => 'currency',
								'step'        => '1',
								'min'         => '0',
								'description' => esc_html__( 'Enter the amount for the donation', 'giftflow' ),
							),
						),
					),
				),

				// On / Off switch allow custom donation amounts.
				'allow_custom_donation_amounts' => array(
					'label'       => esc_html__( 'Allow Custom Donation Amounts', 'giftflow' ),
					'type'        => 'switch',
					'default'     => 1,
					'description' => esc_html__( 'Allow users to enter their own donation amounts', 'giftflow' ),
				),

				'location'                      => array(
					'label'       => esc_html__( 'Location', 'giftflow' ),
					'type'        => 'textfield',
					'default'     => 'United States',
					'description' => esc_html__( 'Enter the location for the campaign', 'giftflow' ),
				),
				'gallery'                       => array(
					'label'            => esc_html__( 'Gallery', 'giftflow' ),
					'type'             => 'gallery',
					'description'      => esc_html__( 'Upload images for the campaign', 'giftflow' ),
					'gallery_settings' => array(
						'image_size'  => 'thumbnail',
						'button_text' => esc_html__( 'Select Images', 'giftflow' ),
						'remove_text' => esc_html__( 'Remove All', 'giftflow' ),
					),
				),
			),
		);
	}

	/**
	 * Render the meta box
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'campaign_details', 'campaign_details_nonce' );

		$fields = $this->get_fields();

		// Amount fields show the symbol of the campaign currency, not the site currency.
		$campaign_symbol = self::symbol_for( CampaignCurrency::get( $post->ID ) );
		$fields['regular']['goal_amount']['currency_symbol'] = $campaign_symbol;
		$fields['regular']['end_date']['repeater_settings']['fields']['amount']['currency_symbol'] = $campaign_symbol;

		ob_start();
		?>
		<div class="campaign-details-tabs giftflow-meta-box-tabs">
			<div class="nav-tab-wrapper">
				<a href="#general-tab" class="nav-tab nav-tab-active"><?php esc_html_e( 'General', 'giftflow' ); ?></a>
				<a href="#advanced-tab" class="nav-tab"><?php esc_html_e( 'Advanced', 'giftflow' ); ?></a>
				<?php
				/**
				 * Fires inside the Campaign Details tab navigation, after the
				 * built-in tabs. Add-ons print their own `<a class="nav-tab">`
				 * anchor here and the matching panel on
				 * `giftflow_campaign_details_panels`.
				 *
				 * @param \WP_Post $post Campaign post.
				 */
				do_action( 'giftflow_campaign_details_tabs', $post );
				?>
			</div>
			
			<div id="general-tab" class="tab-content active">
				<?php
				$currency_args = $this->currency_field_args( $post );
				$currency_field = new GiftFlow_Field(
					self::CURRENCY_FIELD,
					self::CURRENCY_FIELD,
					'select',
					array_merge( $currency_args, array( 'wrapper_classes' => array( 'campaign-details-field' ) ) )
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$currency_field->render();

				foreach ( $fields['regular'] as $field_id => $field_args ) {
					if ( metadata_exists( 'post', $post->ID, '_' . $field_id ) ) {
						$value = get_post_meta( $post->ID, '_' . $field_id, true );
					} else {
						$value = $field_args['default'] ?? '';
					}

					$field = new GiftFlow_Field(
						$field_id,
						$field_id,
						$field_args['type'],
						array_merge(
							$field_args,
							array(
								'value'           => $value,
								'wrapper_classes' => array( 'campaign-details-field' ),
							)
						)
					);

                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$field->render();
				}
				?>
			</div>
			
			<div id="advanced-tab" class="tab-content">
				<?php
				foreach ( $fields['advanced'] as $field_id => $field_args ) {
					if ( metadata_exists( 'post', $post->ID, '_' . $field_id ) ) {
						$value = get_post_meta( $post->ID, '_' . $field_id, true );

						if ( 'repeater' === $field_args['type'] && $value ) {
							$value = maybe_unserialize( $value );
						}
					} else {
						$value = $field_args['default'] ?? '';
					}

					$field = new GiftFlow_Field(
						$field_id,
						$field_id,
						$field_args['type'],
						array_merge(
							$field_args,
							array(
								'value'           => $value,
								'wrapper_classes' => array( 'campaign-details-field', 'advanced-field' ),
							)
						)
					);

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$field->render();
				}
				?>
			</div>

			<?php
			/**
			 * Fires inside the Campaign Details tab panels, after the built-in
			 * panels. Add-ons print their own `<div class="tab-content">` panel
			 * here, matching the anchor added on
			 * `giftflow_campaign_details_tabs`.
			 *
			 * @param \WP_Post $post Campaign post.
			 */
			do_action( 'giftflow_campaign_details_panels', $post );
			?>
		</div>
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ob_get_clean();
	}

	/**
	 * Save the meta box
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ! $this->verify_nonce( 'campaign_details_nonce', 'campaign_details' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Campaign currency: changed only through the lock check (the select is not posted while it is locked).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST[ self::CURRENCY_FIELD ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$currency = sanitize_text_field( wp_unslash( $_POST[ self::CURRENCY_FIELD ] ) );
			$changed  = CampaignCurrency::change( $post_id, $currency );

			if ( is_wp_error( $changed ) ) {
				set_transient( 'giftflow_campaign_currency_error_' . get_current_user_id(), $changed->get_error_message(), 60 );
			}
		}

		$fields = $this->get_fields();

		// Save regular fields.
		foreach ( $fields['regular'] as $field_id => $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $field_id ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$raw = wp_unslash( $_POST[ $field_id ] ?? '' );
				if ( 'recurring_number_of_times' === $field_id ) {
					$value = absint( $raw );
				} else {
					$value = sanitize_text_field( $raw );
				}

				update_post_meta(
					$post_id,
					'_' . $field_id,
					$value
				);
			} else {
				update_post_meta(
					$post_id,
					'_' . $field_id,
					'recurring_number_of_times' === $field_id ? 0 : ''
				);
			}
		}

		// Save advanced fields.
		foreach ( $fields['advanced'] as $field_id => $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $field_id ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				$value = $_POST[ $field_id ];

				// if value is an array, then we need to save each value as a separate post meta.
				if ( is_array( $value ) ) {
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
					$value = serialize( giftflow_sanitize_array( $value ) );
				} else {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$value = sanitize_text_field( wp_unslash( $_POST[ $field_id ] ) );
				}

				update_post_meta(
					$post_id,
					'_' . $field_id,
					$value
				);
			} else {
				update_post_meta(
					$post_id,
					'_' . $field_id,
					''
				);
			}
		}
	}
}
