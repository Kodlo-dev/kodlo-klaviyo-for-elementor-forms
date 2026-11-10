<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Normalizes Atomic fields against the saved document, never against client-supplied metadata.
final class Kodlo_Klaviyo_Atomic_Fields {
	private static array $snapshots = [];

	public static function capture_values(): void {
		// The native controller validates this nonce again before executing any actions.
		$nonce = isset( $_POST['_nonce'] ) && is_string( $_POST['_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'elementor_pro_atomic_forms_send_form' ) || ! is_array( $_POST['form_fields'] ?? null ) ) {
			return;
		}
		$post_id = absint( $_POST['post_id'] ?? 0 );
		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		// Decode the bounded JSON envelope before the mapper sanitizes each value by its saved field type.
		$submitted_fields = wp_unslash( $_POST['form_fields'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Field ID, JSON size, depth and shape are validated below; values are sanitized by the mapper.
		foreach ( $submitted_fields as $index => $field ) {
			if ( ! is_array( $field ) || ( $field['id'] ?? '' ) !== 'soekl_values' ) {
				continue;
			}
			unset( $_POST['form_fields'][ $index ] );
			$encoded = $field['value'] ?? '';
			if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
				continue;
			}
			$values = json_decode( $encoded, true, 8 );
			if ( is_array( $values ) && count( $values ) <= 250 ) {
				self::$snapshots[ $post_id . ':' . $form_id ] = $values;
			}
		}
	}

	public static function from_document( array $submitted, array $context ): array|WP_Error {
		$post_id = absint( $context['post_id'] ?? 0 );
		$form_id = (string) ( $context['form_id'] ?? '' );
		$document = \Elementor\Plugin::$instance->documents->get( $post_id );
		$tree = $document ? $document->get_elements_data() : [];
		$form = self::find_form( $tree, $form_id );
		if ( ! $form ) {
			return new WP_Error( 'soekl_atomic_form', 'The saved Atomic form could not be found.' );
		}
		$snapshot = self::$snapshots[ $post_id . ':' . $form_id ] ?? null;
		return self::normalize( $form['elements'] ?? [], $submitted, $snapshot, $context['cssid_map'] ?? [] );
	}

	private static function find_form( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			if ( ( $node['id'] ?? '' ) === $id && ( $node['elType'] ?? '' ) === 'e-form' ) {
				return $node;
			}
			$found = self::find_form( $node['elements'] ?? [], $id );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	public static function normalize( array $nodes, array $submitted, ?array $snapshot, array $cssids = [] ): array {
		$definitions = [];
		self::collect( $nodes, $definitions );
		$fields = [];
		$groups = [];
		foreach ( $definitions as $id => $definition ) {
			$type = $definition['type'];
			$settings = $definition['settings'];
			$group = is_string( $settings['name'] ?? null ) ? $settings['name'] : '';
			if ( $group !== '' && in_array( $type, [ 'checkbox', 'radio' ], true ) ) {
				$groups[ 'group:' . $type . ':' . $group ][] = $id;
			}
		}
		foreach ( $definitions as $id => $definition ) {
			$settings = $definition['settings'];
			$type = $definition['type'];
			$value = $snapshot !== null ? ( $snapshot[ $id ] ?? '' ) : ( $submitted[ $id ] ?? '' );
			$group_key = 'group:' . $type . ':' . ( is_string( $settings['name'] ?? null ) ? $settings['name'] : '' );
			$grouped = count( $groups[ $group_key ] ?? [] ) > 1;
			$choice = is_string( $settings['value'] ?? null ) ? $settings['value'] : '';
			$consent_value = $type === 'checkbox' && ! $grouped ? ( $choice === '' ? 'on' : $choice ) : '';
			if ( in_array( strtolower( $consent_value ), [ '', 'false', '0', 'off', 'no' ], true ) ) {
				$consent_value = '';
			}
			$field = [
				'type' => $type, 'value' => $value, 'consent_value' => $consent_value,
				'invalid' => $snapshot === null && ( $grouped || ! empty( $settings['multiple'] ) ),
			];
			$key = ! empty( $settings['_cssid'] ) && is_string( $settings['_cssid'] ) ? 'css:' . $settings['_cssid'] : 'element:' . $id;
			if ( isset( $fields[ $key ] ) ) {
				$field['invalid'] = true;
			}
			$fields[ $key ] = $field;
			$fields[ 'element:' . $id ] = $field;
		}
		foreach ( $cssids as $cssid => $id ) {
			if ( isset( $fields[ 'element:' . $id ] ) && ! isset( $fields[ 'css:' . $cssid ] ) ) {
				$fields[ 'css:' . $cssid ] = $fields[ 'element:' . $id ];
			}
		}
		foreach ( $groups as $key => $ids ) {
			if ( count( $ids ) < 2 && $definitions[ $ids[0] ]['type'] !== 'radio' ) {
				continue;
			}
			$values = [];
			foreach ( $ids as $id ) {
				$value = $snapshot[ $id ] ?? '';
				if ( is_scalar( $value ) && (string) $value !== '' ) {
					$values[] = $value;
				}
			}
			$type = $definitions[ $ids[0] ]['type'];
			$fields[ $key ] = [ 'type' => $type, 'value' => $type === 'radio' ? ( $values[0] ?? '' ) : $values, 'invalid' => $snapshot === null, 'consent_value' => '' ];
		}
		return $fields;
	}

	private static function collect( array $nodes, array &$fields ): void {
		$types = [ 'e-form-input' => 'text', 'e-form-textarea' => 'textarea', 'e-form-checkbox' => 'checkbox', 'e-form-radio-button' => 'radio', 'e-form-select' => 'select', 'e-form-date-picker' => 'date', 'e-form-time-picker' => 'time' ];
		foreach ( $nodes as $node ) {
			$widget = $node['widgetType'] ?? '';
			if ( ( $node['elType'] ?? '' ) === 'e-form' ) {
				continue;
			}
			if ( isset( $types[ $widget ] ) && is_string( $node['id'] ?? null ) ) {
				$settings = self::unwrap( $node['settings'] ?? [] );
				$type = $widget === 'e-form-input' ? ( $settings['type'] ?? 'text' ) : $types[ $widget ];
				$type = is_string( $type ) ? $type : 'unsupported';
				$fields[ $node['id'] ] = [ 'type' => $type, 'settings' => $settings ];
			}
			self::collect( $node['elements'] ?? [], $fields );
		}
	}

	public static function unwrap( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value['$$type'] ) && array_key_exists( 'value', $value ) ) {
			if ( ! empty( $value['disabled'] ) ) {
				return null;
			}
			return self::unwrap( $value['value'] );
		}
		return array_map( [ self::class, 'unwrap' ], $value );
	}
}
