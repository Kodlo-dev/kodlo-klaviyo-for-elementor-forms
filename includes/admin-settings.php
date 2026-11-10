<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Integrates secret management with Elementor's native Integrations settings tab.
function kodlo_klaviyo_register_admin_settings( $settings ): void {
	add_option( 'soekl_private_api_key', '', '', false );
	$settings->add_section( \Elementor\Settings::TAB_INTEGRATIONS, 'soekl_klaviyo', [
		'callback' => 'kodlo_klaviyo_render_integration_intro',
		'fields' => [
			'soekl_private_api_key' => [
				'full_field_id' => 'soekl_private_api_key',
				'label'         => __( 'Private API key', 'kodlo-klaviyo-for-elementor-forms' ),
				'render'        => 'kodlo_klaviyo_render_key_field',
				'field_args'    => [],
				'setting_args'  => [ 'type' => 'string', 'sanitize_callback' => 'kodlo_klaviyo_sanitize_key', 'show_in_rest' => false ],
			],
			'soekl_validate_key' => [
				'render'     => 'kodlo_klaviyo_render_connection_field',
				'field_args' => [],
			],
			'soekl_key_status' => [
				'label'      => __( 'Saved key', 'kodlo-klaviyo-for-elementor-forms' ),
				'render'     => 'kodlo_klaviyo_render_key_status',
				'field_args' => [],
			],
		],
	] );
}

function kodlo_klaviyo_render_integration_intro(): void {
	echo '<hr><h2 id="kodlo-klaviyo-integration">' . esc_html__( 'Klaviyo', 'kodlo-klaviyo-for-elementor-forms' ) . '</h2>';
	echo '<p>' . esc_html__( 'Connect Elementor forms to Klaviyo using a private API key from your Klaviyo account.', 'kodlo-klaviyo-for-elementor-forms' ) . '<br />';
	echo esc_html__( 'This connection is shared by your forms. Choose the list and map fields in each form editor.', 'kodlo-klaviyo-for-elementor-forms' ) . '</p>';
}

function kodlo_klaviyo_sanitize_key( mixed $value ): string {
	$stored = get_option( 'soekl_private_api_key', '' );
	$stored = is_string( $stored ) ? $stored : '';
	if ( ! current_user_can( 'manage_options' ) || defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' ) ) {
		return $stored;
	}
	// WordPress options.php checks the settings nonce before invoking this callback.
	if ( isset( $_POST['soekl_remove_key'] ) && $_POST['soekl_remove_key'] === '1' ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return '';
	}
	if ( is_string( $value ) && trim( $value ) === '' ) {
		return $stored;
	}
	if ( ! is_string( $value ) || ! preg_match( '/^pk_[A-Za-z0-9_-]{20,200}$/D', trim( $value ) ) ) {
		add_settings_error( 'soekl_private_api_key', 'soekl_invalid_key', __( 'Enter a valid Klaviyo private API key beginning with pk_.', 'kodlo-klaviyo-for-elementor-forms' ) );
		return $stored;
	}
	return trim( $value );
}

function kodlo_klaviyo_render_key_field(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$managed = defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' );
	?>
	<input type="password" id="soekl_private_api_key" name="soekl_private_api_key" value="" class="regular-text" autocomplete="new-password" aria-label="<?php esc_attr_e( 'Klaviyo private API key', 'kodlo-klaviyo-for-elementor-forms' ); ?>" aria-describedby="soekl-key-help" <?php disabled( $managed ); ?> />
	<p id="soekl-key-help" class="description"><?php
		echo esc_html( $managed ? __( 'The key is managed by KODLO_KLAVIYO_PRIVATE_API_KEY in server configuration.', 'kodlo-klaviyo-for-elementor-forms' ) : __( 'Leave blank to keep the saved key. Save changes before configuring forms. After replacing the key, reselect the list in each form.', 'kodlo-klaviyo-for-elementor-forms' ) );
	?></p>
	<?php
}

function kodlo_klaviyo_render_connection_field(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<button type="button" class="button elementor-button-spinner" id="soekl-check-connection" aria-describedby="soekl-connection-status"><?php esc_html_e( 'Validate API Key', 'kodlo-klaviyo-for-elementor-forms' ); ?></button>
	<p id="soekl-connection-status" class="description" role="status" aria-live="polite"></p>
	<p class="description"><?php esc_html_e( 'Required permissions: Lists Read, Profiles Write; add Lists Write for list membership or subscriptions, and Subscriptions Write for email subscriptions. Checking the connection verifies Lists Read only.', 'kodlo-klaviyo-for-elementor-forms' ); ?></p>
	<?php
}

function kodlo_klaviyo_render_key_status(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$configured = kodlo_klaviyo_private_key() !== '';
	echo '<p>' . esc_html( $configured ? __( 'A private key is configured.', 'kodlo-klaviyo-for-elementor-forms' ) : __( 'No private key is configured.', 'kodlo-klaviyo-for-elementor-forms' ) ) . '</p>';
	if ( ! defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' ) && $configured ) {
		?>
		<p><label><input type="checkbox" name="soekl_remove_key" value="1" /> <?php esc_html_e( 'Remove the saved key when saving changes', 'kodlo-klaviyo-for-elementor-forms' ); ?></label></p>
		<?php
	}
	$last = get_option( 'soekl_last_error' );
	if ( is_array( $last ) && isset( $last['code'], $last['time'] ) ) {
		echo '<p class="description">' . esc_html( sprintf(
			/* translators: 1: time, 2: diagnostic code, 3: operation, 4: HTTP status, 5: document ID. */
			__( 'Last delivery error: %1$s; %2$s; operation %3$s; HTTP %4$d; document %5$d.', 'kodlo-klaviyo-for-elementor-forms' ),
			wp_date( 'Y-m-d H:i:s', absint( $last['time'] ) ), (string) $last['code'], (string) ( $last['operation'] ?? '' ), absint( $last['status'] ?? 0 ), absint( $last['post_id'] ?? 0 )
		) ) . '</p>';
		echo '<p class="description">' . esc_html( kodlo_klaviyo_failure_description( (string) $last['code'] ) ) . '</p>';
		if ( ! empty( $last['partial'] ) ) {
			echo '<p class="description">' . esc_html__( 'The profile was saved, but the list or subscription step did not finish. A pending subscription is held for 30 minutes to prevent immediate duplicate requests.', 'kodlo-klaviyo-for-elementor-forms' ) . '</p>';
		}
	}
}

