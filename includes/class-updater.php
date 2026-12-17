<?php
/**
 * Updates from the private GitHub repo's latest release.
 *
 * Needs a fine-grained token (Contents: read-only on this repo) defined in
 * wp-config.php as GITHUB_ACCESS_TOKEN.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core;

defined( 'ABSPATH' ) || exit;

final class Updater {

	const REPO      = 'CetayaDigital/creatingspace-core';
	const SLUG      = 'creatingspace-core';
	const TRANSIENT = 'cre_core_gh_release';

	public static function register_hooks(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'http_request_args', array( __CLASS__, 'auth' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'rename_source' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear' ), 10, 0 );
	}

	private static function token(): string {
		return defined( 'GITHUB_ACCESS_TOKEN' ) ? (string) GITHUB_ACCESS_TOKEN : '';
	}

	private static function basename(): string {
		return plugin_basename( CRE_CORE_FILE );
	}

	/**
	 * Latest release from GitHub, cached 6 hours (15 minutes after a failure).
	 */
	private static function release(): ?array {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return empty( $cached['error'] ) ? $cached : null;
		}
		if ( '' === self::token() ) {
			return null;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		$body = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || empty( $body['tag_name'] ) || empty( $body['zipball_url'] ) ) {
			set_site_transient( self::TRANSIENT, array( 'error' => true ), 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$release = array(
			'version' => ltrim( (string) $body['tag_name'], 'vV' ),
			'package' => (string) $body['zipball_url'],
			'url'     => (string) ( $body['html_url'] ?? '' ),
			'notes'   => (string) ( $body['body'] ?? '' ),
			'date'    => (string) ( $body['published_at'] ?? '' ),
		);
		set_site_transient( self::TRANSIENT, $release, 6 * HOUR_IN_SECONDS );
		return $release;
	}

	public static function check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		$release = self::release();
		if ( ! $release ) {
			return $transient;
		}

		$item = (object) array(
			'id'           => self::REPO,
			'slug'         => self::SLUG,
			'plugin'       => self::basename(),
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => '8.1',
		);

		if ( version_compare( $release['version'], CRE_CORE_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$transient->no_update[ self::basename() ] = $item;
		}
		return $transient;
	}

	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ( $args->slug ?? '' ) !== self::SLUG ) {
			return $result;
		}
		$release = self::release();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Creating Space Core',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => 'Cetaya Digital',
			'homepage'      => $release['url'],
			'requires_php'  => '8.1',
			'last_updated'  => $release['date'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/**
	 * Send the token on requests to this repo's API (release check and zipball).
	 */
	public static function auth( $args, $url ) {
		if ( is_string( $url ) && str_starts_with( $url, 'https://api.github.com/repos/' . self::REPO . '/' ) && '' !== self::token() ) {
			$args['headers']                  = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
			$args['headers']['Authorization'] = 'Bearer ' . self::token();
		}
		return $args;
	}

	/**
	 * GitHub zipballs unpack to <owner>-<repo>-<sha>/; rename it to the plugin slug.
	 */
	public static function rename_source( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( ! isset( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $target, true ) ) {
			return $target;
		}
		return new \WP_Error( 'cre_core_rename', 'Could not rename the downloaded Creating Space Core folder.' );
	}

	public static function clear(): void {
		delete_site_transient( self::TRANSIENT );
	}
}
