<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Select_Control;
use Elementor\Modules\AtomicWidgets\Controls\Types\Repeatable_Control;
use Elementor\Modules\AtomicWidgets\PropTypes\Base\Object_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Base\Array_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Contracts\Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Array_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropDependencies\Manager;
use Elementor\Modules\AtomicWidgets\PropsResolver\Transformers\Plain_Transformer;
use Elementor\Modules\AtomicWidgets\PropsResolver\Transformers\Import_Export_Plain_Transformer;

// Extends the existing Atomic form schema and panel; does not replace its widget.
final class Kodlo_Klaviyo_Atomic_Form_Settings {
	public static function register(): void {
		add_filter( 'elementor/atomic-widgets/props-schema', [ self::class, 'schema' ] );
		add_filter( 'elementor/atomic-widgets/controls', [ self::class, 'controls' ], 10, 2 );
		add_action( 'elementor/atomic-widgets/settings/transformers/register', [ self::class, 'settings_transformers' ] );
		foreach ( [ 'import', 'export' ] as $context ) {
			add_action( "elementor/atomic-widgets/$context/transformers/register", [ self::class, 'transfer_transformers' ] );
		}
	}

	public static function schema( array $schema ): array {
		if ( ! isset( $schema['form-name'], $schema['actions-after-submit'] ) ) {
			return $schema;
		}
		$dependency = Manager::make()->where( [ 'operator' => 'contains', 'path' => [ 'actions-after-submit' ], 'value' => 'soekl_klaviyo', 'effect' => 'hide' ] )->get();
		$props = [
			'soekl_operation'     => String_Prop_Type::make()->enum( array_keys( kodlo_klaviyo_operations() ) )->default( 'profile' ),
			'soekl_list'          => String_Prop_Type::make()->default( '' ),
			'soekl_consent_source' => String_Prop_Type::make()->enum( array_keys( kodlo_klaviyo_consent_sources() ) )->default( 'checkbox' ),
			'soekl_consent_field' => String_Prop_Type::make()->default( '' ),
			'soekl_properties'    => Kodlo_Klaviyo_Atomic_Properties_Type::make()->default( [] ),
			'soekl_profile_fields' => String_Array_Prop_Type::make()->default( [] ),
		];
		foreach ( kodlo_klaviyo_profile_fields() as $name => $label ) {
			$props[ 'soekl_' . $name ] = String_Prop_Type::make()->default( '' );
		}
		foreach ( $props as $name => $type ) {
			$schema[ $name ] = $type->set_dependencies( $dependency );
		}
		foreach ( [ 'soekl_list' => [ 'ne', 'profile' ], 'soekl_consent_source' => [ 'eq', 'subscribe' ] ] as $name => [ $operator, $value ] ) {
			$schema[ $name ]->set_dependencies( Manager::make( Manager::RELATION_AND )
				->where( [ 'operator' => 'contains', 'path' => [ 'actions-after-submit' ], 'value' => 'soekl_klaviyo', 'effect' => 'hide' ] )
				->where( [ 'operator' => $operator, 'path' => [ 'soekl_operation' ], 'value' => $value, 'effect' => 'hide' ] )->get() );
		}
		$schema['soekl_consent_field']->set_dependencies( Manager::make( Manager::RELATION_AND )
			->where( [ 'operator' => 'contains', 'path' => [ 'actions-after-submit' ], 'value' => 'soekl_klaviyo', 'effect' => 'hide' ] )
			->where( [ 'operator' => 'eq', 'path' => [ 'soekl_operation' ], 'value' => 'subscribe', 'effect' => 'hide' ] )
			->where( [ 'operator' => 'eq', 'path' => [ 'soekl_consent_source' ], 'value' => 'checkbox', 'effect' => 'hide' ] )->get() );
		return $schema;
	}

