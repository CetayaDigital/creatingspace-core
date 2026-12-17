<?php
/**
 * Plugin Name:       Creating Space Core
 * Plugin URI:        https://github.com/CetayaDigital/creatingspace-core
 * Description:       Site functionality for Creating Space Therapy. Events are created from a TheraSaaS event link and kept in sync.
 * Version:           0.1.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Cetaya Digital
 * Author URI:        https://cetayadigital.com
 * License:           Proprietary
 * Text Domain:       creatingspace-core
 * Update URI:        https://github.com/CetayaDigital/creatingspace-core
 */

defined( 'ABSPATH' ) || exit;

define( 'CRE_CORE_VERSION', '0.1.1' );
define( 'CRE_CORE_FILE', __FILE__ );
define( 'CRE_CORE_DIR', plugin_dir_path( __FILE__ ) );

require_once CRE_CORE_DIR . 'includes/class-plugin.php';

\CreatingSpace\Core\Plugin::boot();

register_activation_hook( __FILE__, array( '\CreatingSpace\Core\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\CreatingSpace\Core\Plugin', 'deactivate' ) );
