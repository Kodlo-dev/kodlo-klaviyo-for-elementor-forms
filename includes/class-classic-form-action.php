<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;

// Adapts the standard Elementor Pro Form contract to the shared delivery service.
final class Kodlo_Klaviyo_Classic_Form_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {
	public function get_name() { return 'soekl_klaviyo'; }
	public function get_label() { return __( 'Klaviyo', 'kodlo-klaviyo-for-elementor-forms' ); }

	public function register_settings_section( $form ) {
		$form->start_controls_section( 'soekl_section', [
			'label' => $this->get_label(), 'condition' => [ 'submit_actions' => $this->get_name() ],
		] );
		$form->add_control( 'soekl_help', [
			'type' => Controls_Manager::RAW_HTML,
			'raw'  => sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( \Elementor\Settings::get_settings_tab_url( 'integrations' ) ), esc_html__( 'Manage the Klaviyo connection', 'kodlo-klaviyo-for-elementor-forms' ) ),
		] );
		$form->add_control( 'soekl_operation', [ 'label' => __( 'Operation', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_required_select', 'options' => kodlo_klaviyo_operations(), 'default' => 'profile' ] );
		$form->add_control( 'soekl_list', [
			'label' => __( 'List', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_list', 'options' => [], 'default' => '', 'export' => false,
			'condition' => [ 'soekl_operation!' => 'profile' ],
			'description' => __( 'Select a list. An empty selection prevents delivery.', 'kodlo-klaviyo-for-elementor-forms' ),
		] );
		foreach ( kodlo_klaviyo_profile_fields() as $name => $label ) {
			$form->add_control( 'soekl_' . $name, [
				'label' => $label . ( $name === 'email' ? ' *' : '' ), 'type' => 'soekl_field', 'options' => [], 'default' => '',
				'soekl_role' => $name === 'email' ? 'email' : 'profile', 'render_type' => 'none',
			] );
		}
		$repeater = new \Elementor\Repeater();
		$repeater->add_control( 'property', [ 'label' => __( 'Klaviyo property', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_required_text', 'default' => '' ] );
		$repeater->add_control( 'field', [ 'label' => __( 'Form field', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_field', 'options' => [], 'default' => '', 'soekl_required' => true ] );
		$repeater->add_control( 'kind', [ 'label' => __( 'Value type', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_required_select', 'options' => kodlo_klaviyo_property_types(), 'default' => 'text' ] );
		$form->add_control( 'soekl_properties', [
			'label' => __( 'Custom properties', 'kodlo-klaviyo-for-elementor-forms' ), 'type' => Controls_Manager::REPEATER,
			'fields' => $repeater->get_controls(), 'title_field' => '{{ property }}', 'default' => [], 'render_type' => 'none',
		] );
		$form->add_control( 'soekl_consent_source', [
			'label' => __( 'Email consent source', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_required_select',
			'options' => kodlo_klaviyo_consent_sources(), 'default' => 'checkbox', 'condition' => [ 'soekl_operation' => 'subscribe' ],
			'description' => __( 'Choose form submission for a dedicated newsletter form whose text and button clearly explain the subscription. Double opt-in follows the selected list.', 'kodlo-klaviyo-for-elementor-forms' ),
		] );
		$form->add_control( 'soekl_consent_field', [
			'label' => __( 'Email consent field', 'kodlo-klaviyo-for-elementor-forms' ) . ' *', 'type' => 'soekl_field', 'options' => [], 'default' => '', 'soekl_role' => 'consent',
			'condition' => [ 'soekl_operation' => 'subscribe', 'soekl_consent_source' => 'checkbox' ],
			'description' => __( 'Choose an acceptance field or a checkbox with one option. Without a checked consent, only the profile is updated. Double opt-in follows the selected list.', 'kodlo-klaviyo-for-elementor-forms' ),
		] );
		$form->end_controls_section();
	}

	public function run( $record, $ajax_handler ) {
		$settings = $record->get( 'form_settings' );
		$settings = is_array( $settings ) ? $settings : [];
		$values = $record->get( 'fields' );
		$fields = self::fields( is_array( $settings ) ? $settings : [], is_array( $values ) ? $values : [] );
		$result = Kodlo_Klaviyo_Submission_Service::submit( $settings, $fields );
		if ( is_wp_error( $result ) ) {
			kodlo_klaviyo_record_failure( $result );
			$ajax_handler->add_error_message( kodlo_klaviyo_submission_error() );
		}
	}

	public function on_export( $element ) {
		unset( $element['settings']['soekl_list'] );
		return $element;
	}

	public static function fields( array $settings, array $values ): array {
		$fields = [];
		foreach ( $settings['form_fields'] ?? [] as $definition ) {
			$id = $definition['custom_id'] ?? '';
			if ( ! is_string( $id ) || $id === '' ) {
				continue;
			}
			$type = $definition['field_type'] ?? '';
			$record = $values[ $id ] ?? [];
			$value = in_array( $type, [ 'checkbox', 'select' ], true ) && is_array( $record['raw_value'] ?? null ) ? $record['raw_value'] : ( $record['value'] ?? '' );
			$consent_value = '';
			if ( $type === 'acceptance' ) {
				$consent_value = 'on';
			} elseif ( $type === 'checkbox' ) {
				$options = preg_split( '/\r\n|\r|\n/', trim( (string) ( $definition['field_options'] ?? '' ) ) );
				if ( is_array( $options ) && count( $options ) === 1 && $options[0] !== '' ) {
					$parts = explode( '|', $options[0], 2 );
					$consent_value = trim( $parts[1] ?? $parts[0] );
				}
			}
			if ( in_array( strtolower( $consent_value ), [ '0', 'false', 'no', 'off' ], true ) ) {
				$consent_value = '';
			}
			$fields[ $id ] = [ 'value' => $value, 'type' => $type, 'consent_value' => $consent_value, 'invalid' => isset( $fields[ $id ] ) ];
		}
		return $fields;
	}
}
