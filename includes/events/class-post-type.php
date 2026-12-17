<?php
/**
 * The cre_event post type and its meta.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Post_Type {

	const NAME     = 'cre_event';
	const TAXONOMY = 'event-type';

	public static function register_hooks(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// ACF registers event-type on init; attach it to events afterwards.
		add_action( 'init', array( __CLASS__, 'attach_taxonomy' ), 99 );
	}

	public static function register(): void {
		if ( post_type_exists( self::NAME ) ) {
			return;
		}
		register_post_type(
			self::NAME,
			array(
				'labels'          => array(
					'name'               => 'Events',
					'singular_name'      => 'Event',
					'menu_name'          => 'Events',
					'all_items'          => 'All events',
					'add_new'            => 'Add event (manual)',
					'add_new_item'       => 'Add event',
					'edit_item'          => 'Edit event',
					'new_item'           => 'New event',
					'view_item'          => 'View event',
					'view_items'         => 'View events',
					'search_items'       => 'Search events',
					'not_found'          => 'No events found',
					'not_found_in_trash' => 'No events in the bin',
					'archives'           => 'Events',
				),
				'public'          => true,
				'show_in_rest'    => true,
				'has_archive'     => 'events',
				'rewrite'         => array(
					'slug'       => 'events',
					'with_front' => false,
				),
				'menu_icon'       => 'dashicons-calendar-alt',
				'menu_position'   => 21,
				// No 'editor': the description comes from TheraSaaS (shown read-only in the meta box).
				'supports'        => array( 'title', 'excerpt', 'thumbnail', 'revisions' ),
				'capability_type' => 'post',
			)
		);

		foreach ( array( '_cre_price_override', '_cre_schedule_note' ) as $key ) {
			register_post_meta(
				self::NAME,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	public static function attach_taxonomy(): void {
		if ( taxonomy_exists( self::TAXONOMY ) ) {
			register_taxonomy_for_object_type( self::TAXONOMY, self::NAME );
		}
	}

	/**
	 * The post synced from a TheraSaaS event id, if any (any status but trash).
	 */
	public static function find_by_ts_id( string $ts_id ): ?int {
		$ids = get_posts(
			array(
				'post_type'        => self::NAME,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'         => '_cre_ts_id',
				'meta_value'       => $ts_id,
				'fields'           => 'ids',
				'posts_per_page'   => 1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'cre_include_past' => true,
			)
		);
		return $ids ? (int) $ids[0] : null;
	}
}
