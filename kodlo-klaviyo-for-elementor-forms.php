<?php
/**
 * Plugin Name: Kodlo Klaviyo for Elementor Forms
 * Plugin URI: https://kodlo.dev/
 * Description: Map Elementor Pro Form and Atomic Form fields to Klaviyo profiles, lists and consent-based email subscriptions.
 * Version: 1.0.2
 * Author: Kodlo
 * Author URI: https://kodlo.dev/
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Requires Plugins: elementor
 * Text Domain: kodlo-klaviyo-for-elementor-forms
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Loads the Kodlo form adapters, shared delivery service and editor settings.
 *
 * @package Kodlo_Klaviyo_For_Elementor_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KODLO_KLAVIYO_VERSION', '1.0.2' );
define( 'KODLO_KLAVIYO_PATH', plugin_dir_path( __FILE__ ) );
define( 'KODLO_KLAVIYO_URL', plugin_dir_url( __FILE__ ) );

// Retain the original server configuration and stored form identifiers after rebranding.
if ( ! defined( 'KODLO_KLAVIYO_PRIVATE_API_KEY' ) && defined( 'SOEKL_PRIVATE_API_KEY' ) ) {
	define( 'KODLO_KLAVIYO_PRIVATE_API_KEY', SOEKL_PRIVATE_API_KEY );
}

require_once KODLO_KLAVIYO_PATH . 'includes/configuration.php';
require_once KODLO_KLAVIYO_PATH . 'includes/class-klaviyo-client.php';
require_once KODLO_KLAVIYO_PATH . 'includes/class-field-mapper.php';
require_once KODLO_KLAVIYO_PATH . 'includes/class-submission-service.php';
require_once KODLO_KLAVIYO_PATH . 'includes/admin-settings.php';
require_once KODLO_KLAVIYO_PATH . 'includes/editor.php';

add_action( 'elementor_pro/forms/actions/register', 'kodlo_klaviyo_register_classic_action' );
add_action( 'elementor_pro/atomic_forms/actions/register', 'kodlo_klaviyo_register_atomic_action' );
add_action( 'elementor/controls/register', 'kodlo_klaviyo_register_classic_controls' );
add_action( 'elementor/init', 'kodlo_klaviyo_register_atomic_settings' );
add_action( 'elementor/admin/after_create_settings/elementor', 'kodlo_klaviyo_register_admin_settings', 11 );
add_action( 'admin_notices', 'kodlo_klaviyo_dependency_notice' );
add_action( 'elementor/editor/after_enqueue_scripts', 'kodlo_klaviyo_enqueue_editor_assets', 30 );
add_action( 'admin_enqueue_scripts', 'kodlo_klaviyo_enqueue_admin_assets' );
add_action( 'wp_ajax_soekl_connection', 'kodlo_klaviyo_ajax_connection' );
add_action( 'wp_ajax_soekl_lists', 'kodlo_klaviyo_ajax_lists' );

function kodlo_klaviyo_register_classic_action( $registrar ): void {
	require_once KODLO_KLAVIYO_PATH . 'includes/class-classic-form-action.php';
	$registrar->register( new Kodlo_Klaviyo_Classic_Form_Action() );
}

function kodlo_klaviyo_register_classic_controls( $controls_manager ): void {
	require_once KODLO_KLAVIYO_PATH . 'includes/class-classic-controls.php';
	$controls_manager->register( new Kodlo_Klaviyo_Field_Control() );
	$controls_manager->register( new Kodlo_Klaviyo_List_Control() );
	$controls_manager->register( new Kodlo_Klaviyo_Required_Select_Control() );
	$controls_manager->register( new Kodlo_Klaviyo_Required_Text_Control() );
}

function kodlo_klaviyo_register_atomic_settings(): void {
	if ( ! class_exists( '\Elementor\Modules\AtomicWidgets\PropTypes\Base\Object_Prop_Type' ) ) {
		return;
	}
	require_once KODLO_KLAVIYO_PATH . 'includes/class-atomic-form-settings.php';
	require_once KODLO_KLAVIYO_PATH . 'includes/class-atomic-fields.php';
	require_once KODLO_KLAVIYO_PATH . 'includes/atomic-response.php';
	Kodlo_Klaviyo_Atomic_Form_Settings::register();
	add_action( 'wp_ajax_elementor_pro_atomic_forms_send_form', 'kodlo_klaviyo_buffer_atomic_response', 0 );
	add_action( 'wp_ajax_nopriv_elementor_pro_atomic_forms_send_form', 'kodlo_klaviyo_buffer_atomic_response', 0 );
	add_action( 'wp_ajax_elementor_pro_atomic_forms_send_form', [ Kodlo_Klaviyo_Atomic_Fields::class, 'capture_values' ], 1 );
	add_action( 'wp_ajax_nopriv_elementor_pro_atomic_forms_send_form', [ Kodlo_Klaviyo_Atomic_Fields::class, 'capture_values' ], 1 );
	add_action( 'wp_enqueue_scripts', 'kodlo_klaviyo_enqueue_atomic_capture' );
}

function kodlo_klaviyo_register_atomic_action( $registrar ): void {
	require_once KODLO_KLAVIYO_PATH . 'includes/class-atomic-form-action.php';
	$registrar::register_action( new Kodlo_Klaviyo_Atomic_Form_Action() );
}

function kodlo_klaviyo_enqueue_atomic_capture(): void {
	if ( class_exists( '\ElementorPro\Modules\AtomicForm\Actions\Action_Base' ) ) {
		wp_enqueue_script( 'soekl-atomic-capture', KODLO_KLAVIYO_URL . 'assets/js/atomic-capture.js', [], KODLO_KLAVIYO_VERSION, true );
	}
}

function kodlo_klaviyo_dependency_notice(): void {
	if ( current_user_can( 'activate_plugins' ) && ! class_exists( '\ElementorPro\Modules\Forms\Classes\Action_Base' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Kodlo Klaviyo for Elementor Forms requires Elementor and Elementor Pro with Forms enabled.', 'kodlo-klaviyo-for-elementor-forms' ) . '</p></div>';
	}
}
