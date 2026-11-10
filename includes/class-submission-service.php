<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Executes the same delivery policy for both Elementor form engines.
final class Kodlo_Klaviyo_Submission_Service {
	public static function submit( array $settings, array $fields ): array|WP_Error {
		$mapped = Kodlo_Klaviyo_Field_Mapper::map( $settings, $fields );
		if ( is_wp_error( $mapped ) ) {
			return $mapped;
		}
		$client = new Kodlo_Klaviyo_Klaviyo_Client( kodlo_klaviyo_private_key() );
		$profile_id = $client->upsert_profile( $mapped['attributes'] );
		if ( is_wp_error( $profile_id ) ) {
			return $profile_id;
		}
		$operation = $mapped['operation'];
		if ( $operation === 'profile' || ( $operation === 'subscribe' && ! $mapped['consent'] ) ) {
			return [ 'state' => 'profile_saved' ];
		}
		if ( $operation === 'list' ) {
			$result = $client->add_to_list( $profile_id, $mapped['list_id'] );
		} else {
			$result = self::subscribe_once( $client, $mapped['attributes']['email'], $mapped['list_id'] );
		}
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$result->add_data( array_merge( is_array( $data ) ? $data : [], [ 'partial' => true ] ) );
			return $result;
		}
		return [ 'state' => $operation === 'list' ? 'added_to_list' : 'subscription_accepted' ];
	}

	private static function subscribe_once( Kodlo_Klaviyo_Klaviyo_Client $client, string $email, string $list_id ): array|WP_Error {
		$hash = hash_hmac( 'sha256', kodlo_klaviyo_connection_id() . '|' . strtolower( $email ) . '|' . $list_id, wp_salt( 'auth' ) );
		$key = 'soekl_subscription_' . $hash;
		$previous = get_option( $key );
		if ( is_array( $previous ) && (int) ( $previous['expires'] ?? 0 ) > time() ) {
			return ( $previous['state'] ?? '' ) === 'accepted' ? [ 'status' => 202 ] : new WP_Error( 'soekl_subscription_pending', 'The previous subscription request is still pending or could not be confirmed.', [ 'operation' => 'subscribe', 'uncertain' => true ] );
		}
		if ( $previous !== false ) {
			// Expired entries are removed by the cleanup event; avoid a non-atomic delete/reinsert race.
			return new WP_Error( 'soekl_subscription_cleanup', 'The subscription cooldown is waiting for cleanup.', [ 'operation' => 'subscribe' ] );
		}
		$expires = time() + 1800;
		if ( ! add_option( $key, [ 'state' => 'pending', 'expires' => $expires ], '', false ) ) {
			return new WP_Error( 'soekl_subscription_pending', 'Another subscription request is in progress.', [ 'operation' => 'subscribe' ] );
		}
		$scheduled = wp_schedule_single_event( $expires, 'kodlo_klaviyo_cleanup_subscription', [ $key ], true );
		if ( is_wp_error( $scheduled ) || ! $scheduled ) {
			delete_option( $key );
			return new WP_Error( 'soekl_subscription_schedule', 'Subscription cleanup could not be scheduled.', [ 'operation' => 'subscribe' ] );
		}
		$result = $client->subscribe( $email, $list_id );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( empty( $data['uncertain'] ) ) {
				wp_clear_scheduled_hook( 'kodlo_klaviyo_cleanup_subscription', [ $key ] );
				delete_option( $key );
			}
			return $result;
		}
		update_option( $key, [ 'state' => 'accepted', 'expires' => $expires ], false );
		return $result;
	}
}

add_action( 'kodlo_klaviyo_cleanup_subscription', 'kodlo_klaviyo_cleanup_subscription' );
add_action( 'soekl_cleanup_subscription', 'kodlo_klaviyo_cleanup_subscription' );
function kodlo_klaviyo_cleanup_subscription( string $key ): void {
	if ( ! preg_match( '/^soekl_subscription_[a-f0-9]{64}$/D', $key ) ) {
		return;
	}
	$state = get_option( $key );
	if ( is_array( $state ) && (int) ( $state['expires'] ?? 0 ) <= time() ) {
		delete_option( $key );
	} elseif ( is_array( $state ) ) {
		wp_schedule_single_event( (int) $state['expires'], 'kodlo_klaviyo_cleanup_subscription', [ $key ] );
	}
}
