<?php
/**
 * Uninstall handler for GF Self-Service Entry Editor.
 *
 * Removes stored form profiles when the plugin is deleted from WordPress.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gf_sse_profiles' );
delete_option( 'gf_sse_next_profile_id' );
