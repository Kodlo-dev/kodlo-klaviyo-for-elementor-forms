<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function kodlo_klaviyo_enqueue_editor_assets(): void {
	wp_enqueue_script( 'soekl-editor-common', KODLO_KLAVIYO_URL . 'assets/js/editor-common.js', [ 'jquery', 'wp-i18n' ], kodlo_klaviyo_asset_version( 'assets/js/editor-common.js' ), true );
	wp_localize_script( 'soekl-editor-common', 'kodloKlaviyoEditor', [
		'url'   => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'soekl_editor' ),
	] );
	wp_enqueue_script( 'soekl-classic-editor', KODLO_KLAVIYO_URL . 'assets/js/classic-editor.js', [ 'elementor-editor', 'soekl-editor-common' ], kodlo_klaviyo_asset_version( 'assets/js/classic-editor.js' ), true );
	if ( wp_script_is( 'elementor-v2-editor-editing-panel', 'registered' ) ) {
		wp_enqueue_script( 'soekl-atomic-editor', KODLO_KLAVIYO_URL . 'assets/js/atomic-editor.js', [
			'soekl-editor-common', 'elementor-v2-editor-editing-panel', 'elementor-v2-editor-controls', 'elementor-v2-editor-props', 'elementor-v2-editor-elements', 'elementor-v2-schema', 'elementor-v2-ui', 'react',
		], kodlo_klaviyo_asset_version( 'assets/js/atomic-editor.js' ), true );
	}
	foreach ( [ 'soekl-editor-common', 'soekl-classic-editor', 'soekl-atomic-editor' ] as $handle ) {
		wp_set_script_translations( $handle, 'kodlo-klaviyo-for-elementor-forms' );
	}
}
