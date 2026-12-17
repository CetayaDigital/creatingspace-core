<?php
/**
 * Front-end event lists show upcoming events only, soonest first.
 *
 * Applies to every non-singular cre_event query on the front end, including
 * Breakdance Posts Loops and the /events/ archive. Pass 'cre_include_past' => true
 * in the query args to opt out.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Query {

	public static function register_hooks(): void {
		add_action( 'pre_get_posts', array( __CLASS__, 'filter' ) );
	}

	public static function filter( \WP_Query $q ): void {
		if ( $q->get( 'cre_include_past' ) ) {
			return;
		}
		if ( is_admin() && ! self::is_builder_ajax() ) {
			return;
		}
		if ( $q->is_singular() ) {
			return;
		}
		if ( ! self::targets_events( $q ) ) {
			return;
		}

		$meta_query   = (array) $q->get( 'meta_query' );
		$meta_query[] = array(
			'key'     => '_cre_ts_end_utc',
			'value'   => time(),
			'compare' => '>=',
			'type'    => 'NUMERIC',
		);
		$meta_query['cre_start'] = array(
			'key'     => '_cre_ts_start_utc',
			'compare' => 'EXISTS',
			'type'    => 'NUMERIC',
		);
		$q->set( 'meta_query', $meta_query );
		$q->set( 'orderby', array( 'cre_start' => 'ASC' ) );
		$q->set( 'order', 'ASC' );
	}

	/**
	 * True when the query asks for cre_event only (alone or as its archive).
	 */
	private static function targets_events( \WP_Query $q ): bool {
		$type = $q->get( 'post_type' );
		if ( is_string( $type ) && Post_Type::NAME === $type ) {
			return true;
		}
		if ( is_array( $type ) && array( Post_Type::NAME ) === array_values( $type ) ) {
			return true;
		}
		if ( empty( $type ) && $q->is_main_query() && $q->is_post_type_archive( Post_Type::NAME ) ) {
			return true;
		}
		if ( empty( $type ) && $q->is_main_query() && $q->is_tax( Post_Type::TAXONOMY ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Breakdance renders loops over admin-ajax in the builder; filter those too
	 * so the builder shows what visitors see.
	 */
	private static function is_builder_ajax(): bool {
		if ( ! wp_doing_ajax() ) {
			return false;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return str_starts_with( $action, 'breakdance' );
	}
}
