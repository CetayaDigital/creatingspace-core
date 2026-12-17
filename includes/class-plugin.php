<?php
/**
 * Wires the plugin's modules together.
 *
 * @package CreatingSpace\Core
 */

namespace CreatingSpace\Core;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * Load every module. Pure classes (client, format, mapper) carry no hooks.
	 */
	public static function load_files(): void {
		$dir = __DIR__;
		require_once $dir . '/events/class-therasaas-client.php';
		require_once $dir . '/events/class-event-mapper.php';
		require_once $dir . '/events/class-format.php';
		require_once $dir . '/events/class-post-type.php';
		require_once $dir . '/events/class-term-box.php';
		require_once $dir . '/events/class-sync.php';
		require_once $dir . '/events/class-query.php';
		require_once $dir . '/events/class-admin.php';
		require_once $dir . '/events/class-shortcodes.php';
		require_once $dir . '/breakdance/class-breakdance.php';
		require_once $dir . '/class-updater.php';
	}

	public static function boot(): void {
		self::load_files();

		Events\Post_Type::register_hooks();
		Events\Term_Box::register_hooks();
		Events\Sync::register_hooks();
		Events\Query::register_hooks();
		Events\Shortcodes::register_hooks();
		Breakdance\Breakdance::register_hooks();
		Updater::register_hooks();

		if ( is_admin() ) {
			Events\Admin::register_hooks();
		}
	}

	public static function activate(): void {
		self::load_files();
		Events\Post_Type::register();
		Events\Sync::schedule();
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		self::load_files();
		Events\Sync::unschedule();
		flush_rewrite_rules();
	}
}
