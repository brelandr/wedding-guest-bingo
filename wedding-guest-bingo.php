<?php
/**
 * Plugin Name: Wedding Guest Bingo
 * Plugin URI: https://github.com/brelandr/wedding-guest-bingo
 * Description: Print a QR bingo card for each household from the Wedding Party RSVP guest list.
 * Version: 1.0.5
 * Author: Land Tech Web Designs, Corp
 * Author URI: https://landtechwebdesigns.com
 * Text Domain: wedding-guest-bingo
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Wedding_Guest_Bingo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WGBGO_VERSION', '1.0.5' );
define( 'WGBGO_FILE', __FILE__ );
define( 'WGBGO_PATH', plugin_dir_path( __FILE__ ) );
define( 'WGBGO_URL', plugin_dir_url( __FILE__ ) );

require_once WGBGO_PATH . 'includes/class-wgbgo-cards.php';

/**
 * Tell the site owner the guest list plugin is required.
 *
 * @return void
 */
function wgbgo_missing_base_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	if ( WGBGO_Cards::is_base_active() ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'wgbgo_missing_base_notice_dismissed', true ) ) {
		return;
	}
	$dismiss = wp_nonce_url(
		add_query_arg( 'wgbgo_dismiss_missing', '1' ),
		'wgbgo_dismiss_missing_base'
	);
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Wedding Guest Bingo needs Wedding Party RSVP to be active. It reads that guest list and does not store a second copy of your guests.', 'wedding-guest-bingo' );
	echo ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss this message', 'wedding-guest-bingo' ) . '</a>';
	echo '</p></div>';
}

/**
 * Remember that the missing-plugin notice was dismissed.
 *
 * @return void
 */
function wgbgo_maybe_dismiss_missing_notice() {
	if ( ! isset( $_GET['wgbgo_dismiss_missing'] ) ) {
		return;
	}
	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wgbgo_dismiss_missing_base' ) ) {
		return;
	}
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	update_user_meta( get_current_user_id(), 'wgbgo_missing_base_notice_dismissed', 1 );
	wp_safe_redirect( remove_query_arg( array( 'wgbgo_dismiss_missing', '_wpnonce' ) ) );
	exit;
}

add_action( 'admin_notices', 'wgbgo_missing_base_notice' );
add_action( 'admin_init', 'wgbgo_maybe_dismiss_missing_notice' );

/**
 * Load the card, public page, and admin screen when the guest list exists.
 *
 * @return void
 */
function wgbgo_bootstrap() {
	if ( ! WGBGO_Cards::is_base_active() ) {
		return;
	}
	require_once WGBGO_PATH . 'includes/class-wgbgo-public.php';
	require_once WGBGO_PATH . 'includes/class-wgbgo-admin.php';
	WGBGO_Public::init();
	WGBGO_Admin::init();
}
add_action( 'plugins_loaded', 'wgbgo_bootstrap' );
