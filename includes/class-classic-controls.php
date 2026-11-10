<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Reuses Elementor's Select template, with options supplied by the editor adapter.
final class Kodlo_Klaviyo_Field_Control extends \Elementor\Control_Select {
	public function get_type() {
		return 'soekl_field';
	}
}

final class Kodlo_Klaviyo_List_Control extends \Elementor\Control_Select {
	public function get_type() {
		return 'soekl_list';
	}
}

final class Kodlo_Klaviyo_Required_Select_Control extends \Elementor\Control_Select {
	public function get_type() { return 'soekl_required_select'; }
}

final class Kodlo_Klaviyo_Required_Text_Control extends \Elementor\Control_Text {
	public function get_type() { return 'soekl_required_text'; }
}
