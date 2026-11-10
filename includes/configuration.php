<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Shared configuration and labels used by both form adapters.
function kodlo_klaviyo_profile_fields(): array {
	return [
		'email'        => __( 'Email', 'kodlo-klaviyo-for-elementor-forms' ),
		'first_name'   => __( 'First name', 'kodlo-klaviyo-for-elementor-forms' ),
		'last_name'    => __( 'Last name', 'kodlo-klaviyo-for-elementor-forms' ),
		'phone_number' => __( 'Phone number (E.164)', 'kodlo-klaviyo-for-elementor-forms' ),
		'organization' => __( 'Organization', 'kodlo-klaviyo-for-elementor-forms' ),
		'title'        => __( 'Job title', 'kodlo-klaviyo-for-elementor-forms' ),
		'address1'     => __( 'Address', 'kodlo-klaviyo-for-elementor-forms' ),
		'city'         => __( 'City', 'kodlo-klaviyo-for-elementor-forms' ),
		'region'       => __( 'Region', 'kodlo-klaviyo-for-elementor-forms' ),
		'zip'          => __( 'Postal code', 'kodlo-klaviyo-for-elementor-forms' ),
		'country'      => __( 'Country', 'kodlo-klaviyo-for-elementor-forms' ),
	];
}

function kodlo_klaviyo_operations(): array {
	return [
		'profile'   => __( 'Create / update profile', 'kodlo-klaviyo-for-elementor-forms' ),
		'list'      => __( 'Create / update profile and add to list', 'kodlo-klaviyo-for-elementor-forms' ),
		'subscribe' => __( 'Create / update profile and subscribe to email', 'kodlo-klaviyo-for-elementor-forms' ),
	];
}

function kodlo_klaviyo_consent_sources(): array {
	return [
		'checkbox'    => __( 'Consent checkbox', 'kodlo-klaviyo-for-elementor-forms' ),
		'form_submit' => __( 'Newsletter form submission', 'kodlo-klaviyo-for-elementor-forms' ),
	];
}

function kodlo_klaviyo_property_types(): array {
	return [
		'text'    => __( 'Text', 'kodlo-klaviyo-for-elementor-forms' ),
		'number'  => __( 'Number', 'kodlo-klaviyo-for-elementor-forms' ),
		'boolean' => __( 'Boolean', 'kodlo-klaviyo-for-elementor-forms' ),
		'list'    => __( 'List of values', 'kodlo-klaviyo-for-elementor-forms' ),
		'date'    => __( 'Date (YYYY-MM-DD)', 'kodlo-klaviyo-for-elementor-forms' ),
	];
}

function kodlo_klaviyo_private_key(): string {
	$value = defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' ) ? KODLO_KLAVIYO_PRIVATE_API_KEY : get_option( 'soekl_private_api_key', '' );
	return is_string( $value ) ? trim( $value ) : '';
}

function kodlo_klaviyo_asset_version( string $relative_path ): string {
	$path = KODLO_KLAVIYO_PATH . $relative_path;
	return KODLO_KLAVIYO_VERSION . ( is_file( $path ) ? '.' . filemtime( $path ) : '' );
}

function kodlo_klaviyo_connection_id(): string {
	// The token binds a saved list to this installation and key without exposing the key.
	return kodlo_klaviyo_private_key() === '' ? '' : hash_hmac( 'sha256', kodlo_klaviyo_private_key() . '|' . home_url( '/' ), wp_salt( 'auth' ) );
}

function kodlo_klaviyo_submission_error(): string {
	return __( 'We could not send your details. Please try again later or contact us.', 'kodlo-klaviyo-for-elementor-forms' );
}

function kodlo_klaviyo_record_failure( WP_Error $error, array $context = [] ): void {
	$data = $error->get_error_data();
	// Only operational metadata is retained. API bodies and submitted values are excluded.
	update_option( 'soekl_last_error', [
		'code'      => sanitize_key( $error->get_error_code() ),
		'operation' => is_array( $data ) ? sanitize_key( $data['operation'] ?? '' ) : '',
		'status'    => is_array( $data ) ? absint( $data['status'] ?? 0 ) : 0,
		'partial'   => is_array( $data ) && ! empty( $data['partial'] ),
		'post_id'   => absint( $context['post_id'] ?? 0 ),
		'time'      => time(),
	], false );
}
