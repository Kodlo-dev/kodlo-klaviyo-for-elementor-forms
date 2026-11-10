<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kodlo_Klaviyo_Atomic_Form_Action extends \ElementorPro\Modules\AtomicForm\Actions\Action_Base {
	public function get_type(): string { return 'soekl_klaviyo'; }

	public function execute( array $form_data, array $widget_settings, array $context ): array {
		$fields = Kodlo_Klaviyo_Atomic_Fields::from_document( $form_data, $context );
		$result = is_wp_error( $fields ) ? $fields : Kodlo_Klaviyo_Submission_Service::submit( $widget_settings, $fields );
		if ( is_wp_error( $result ) ) {
			kodlo_klaviyo_record_failure( $result, $context );
			return $this->failure( kodlo_klaviyo_submission_error() );
		}
		return $this->success( __( 'Your details have been received.', 'kodlo-klaviyo-for-elementor-forms' ) );
	}
}