function kodlo_klaviyo_failure_description( string $code ): string {
	$messages = [
		'soekl_atomic_form' => __( 'The saved Atomic form could not be found. Check the form document and update the integration plugin.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_invalid_consent_field' => __( 'Select an email consent checkbox, or explicitly choose Newsletter form submission as the consent source.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_invalid_consent_source' => __( 'Choose a valid Email consent source in the form settings.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_invalid_field' => __( 'A mapped field is missing. Reselect Email and check the other field mappings.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_invalid_list' => __( 'Select a Klaviyo list in the form settings.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_invalid_connection' => __( 'The saved list belongs to a different connection. Refresh lists, reselect the list and publish the form.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_missing_key' => __( 'Save a Klaviyo private API key in these integration settings.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_http_401' => __( 'Klaviyo rejected the API key. Check the saved private key.', 'kodlo-klaviyo-for-elementor-forms' ),
		'soekl_http_403' => __( 'Klaviyo denied access. Check the private key permissions for the reported operation.', 'kodlo-klaviyo-for-elementor-forms' ),
	];
	return $messages[ $code ] ?? __( 'Delivery failed. Check the diagnostic code, operation and HTTP status above. HTTP 0 means no HTTP response status was recorded.', 'kodlo-klaviyo-for-elementor-forms' );
}

function kodlo_klaviyo_enqueue_admin_assets(): void {
	$screen = get_current_screen();
	if ( ! $screen || ! str_contains( $screen->id, 'elementor' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_script( 'soekl-admin', KODLO_KLAVIYO_URL . 'assets/js/admin.js', [ 'jquery', 'wp-i18n' ], kodlo_klaviyo_asset_version( 'assets/js/admin.js' ), true );
	wp_localize_script( 'soekl-admin', 'kodloKlaviyoAdmin', [ 'nonce' => wp_create_nonce( 'soekl_admin' ), 'url' => admin_url( 'admin-ajax.php' ) ] );
	wp_set_script_translations( 'soekl-admin', 'kodlo-klaviyo-for-elementor-forms' );
}

function kodlo_klaviyo_ajax_connection(): void {
	check_ajax_referer( 'soekl_admin', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'kodlo-klaviyo-for-elementor-forms' ) ], 403 );
	}
	$value = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	$key = ! defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' ) && $value !== '' ? $value : kodlo_klaviyo_private_key();
	if ( ! preg_match( '/^pk_[A-Za-z0-9_-]{20,200}$/D', $key ) ) {
		wp_send_json_error( [ 'message' => __( 'Enter a Klaviyo private API key.', 'kodlo-klaviyo-for-elementor-forms' ) ], 400 );
	}
	$result = ( new Kodlo_Klaviyo_Klaviyo_Client( $key ) )->list_page();
	if ( is_wp_error( $result ) ) {
		kodlo_klaviyo_send_editor_error( $result );
	}
	wp_send_json_success( [ 'message' => __( 'Connected. Lists Read is available; write permissions are checked when sending a form.', 'kodlo-klaviyo-for-elementor-forms' ) ] );
}

function kodlo_klaviyo_ajax_lists(): void {
	check_ajax_referer( 'soekl_editor', 'nonce' );
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->documents ) || ! \Elementor\Plugin::$instance->documents->get( $post_id ) ) {
		wp_send_json_error( [ 'message' => __( 'You cannot edit this document.', 'kodlo-klaviyo-for-elementor-forms' ) ], 403 );
	}
	// Preserve the opaque cursor; validate its size and characters before fixed-host URL encoding.
	$cursor = isset( $_POST['cursor'] ) && is_string( $_POST['cursor'] ) ? wp_unslash( $_POST['cursor'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Opaque cursor is validated immediately below.
	if ( strlen( $cursor ) > 4096 || preg_match( '/[^\x21-\x7E]/', $cursor ) ) {
		wp_send_json_error( [ 'message' => __( 'Invalid list cursor.', 'kodlo-klaviyo-for-elementor-forms' ) ], 400 );
	}
	$result = ( new Kodlo_Klaviyo_Klaviyo_Client( kodlo_klaviyo_private_key() ) )->list_page( $cursor );
	if ( is_wp_error( $result ) ) {
		kodlo_klaviyo_send_editor_error( $result );
	}
	$result['connection'] = kodlo_klaviyo_connection_id();
	wp_send_json_success( $result );
}

function kodlo_klaviyo_send_editor_error( WP_Error $error ): void {
	$data = $error->get_error_data();
	$status = is_array( $data ) ? absint( $data['status'] ?? 0 ) : 0;
	$message = __( 'Could not load Klaviyo lists. Check the saved private key and Lists Read permission in Elementor Integrations.', 'kodlo-klaviyo-for-elementor-forms' );
	if ( $status === 429 ) {
		$message = __( 'Klaviyo is rate limiting requests. Wait before refreshing the lists.', 'kodlo-klaviyo-for-elementor-forms' );
	}
	wp_send_json_error( [ 'message' => $message, 'code' => $error->get_error_code() ], 400 );
}
