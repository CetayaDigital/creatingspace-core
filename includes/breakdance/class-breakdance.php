<?php
/**
 * Breakdance integration: dynamic data fields and an element display condition.
 * Everything is guarded so the plugin runs without Breakdance.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Breakdance;

use CreatingSpace\Core\Events\Format;
use CreatingSpace\Core\Events\Post_Type;
use CreatingSpace\Core\Events\Shortcodes;

defined( 'ABSPATH' ) || exit;

final class Breakdance {

	public static function register_hooks(): void {
		add_action( 'init', array( __CLASS__, 'register_fields' ) );
		add_action( 'breakdance_register_template_types_and_conditions', array( __CLASS__, 'register_conditions' ) );
	}

	public static function register_fields(): void {
		if ( ! function_exists( '\Breakdance\DynamicData\registerField' ) || ! class_exists( '\Breakdance\DynamicData\StringField' ) ) {
			return;
		}
		require_once __DIR__ . '/dynamic-fields.php';
		foreach ( event_field_classes() as $class ) {
			\Breakdance\DynamicData\registerField( new $class() );
		}
	}

	public static function register_conditions(): void {
		if ( ! function_exists( '\Breakdance\ConditionsAPI\register' ) ) {
			return;
		}
		\Breakdance\ConditionsAPI\register(
			array(
				'supports' => array( 'element_display' ),
				'slug'     => 'cre-event-state',
				'label'    => 'TheraSaaS event',
				'category' => 'Creating Space',
				'operands' => array( 'is', 'is not' ),
				'values'   => static function () {
					return array(
						array(
							'label' => 'Event',
							'items' => array(
								array(
									'text'  => 'Upcoming',
									'value' => 'upcoming',
								),
								array(
									'text'  => 'Ended',
									'value' => 'ended',
								),
							),
						),
					);
				},
				'callback' => static function ( $operand, $value ) {
					return self::condition_matches( (string) $operand, $value );
				},
			)
		);
	}

	/**
	 * True when the current event's state matches (or, for "is not", doesn't).
	 * Outside an event, "is" never matches and "is not" always does.
	 *
	 * @param mixed $value A string, or the builder's selected item(s).
	 */
	public static function condition_matches( string $operand, $value ): bool {
		$wanted = self::values( $value );
		$id     = Shortcodes::post_id();
		$state  = $id ? Format::state( Format::from_post( $id ) ) : '';
		$hit    = '' !== $state && in_array( $state, $wanted, true );
		return 'is not' === $operand ? ! $hit : $hit;
	}

	/**
	 * @param mixed $value
	 * @return string[]
	 */
	private static function values( $value ): array {
		if ( is_string( $value ) ) {
			return array( $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		if ( isset( $value['value'] ) ) {
			return array( (string) $value['value'] );
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_array( $item ) && isset( $item['value'] ) ) {
				$out[] = (string) $item['value'];
			} elseif ( is_string( $item ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}
}
