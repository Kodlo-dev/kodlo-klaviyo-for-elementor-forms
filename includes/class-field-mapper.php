<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Converts trusted field definitions and untrusted values into a Klaviyo submission.
final class Kodlo_Klaviyo_Field_Mapper {
	public static function map( array $settings, array $fields ): array|WP_Error {
		$operation = $settings['soekl_operation'] ?? 'profile';
		if ( ! is_string( $operation ) || ! isset( kodlo_klaviyo_operations()[ $operation ] ) ) {
			return self::error( 'operation' );
		}
		$selection = $settings['soekl_list'] ?? '';
		$parts = is_string( $selection ) ? explode( '|', $selection, 2 ) : [];
		$list_id = $parts[0] ?? '';
		if ( $operation !== 'profile' && ( ! is_string( $list_id ) || ! preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $list_id ) ) ) {
			return self::error( 'list' );
		}
		if ( $operation !== 'profile' && ( ! isset( $parts[1] ) || kodlo_klaviyo_connection_id() === '' || ! hash_equals( kodlo_klaviyo_connection_id(), $parts[1] ) ) ) {
			return self::error( 'connection' );
		}
		$attributes = [];
		foreach ( kodlo_klaviyo_profile_fields() as $remote => $label ) {
			$source = $settings[ 'soekl_' . $remote ] ?? '';
			if ( $source === '' && $remote !== 'email' ) {
				continue;
			}
			$field = self::field( $source, $fields );
			if ( is_wp_error( $field ) ) {
				return $field;
			}
			$value = $field['value'] ?? '';
			if ( self::empty_value( $value ) && $remote !== 'email' ) {
				continue;
			}
			if ( ! is_scalar( $value ) ) {
				return self::error( 'scalar' );
			}
			$value = sanitize_text_field( (string) $value );
			if ( $remote === 'email' && ( ! is_email( $value ) || strlen( $value ) > 100 ) ) {
				return self::error( 'email' );
			}
			if ( $remote === 'phone_number' && ! preg_match( '/^\+[1-9][0-9]{6,14}$/D', $value ) ) {
				return self::error( 'phone' );
			}
			if ( in_array( $remote, [ 'address1', 'city', 'region', 'zip', 'country' ], true ) ) {
				$attributes['location'][ $remote ] = $value;
			} else {
				$attributes[ $remote ] = $value;
			}
		}
		$rows = $settings['soekl_properties'] ?? [];
		if ( ! is_array( $rows ) || count( $rows ) > 100 ) {
			return self::error( 'properties' );
		}
		$names = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return self::error( 'properties' );
			}
			$name = $row['property'] ?? '';
			$type = $row['kind'] ?? 'text';
			if ( ! is_string( $name ) || trim( $name ) === '' || strlen( $name ) > 255 || $name !== sanitize_text_field( $name ) || str_starts_with( $name, '$' ) || isset( $names[ $name ] ) ) {
				return self::error( 'property_name' );
			}
			$names[ $name ] = true;
			$field = self::field( $row['field'] ?? '', $fields );
			if ( is_wp_error( $field ) ) {
				return $field;
			}
			if ( ! is_string( $type ) || ! isset( kodlo_klaviyo_property_types()[ $type ] ) ) {
				return self::error( 'property_type' );
			}
			$value = $field['value'] ?? '';
			if ( self::empty_value( $value ) ) {
				// An unchecked dedicated checkbox is a meaningful false, not a missing property.
				if ( $type === 'boolean' && in_array( $field['type'], [ 'checkbox', 'acceptance' ], true ) ) {
					$value = false;
				} else {
					continue;
				}
			}
			if ( $type === 'boolean' && ! empty( $field['consent_value'] ) && $value !== false ) {
				$choice = is_array( $value ) && count( $value ) === 1 ? reset( $value ) : $value;
				if ( is_scalar( $choice ) && (string) $choice === $field['consent_value'] ) {
					$value = true;
				}
			}
			$converted = self::convert( $value, $type );
			if ( is_wp_error( $converted ) ) {
				return $converted;
			}
			$attributes['properties'][ $name ] = $converted;
		}
		$consent = false;
		if ( $operation === 'subscribe' ) {
			$consent = self::consent( $settings, $fields );
			if ( is_wp_error( $consent ) ) {
				return $consent;
			}
		}
		return [ 'attributes' => $attributes, 'operation' => $operation, 'list_id' => $list_id, 'consent' => $consent ];
	}

	private static function consent( array $settings, array $fields ): bool|WP_Error {
		// Only the saved form configuration can select submission-based consent.
		$source = $settings['soekl_consent_source'] ?? 'checkbox';
		if ( $source === 'form_submit' ) {
			return true;
		}
		if ( $source !== 'checkbox' ) {
			return self::error( 'consent_source' );
		}
		$field = self::field( $settings['soekl_consent_field'] ?? '', $fields );
		if ( is_wp_error( $field ) || empty( $field['consent_value'] ) || ! in_array( $field['type'], [ 'checkbox', 'acceptance' ], true ) ) {
			return self::error( 'consent_field' );
		}
		$value = $field['value'] ?? '';
		if ( is_array( $value ) ) {
			$value = count( $value ) === 1 ? reset( $value ) : '';
		}
		return is_scalar( $value ) && (string) $value === $field['consent_value'];
	}

	private static function field( mixed $id, array $fields ): array|WP_Error {
		if ( ! is_string( $id ) || $id === '' || ! isset( $fields[ $id ] ) || ! is_array( $fields[ $id ] ) ) {
			return self::error( 'field' );
		}
		$field = $fields[ $id ];
		if ( ! in_array( $field['type'] ?? '', [ 'text', 'textarea', 'email', 'tel', 'url', 'number', 'date', 'time', 'hidden', 'select', 'radio', 'checkbox', 'acceptance' ], true ) || ! empty( $field['invalid'] ) ) {
			return self::error( 'field_type' );
		}
		return $field;
	}

	private static function empty_value( mixed $value ): bool {
		return $value === '' || $value === null || $value === [];
	}

	private static function convert( mixed $value, string $type ): mixed {
		if ( $type === 'list' ) {
			$values = is_array( $value ) ? $value : [ $value ];
			if ( count( $values ) > 100 ) {
				return self::error( 'list_value' );
			}
			$result = [];
			foreach ( $values as $item ) {
				if ( ! is_scalar( $item ) ) {
					return self::error( 'list_value' );
				}
				$result[] = sanitize_text_field( (string) $item );
			}
			return $result;
		}
		if ( ! is_scalar( $value ) ) {
			return self::error( 'scalar' );
		}
		if ( $type === 'boolean' ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			return filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ?? self::error( 'boolean' );
		}
		if ( $type === 'number' ) {
			if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
				return self::error( 'number' );
			}
			return $value + 0;
		}
		$value = sanitize_textarea_field( (string) $value );
		if ( $type === 'date' ) {
			if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value ) ) {
				return self::error( 'date' );
			}
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
				return self::error( 'date' );
			}
		}
		return $value;
	}

	private static function error( string $reason ): WP_Error {
		return new WP_Error( 'soekl_invalid_' . $reason, 'Check the Klaviyo form mapping and submitted field types.', [ 'operation' => 'validation' ] );
	}
}
