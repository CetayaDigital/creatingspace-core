<?php
/**
 * Shortcodes with the names the existing Breakdance event layouts already use
 * (they came from the retired Events Calendar snippet), now backed by cre_event.
 *
 * [event_start_date]   date or date range (+ schedule note)
 * [event_start_time]   time range with timezone, e.g. "1:00 – 1:45 PM CST"
 * [event_end_time]     end time
 * [event_venue]        "Online" or venue, city
 * [event_ticket_price] price ("$210", "Free", or the override)
 * [event_ticket_link]  the TheraSaaS URL (plain URL, for link fields)
 *
 * Each accepts post="<id>"; default is the current post.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Shortcodes {

	public static function register_hooks(): void {
		// Late on init so these win over any leftover snippet with the same names.
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	public static function register(): void {
		$map = array(
			'event_start_date'   => array( Format::class, 'date' ),
			'event_start_time'   => array( Format::class, 'time' ),
			'event_end_time'     => array( Format::class, 'end_time' ),
			'event_venue'        => array( Format::class, 'location' ),
			'event_ticket_price' => array( Format::class, 'price' ),
		);
		foreach ( $map as $tag => $formatter ) {
			add_shortcode(
				$tag,
				static function ( $atts ) use ( $formatter ) {
					$id = self::post_id( $atts );
					return $id ? esc_html( call_user_func( $formatter, Format::from_post( $id ) ) ) : '';
				}
			);
		}
		add_shortcode(
			'event_ticket_link',
			static function ( $atts ) {
				$id = self::post_id( $atts );
				return $id ? esc_url( (string) get_post_meta( $id, '_cre_ts_url', true ) ) : '';
			}
		);
	}

	/**
	 * The cre_event to read: post="" attribute, else the current post.
	 */
	public static function post_id( $atts = array() ): int {
		$atts = shortcode_atts( array( 'post' => 0 ), (array) $atts );
		$id   = absint( $atts['post'] );
		if ( ! $id ) {
			$id = (int) get_the_ID();
		}
		return ( $id && Post_Type::NAME === get_post_type( $id ) ) ? $id : 0;
	}
}
