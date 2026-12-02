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
delete_metadata( 'user', 0, 'wgbgo_missing_base_notice_dismissed', '', true );
