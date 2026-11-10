<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Owns the authenticated Klaviyo HTTP boundary; never exposes response bodies as errors.
final class Kodlo_Klaviyo_Klaviyo_Client {
	private const BASE_URL = 'https://a.klaviyo.com/api/';
	private const REVISION = '2026-07-15';

	public function __construct( private readonly string $key ) {}

	public function list_page( string $cursor = '' ): array|WP_Error {
		$query = [ 'fields[list]' => 'name', 'page[size]' => 10 ];
		if ( $cursor !== '' ) {
			$query['page[cursor]'] = $cursor;
		}
		$result = $this->request( 'GET', 'lists?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ), null, [ 200 ], 'lists' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
			return $this->invalid_response( 'lists' );
		}
		$lists = [];
		foreach ( $result['data'] as $list ) {
			if ( ! is_array( $list ) || ! is_string( $list['id'] ?? null ) || ! is_string( $list['attributes']['name'] ?? null ) ) {
				return $this->invalid_response( 'lists' );
			}
			$lists[] = [ 'id' => $list['id'], 'name' => $list['attributes']['name'] ];
		}
		$next = $result['links']['next'] ?? null;
		$next_cursor = '';
		if ( $next !== null && $next !== '' ) {
			$parts = is_string( $next ) ? wp_parse_url( $next ) : false;
			if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || ( $parts['host'] ?? '' ) !== 'a.klaviyo.com' || rtrim( $parts['path'] ?? '', '/' ) !== '/api/lists' || isset( $parts['user'], $parts['pass'] ) ) {
				return $this->invalid_response( 'lists' );
			}
			parse_str( $parts['query'] ?? '', $parameters );
			$next_cursor = $parameters['page']['cursor'] ?? '';
			if ( ! is_string( $next_cursor ) || $next_cursor === '' || $next_cursor === $cursor || strlen( $next_cursor ) > 4096 ) {
				return $this->invalid_response( 'lists' );
			}
		}
		return [ 'lists' => $lists, 'cursor' => $next_cursor ];
	}

	public function upsert_profile( array $attributes ): string|WP_Error {
		$result = $this->request( 'POST', 'profile-import', [ 'data' => [ 'type' => 'profile', 'attributes' => $attributes ] ], [ 200, 201 ], 'profile' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = $result['data']['id'] ?? null;
		return is_string( $id ) && preg_match( '/^[A-Za-z0-9_-]+$/D', $id ) ? $id : $this->invalid_response( 'profile' );
	}

	public function add_to_list( string $profile_id, string $list_id ): array|WP_Error {
		return $this->request( 'POST', 'lists/' . rawurlencode( $list_id ) . '/relationships/profiles', [
			'data' => [ [ 'type' => 'profile', 'id' => $profile_id ] ],
		], [ 204 ], 'list' );
	}

	public function subscribe( string $email, string $list_id ): array|WP_Error {
		return $this->request( 'POST', 'profile-subscription-bulk-create-jobs', [
			'data' => [
				'type'          => 'profile-subscription-bulk-create-job',
				'attributes'    => [
					'historical_import' => false,
					'profiles'          => [ 'data' => [ [
						'type'       => 'profile',
						'attributes' => [
							'email'         => $email,
							'subscriptions' => [ 'email' => [ 'marketing' => [ 'consent' => 'SUBSCRIBED' ] ] ],
						],
					] ] ],
				],
				'relationships' => [ 'list' => [ 'data' => [ 'type' => 'list', 'id' => $list_id ] ] ],
			],
		], [ 202 ], 'subscribe' );
	}

	private function request( string $method, string $path, ?array $body, array $success_codes, string $operation ): array|WP_Error {
		if ( $this->key === '' ) {
			return new WP_Error( 'soekl_missing_key', 'Private API key is not configured.', [ 'operation' => $operation ] );
		}
		$rate_key = 'soekl_rate_' . hash_hmac( 'sha256', $this->key . '|' . $operation, wp_salt( 'auth' ) );
		$retry_at = (int) get_transient( $rate_key );
		if ( $retry_at > time() ) {
			return new WP_Error( 'soekl_http_429', 'Klaviyo requests are temporarily rate limited.', [ 'operation' => $operation, 'status' => 429, 'retry_after' => $retry_at - time() ] );
		}
		$arguments = [
			'method'              => $method,
			'timeout'             => 12,
			'redirection'         => 0,
			'limit_response_size' => 262144,
			'headers'             => [
				'Authorization' => 'Klaviyo-API-Key ' . $this->key,
				'accept'        => 'application/vnd.api+json',
				'content-type'  => 'application/vnd.api+json',
				'revision'      => self::REVISION,
			],
		];
		if ( $body !== null ) {
			$encoded = wp_json_encode( $body );
			if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
				return new WP_Error( 'soekl_payload_size', 'The profile payload is invalid or exceeds 100 KB.', [ 'operation' => $operation ] );
			}
			$arguments['body'] = $encoded;
		}
		$response = wp_remote_request( self::BASE_URL . $path, $arguments );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'soekl_transport', 'The Klaviyo response could not be confirmed.', [ 'operation' => $operation, 'uncertain' => $method !== 'GET' ] );
		}
		$status = wp_remote_retrieve_response_code( $response );
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		$retry_after = is_scalar( $retry_after ) ? $retry_after : '';
		$retry_after = is_numeric( $retry_after ) ? (int) $retry_after : max( 0, (int) strtotime( (string) $retry_after ) - time() );
		if ( $status === 429 ) {
			$retry_after = max( 1, min( 86400, $retry_after ?: 60 ) );
			set_transient( $rate_key, time() + $retry_after, $retry_after );
		}
		if ( ! in_array( $status, $success_codes, true ) ) {
			return new WP_Error( 'soekl_http_' . $status, 'Klaviyo rejected the request.', [
				'operation'   => $operation,
				'status'      => $status,
				'retry_after' => $retry_after,
				'uncertain'   => $method !== 'GET' && $status >= 500,
			] );
		}
		if ( in_array( $status, [ 202, 204 ], true ) ) {
			return [ 'status' => $status ];
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) && ! isset( $decoded['errors'] ) ? $decoded : $this->invalid_response( $operation );
	}

	private function invalid_response( string $operation ): WP_Error {
		return new WP_Error( 'soekl_invalid_response', 'Klaviyo returned an unexpected response.', [ 'operation' => $operation ] );
	}
}
