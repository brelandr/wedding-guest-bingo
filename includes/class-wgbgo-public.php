<?php
/**
 * Public bingo card and tick toggle.
 *
 * @package Wedding_Guest_Bingo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the card for a signed party link.
 */
class WGBGO_Public {

	/**
	 * Hook the front end.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ) );
		add_action( 'wp_ajax_wgbgo_toggle_square', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'wp_ajax_nopriv_wgbgo_toggle_square', array( __CLASS__, 'ajax_toggle' ) );
	}

	/**
	 * Party ID from the current request, after a token check.
	 *
	 * @return string|null Party ID, empty string when the token is bad, null when this is not a bingo URL.
	 */
	private static function verified_party_from_request() {
		// Printed QR links use an HMAC (wgbgo_t) bound to an expiry (wgbgo_exp). A WordPress nonce
		// would expire before guests scan the card; hash_equals keeps the check constant-time.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['wgbgo_party'] ) ) {
			$party_raw = null;
			$token_raw = '';
			$exp_raw   = 0;
		} else {
			$party_raw = sanitize_text_field( wp_unslash( $_GET['wgbgo_party'] ) );
			$token_raw = isset( $_GET['wgbgo_t'] ) ? sanitize_text_field( wp_unslash( $_GET['wgbgo_t'] ) ) : '';
			$exp_raw   = isset( $_GET['wgbgo_exp'] ) ? absint( wp_unslash( $_GET['wgbgo_exp'] ) ) : 0;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( null === $party_raw ) {
			return null;
		}
		$party_id = WGBGO_Cards::sanitize_party_id( $party_raw );
		if ( ! WGBGO_Cards::verify_token( $party_id, $token_raw, $exp_raw ) ) {
			return '';
		}
		return $party_id;
	}

	/**
	 * Replace the theme when a bingo link is opened.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		$party_id = self::verified_party_from_request();
		if ( null === $party_id ) {
			return;
		}
		nocache_headers();
		status_header( '' === $party_id ? 403 : 200 );
		self::enqueue( $party_id );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php echo esc_html__( 'Guest bingo', 'wedding-guest-bingo' ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="wgbgo-body">
			<main class="wgbgo-wrap">
				<?php
				if ( '' === $party_id ) {
					echo '<p class="wgbgo-error">' . esc_html__( 'This bingo link is not valid. Scan the QR code on your card again.', 'wedding-guest-bingo' ) . '</p>';
				} else {
					self::render_card( $party_id );
				}
				?>
			</main>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Keep the card out of search results.
	 *
	 * @param array<string,bool|string> $robots Robots directives.
	 * @return array<string,bool|string>
	 */
	public static function robots( $robots ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * Styles and the toggle script.
	 *
	 * @param string $party_id Verified party, or empty.
	 * @return void
	 */
	private static function enqueue( $party_id ) {
		wp_enqueue_style(
			'wgbgo-card',
			WGBGO_URL . 'assets/css/wgbgo-card.css',
			array(),
			WGBGO_VERSION
		);
		if ( '' === $party_id ) {
			return;
		}
		wp_enqueue_script(
			'wgbgo-card',
			WGBGO_URL . 'assets/js/wgbgo-card.js',
			array(),
			WGBGO_VERSION,
			true
		);
		// Reuse the signed QR payload. Do not mint a fresh token for a legacy visit.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public HMAC credential, not a form nonce.
		$exp   = isset( $_GET['wgbgo_exp'] ) ? absint( wp_unslash( $_GET['wgbgo_exp'] ) ) : 0;
		$token = isset( $_GET['wgbgo_t'] ) ? sanitize_text_field( wp_unslash( $_GET['wgbgo_t'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $token || ! WGBGO_Cards::verify_token( $party_id, $token, $exp ) ) {
			return;
		}
		wp_localize_script(
			'wgbgo-card',
			'wgbgoCard',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wgbgo_toggle_square' ),
				'party'   => $party_id,
				'token'   => $token,
				'exp'     => $exp,
				'error'   => __( 'Could not save that square. Try again.', 'wedding-guest-bingo' ),
			)
		);
	}

	/**
	 * Card markup. Names are escaped.
	 *
	 * @param string $party_id Verified party.
	 * @return void
	 */
	private static function render_card( $party_id ) {
		$grid  = WGBGO_Cards::grid_for_party( $party_id );
		$marks = WGBGO_Cards::marks_for_party( $party_id );
		echo '<h1>' . esc_html__( 'Guest bingo', 'wedding-guest-bingo' ) . '</h1>';
		echo '<p class="wgbgo-lead">' . esc_html__( 'Tap a square when you find that guest. Your card stays the same if you close this page.', 'wedding-guest-bingo' ) . '</p>';
		echo '<div class="wgbgo-grid" role="group" aria-label="' . esc_attr__( 'Bingo card', 'wedding-guest-bingo' ) . '">';
		foreach ( $grid as $index => $square ) {
			$marked = in_array( (int) $index, $marks, true );
			echo '<button type="button" class="wgbgo-square wgbgo-square--' . esc_attr( $square['kind'] ) . ( $marked ? ' is-marked' : '' ) . '" data-index="' . esc_attr( (string) $index ) . '" aria-pressed="' . ( $marked ? 'true' : 'false' ) . '">';
			echo '<span class="wgbgo-square__label">' . esc_html( $square['label'] ) . '</span>';
			echo '</button>';
		}
		echo '</div>';
		echo '<p class="wgbgo-status" role="status" aria-live="polite"></p>';
	}

	/**
	 * Toggle one square for the party in the signed request.
	 *
	 * @return void
	 */
	public static function ajax_toggle() {
		check_ajax_referer( 'wgbgo_toggle_square', 'nonce' );
		$party_raw = isset( $_POST['party'] ) ? sanitize_text_field( wp_unslash( $_POST['party'] ) ) : '';
		$token_raw = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$exp_raw   = isset( $_POST['exp'] ) ? absint( wp_unslash( $_POST['exp'] ) ) : 0;
		if ( '' === $party_raw || '' === $token_raw ) {
			wp_send_json_error(
				array(
					'message' => __( 'This bingo link is not valid.', 'wedding-guest-bingo' ),
				),
				400
			);
		}
		$party_id = WGBGO_Cards::sanitize_party_id( $party_raw );
		$token    = sanitize_text_field( $token_raw );
		if ( ! WGBGO_Cards::verify_token( $party_id, $token, $exp_raw ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This bingo link is not valid.', 'wedding-guest-bingo' ),
				),
				403
			);
		}
		$rl_key = 'wgbgo_rl_' . md5( $party_id );
		$hits   = (int) get_transient( $rl_key );
		if ( $hits >= 40 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Too many taps. Try again in a minute.', 'wedding-guest-bingo' ),
				),
				429
			);
		}
		set_transient( $rl_key, $hits + 1, MINUTE_IN_SECONDS );
		$index_raw = isset( $_POST['index'] ) ? sanitize_text_field( wp_unslash( $_POST['index'] ) ) : '';
		if ( '' === $index_raw || ! is_numeric( $index_raw ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a square on the card.', 'wedding-guest-bingo' ),
				),
				400
			);
		}
		$index = absint( $index_raw );
		if ( $index >= WGBGO_Cards::GRID ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a square on the card.', 'wedding-guest-bingo' ),
				),
				400
			);
		}
		$marked = WGBGO_Cards::toggle_mark( $party_id, $index );
		wp_send_json_success(
			array(
				'index'  => $index,
				'marked' => $marked,
			)
		);
	}
}
