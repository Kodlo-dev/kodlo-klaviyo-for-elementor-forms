<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Corrects Atomic AJAX success only when its Klaviyo action failed; other actions finish normally.
function kodlo_klaviyo_buffer_atomic_response(): void {
	// Elementor has no response filter. Buffer only its form endpoint until the JSON response is complete.
	ob_start( 'kodlo_klaviyo_filter_atomic_response' );
}

function kodlo_klaviyo_filter_atomic_response( string $output ): string {
	$response = json_decode( $output, true );
	$results = $response['data']['data']['actionResults'] ?? null;
	if ( ! is_array( $results ) ) {
		return $output;
	}
	foreach ( $results as $result ) {
		if ( ! is_array( $result ) || ( $result['type'] ?? '' ) !== 'soekl_klaviyo' || ( $result['status'] ?? '' ) !== 'failed' ) {
			continue;
		}
		$response['success'] = false;
		$response['data']['message'] = kodlo_klaviyo_submission_error();
		$response['data']['data']['allActionsSucceeded'] = false;
		$failed = $response['data']['data']['failedActions'] ?? [];
		$failed = is_array( $failed ) ? $failed : [];
		if ( ! in_array( 'soekl_klaviyo', $failed, true ) ) {
			$failed[] = 'soekl_klaviyo';
		}
		$response['data']['data']['failedActions'] = $failed;
		$encoded = wp_json_encode( $response );
		return is_string( $encoded ) ? $encoded : $output;
	}
	return $output;
}
