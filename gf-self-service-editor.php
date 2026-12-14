<?php
/**
 * Plugin Name:       EntryPass – Self-Service Entry Editor for Gravity Forms
 * Plugin URI:        https://github.com/Numair25/gf-self-service-editor
 * Description:       Allows users to look up their Gravity Forms entry using admin-selected verification fields, preview their submitted data, edit allowed fields (including Chained Selects and Conditional Logic), re-trigger notifications, and optionally download an updated Gravity PDF document. Supports unlimited forms, each with its own shortcode.
 * Version:           1.2.0
 * Author:            Mohammed Numair
 * Author URI:        https://github.com/Numair25
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       entrypass-self-service-entry-editor-for-gravity-forms
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GF_SSE_VERSION', '1.2.0' );
define( 'GF_SSE_FILE', __FILE__ );
define( 'GF_SSE_DIR', plugin_dir_path( __FILE__ ) );
define( 'GF_SSE_URL', plugin_dir_url( __FILE__ ) );

require_once GF_SSE_DIR . 'includes/class-gf-sse-storage.php';
require_once GF_SSE_DIR . 'includes/class-gf-sse-admin.php';
require_once GF_SSE_DIR . 'includes/class-gf-sse-frontend.php';

add_action( 'plugins_loaded', 'gf_sse_init' );

/**
 * Boot the plugin once Gravity Forms is available.
 */
function gf_sse_init() {
	if ( ! class_exists( 'GFAPI' ) ) {
		add_action( 'admin_notices', 'gf_sse_missing_gf_notice' );
		return;
	}

	GF_SSE_Admin::instance();
	GF_SSE_Frontend::instance();
}

/**
 * Show admin notice if Gravity Forms is inactive.
 */
function gf_sse_missing_gf_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'GF Self-Service Entry Editor requires Gravity Forms to be installed and active.', 'entrypass-self-service-entry-editor-for-gravity-forms' );
	echo '</p></div>';
}
