<?php
/**
 * Plugin Name:       HeyGen Integration for Canadian Gigs
 * Plugin URI:        https://canadiangigs.ca/
 * Description:       Integrates HeyGen AI video generation with WordPress. Provides an API client, admin settings, a [heygen_video] shortcode for embedding generated videos, and a `wp heygen` WP-CLI command set so the HeyGen v2 API can be driven from the terminal.
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Canadian Gigs
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       heygen-integration
 * Domain Path:       /languages
 *
 * @package HeyGen_Integration
 */

defined( 'ABSPATH' ) || exit;

define( 'HEYGEN_INTEGRATION_VERSION', '1.0.0' );
define( 'HEYGEN_INTEGRATION_FILE', __FILE__ );
define( 'HEYGEN_INTEGRATION_PATH', plugin_dir_path( __FILE__ ) );
define( 'HEYGEN_INTEGRATION_URL', plugin_dir_url( __FILE__ ) );
define( 'HEYGEN_INTEGRATION_API_BASE', 'https://api.heygen.com' );
define( 'HEYGEN_INTEGRATION_OPTION_KEY', 'heygen_integration_settings' );

require_once HEYGEN_INTEGRATION_PATH . 'includes/class-heygen-api.php';
require_once HEYGEN_INTEGRATION_PATH . 'includes/class-heygen-admin.php';
require_once HEYGEN_INTEGRATION_PATH . 'includes/class-heygen-shortcode.php';

/**
 * Bootstrap the plugin.
 */
function heygen_integration_bootstrap() {
	HeyGen_Admin::instance();
	HeyGen_Shortcode::instance();
}
add_action( 'plugins_loaded', 'heygen_integration_bootstrap' );

/**
 * Register the WP-CLI command set when WP-CLI is available.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once HEYGEN_INTEGRATION_PATH . 'includes/class-heygen-cli.php';
	WP_CLI::add_command( 'heygen', 'HeyGen_CLI' );
}

/**
 * Activation hook: seed default settings if missing.
 */
function heygen_integration_activate() {
	if ( false === get_option( HEYGEN_INTEGRATION_OPTION_KEY ) ) {
		add_option(
			HEYGEN_INTEGRATION_OPTION_KEY,
			array(
				'api_key'          => '',
				'default_avatar'   => '',
				'default_voice'    => '',
				'default_width'    => 1280,
				'default_height'   => 720,
				'test_mode'        => 1,
			)
		);
	}
}
register_activation_hook( __FILE__, 'heygen_integration_activate' );
