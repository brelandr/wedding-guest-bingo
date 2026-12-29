<?php
/**
 * Guest Bingo screen under Wedding RSVP.
 *
 * @package Wedding_Guest_Bingo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and the printable QR sheet.
 */
class WGBGO_Admin {

	const PAGE = 'wgbgo-bingo';

	/**
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Menu and settings save.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_wgbgo_save_fillers', array( __CLASS__, 'save_fillers' ) );
	}

	/**
	 * Whether the current user may open the bingo screen.
	 *
	 * @return bool
	 */
	public static function user_can_manage() {
		if ( class_exists( 'WGRSVP_Coordinator_Role' ) ) {
			return current_user_can( WGRSVP_Coordinator_Role::CAP_VIEW_GUEST_DASHBOARD );
		}
		return current_user_can( 'manage_options' );
	}

	/**
	 * Submenu on the Wedding RSVP menu.
	 *
	 * @return void
	 */
	public static function menu() {
		$cap = class_exists( 'WGRSVP_Coordinator_Role' )
			? WGRSVP_Coordinator_Role::CAP_VIEW_GUEST_DASHBOARD
			: 'manage_options';
		self::$hook = (string) add_submenu_page(
			'wedding-rsvp-main',
			__( 'Guest Bingo', 'wedding-guest-bingo' ),
			__( 'Guest Bingo', 'wedding-guest-bingo' ),
			$cap,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * QR script only on this screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'wgbgo-card',
			WGBGO_URL . 'assets/css/wgbgo-card.css',
			array(),
			WGBGO_VERSION
		);
		wp_enqueue_script(
			'wgbgo-qrcode',
			WGBGO_URL . 'assets/lib/qrcode/qrcode.js',
			array(),
			'1.0.0',
			true
		);
		wp_enqueue_script(
			'wgbgo-print',
			WGBGO_URL . 'assets/js/wgbgo-print.js',
			array( 'wgbgo-qrcode' ),
			WGBGO_VERSION,
			true
		);
		wp_localize_script(
			'wgbgo-print',
			'wgbgoPrint',
			array(
				'copied' => __( 'Copied!', 'wedding-guest-bingo' ),
				'copy'   => __( 'Copy link', 'wedding-guest-bingo' ),
			)
		);
	}

