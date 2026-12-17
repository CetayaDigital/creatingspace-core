<?php
/**
 * Event type as a radio list: one type per event, chosen from the existing terms.
 *
 * The event-type taxonomy is registered by ACF as a flat (tag-style) taxonomy, so
 * WordPress would show a free-text tag box that quietly creates new terms. This
 * swaps it for radios on the classic edit screen and turns off the Quick Edit
 * tag field. Terms are still managed under Events → Event types.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Term_Box {

	public static function register_hooks(): void {
		add_filter( 'register_taxonomy_args', array( __CLASS__, 'filter_args' ), 20, 2 );
	}

	/**
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function filter_args( $args, $taxonomy ) {
		if ( Post_Type::TAXONOMY !== $taxonomy || ! is_array( $args ) ) {
			return $args;
		}
		$args['meta_box_cb']          = array( __CLASS__, 'render' );
		$args['meta_box_sanitize_cb'] = 'taxonomy_meta_box_sanitize_cb_checkboxes'; // Term ids → ints.
		$args['show_in_quick_edit']   = false;
		return $args;
	}

	/**
	 * The ids submitted by the radios, as WordPress will receive them.
	 *
	 * @param mixed $current Term ids assigned to the post.
	 */
	public static function selected_id( $current ): int {
		if ( ! is_array( $current ) || array() === $current ) {
			return 0;
		}
		return (int) reset( $current );
	}

	/**
	 * Meta box callback (same signature as post_categories_meta_box).
	 *
	 * @param \WP_Post            $post
	 * @param array<string,mixed> $box
	 */
	public static function render( $post, $box = array() ): void {
		$tax   = Post_Type::TAXONOMY;
		$tobj  = get_taxonomy( $tax );
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$current  = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'ids' ) );
		$selected = self::selected_id( is_wp_error( $current ) ? array() : $current );
		$can      = $tobj && current_user_can( $tobj->cap->assign_terms );
		$name     = 'tax_input[' . $tax . '][]';

		echo '<div id="taxonomy-' . esc_attr( $tax ) . '" class="cre-term-radios">';
		echo '<ul style="margin:0">';
		printf(
			'<li><label><input type="radio" name="%1$s" value="0" %2$s %3$s> %4$s</label></li>',
			esc_attr( $name ),
			checked( 0, $selected, false ),
			disabled( ! $can, true, false ),
			'<em>None</em>'
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				printf(
					'<li><label><input type="radio" name="%1$s" value="%2$d" %3$s %4$s> %5$s</label></li>',
					esc_attr( $name ),
					(int) $term->term_id,
					checked( (int) $term->term_id, $selected, false ),
					disabled( ! $can, true, false ),
					esc_html( $term->name )
				);
			}
		}
		echo '</ul>';
		if ( $tobj && current_user_can( $tobj->cap->manage_terms ) ) {
			$url = admin_url( 'edit-tags.php?taxonomy=' . $tax . '&post_type=' . Post_Type::NAME );
			echo '<p style="margin-bottom:0"><a href="' . esc_url( $url ) . '">Manage event types</a></p>';
		}
		echo '</div>';
	}
}
