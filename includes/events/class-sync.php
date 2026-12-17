<?php
/**
 * Creates and updates cre_event posts from TheraSaaS.
 *
 * Sync owns: title, post_content, featured image and the _cre_ts_* meta.
 * It never touches: excerpt, event-type terms, slug, _cre_price_override,
 * _cre_schedule_note or SEO meta (except an empty SEOPress description on first import).
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Sync {

	const CRON_HOOK = 'cre_ts_sync';
	const BATCH     = 40;

	public static function register_hooks(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function ensure_scheduled(): void {
		self::schedule();
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Create a draft event from a TheraSaaS link. If the event already exists,
	 * return the existing post id (and refresh it).
	 *
	 * @return int|\WP_Error
	 */
	public static function create_from_url( string $url ) {
		$canonical = TheraSaaS_Client::canonical_url( $url );
		if ( null === $canonical ) {
			return new \WP_Error( 'cre_ts_bad_url', 'That is not a TheraSaaS event link (expected https://link.therasaas.com/events/event-details/…).' );
		}
		$ts_id    = (string) TheraSaaS_Client::event_id_from_url( $canonical );
		$existing = Post_Type::find_by_ts_id( $ts_id );
		if ( $existing ) {
			self::sync_post( $existing );
			return $existing;
		}

		$event = TheraSaaS_Client::fetch( $canonical );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Post_Type::NAME,
					'post_status'  => 'draft',
					'post_title'   => $event['name'],
					'post_content' => Event_Mapper::clean_description( $event['description'] ),
					'post_excerpt' => $event['summary'],
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		self::write( $post_id, $event, $canonical );
		self::seed_website_fields( $post_id, (string) $event['summary'] );

		return (int) $post_id;
	}

	/**
	 * Refresh one post from TheraSaaS.
	 *
	 * @return bool|\WP_Error True if something changed, false if not.
	 */
	public static function sync_post( int $post_id ) {
		$url = (string) get_post_meta( $post_id, '_cre_ts_url', true );
		if ( '' === $url ) {
			return new \WP_Error( 'cre_ts_no_url', 'This event has no TheraSaaS link.' );
		}

		$event = TheraSaaS_Client::fetch( $url );
		if ( is_wp_error( $event ) ) {
			update_post_meta( $post_id, '_cre_ts_last_error', $event->get_error_message() );
			update_post_meta( $post_id, '_cre_ts_checked_at', (string) time() );
			return $event;
		}

		$canonical = (string) TheraSaaS_Client::canonical_url( $url );
		$hash      = Event_Mapper::fingerprint( $event, $canonical );
		$changed   = $hash !== (string) get_post_meta( $post_id, '_cre_ts_hash', true );

		if ( $changed ) {
			$update = array(
				'ID'           => $post_id,
				'post_title'   => $event['name'],
				'post_content' => Event_Mapper::clean_description( $event['description'] ),
			);
			// Keep the published slug; drafts get theirs from the title on publish.
			wp_update_post( wp_slash( $update ) );
			self::write( $post_id, $event, $canonical );
		} else {
			update_post_meta( $post_id, '_cre_ts_synced_at', (string) time() );
			update_post_meta( $post_id, '_cre_ts_checked_at', (string) time() );
			delete_post_meta( $post_id, '_cre_ts_last_error' );
		}

		self::seed_website_fields( $post_id, (string) $event['summary'] );

		return $changed;
	}

	/**
	 * Which website-only fields to fill from the TheraSaaS summary: only empty ones,
	 * so text someone has written is never replaced.
	 *
	 * @return array<string,string> 'excerpt' and/or 'seo_desc' => value.
	 */
	public static function fields_to_seed( string $excerpt, string $seo_desc, string $summary ): array {
		$summary = trim( $summary );
		if ( '' === $summary ) {
			return array();
		}
		$out = array();
		if ( '' === trim( $excerpt ) ) {
			$out['excerpt'] = $summary;
		}
		if ( '' === trim( $seo_desc ) ) {
			$out['seo_desc'] = $summary;
		}
		return $out;
	}

	/**
	 * Fill an empty excerpt (the card subhead) and SEOPress description from the summary,
	 * whichever way the event was created (import screen, or a link pasted into the meta box).
	 */
	private static function seed_website_fields( int $post_id, string $summary ): void {
		$seed = self::fields_to_seed(
			(string) get_post_field( 'post_excerpt', $post_id ),
			(string) get_post_meta( $post_id, '_seopress_titles_desc', true ),
			$summary
		);
		if ( isset( $seed['excerpt'] ) ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $post_id,
						'post_excerpt' => sanitize_text_field( $seed['excerpt'] ),
					)
				)
			);
		}
		if ( isset( $seed['seo_desc'] ) ) {
			update_post_meta( $post_id, '_seopress_titles_desc', wp_slash( sanitize_text_field( $seed['seo_desc'] ) ) );
		}
	}

	/**
	 * Write synced meta and the featured image.
	 */
	private static function write( int $post_id, array $event, string $url ): void {
		foreach ( Event_Mapper::to_meta( $event, $url ) as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		update_post_meta( $post_id, '_cre_ts_hash', Event_Mapper::fingerprint( $event, $url ) );
		update_post_meta( $post_id, '_cre_ts_synced_at', (string) time() );
		update_post_meta( $post_id, '_cre_ts_checked_at', (string) time() );
		delete_post_meta( $post_id, '_cre_ts_last_error' );

		self::sync_image( $post_id, (string) $event['cover'], (string) $event['name'] );
	}

	/**
	 * Sideload the cover image when its source URL changes.
	 */
	private static function sync_image( int $post_id, string $src, string $name ): void {
		if ( '' === $src || ! wp_http_validate_url( $src ) ) {
			return;
		}
		if ( $src === (string) get_post_meta( $post_id, '_cre_ts_cover_src', true ) && has_post_thumbnail( $post_id ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $src, $post_id, $name, 'id' );
		if ( is_wp_error( $attachment_id ) ) {
			update_post_meta( $post_id, '_cre_ts_last_error', 'Cover image not imported: ' . $attachment_id->get_error_message() );
			return;
		}
		update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $name ) );
		set_post_thumbnail( $post_id, (int) $attachment_id );
		update_post_meta( $post_id, '_cre_ts_cover_src', $src );
	}

	/**
	 * Daily: refresh every event that hasn't ended more than a day ago.
	 */
	public static function run_cron(): void {
		$ids = get_posts(
			array(
				'post_type'        => Post_Type::NAME,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'fields'           => 'ids',
				'posts_per_page'   => self::BATCH,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'cre_include_past' => true,
				'orderby'          => 'meta_value_num',
				'meta_key'         => '_cre_ts_checked_at',
				'order'            => 'ASC',
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'     => '_cre_ts_end_utc',
						'value'   => time() - DAY_IN_SECONDS,
						'compare' => '>=',
						'type'    => 'NUMERIC',
					),
					array(
						'key'   => '_cre_ts_end_utc',
						'value' => '',
					),
				),
			)
		);

		$any_changed = false;
		foreach ( $ids as $id ) {
			$result = self::sync_post( (int) $id );
			if ( true === $result ) {
				$any_changed = true;
			}
		}
		if ( $any_changed ) {
			self::purge_cache();
		}
	}

	/**
	 * Clear WP Rocket so lists and event pages show the new data.
	 */
	public static function purge_cache(): void {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}
}