	/**
	 * Save filler prompts.
	 *
	 * @return void
	 */
	public static function save_fillers() {
		if ( ! isset( $_POST['wgbgo_fillers_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wgbgo_fillers_nonce'] ) ), 'wgbgo_save_fillers' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'wedding-guest-bingo' ), esc_html__( 'Error', 'wedding-guest-bingo' ), array( 'response' => 403 ) );
		}
		if ( ! self::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wedding-guest-bingo' ), esc_html__( 'Error', 'wedding-guest-bingo' ), array( 'response' => 403 ) );
		}
		$text = isset( $_POST['wgbgo_filler_prompts'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wgbgo_filler_prompts'] ) ) : '';
		if ( false === get_option( WGBGO_Cards::OPT_FILLERS, false ) ) {
			add_option( WGBGO_Cards::OPT_FILLERS, $text, '', 'no' );
		} else {
			update_option( WGBGO_Cards::OPT_FILLERS, $text, false );
		}
		$pool_raw = isset( $_POST['wgbgo_pool_event'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wgbgo_pool_event'] ) ) : null;
		self::save_pool_event( null === $pool_raw ? null : absint( $pool_raw ) );
		set_transient( self::saved_notice_key(), '1', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Store the selected sub-event, or clear it when the couple chooses every accepted guest.
	 *
	 * @param int|null $event_id Sub-event ID from the form, or null when the field was omitted.
	 * @return void
	 */
	private static function save_pool_event( $event_id ) {
		if ( null === $event_id ) {
			return;
		}
		$event_id = absint( $event_id );
		if ( 0 < $event_id ) {
			$valid = false;
			foreach ( WGBGO_Cards::pool_events() as $event ) {
				if ( (int) $event['id'] === $event_id ) {
					$valid = true;
					break;
				}
			}
			if ( ! $valid ) {
				$event_id = 0;
			}
		}
		if ( false === get_option( WGBGO_Cards::OPT_POOL_EVENT, false ) ) {
			add_option( WGBGO_Cards::OPT_POOL_EVENT, $event_id, '', 'no' );
		} else {
			update_option( WGBGO_Cards::OPT_POOL_EVENT, $event_id, false );
		}
	}

	/**
	 * Per-user flag so the save notice does not depend on a query argument.
	 *
	 * @return string
	 */
	private static function saved_notice_key() {
		return 'wgbgo_fillers_saved_' . get_current_user_id();
	}

	/**
	 * Settings and printable cards.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wedding-guest-bingo' ), esc_html__( 'Error', 'wedding-guest-bingo' ), array( 'response' => 403 ) );
		}
		$accepted = WGBGO_Cards::guest_rows( true );
		$parties  = WGBGO_Cards::parties();
		$events   = WGBGO_Cards::pool_events();
		$event_id = WGBGO_Cards::pool_event_id();
		$saved    = (bool) get_transient( self::saved_notice_key() );
		if ( $saved ) {
			delete_transient( self::saved_notice_key() );
		}
		echo '<div class="wrap wgbgo-admin">';
		echo '<h1>' . esc_html__( 'Guest Bingo', 'wedding-guest-bingo' ) . '</h1>';
		echo '<p>' . esc_html__( 'Each household gets one QR code. The card uses other guests in the pool below, leaves that household off the card, and keeps the same squares if the page is reopened.', 'wedding-guest-bingo' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Anyone who scans a QR code can see the first names on that card, plus a last initial when two first names match. Email, phone, meals, and allergies are not shown.', 'wedding-guest-bingo' ) . '</strong></p>';
		if ( $saved ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Bingo settings saved.', 'wedding-guest-bingo' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wgbgo_save_fillers" />';
		wp_nonce_field( 'wgbgo_save_fillers', 'wgbgo_fillers_nonce' );
		if ( array() !== $events ) {
			echo '<h2>' . esc_html__( 'Who is on the cards', 'wedding-guest-bingo' ) . '</h2>';
			echo '<p class="description">' . esc_html__( 'Leave this on everyone who accepted, or limit the squares to guests attending one event, such as the reception or a shower. People in the same Party ID stay off that household card. Set this before you print. Changing it rebuilds the squares.', 'wedding-guest-bingo' ) . '</p>';
			echo '<label for="wgbgo_pool_event">' . esc_html__( 'Event', 'wedding-guest-bingo' ) . '</label> ';
			echo '<select name="wgbgo_pool_event" id="wgbgo_pool_event">';
			echo '<option value="0"' . selected( 0, $event_id, false ) . '>' . esc_html__( 'Everyone who accepted', 'wedding-guest-bingo' ) . '</option>';
			foreach ( $events as $event ) {
				echo '<option value="' . esc_attr( (string) $event['id'] ) . '"' . selected( (int) $event['id'], $event_id, false ) . '>' . esc_html( $event['title'] ) . '</option>';
			}
			echo '</select>';
		}
		echo '<h2>' . esc_html__( 'Extra squares', 'wedding-guest-bingo' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A card needs 24 squares besides the Free center. If there are not enough other accepted guests, these prompts fill the rest. One prompt per line.', 'wedding-guest-bingo' ) . '</p>';
		echo '<textarea name="wgbgo_filler_prompts" id="wgbgo_filler_prompts" rows="8" class="large-text">' . esc_textarea( WGBGO_Cards::filler_textarea() ) . '</textarea>';
		submit_button( __( 'Save settings', 'wedding-guest-bingo' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Print sheet', 'wedding-guest-bingo' ) . '</h2>';
		if ( array() === $parties ) {
			if ( 0 < $event_id ) {
				echo '<p>' . esc_html__( 'No guests are both accepted and attending that event yet. Cards use those guests, and leave out anyone who shares the scanner Party ID.', 'wedding-guest-bingo' ) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'Add guests with a Party ID first. Cards use guests whose RSVP status is Accepted.', 'wedding-guest-bingo' ) . '</p>';
			}
		} else {
			echo '<p><button type="button" class="button button-primary" id="wgbgo-print">' . esc_html__( 'Print QR sheet', 'wedding-guest-bingo' ) . '</button></p>';
			echo '<div class="wgbgo-sheet">';
			foreach ( $parties as $party ) {
				$party_id = $party['party_id'];
				$mix      = WGBGO_Cards::composition( $party_id, $accepted );
				$url      = WGBGO_Cards::url_for_party( $party_id );
				echo '<section class="wgbgo-print-card">';
				echo '<h3>' . esc_html( $party_id ) . '</h3>';
				echo '<p>' . esc_html( implode( ', ', $party['names'] ) ) . '</p>';
				echo '<p class="description">';
				printf(
					/* translators: 1: guest-name square count, 2: prompt square count */
					esc_html__( '%1$d guest names, %2$d prompts', 'wedding-guest-bingo' ),
					(int) $mix['names'],
					(int) $mix['prompts']
				);
				echo '</p>';
				echo '<div class="wgbgo-qr" data-wgbgo-qr="' . esc_url( $url ) . '" data-wgbgo-qr-alt="' . esc_attr__( 'Bingo card QR code', 'wedding-guest-bingo' ) . '"></div>';
				echo '<p class="wgbgo-link"><a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a> ';
				echo '<button type="button" class="button button-small wgbgo-copy" data-url="' . esc_url( $url ) . '">' . esc_html__( 'Copy link', 'wedding-guest-bingo' ) . '</button></p>';
				echo '</section>';
			}
			echo '</div>';
		}
		echo '</div>';
	}
}