	public static function controls( array $sections, $element ): array {
		if ( $element->get_name() !== 'e-form' ) {
			return $sections;
		}
		self::extend_actions( $sections );
		$items = [
			Kodlo_Klaviyo_Atomic_Required_Select_Control::bind_to( 'soekl_operation' )->set_label( __( 'Operation', 'kodlo-klaviyo-for-elementor-forms' ) . ' *' )->set_options( self::options( kodlo_klaviyo_operations() ) ),
			Kodlo_Klaviyo_Atomic_List_Control::bind_to( 'soekl_list' )->set_label( __( 'List', 'kodlo-klaviyo-for-elementor-forms' ) . ' *' ),
		];
		$profile_fields = kodlo_klaviyo_profile_fields();
		$items[] = Kodlo_Klaviyo_Atomic_Field_Control::bind_to( 'soekl_email' )->set_label( $profile_fields['email'] . ' *' )->set_role( 'email' );
		unset( $profile_fields['email'] );
		$items[] = Kodlo_Klaviyo_Atomic_Profile_Fields_Control::bind_to( 'soekl_profile_fields' )
			->set_label( __( 'Profile fields', 'kodlo-klaviyo-for-elementor-forms' ) )->set_options( self::options( $profile_fields ) );
		$items[] = Repeatable_Control::bind_to( 'soekl_properties' )
			->set_prop_key( 'soekl-properties' )
			->set_label( __( 'Custom properties', 'kodlo-klaviyo-for-elementor-forms' ) )
			->set_repeaterLabel( __( 'Property', 'kodlo-klaviyo-for-elementor-forms' ) )
			->set_child_control_type( 'soekl-property' )->set_child_control_props( [] )
			->set_initialValues( [ 'property' => String_Prop_Type::generate( '' ), 'field' => String_Prop_Type::generate( '' ), 'kind' => String_Prop_Type::generate( 'text' ) ] )
			->set_patternLabel( '${value.property.value}' )->set_placeholder( __( 'New property', 'kodlo-klaviyo-for-elementor-forms' ) )->hide_toggle();
		$items[] = Kodlo_Klaviyo_Atomic_Required_Select_Control::bind_to( 'soekl_consent_source' )->set_label( __( 'Email consent source', 'kodlo-klaviyo-for-elementor-forms' ) . ' *' )->set_options( self::options( kodlo_klaviyo_consent_sources() ) );
		$items[] = Kodlo_Klaviyo_Atomic_Field_Control::bind_to( 'soekl_consent_field' )->set_label( __( 'Email consent checkbox', 'kodlo-klaviyo-for-elementor-forms' ) . ' *' )->set_role( 'consent' );
		$sections[] = Section::make()->set_id( 'soekl_klaviyo' )->set_label( 'Klaviyo' )
			->set_description( __( 'Configure the private key in Elementor Settings → Integrations. Choose a consent checkbox or newsletter form submission. With checkbox consent, an unchecked box only updates the profile. Use form submission when the form text and button clearly explain the subscription. Double opt-in follows the selected list.', 'kodlo-klaviyo-for-elementor-forms' ) )->set_items( $items );
		return $sections;
	}

	private static function extend_actions( array $sections ): void {
		foreach ( $sections as $control ) {
			if ( $control instanceof Section ) {
				self::extend_actions( $control->get_items() );
			} elseif ( method_exists( $control, 'get_bind' ) && $control->get_bind() === 'actions-after-submit' && method_exists( $control, 'set_options' ) ) {
				$options = $control->get_props()['options'] ?? [];
				if ( ! in_array( 'soekl_klaviyo', array_column( $options, 'value' ), true ) ) {
					$options[] = [ 'label' => 'Klaviyo', 'value' => 'soekl_klaviyo' ];
				}
				$control->set_options( $options );
			}
		}
	}

	public static function settings_transformers( $registry ): void {
		foreach ( [ 'soekl-property', 'soekl-properties' ] as $key ) {
			$registry->register( $key, new Plain_Transformer() );
		}
	}

	public static function transfer_transformers( $registry ): void {
		foreach ( [ 'soekl-property', 'soekl-properties' ] as $key ) {
			$registry->register( $key, new Import_Export_Plain_Transformer() );
		}
	}

	private static function options( array $labels ): array {
		$options = [];
		foreach ( $labels as $value => $label ) {
			$options[] = [ 'value' => $value, 'label' => $label ];
		}
		return $options;
	}
}

final class Kodlo_Klaviyo_Atomic_Property_Type extends Object_Prop_Type {
	public static function get_key(): string { return 'soekl-property'; }
	protected function define_shape(): array {
		return [
			'property' => String_Prop_Type::make()->default( '' ),
			'field'    => String_Prop_Type::make()->default( '' ),
			'kind'     => String_Prop_Type::make()->enum( array_keys( kodlo_klaviyo_property_types() ) )->default( 'text' ),
		];
	}
}

final class Kodlo_Klaviyo_Atomic_Properties_Type extends Array_Prop_Type {
	public static function get_key(): string { return 'soekl-properties'; }
	protected function define_item_type(): Prop_Type { return Kodlo_Klaviyo_Atomic_Property_Type::make(); }
}

final class Kodlo_Klaviyo_Atomic_Field_Control extends Select_Control {
	private string $role = 'profile';
	public function get_type(): string { return 'soekl-field'; }
	public function set_role( string $role ): self { $this->role = $role; return $this; }
	public function get_props(): array { return [ 'role' => $this->role ]; }
}

final class Kodlo_Klaviyo_Atomic_List_Control extends Select_Control {
	public function get_type(): string { return 'soekl-list'; }
}

final class Kodlo_Klaviyo_Atomic_Required_Select_Control extends Select_Control {
	public function get_type(): string { return 'soekl-required-select'; }
	public function get_props(): array {
		return array_merge( parent::get_props(), [ 'required' => true ] );
	}
}

final class Kodlo_Klaviyo_Atomic_Profile_Fields_Control extends Select_Control {
	public function get_type(): string { return 'soekl-profile-fields'; }
}
