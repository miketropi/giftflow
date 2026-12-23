<?php
/**
 * GiftFlow Options
 *
 * @package GiftFlow
 * @subpackage Admin
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// add custom nav item under plugin title in WordPress admin plugin list.
add_filter( 'plugin_action_links_' . GIFTFLOW_PLUGIN_BASENAME, 'giftflow_add_settings_link' );

/**
 * Add settings link to plugin action links.

 * @param array $links The plugin action links.
 * @return array The plugin action links.
 */
function giftflow_add_settings_link( $links ) {
	$settings_link = '<a href="admin.php?page=giftflow-settings">' . __( 'Settings', 'giftflow' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

// add submenu page to giftflow-dashboard menu.
add_action( 'admin_menu', 'giftflow_add_settings_page', 30 );

/**
 * Add settings page to giftflow-dashboard menu.

 * @return void
 */
function giftflow_add_settings_page() {
	add_submenu_page(
		'giftflow-dashboard',
		'GiftFlow Settings',
		'Settings',
		'manage_options',
		'giftflow-settings',
		'giftflow_settings_page'
	);
}

/**
 * Display the settings page.
 *
 * @return void
 */
function giftflow_settings_page() {
	// Check user capabilities.
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Get active tab.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';

	// build array of tabs.
	$tabs = apply_filters(
		'giftflow_settings_tabs',
		array(
			'general' => __( 'General', 'giftflow' ),
			'payment' => __( 'Payment', 'giftflow' ),
			'email'   => __( 'Email', 'giftflow' ),
			'options_with_api_keys' => __( 'Options with API Keys', 'giftflow' ),
		)
	);
	?>
	<div class="giftflow_page_giftflow-settings">
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a href="?page=giftflow-settings&tab=<?php echo esc_attr( $tab_key ); ?>" class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>
			<form method="post" action="options.php">
				<?php
				switch ( $active_tab ) {
					case 'general':
						settings_fields( 'giftflow_general_options' );
						do_settings_sections( 'giftflow-dashboard' );
						break;
					case 'payment':
						settings_fields( 'giftflow_payment_options' );
						do_settings_sections( 'giftflow-payment' );
						break;
					case 'email':
						settings_fields( 'giftflow_email_options' );
						do_settings_sections( 'giftflow-email' );
						break;
					case 'options_with_api_keys':
						settings_fields( 'giftflow_options_with_api_keys_options' );
						do_settings_sections( 'giftflow-options-with-api-keys' );
						break;
				}
				do_action( 'giftflow_settings_tabs', $active_tab );
				submit_button( __( 'Save Settings', 'giftflow' ) );
				?>
			</form>
		</div>
	</div>
	<?php
}

/**
 * Initialize plugin settings.

 * @return void
 */
function giftflow_initialize_settings() {
	// Get current options.
	$general_options = get_option( 'giftflow_general_options' );
	$payment_options = get_option( 'giftflow_payment_options' );
	$email_options   = get_option( 'giftflow_email_options' );
	$design_options  = get_option( 'giftflow_design_options' );
	$options_with_api_keys_options = get_option( 'giftflow_options_with_api_keys_options' );

	// Define settings structure.
	$settings = array(
		'general'         => array(
			'option_name'      => 'giftflow_general_options',
			'page'             => 'giftflow-dashboard',
			'section'          => 'giftflow_general_settings',
			'section_title'    => __( 'General Settings', 'giftflow' ),
			'section_callback' => 'giftflow_general_settings_callback',
			'fields'           => array(
				'currency'                => array(
					'id'          => 'giftflow_currency',
					'name'        => 'giftflow_general_options[currency]',
					'type'        => 'select',
					'label'       => __( 'Default Currency', 'giftflow' ),
					'value'       => giftflow_get_current_currency(),
					'options'     => giftflow_currency_select_options(),
					'description' => giftflow_currency_field_description(),
				),
				// currency template.
				'currency_template'       => array(
					'id'          => 'giftflow_currency_template',
					'name'        => 'giftflow_general_options[currency_template]',
					'type'        => 'text',
					'label'       => __( 'Currency Template', 'giftflow' ),
					'value'       => giftflow_get_currency_template(),
					'description' => __( 'Enter the template for the currency formatted amount (default: {{currency_symbol}} {{amount}})', 'giftflow' ),
				),
				// preset donation amounts.
				'preset_donation_amounts' => array(
					'id'          => 'giftflow_preset_donation_amounts',
					'name'        => 'giftflow_general_options[preset_donation_amounts]',
					'type'        => 'text',
					'label'       => __( 'Preset Donation Amounts', 'giftflow' ),
					'value'       => giftflow_get_preset_donation_amounts(),
					'description' => __( 'Enter the preset donation amounts for the campaign (default: 10, 25, 35)', 'giftflow' ),
				),
				'min_amount'              => array(
					'id'          => 'giftflow_min_amount',
					'name'        => 'giftflow_general_options[min_amount]',
					'type'        => 'currency',
					'label'       => __( 'Minimum Donation Amount', 'giftflow' ),
					'value'       => isset( $general_options['min_amount'] ) ? $general_options['min_amount'] : '1',
					'min'         => '0',
					'step'        => '1',
					'description' => __( 'Set the minimum amount that can be donated', 'giftflow' ),
				),
				// max amount.
				'max_amount'              => array(
					'id'          => 'giftflow_max_amount',
					'name'        => 'giftflow_general_options[max_amount]',
					'type'        => 'currency',
					'label'       => __( 'Maximum Donation Amount', 'giftflow' ),
					'value'       => isset( $general_options['max_amount'] ) ? $general_options['max_amount'] : '1000',
					'min'         => '0',
					'step'        => '1',
					'description' => __( 'Set the maximum amount that can be donated', 'giftflow' ),
				),
				// campaigns page.
				'campaign_page'      => array(
					'id'          => 'giftflow_campaigns_page',
					'name'        => 'giftflow_general_options[campaigns_page]',
					'type'        => 'select',
					'options'     => giftflow_get_pages(),
					'value'       => giftflow_get_campaigns_page(),
					'label'       => __( 'Campaigns Page', 'giftflow' ),
					'description' => __( 'Select the campaigns page', 'giftflow' ),
				),

				// donor account page.
				'donor_account_page'      => array(
					'id'          => 'giftflow_donor_account_page',
					'name'        => 'giftflow_general_options[donor_account_page]',
					'type'        => 'select',
					'options'     => giftflow_get_pages(),
					'value'       => giftflow_get_donor_account_page(),
					'label'       => __( 'Donor Account Page', 'giftflow' ),
					'description' => __( 'Select the donor account page', 'giftflow' ),
				),

				// thank donor page.
				'thank_donor_page'        => array(
					'id'          => 'giftflow_thank_donor_page',
					'name'        => 'giftflow_general_options[thank_donor_page]',
					'type'        => 'select',
					'options'     => giftflow_get_pages(),
					'value'       => giftflow_get_thank_donor_page(),
					'label'       => __( 'Thank Donor Page', 'giftflow' ),
					'description' => __( 'Select the thank donor page', 'giftflow' ),
				),

				// Donation Privacy Policy page.
				'donation_privacy_policy_page' => array(
					'id'          => 'giftflow_donation_privacy_policy_page',
					'name'        => 'giftflow_general_options[donation_privacy_policy_page]',
					'type'        => 'select',
					'options'     => giftflow_get_pages(),
					'value'       => giftflow_get_donation_privacy_policy_page(),
					'label'       => __( 'Privacy Policy Page', 'giftflow' ),
					'description' => __( 'Select the donation privacy policy page', 'giftflow' ),
				),

				// Donation Terms & Conditions page.
				'donation_terms_conditions_page' => array(
					'id'          => 'giftflow_donation_terms_conditions_page',
					'name'        => 'giftflow_general_options[donation_terms_conditions_page]',
					'type'        => 'select',
					'options'     => giftflow_get_pages(),
					'value'       => giftflow_get_donation_terms_conditions_page(),
					'label'       => __( 'Terms & Conditions Page', 'giftflow' ),
					'description' => __( 'Select the donation terms & conditions page', 'giftflow' ),
				),
			),
		),
		'payment_methods' => giftflow_payment_methods_options(), // payment methods options.
		'email'           => array(
			'option_name'      => 'giftflow_email_options',
			'page'             => 'giftflow-email',
			'section'          => 'giftflow_email_settings',
			'section_title'    => __( 'Email', 'giftflow' ),
			'section_callback' => 'giftflow_email_settings_callback',
			'fields'           => array(
				'email_from_name'     => array(
					'id'          => 'giftflow_email_from_name',
					'name'        => 'giftflow_email_options[email_from_name]',
					'type'        => 'textfield',
					'label'       => __( 'Email From Name', 'giftflow' ),
					'value'       => isset( $email_options['email_from_name'] ) ? $email_options['email_from_name'] : get_bloginfo( 'name' ),
					'description' => __( 'The name that appears in the From field of emails', 'giftflow' ),
				),
				'email_admin_address' => array(
					'id'          => 'giftflow_email_admin_address',
					'name'        => 'giftflow_email_options[email_admin_address]',
					'type'        => 'textfield',
					'label'       => __( 'Email Admin Address', 'giftflow' ),
					'value'       => isset( $email_options['email_admin_address'] ) ? $email_options['email_admin_address'] : get_bloginfo( 'admin_email' ),
					'input_type'  => 'email',
					'description' => __( 'Admin notification email address', 'giftflow' ),
				),
				'html_1'              => array(
					'id'    => 'giftflow_html_1',
					'name'  => 'giftflow_email_options[html_1]',
					'type'  => 'html',
					'html'  => giftflow_test_mail_html(),
					'label' => __( 'Test Email Template', 'giftflow' ),
				),
			),
		),
		'options_with_api_keys' => giftflow_options_with_api_keys_options(), // options with API keys options.
	);

	// apply filter for settings.
	$settings = apply_filters( 'giftflow_general_settings', $settings );

	// Register settings and add sections/fields.
	foreach ( $settings as $section_key => $section ) {
		// Register setting.
		// phpcs:ignore PluginCheck.CodeAnalysis.SettingSanitization.register_settingMissing
		register_setting(
			$section['option_name'],
			$section['option_name'],
			array(
				'type'              => 'array',
				'sanitize_callback' => 'giftflow_payment_options' === $section['option_name']
					? 'giftflow_sanitize_payment_options'
					: 'giftflow_sanitize_settings_callback',
				'default'           => array(),
			)
		);

		// Add section.
		add_settings_section(
			$section['section'],
			$section['section_title'],
			$section['section_callback'],
			$section['page']
		);

		// Add fields.
		foreach ( $section['fields'] as $field_key => $field ) {
			$field_instance = new GiftFlow_Field(
				$field['id'],
				$field['name'],
				$field['type'],
				array_merge(
					isset( $field['value'] ) ? array( 'value' => $field['value'] ) : array(),
					isset( $field['options'] ) ? array( 'options' => $field['options'] ) : array(),
					isset( $field['description'] ) ? array( 'description' => $field['description'] ) : array(),
					isset( $field['min'] ) ? array( 'min' => $field['min'] ) : array(),
					isset( $field['step'] ) ? array( 'step' => $field['step'] ) : array(),
					isset( $field['rows'] ) ? array( 'rows' => $field['rows'] ) : array(),
					isset( $field['input_type'] ) ? array( 'type' => $field['input_type'] ) : array(),
					isset( $field['accordion_settings'] ) ? array( 'accordion_settings' => $field['accordion_settings'] ) : array(),
					isset( $field['content'] ) ? array( 'content' => $field['content'] ) : array(),
					isset( $field['html'] ) ? array( 'html' => $field['html'] ) : array(),
				)
			);

			add_settings_field(
				$field['id'],
				$field['label'],
				function () use ( $field_instance ) {
					// render field.
					$field_instance->render();
				},
				$section['page'],
				$section['section']
			);
		}
	}
}
add_action( 'admin_init', 'giftflow_initialize_settings' );

/**
 * Sanitize settings callback.
 *
 * Recursively sanitizes all settings data, handling strings, arrays, and nested structures.
 *
 * @param mixed $data The data to sanitize.
 * @return mixed The sanitized data.
 */
function giftflow_sanitize_settings_callback( $data ) {
	if ( ! is_array( $data ) ) {
		return giftflow_sanitize_setting_value( $data );
	}

	$sanitized = array();

	foreach ( $data as $key => $value ) {
		// Sanitize the key.
		$sanitized_key = sanitize_key( $key );

		// Recursively sanitize arrays, otherwise sanitize the value.
		if ( is_array( $value ) ) {
			$sanitized[ $sanitized_key ] = giftflow_sanitize_settings_callback( $value );
		} else {
			$sanitized[ $sanitized_key ] = giftflow_sanitize_setting_value( $value, $sanitized_key );
		}
	}

	return $sanitized;
}

/**
 * Sanitize a single setting value based on its key or type.
 *
 * @param mixed  $value The value to sanitize.
 * @param string $key   Optional. The setting key for context-aware sanitization.
 * @return mixed The sanitized value.
 */
function giftflow_sanitize_setting_value( $value, $key = '' ) {
	// Handle null or empty values.
	if ( is_null( $value ) ) {
		return '';
	}

	// Handle boolean values.
	if ( is_bool( $value ) ) {
		return $value;
	}

	// Handle numeric values.
	if ( is_numeric( $value ) && ! is_string( $value ) ) {
		return $value;
	}

	// Convert to string for sanitization.
	$value = (string) $value;

	// Context-aware sanitization based on key patterns.
	$key_lower = strtolower( $key );

	// Email fields.
	if ( false !== strpos( $key_lower, 'email' ) && is_email( $value ) ) {
		return sanitize_email( $value );
	}

	// URL fields.
	if ( false !== strpos( $key_lower, 'url' ) || false !== strpos( $key_lower, 'link' ) ) {
		return esc_url_raw( $value );
	}

	// Textarea/content fields - allow some HTML.
	if ( false !== strpos( $key_lower, 'content' ) || false !== strpos( $key_lower, 'template' ) || false !== strpos( $key_lower, 'message' ) ) {
		return wp_kses_post( $value );
	}

	// Boolean-like string values.
	if ( in_array( $value, array( 'true', 'false', '1', '0', 'yes', 'no', 'on', 'off' ), true ) ) {
		return sanitize_text_field( $value );
	}

	// API keys - preserve case but sanitize.
	if ( false !== strpos( $key_lower, 'key' ) || false !== strpos( $key_lower, 'secret' ) || false !== strpos( $key_lower, 'token' ) ) {
		return sanitize_text_field( $value );
	}

	// Default: sanitize as text field.
	return sanitize_text_field( $value );
}

/**
 * Apply the keep rules for gateway option groups declared through a filter.
 *
 * A gateway returns a map of gateway ID => array( 'keep_keys' => string[], 'marker' => string ). A group
 * that is not submitted (or has no marker field) is kept from the stored value, and a blank secret means "keep the saved value",
 * because the screen never renders secrets back. Keys listed in keep_keys are never posted by the form
 * in full: an absent or blank value keeps the stored one. Gateways without a declaration are not affected.
 *
 * @param array $sanitized Sanitized submission.
 * @param array $existing  Stored payment options.
 * @return array
 */
function giftflow_sanitize_payment_option_groups( $sanitized, $existing ) {
	$groups = apply_filters( 'giftflow_payment_option_groups', array() );

	if ( ! is_array( $groups ) ) {
		return $sanitized;
	}

	foreach ( $groups as $gateway_id => $rules ) {
		$gateway_id = sanitize_key( (string) $gateway_id );

		if ( '' === $gateway_id ) {
			continue;
		}

		$stored = isset( $existing[ $gateway_id ] ) && is_array( $existing[ $gateway_id ] ) ? $existing[ $gateway_id ] : array();

		// A group counts as submitted only when its marker field is present. Groups made of checkboxes
		// post nothing when unchecked, so without a marker they could never be turned off.
		$marker = isset( $rules['marker'] ) ? sanitize_key( (string) $rules['marker'] ) : '';

		$submitted_group = isset( $sanitized[ $gateway_id ] ) && is_array( $sanitized[ $gateway_id ] )
			&& ( '' === $marker || isset( $sanitized[ $gateway_id ][ $marker ] ) );

		if ( ! $submitted_group ) {
			if ( ! empty( $stored ) ) {
				$sanitized[ $gateway_id ] = $stored;
			}
			continue;
		}

		$keep_keys = isset( $rules['keep_keys'] ) && is_array( $rules['keep_keys'] ) ? $rules['keep_keys'] : array();

		foreach ( $keep_keys as $secret_key ) {
			$secret_key = sanitize_key( (string) $secret_key );
			$submitted  = isset( $sanitized[ $gateway_id ][ $secret_key ] ) && is_string( $sanitized[ $gateway_id ][ $secret_key ] )
				? trim( $sanitized[ $gateway_id ][ $secret_key ] )
				: '';

			if ( '' !== $submitted ) {
				continue;
			}

			if ( isset( $stored[ $secret_key ] ) && is_string( $stored[ $secret_key ] ) && '' !== trim( $stored[ $secret_key ] ) ) {
				$sanitized[ $gateway_id ][ $secret_key ] = trim( $stored[ $secret_key ] );
			} else {
				unset( $sanitized[ $gateway_id ][ $secret_key ] );
			}
		}
	}

	return $sanitized;
}

/**
 * Sanitize payment options while protecting panel-owned connection state.
 *
 * The bulk settings form must not overwrite environment-scoped connection
 * state, clear saved credentials through blank fields, or drop the active
 * payment environment when a connection panel was not rendered.
 *
 * @param mixed $data Submitted payment options.
 * @return array
 */
function giftflow_sanitize_payment_options( $data ) {
	$existing  = get_option( 'giftflow_payment_options' );
	$existing  = is_array( $existing ) ? $existing : array();
	$sanitized = giftflow_sanitize_settings_callback( $data );

	if ( ! is_array( $sanitized ) ) {
		$sanitized = array();
	}

	$stored_stripe = isset( $existing['stripe'] ) && is_array( $existing['stripe'] ) ? $existing['stripe'] : array();
	$submitted     = isset( $sanitized['stripe'] ) && is_array( $sanitized['stripe'] ) ? $sanitized['stripe'] : array();

	// Credentials are rendered blank and masked, so blank or absent means "keep".
	foreach ( GiftFlow\Stripe\StripeEnvironment::all() as $environment ) {
		foreach ( GiftFlow\Stripe\StripeEnvironment::credential_option_keys( $environment ) as $option_key ) {
			$submitted_value = isset( $submitted[ $option_key ] ) && is_string( $submitted[ $option_key ] )
				? trim( $submitted[ $option_key ] )
				: '';

			if ( '' !== $submitted_value ) {
				continue;
			}

			$stored_value = isset( $stored_stripe[ $option_key ] ) && is_string( $stored_stripe[ $option_key ] )
				? trim( $stored_stripe[ $option_key ] )
				: '';

			if ( '' !== $stored_value ) {
				$submitted[ $option_key ] = $stored_value;
			} else {
				unset( $submitted[ $option_key ] );
			}
		}
	}

	// Owned by the connection panel, never by the bulk form.
	$panel_keys = array(
		GiftFlow\Stripe\StripeEnvironment::MODE_OPTION,
		GiftFlow\Stripe\StripeConnectionRepository::CONNECTIONS_KEY,
		GiftFlow\Stripe\StripeConnectionRepository::MIGRATION_KEY,
	);

	foreach ( $panel_keys as $panel_key ) {
		if ( isset( $submitted[ $panel_key ] ) ) {
			continue;
		}

		if ( array_key_exists( $panel_key, $stored_stripe ) ) {
			$submitted[ $panel_key ] = $stored_stripe[ $panel_key ];
		}
	}

	$sanitized['stripe'] = $submitted;

	// Preserve giftflow_paypal connection-panel credentials and profile state.
	$stored_paypal = isset( $existing['paypal'] ) && is_array( $existing['paypal'] ) ? $existing['paypal'] : array();
	$submitted     = isset( $sanitized['paypal'] ) && is_array( $sanitized['paypal'] ) ? $sanitized['paypal'] : array();

	// Credentials are rendered blank and masked, so blank or absent means "keep".
	foreach ( GiftFlow\PayPal\PayPalEnvironment::all() as $environment ) {
		foreach ( GiftFlow\PayPal\PayPalEnvironment::credential_option_keys( $environment ) as $option_key ) {
			$submitted_value = isset( $submitted[ $option_key ] ) && is_string( $submitted[ $option_key ] )
				? trim( $submitted[ $option_key ] )
				: '';

			if ( '' !== $submitted_value ) {
				continue;
			}

			$stored_value = isset( $stored_paypal[ $option_key ] ) && is_string( $stored_paypal[ $option_key ] )
				? trim( $stored_paypal[ $option_key ] )
				: '';

			if ( '' !== $stored_value ) {
				$submitted[ $option_key ] = $stored_value;
			} else {
				unset( $submitted[ $option_key ] );
			}
		}
	}

	// Owned by the connection panel, never by the bulk form.
	$paypal_panel_keys = array(
		GiftFlow\PayPal\PayPalEnvironment::MODE_OPTION,
		GiftFlow\PayPal\PayPalConnectionRepository::CONNECTIONS_KEY,
		GiftFlow\PayPal\PayPalConnectionRepository::MIGRATION_KEY,
	);

	foreach ( $paypal_panel_keys as $panel_key ) {
		if ( isset( $submitted[ $panel_key ] ) ) {
			continue;
		}

		if ( array_key_exists( $panel_key, $stored_paypal ) ) {
			$submitted[ $panel_key ] = $stored_paypal[ $panel_key ];
		}
	}

	$sanitized['paypal'] = $submitted;

	// Generic rules for gateways that declare their own option groups (see giftflow_payment_option_groups).
	return giftflow_sanitize_payment_option_groups( $sanitized, $existing );
}

/**
 * Options for the Default Currency select: the admin currency list.
 *
 * A stored code that is no longer in the list (for example a currency withdrawn from ISO 4217) stays in the select
 * and selected, marked as no longer supported, so saving the settings page never changes it silently.
 *
 * @return array<string,string> Code => label.
 */
function giftflow_currency_select_options() {
	$options = array();

	foreach ( giftflow_get_common_currency() as $currency ) {
		$options[ $currency['code'] ] = $currency['countries'][0] . ' (' . $currency['code'] . ' ' . $currency['symbol'] . ')';
	}

	$current = (string) giftflow_get_current_currency();

	if ( '' !== $current && ! isset( $options[ $current ] ) ) {
		$options = array(
			/* translators: %s: currency code. */
			$current => sprintf( __( '%s (no longer supported)', 'giftflow' ), $current ),
		) + $options;
	}

	return $options;
}

/**
 * Whether the stored Default Currency is missing from the supported list.
 *
 * @return bool
 */
function giftflow_default_currency_unsupported() {
	return ! \GiftFlow\Services\CheckoutMoney::is_supported_currency( (string) giftflow_get_current_currency() );
}

/**
 * Text shown to admins when the stored Default Currency is no longer supported.
 *
 * @return string
 */
function giftflow_unsupported_currency_message() {
	return sprintf(
		/* translators: %s: currency code. */
		__( 'The Default Currency %s is no longer an ISO 4217 currency and is not supported. Donations in it can fail or be charged with the wrong amount. Choose a current currency in GiftFlow > Settings > General.', 'giftflow' ),
		(string) giftflow_get_current_currency()
	);
}

/**
 * Description under the Default Currency select, with the notice when the stored code is unsupported.
 *
 * @return string
 */
function giftflow_currency_field_description() {
	$text = __( 'Select the default currency for donations. Every donation path (forms, P2P, rewards) uses this currency only.', 'giftflow' );

	if ( giftflow_default_currency_unsupported() ) {
		$text .= ' <strong>' . esc_html( giftflow_unsupported_currency_message() ) . '</strong>';
	}

	return $text;
}

/**
 * Admin notice on GiftFlow screens when the stored Default Currency is no longer supported.
 *
 * @return void
 */
function giftflow_unsupported_currency_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! giftflow_default_currency_unsupported() ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( $screen && false === strpos( (string) $screen->id, 'giftflow' ) && 'dashboard' !== $screen->id && 'plugins' !== $screen->id ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>' . esc_html( giftflow_unsupported_currency_message() ) . '</p></div>';
}
add_action( 'admin_notices', 'giftflow_unsupported_currency_notice' );

/**
 * General settings callback.
 *
 * @return void
 */
function giftflow_general_settings_callback() {
	echo '<p>' . esc_html__( 'Configure general settings for GiftFlow.', 'giftflow' ) . '</p>';
}

/**
 * Payment settings callback.
 *
 * @return void
 */
function giftflow_payment_settings_callback() {
	echo '<p>' . esc_html__( 'Configure payment gateway settings.', 'giftflow' ) . '</p>';
}

/**
 * Email settings callback.
 *
 * @return void
 */
function giftflow_email_settings_callback() {
	echo '<p>' . esc_html__( 'Configure email for notifications.', 'giftflow' ) . '</p>';
}

/**
 * Design settings callback.
 *
 * @return void
 */
function giftflow_design_settings_callback() {
	echo '<p>' . esc_html__( 'Customize the appearance of donation forms.', 'giftflow' ) . '</p>';
}

/**
 * Payment methods options.
 *
 * @return array
 */
function giftflow_payment_methods_options() {
	$payment_options = get_option( 'giftflow_payment_options' );

	/**
	 * Allow developers to customize the payment methods settings.
	 *
	 * @hook giftflow_payment_methods_settings : giftflow_payment_methods_options_stripe:8
	 * @hook giftflow_payment_methods_settings : giftflow_payment_methods_options_paypal:10
	 */
	$payment_fields = apply_filters( 'giftflow_payment_methods_settings', array() );

	return array(
		'option_name'      => 'giftflow_payment_options',
		'page'             => 'giftflow-payment',
		'section'          => 'giftflow_payment_settings',
		'section_title'    => __( 'Payment Methods', 'giftflow' ),
		'section_callback' => 'giftflow_payment_settings_callback',
		'fields'           => $payment_fields,
	);
}

/**
 * Test mail HTML.
 *
 * @return string
 */
function giftflow_test_mail_html() {
	// Resolve the same address the test emails are actually delivered to.
	$admin_email = giftflow_get_admin_email_address();

	// Define the default notification buttons.
	$notification_buttons = array(
		array(
			'id'    => 'admin_new_donation',
			'label' => esc_html__( 'Send: Notification New Donation to Admin', 'giftflow' ),
		),
		array(
			'id'    => 'donor_thanks',
			'label' => esc_html__( 'Send: Thanks Mail to Donor (Donation Successful)', 'giftflow' ),
		),
		array(
			'id'    => 'new_user_first_time_donation',
			'label' => esc_html__( 'Send: New User Account to Donor (First Time Donation)', 'giftflow' ),
		),
	);

	/**
	 * Allow developers to customize or extend the notification buttons.
	 *
	 * @param array $notification_buttons
	 */
	$notification_buttons = apply_filters( 'giftflow_test_email_notification_buttons', $notification_buttons );

	// Render the buttons.
	ob_start();
	echo '<div class="giftflow-email-notification-buttons">';
	foreach ( $notification_buttons as $button ) {
		printf(
			'<button 
                type="button" 
                class="button giftflow-email-btn button-primary" 
                id="%s" 
                onclick="window.giftflow.testSendMail_Handle(\'%s\')">%s</button> ',
			esc_attr( $button['id'] ),
			esc_attr( $button['id'] ),
			esc_html( $button['label'] )
		);
	}

	echo '</div>';
	// Add a message to indicate the recipient of the test email.
	echo '<div style="margin-top:10px; color:#666; font-size:13px;">';
	esc_html_e( 'Test emails will be sent to the admin email address above: ', 'giftflow' );
	echo '<u>' . wp_kses_post( $admin_email ) . '</u>';
	echo '</div>';
	return ob_get_clean();
}

/**
 * Get pages.
 *
 * @return array
 */
function giftflow_get_pages() {
	$pages = get_pages();

	// return [key => value].
	return array_combine(
		array_column( $pages, 'ID' ),
		array_map(
			function ( $page ) {
				return $page->post_title . ' (#' . $page->ID . ')';
			},
			$pages
		)
	);
}

/**
 * Options with API keys settings callback.
 *
 * @return void
 */
function giftflow_options_with_api_keys_settings_callback() {
	echo '<p>' . esc_html__( 'Configure options that require API keys for integration with external services. For example, enable features like Google reCAPTCHA, Google Maps, etc. By providing the necessary API keys here.', 'giftflow' ) . '</p>';
}

/**
 * Options with API keys options.
 *
 * @return array
 */
function giftflow_options_with_api_keys_options() {
	$options_with_api_keys_options = get_option( 'giftflow_options_with_api_keys_options' );

	$fields = array(
		'google_recaptcha' => array(
			'id'    => 'giftflow_google_recaptcha',
			'name'  => 'giftflow_options_with_api_keys_options[google_recaptcha]',
			'type'  => 'accordion',
			'label' => __( 'Google reCAPTCHA (v3)', 'giftflow' ),
			'description' => __( 'Configure Google reCAPTCHA (v3) for enhanced spam protection across all forms in this plugin. To get your API keys: visit https://www.google.com/recaptcha/admin/create, sign in with your Google account, register your site, and choose reCAPTCHA v3. Copy your generated Site Key and Secret Key into the fields below.', 'giftflow' ),
			'accordion_settings' => array(
				'label'   => __( 'Google reCAPTCHA Settings', 'giftflow' ),
				'is_open' => true,
				'fields'  => array(
					'google_recaptcha_enabled' => array(
						'id'          => 'giftflow_google_recaptcha_enabled',
						'type'        => 'switch',
						'label'       => __( 'Enable Google reCAPTCHA', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_recaptcha']['google_recaptcha_enabled'] ) ? $options_with_api_keys_options['google_recaptcha']['google_recaptcha_enabled'] : false,
						'description' => __( 'Turn on to enable Google reCAPTCHA protection on your forms.', 'giftflow' ),
					),
					'google_recaptcha_site_key' => array(
						'id'          => 'giftflow_google_recaptcha_site_key',
						'type'        => 'text',
						'label'       => __( 'Site Key', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_recaptcha']['google_recaptcha_site_key'] ) ? $options_with_api_keys_options['google_recaptcha']['google_recaptcha_site_key'] : '',
						'description' => __( 'Enter your Google reCAPTCHA Site Key.', 'giftflow' ),
					),
					'google_recaptcha_secret_key' => array(
						'id'          => 'giftflow_google_recaptcha_secret_key',
						'type'        => 'text',
						'label'       => __( 'Secret Key', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_recaptcha']['google_recaptcha_secret_key'] ) ? $options_with_api_keys_options['google_recaptcha']['google_recaptcha_secret_key'] : '',
						'description' => __( 'Enter your Google reCAPTCHA Secret Key.', 'giftflow' ),
					),
				),
			),
		),
		'google_maps' => array(
			'id'    => 'giftflow_google_maps',
			'name'  => 'giftflow_options_with_api_keys_options[google_maps]',
			'type'  => 'accordion',
			'label' => __( 'Google Maps', 'giftflow' ),
			'description' => __( 'To enable map features in the plugin, you need to create a Google Maps API key: Go to https://console.cloud.google.com/apis/credentials, sign in with your Google account, create a new project if needed, and generate an API key for "Maps JavaScript API". Then copy and paste your API key here.', 'giftflow' ),
			'accordion_settings' => array(
				'label'   => __( 'Google Maps API Settings', 'giftflow' ),
				'is_open' => true,
				'fields'  => array(
					'google_maps_api_key' => array(
						'id'          => 'giftflow_google_maps_api_key',
						'type'        => 'text',
						'label'       => __( 'Google Maps API Key', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_maps']['google_maps_api_key'] ) ? $options_with_api_keys_options['google_maps']['google_maps_api_key'] : '',
						'description' => __( 'Enter your Google Maps API key.', 'giftflow' ),
					),
				),
			),
		),
		'google_login' => array(
			'id'    => 'giftflow_google_login',
			'name'  => 'giftflow_options_with_api_keys_options[google_login]',
			'type'  => 'accordion',
			'label' => __( 'Google sign-in', 'giftflow' ),
			'description' => __( 'Let donors log in or sign up with their Google account in the donation form. To get a Client ID: go to https://console.cloud.google.com/apis/credentials, create an OAuth client ID of type "Web application", and add this site\'s address (and your production domain) under Authorised JavaScript origins. Copy the Client ID here. No client secret is needed.', 'giftflow' ),
			'accordion_settings' => array(
				'label'   => __( 'Google sign-in settings', 'giftflow' ),
				'is_open' => true,
				'fields'  => array(
					'google_login_enabled' => array(
						'id'          => 'giftflow_google_login_enabled',
						'type'        => 'switch',
						'label'       => __( 'Enable Google sign-in', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_login']['google_login_enabled'] ) ? $options_with_api_keys_options['google_login']['google_login_enabled'] : false,
						'description' => __( 'Show the Continue with Google button on the donor login and register views. Needs a Client ID below.', 'giftflow' ),
					),
					'google_login_client_id' => array(
						'id'          => 'giftflow_google_login_client_id',
						'type'        => 'text',
						'label'       => __( 'Client ID', 'giftflow' ),
						'value'       => isset( $options_with_api_keys_options['google_login']['google_login_client_id'] ) ? $options_with_api_keys_options['google_login']['google_login_client_id'] : '',
						'description' => __( 'The OAuth 2.0 Client ID (Web application) from Google Cloud Console.', 'giftflow' ),
					),
				),
			),
		),
	);

	return array(
		'option_name'      => 'giftflow_options_with_api_keys_options',
		'page'             => 'giftflow-options-with-api-keys',
		'section'          => 'giftflow_options_with_api_keys_settings',
		'section_title'    => __( 'Options with API Keys', 'giftflow' ),
		'section_callback' => 'giftflow_options_with_api_keys_settings_callback',
		'fields'           => apply_filters( 'giftflow_options_with_api_keys_settings_fields', $fields, $options_with_api_keys_options ),
	);
}