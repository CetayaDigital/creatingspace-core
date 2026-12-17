<?php
/**
 * Admin: "Add from TheraSaaS", the TheraSaaS meta box, Refresh now, list columns.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core\Events;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const IMPORT_PAGE = 'cre-ts-import';
	const NOTICE_KEY  = 'cre_ts_notice_';

	public static function register_hooks(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cre_ts_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_cre_ts_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'add_meta_boxes_' . Post_Type::NAME, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . Post_Type::NAME, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'manage_' . Post_Type::NAME . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Post_Type::NAME . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Post_Type::NAME,
			'Add from TheraSaaS',
			'Add from TheraSaaS',
			'edit_posts',
			self::IMPORT_PAGE,
			array( __CLASS__, 'import_page' ),
			1
		);
	}

	public static function import_page(): void {
		?>
		<div class="wrap">
			<h1>Add an event from TheraSaaS</h1>
			<p>Paste the TheraSaaS event link. The title, description, dates, location, price and image are copied from TheraSaaS into a draft event, and kept up to date every day.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cre_ts_import">
				<?php wp_nonce_field( 'cre_ts_import' ); ?>
				<p>
					<label for="cre-ts-url"><strong>TheraSaaS event link</strong></label><br>
					<input type="url" id="cre-ts-url" name="cre_ts_url" class="large-text" required
						placeholder="https://link.therasaas.com/events/event-details/…">
				</p>
				<?php submit_button( 'Create draft event' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_import(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'You are not allowed to add events.', 403 );
		}
		check_admin_referer( 'cre_ts_import' );

		$url    = isset( $_POST['cre_ts_url'] ) ? esc_url_raw( wp_unslash( $_POST['cre_ts_url'] ) ) : '';
		$result = Sync::create_from_url( $url );

		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . Post_Type::NAME . '&page=' . self::IMPORT_PAGE ) );
			exit;
		}

		self::flash( 'success', 'Event imported from TheraSaaS. Add an event type and check the card text (excerpt), then publish.' );
		wp_safe_redirect( (string) get_edit_post_link( $result, 'raw' ) );
		exit;
	}

	public static function handle_refresh(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'You are not allowed to refresh this event.', 403 );
		}
		check_admin_referer( 'cre_ts_refresh_' . $post_id );

		$result = Sync::sync_post( $post_id );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', 'Refresh failed: ' . $result->get_error_message() );
		} else {
			if ( $result ) {
				Sync::purge_cache();
			}
			self::flash( 'success', $result ? 'Refreshed from TheraSaaS: changes copied.' : 'Refreshed from TheraSaaS: nothing had changed.' );
		}
		wp_safe_redirect( (string) get_edit_post_link( $post_id, 'raw' ) );
		exit;
	}

	public static function meta_boxes(): void {
		add_meta_box( 'cre-ts', 'TheraSaaS', array( __CLASS__, 'render_box' ), Post_Type::NAME, 'normal', 'high' );
	}

	public static function render_box( \WP_Post $post ): void {
		$e       = Format::from_post( $post->ID );
		$synced  = (int) get_post_meta( $post->ID, '_cre_ts_synced_at', true );
		$error   = (string) get_post_meta( $post->ID, '_cre_ts_last_error', true );
		$partial = '1' === get_post_meta( $post->ID, '_cre_ts_partial', true );
		$fetched = Format::price( array_merge( $e, array( 'price_override' => '' ) ) );

		wp_nonce_field( 'cre_ts_save', 'cre_ts_nonce' );
		?>
		<p>
			<label for="cre-ts-url-field"><strong>TheraSaaS event link</strong></label><br>
			<input type="url" id="cre-ts-url-field" name="cre_ts_url" class="large-text" value="<?php echo esc_attr( $e['url'] ); ?>"
				placeholder="https://link.therasaas.com/events/event-details/…">
			<?php if ( '' !== $e['url'] ) : ?>
				<a href="<?php echo esc_url( $e['url'] ); ?>" target="_blank" rel="noopener">Open on TheraSaaS ↗</a>
			<?php endif; ?>
		</p>

		<?php if ( '' !== $e['url'] ) : ?>
			<p>
				<?php if ( $synced ) : ?>
					Last synced <?php echo esc_html( human_time_diff( $synced ) ); ?> ago.
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cre_ts_refresh&post=' . $post->ID ), 'cre_ts_refresh_' . $post->ID ) ); ?>">Refresh now</a>
			</p>
		<?php endif; ?>

		<?php if ( '' !== $error ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $error ); ?></p></div>
		<?php endif; ?>
		<?php if ( $partial ) : ?>
			<div class="notice notice-warning inline"><p>TheraSaaS only gave the title, summary and image for this event (its page format may have changed). Dates are missing.</p></div>
		<?php endif; ?>

		<table class="widefat striped" style="margin:1em 0">
			<tbody>
				<tr><th style="width:12em">Date</th><td><?php echo esc_html( Format::date( $e ) ?: '—' ); ?></td></tr>
				<tr><th>Time</th><td><?php echo esc_html( Format::time( $e ) ?: '—' ); ?></td></tr>
				<tr><th>Location</th><td><?php echo esc_html( Format::location( $e ) ?: '—' ); ?></td></tr>
				<tr><th>Price on TheraSaaS</th><td><?php echo esc_html( $fetched ?: '—' ); ?></td></tr>
				<tr><th>Hosted by</th><td><?php echo esc_html( Format::organizer( $e ) ?: '—' ); ?></td></tr>
				<tr><th>Status</th><td><?php echo esc_html( 'ended' === Format::state( $e ) ? 'Ended' : 'Upcoming' ); ?><?php echo $e['status'] && 'published' !== $e['status'] ? esc_html( ' · TheraSaaS: ' . $e['status'] ) : ''; ?></td></tr>
			</tbody>
		</table>
		<p class="description">The title, description, dates, location, price and featured image come from TheraSaaS and are overwritten on every sync. Change them in TheraSaaS. The fields below, the excerpt (card text), event type and SEO stay as you set them here.</p>

		<p>
			<label for="cre-price-override"><strong>Price override</strong></label><br>
			<input type="text" id="cre-price-override" name="cre_price_override" class="regular-text"
				value="<?php echo esc_attr( $e['price_override'] ); ?>" placeholder="e.g. $210 for 6 weeks">
			<br><span class="description">Leave empty to show the TheraSaaS price.</span>
		</p>
		<p>
			<label for="cre-schedule-note"><strong>Schedule note</strong></label><br>
			<input type="text" id="cre-schedule-note" name="cre_schedule_note" class="regular-text"
				value="<?php echo esc_attr( $e['schedule_note'] ); ?>" placeholder="e.g. Tuesdays, 6 weeks">
			<br><span class="description">Shown after the dates, for a series.</span>
		</p>

		<?php
		$content = trim( wp_strip_all_tags( $post->post_content ) );
		if ( '' !== $content ) :
			?>
			<details>
				<summary><strong>Description (from TheraSaaS)</strong></summary>
				<div style="max-height:24em;overflow:auto;border:1px solid #dcdcde;padding:0 1em;margin-top:.5em"><?php echo wp_kses_post( $post->post_content ); ?></div>
			</details>
			<?php
		endif;
	}

	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['cre_ts_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cre_ts_nonce'] ) ), 'cre_ts_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		foreach ( array(
			'cre_price_override' => '_cre_price_override',
			'cre_schedule_note'  => '_cre_schedule_note',
		) as $field => $key ) {
			$value = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}

		$new_url = isset( $_POST['cre_ts_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['cre_ts_url'] ) ) ) : '';
		$old_url = (string) get_post_meta( $post_id, '_cre_ts_url', true );
		if ( '' === $new_url || $new_url === $old_url ) {
			return;
		}
		$canonical = TheraSaaS_Client::canonical_url( $new_url );
		if ( null === $canonical ) {
			self::flash( 'error', 'The TheraSaaS link was not saved: it is not an event link.' );
			return;
		}
		$other = Post_Type::find_by_ts_id( (string) TheraSaaS_Client::event_id_from_url( $canonical ) );
		if ( $other && $other !== $post_id ) {
			self::flash( 'error', 'The TheraSaaS link was not saved: another event already uses it.' );
			return;
		}

		update_post_meta( $post_id, '_cre_ts_url', $canonical );
		update_post_meta( $post_id, '_cre_ts_id', (string) TheraSaaS_Client::event_id_from_url( $canonical ) );

		// Sync after this save finishes, so our wp_update_post doesn't nest inside it.
		add_action(
			'shutdown',
			static function () use ( $post_id ) {
				Sync::sync_post( $post_id );
			}
		);
	}

	public static function columns( array $cols ): array {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['cre_when']   = 'When';
				$out['cre_ts']     = 'TheraSaaS';
			}
		}
		unset( $out['date'] );
		return $out;
	}

	public static function column( string $col, int $post_id ): void {
		$e = Format::from_post( $post_id );
		if ( 'cre_when' === $col ) {
			echo esc_html( Format::date( $e ) ?: '—' );
			if ( 'ended' === Format::state( $e ) ) {
				echo ' <em>(ended)</em>';
			}
			return;
		}
		if ( 'cre_ts' === $col ) {
			$error = (string) get_post_meta( $post_id, '_cre_ts_last_error', true );
			if ( '' === $e['url'] ) {
				echo '—';
			} elseif ( '' !== $error ) {
				echo '<span style="color:#b32d2e">' . esc_html( $error ) . '</span>';
			} elseif ( $e['status'] && 'published' !== $e['status'] ) {
				echo '<span style="color:#b32d2e">' . esc_html( 'TheraSaaS: ' . $e['status'] ) . '</span>';
			} else {
				$synced = (int) get_post_meta( $post_id, '_cre_ts_synced_at', true );
				echo esc_html( $synced ? 'Synced ' . human_time_diff( $synced ) . ' ago' : 'Linked' );
			}
		}
	}

	/**
	 * Flash messages, and a warning on the events list when TheraSaaS reports a problem.
	 */
	public static function notices(): void {
		$key = self::NOTICE_KEY . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_array( $msg ) ) {
			delete_transient( $key );
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				'error' === $msg['type'] ? 'error' : 'success',
				esc_html( $msg['text'] )
			);
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . Post_Type::NAME !== $screen->id ) {
			return;
		}
		$problems = get_posts(
			array(
				'post_type'        => Post_Type::NAME,
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => 20,
				'suppress_filters' => true,
				'cre_include_past' => true,
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'     => '_cre_ts_last_error',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_cre_ts_status',
						'value'   => array( '', 'published' ),
						'compare' => 'NOT IN',
					),
				),
			)
		);
		if ( $problems ) {
			$titles = array_map( static fn( $id ) => get_the_title( $id ), $problems );
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html( 'TheraSaaS reported a problem with these published events (cancelled, unpublished or unreachable). Check them: ' . implode( ', ', $titles ) )
			);
		}
	}

	private static function flash( string $type, string $text ): void {
		set_transient(
			self::NOTICE_KEY . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}
}
