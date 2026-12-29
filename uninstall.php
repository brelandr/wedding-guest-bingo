<?php
/**
 * Remove Wedding Guest Bingo options when the plugin is deleted.
 *
 * @package Wedding_Guest_Bingo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wgbgo_marks' );
delete_option( 'wgbgo_filler_prompts' );
delete_option( 'wgbgo_legacy_token_grace_until' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of per-party mark options.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wgbgo_mk_' ) . '%' ) );
delete_metadata( 'user', 0, 'wgbgo_missing_base_notice_dismissed', '', true );
