<?php
/**
 * Guest pool, stable bingo cards, and saved ticks.
 *
 * @package Wedding_Guest_Bingo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a 5×5 card from accepted guests.
 */
class WGBGO_Cards {

	const OPT_MARKS      = 'wgbgo_marks';
	const OPT_FILLERS    = 'wgbgo_filler_prompts';
	const OPT_POOL_EVENT = 'wgbgo_pool_sub_event_id';
	const GRID       = 25;
	const NAME_SLOTS = 24;

	/**
	 * Resolved pool event for this request. Null until looked up.
	 *
	 * @var int|null
	 */
	private static $pool_event_resolved = null;

	/**
	 * Whether Wedding Party RSVP is loaded.
	 *
	 * @return bool
	 */
	public static function is_base_active() {
		return class_exists( 'WGRSVP_Wedding_RSVP' );
	}

	/**
	 * Guest table used by the free plugin.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wedding_rsvps';
	}

	/**
	 * How long a newly minted bingo QR token stays valid (seconds).
	 *
	 * Default one year so printed cards remain usable through a typical planning cycle.
	 *
	 * @return int
	 */
	public static function token_ttl() {
		/**
		 * Filter the lifetime of new bingo QR tokens (seconds from mint time).
		 *
		 * @since 1.0.2
		 * @param int $ttl Seconds; minimum 1 day.
		 */
		$ttl = (int) apply_filters( 'wgbgo_token_ttl', YEAR_IN_SECONDS );
		return max( DAY_IN_SECONDS, $ttl );
	}

	/**
	 * Unix timestamp after which legacy (non-expiring) QR tokens are rejected.
	 *
	 * Set once on first 1.0.2+ request so already-printed sheets keep working for 90 days.
	 *
	 * @return int
	 */
	public static function legacy_grace_until() {
		$until = (int) get_option( 'wgbgo_legacy_token_grace_until', 0 );
		if ( $until <= 0 ) {
			$until = time() + ( 90 * DAY_IN_SECONDS );
			add_option( 'wgbgo_legacy_token_grace_until', $until, '', 'no' );
		}

		/**
		 * Filter the cut-off for accepting pre-1.0.2 bingo tokens (no wgbgo_exp).
		 *
		 * @since 1.0.2
		 * @param int $until Unix timestamp.
		 */
		return (int) apply_filters( 'wgbgo_legacy_token_grace_until', $until );
	}

	/**
	 * HMAC for a party bingo link (binds party ID + expiry).
	 *
	 * @param string   $party_id Party ID.
	 * @param int|null $exp      Unix expiry; null mints a fresh TTL from now.
	 * @return string
	 */
	public static function token_for_party( $party_id, $exp = null ) {
		$party_id = self::sanitize_party_id( $party_id );
		if ( '' === $party_id ) {
			return '';
		}
		$exp = ( null === $exp ) ? ( time() + self::token_ttl() ) : absint( $exp );
		if ( $exp <= 0 ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', 'wgbgo|' . $party_id . '|' . $exp, wp_salt( 'auth' ) ), 0, 20 );
	}

	/**
	 * Pre-1.0.2 HMAC (party ID only) — accepted only during the legacy grace window.
	 *
	 * @param string $party_id Party ID.
	 * @return string
	 */
	public static function legacy_token_for_party( $party_id ) {
		$party_id = self::sanitize_party_id( $party_id );
		if ( '' === $party_id ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', 'wgbgo|' . $party_id, wp_salt( 'auth' ) ), 0, 20 );
	}

	/**
	 * Constant-time token check (expiring tokens preferred; legacy during grace).
	 *
	 * @param string     $party_id Party ID.
	 * @param string     $token    Token from the link.
	 * @param int|string $exp      Optional unix expiry from wgbgo_exp.
	 * @return bool
	 */
	public static function verify_token( $party_id, $token, $exp = 0 ) {
		$token = sanitize_text_field( (string) $token );
		$exp   = absint( $exp );

		if ( '' === $token ) {
			return false;
		}

		$valid = false;
		if ( $exp > 0 ) {
			if ( $exp < time() ) {
				return false;
			}
			$expected = self::token_for_party( $party_id, $exp );
			$valid    = ( '' !== $expected && hash_equals( $expected, $token ) );
		} else {
			// Legacy QR sheets: party-only HMAC, only until grace ends.
			if ( time() > self::legacy_grace_until() ) {
				return false;
			}
			$legacy = self::legacy_token_for_party( $party_id );
			$valid  = ( '' !== $legacy && hash_equals( $legacy, $token ) );
		}

		return $valid && self::household_can_play( $party_id );
	}

	/**
	 * Whether this Party ID still has at least one accepted guest.
	 *
	 * Deleted or fully declined households lose bingo access even if an old QR
	 * token still verifies.
	 *
	 * @param string $party_id Party ID.
	 * @return bool
	 */
	public static function household_can_play( $party_id ) {
		$party_id = self::sanitize_party_id( $party_id );
		if ( '' === $party_id || ! self::is_base_active() ) {
			return false;
		}
		foreach ( self::guest_rows( true ) as $row ) {
			if ( isset( $row['party_id'] ) && $party_id === $row['party_id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Public card URL for one household (includes expiry bound into the HMAC).
	 *
	 * @param string $party_id Party ID.
	 * @return string
	 */
	public static function url_for_party( $party_id ) {
		$party_id = self::sanitize_party_id( $party_id );
		$exp      = time() + self::token_ttl();
		return add_query_arg(
			array(
				'wgbgo_party' => $party_id,
				'wgbgo_t'     => self::token_for_party( $party_id, $exp ),
				'wgbgo_exp'   => $exp,
			),
			home_url( '/' )
		);
	}

	/**
	 * Party IDs match the free plugin's public pattern.
	 *
	 * @param string $party_id Raw party ID.
	 * @return string
	 */
	public static function sanitize_party_id( $party_id ) {
		$party_id = sanitize_text_field( (string) $party_id );
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-_]{0,49}$/', $party_id ) ) {
			return '';
		}
		return $party_id;
	}

	/**
	 * Default filler prompts when the guest pool is short.
	 *
	 * @return string[]
	 */
	public static function default_fillers() {
		return array(
			__( 'Found the photo booth', 'wedding-guest-bingo' ),
			__( 'Danced with the couple', 'wedding-guest-bingo' ),
			__( 'Signed the guest book', 'wedding-guest-bingo' ),
			__( 'Took a family photo', 'wedding-guest-bingo' ),
			__( 'Found the cake', 'wedding-guest-bingo' ),
			__( 'Talked to someone you just met', 'wedding-guest-bingo' ),
			__( 'Spotted the wedding rings', 'wedding-guest-bingo' ),
			__( 'Heard the first dance song', 'wedding-guest-bingo' ),
			__( 'Got a hug from the couple', 'wedding-guest-bingo' ),
			__( 'Cheered the toast', 'wedding-guest-bingo' ),
			__( 'Saw the wedding party enter', 'wedding-guest-bingo' ),
			__( 'Tried the dessert', 'wedding-guest-bingo' ),
			__( 'Found a table centerpiece', 'wedding-guest-bingo' ),
			__( 'Heard someone say cheers', 'wedding-guest-bingo' ),
			__( 'Spotted the getaway car', 'wedding-guest-bingo' ),
			__( 'Met a relative', 'wedding-guest-bingo' ),
			__( 'Found the favor table', 'wedding-guest-bingo' ),
			__( 'Joined the group photo', 'wedding-guest-bingo' ),
			__( 'Heard the couple laugh', 'wedding-guest-bingo' ),
			__( 'Saw someone on the dance floor', 'wedding-guest-bingo' ),
			__( 'Found the bar', 'wedding-guest-bingo' ),
			__( 'Asked for a song', 'wedding-guest-bingo' ),
			__( 'Caught the bouquet', 'wedding-guest-bingo' ),
			__( 'Found your seat', 'wedding-guest-bingo' ),
		);
	}

	/**
	 * Saved filler lines, or the defaults.
	 *
	 * @return string[]
	 */
	public static function filler_lines() {
		$stored = get_option( self::OPT_FILLERS, '' );
		$lines  = array();
		if ( is_string( $stored ) && '' !== trim( $stored ) ) {
			$lines = preg_split( '/\R/', $stored );
		}
		if ( ! is_array( $lines ) || array() === $lines ) {
			return self::default_fillers();
		}
		$clean = array();
		foreach ( $lines as $line ) {
			$line = sanitize_text_field( (string) $line );
			if ( '' !== $line ) {
				$clean[] = $line;
			}
		}
		return array() === $clean ? self::default_fillers() : $clean;
	}

	/**
	 * Textarea value for the settings form.
	 *
	 * @return string
	 */
	public static function filler_textarea() {
		$stored = get_option( self::OPT_FILLERS, '' );
		if ( is_string( $stored ) && '' !== trim( $stored ) ) {
			return $stored;
		}
		return implode( "\n", self::default_fillers() );
	}

	/**
	 * Sub-event whose attending guests fill the cards. Zero means every accepted guest.
	 *
	 * @return int
	 */
	public static function pool_event_id() {
		if ( null !== self::$pool_event_resolved ) {
			return self::$pool_event_resolved;
		}
		$id = absint( get_option( self::OPT_POOL_EVENT, 0 ) );
		if ( 1 > $id || ! class_exists( 'WPR_Pro_Sub_Events' ) ) {
			self::$pool_event_resolved = 0;
			return 0;
		}
		$event = WPR_Pro_Sub_Events::get( $id );
		if ( ! is_object( $event ) ) {
			self::$pool_event_resolved = 0;
			return 0;
		}
		self::$pool_event_resolved = $id;
		return $id;
	}

	/**
	 * Active sub-events the couple can play bingo at.
	 *
	 * @return array<int,array{id:int,title:string}>
	 */
	public static function pool_events() {
		if ( ! class_exists( 'WPR_Pro_Sub_Events' ) ) {
			return array();
		}
		$rows = WPR_Pro_Sub_Events::get_all( true );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) ) {
				continue;
			}
			$id    = isset( $row->sub_event_id ) ? absint( $row->sub_event_id ) : 0;
			$title = isset( $row->title ) ? sanitize_text_field( (string) $row->title ) : '';
			if ( 1 > $id || '' === $title ) {
				continue;
			}
			$out[] = array(
				'id'    => $id,
				'title' => $title,
			);
		}
		return $out;
	}

	/**
	 * Guest IDs whose stored answer for one sub-event is Accepted.
	 *
	 * The public form may label that choice Attending. The saved value is Accepted.
	 *
	 * @param int $event_id Sub-event ID.
	 * @return int[]
	 */
	private static function attending_guest_ids( $event_id ) {
		global $wpdb;
		$event_id = absint( $event_id );
		if ( 1 > $event_id || ! class_exists( 'WPR_Pro_Sub_Events' ) ) {
			return array();
		}
		$table = WPR_Pro_Sub_Events::full_table_name( WPR_Pro_Sub_Events::TABLE_SUFFIX_RSVPS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup of the Pro sub-event RSVP table; results are folded into the guest_rows object cache.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT guest_id FROM %i WHERE sub_event_id = %d AND rsvp_status = %s',
				$table,
				$event_id,
				'Accepted'
			)
		);
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$clean = array();
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( 0 < $id ) {
				$clean[] = $id;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Accepted guests, or every guest row when $accepted_only is false.
	 *
	 * When a pool event is saved, accepted rows are also limited to guests attending that event.
	 *
	 * @param bool $accepted_only Limit to RSVP status Accepted.
	 * @return array<int,array{guest_name:string,party_id:string}>
	 */
	public static function guest_rows( $accepted_only = true ) {
		global $wpdb;
		if ( ! self::is_base_active() ) {
			return array();
		}
		$event_id  = $accepted_only ? self::pool_event_id() : 0;
		$cache_key = $accepted_only ? 'wgbgo_guests_accepted_' . $event_id : 'wgbgo_guests_all';
		$cached    = wp_cache_get( $cache_key, 'wgbgo' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$table = self::table_name();
		if ( $accepted_only ) {
			$guest_ids = array();
			if ( 0 < $event_id ) {
				$guest_ids = self::attending_guest_ids( $event_id );
				if ( array() === $guest_ids ) {
					wp_cache_set( $cache_key, array(), 'wgbgo', MINUTE_IN_SECONDS );
					return array();
				}
			}
			if ( array() === $guest_ids ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Read-only lookup of the Wedding Party RSVP guest table. WP_Query cannot read that custom table.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT guest_name, party_id FROM %i WHERE rsvp_status = %s AND party_id <> %s',
						$table,
						'Accepted',
						''
					),
					ARRAY_A
				);
			} else {
				$guest_ids = array_values( array_filter( array_map( 'absint', $guest_ids ) ) );
				if ( array() === $guest_ids ) {
					wp_cache_set( $cache_key, array(), 'wgbgo', MINUTE_IN_SECONDS );
					return array();
				}
				$placeholders = implode( ', ', array_fill( 0, count( $guest_ids ), '%d' ) );
				$prepare_args = array_merge( array( $table, 'Accepted', '' ), $guest_ids );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup of the Wedding Party RSVP guest table.
				$rows = $wpdb->get_results(
					// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- prepare() receives a spread array whose length matches the %d IN list.
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPlaceholder -- IN list is %d placeholders only; IDs are spread into prepare().
						"SELECT guest_name, party_id FROM %i WHERE rsvp_status = %s AND party_id <> %s AND id IN ({$placeholders})",
						...$prepare_args
					),
					ARRAY_A
				);
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Read-only lookup of the Wedding Party RSVP guest table. WP_Query cannot read that custom table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT guest_name, party_id FROM %i WHERE party_id <> %s',
					$table,
					''
				),
				ARRAY_A
			);
		}
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$party_id = self::sanitize_party_id( isset( $row['party_id'] ) ? $row['party_id'] : '' );
			$name     = sanitize_text_field( isset( $row['guest_name'] ) ? (string) $row['guest_name'] : '' );
			if ( '' === $party_id || '' === $name ) {
				continue;
			}
			$clean[] = array(
				'guest_name' => $name,
				'party_id'   => $party_id,
			);
		}
		wp_cache_set( $cache_key, $clean, 'wgbgo', MINUTE_IN_SECONDS );
		return $clean;
	}

	/**
	 * One row per household for the print sheet.
	 *
	 * @return array<int,array{party_id:string,names:string[]}>
	 */
	public static function parties() {
		$grouped = array();
		$source  = self::guest_rows( true );
		foreach ( $source as $row ) {
			$party_id = $row['party_id'];
			if ( ! isset( $grouped[ $party_id ] ) ) {
				$grouped[ $party_id ] = array(
					'party_id' => $party_id,
					'names'    => array(),
				);
			}
			$grouped[ $party_id ]['names'][] = $row['guest_name'];
		}
		$parties = array_values( $grouped );
		usort(
			$parties,
			static function ( $a, $b ) {
				return strcasecmp( $a['party_id'], $b['party_id'] );
			}
		);
		return $parties;
	}

	/**
	 * Labels for other accepted guests, with a last initial when first names collide.
	 *
	 * @param string                                      $party_id Scanner's party.
	 * @param array<int,array{guest_name:string,party_id:string}>|null $accepted Optional preloaded rows.
	 * @return string[]
	 */
	public static function name_labels( $party_id, $accepted = null ) {
		$party_id = self::sanitize_party_id( $party_id );
		if ( null === $accepted ) {
			$accepted = self::guest_rows( true );
		}
		$people = array();
		$counts = array();
		foreach ( $accepted as $row ) {
			if ( $row['party_id'] === $party_id ) {
				continue;
			}
			$parts = preg_split( '/\s+/', trim( $row['guest_name'] ) );
			if ( ! is_array( $parts ) || '' === $parts[0] ) {
				continue;
			}
			$first   = $parts[0];
			$initial = '';
			if ( count( $parts ) > 1 ) {
				$last    = $parts[ count( $parts ) - 1 ];
				$initial = self::first_letter( $last );
			}
			$key = strtolower( $first );
			if ( ! isset( $counts[ $key ] ) ) {
				$counts[ $key ] = 0;
			}
			++$counts[ $key ];
			$people[] = array(
				'name'    => $row['guest_name'],
				'first'   => $first,
				'initial' => $initial,
				'key'     => $key,
			);
		}
		usort(
			$people,
			static function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		$labels = array();
		$seen   = array();
		foreach ( $people as $person ) {
			$label = $person['first'];
			if ( $counts[ $person['key'] ] > 1 && '' !== $person['initial'] ) {
				$label .= ' ' . $person['initial'] . '.';
			}
			$base = $label;
			$n    = 2;
			while ( isset( $seen[ strtolower( $label ) ] ) ) {
				$label = $base . ' ' . $n;
				++$n;
			}
			$seen[ strtolower( $label ) ] = true;
			$labels[]                     = $label;
		}
		return $labels;
	}

	/**
	 * Stable 25-square card. Index 12 is Free.
	 *
	 * @param string $party_id Party ID.
	 * @param array<int,array{guest_name:string,party_id:string}>|null $accepted Optional preloaded accepted rows.
	 * @return array<int,array{label:string,kind:string}>
	 */
	public static function grid_for_party( $party_id, $accepted = null ) {
		$party_id = self::sanitize_party_id( $party_id );
		$names = self::name_labels( $party_id, $accepted );
		sort( $names, SORT_STRING );
		$names = self::shuffle_seeded( $names, 'wgbgo-card|' . $party_id );
		$names    = array_slice( $names, 0, self::NAME_SLOTS );
		$fillers  = self::shuffle_seeded( self::filler_lines(), 'wgbgo-fill|' . $party_id );
		$slots    = array();
		foreach ( $names as $label ) {
			$slots[] = array(
				'label' => $label,
				'kind'  => 'guest',
			);
		}
		$filler_index = 0;
		while ( count( $slots ) < self::NAME_SLOTS ) {
			$label = isset( $fillers[ $filler_index ] ) ? $fillers[ $filler_index ] : '';
			if ( '' === $label ) {
				$label = sprintf(
					/* translators: %d: prompt number */
					__( 'Wedding moment %d', 'wedding-guest-bingo' ),
					$filler_index + 1
				);
			}
			$slots[] = array(
				'label' => $label,
				'kind'  => 'prompt',
			);
			++$filler_index;
			if ( $filler_index > 200 ) {
				break;
			}
		}
		$grid   = array();
		$cursor = 0;
		for ( $i = 0; $i < self::GRID; $i++ ) {
			if ( 12 === $i ) {
				$grid[] = array(
					'label' => __( 'Free', 'wedding-guest-bingo' ),
					'kind'  => 'free',
				);
				continue;
			}
			$grid[] = $slots[ $cursor ];
			++$cursor;
		}
		return $grid;
	}

	/**
	 * How many squares are guest names versus prompts.
	 *
	 * @param string $party_id Party ID.
	 * @param array<int,array{guest_name:string,party_id:string}>|null $accepted Optional preloaded accepted rows.
	 * @return array{names:int,prompts:int}
	 */
	public static function composition( $party_id, $accepted = null ) {
		$names = count( self::name_labels( $party_id, $accepted ) );
		if ( $names > self::NAME_SLOTS ) {
			$names = self::NAME_SLOTS;
		}
		return array(
			'names'   => $names,
			'prompts' => self::NAME_SLOTS - $names,
		);
	}

	/**
	 * Square indexes this party has ticked.
	 *
	 * @param string $party_id Party ID.
	 * @return int[]
	 */
	public static function marks_for_party( $party_id ) {
		$party_id = self::sanitize_party_id( $party_id );
		$stored   = get_option( self::marks_option_key( $party_id ), null );
		if ( ! is_array( $stored ) ) {
			$all = get_option( self::OPT_MARKS, array() );
			$stored = ( is_array( $all ) && isset( $all[ $party_id ] ) && is_array( $all[ $party_id ] ) ) ? $all[ $party_id ] : array();
		}
		$marks = array();
		foreach ( $stored as $index ) {
			$index = absint( $index );
			if ( $index < self::GRID ) {
				$marks[] = $index;
			}
		}
		return array_values( array_unique( $marks ) );
	}

	/**
	 * Per-household marks option. Keeps concurrent ticks from rewriting one shared blob.
	 *
	 * @param string $party_id Party ID.
	 * @return string
	 */
	public static function marks_option_key( $party_id ) {
		return 'wgbgo_mk_' . substr( hash( 'sha256', self::sanitize_party_id( $party_id ) ), 0, 20 );
	}

	/**
	 * Toggle one square and return whether it is now marked.
	 *
	 * @param string $party_id Party ID.
	 * @param int    $index    Square index, 0–24.
	 * @return bool
	 */
	public static function toggle_mark( $party_id, $index ) {
		$party_id = self::sanitize_party_id( $party_id );
		$index    = absint( $index );
		if ( '' === $party_id || $index >= self::GRID ) {
			return false;
		}
		$key  = self::marks_option_key( $party_id );
		$lock = $key . '_lk';
		$got  = false;
		for ( $i = 0; $i < 8; $i++ ) {
			if ( add_option( $lock, (string) time(), '', 'no' ) ) {
				$got = true;
				break;
			}
			$started = (int) get_option( $lock, 0 );
			if ( $started > 0 && ( time() - $started ) > 5 ) {
				delete_option( $lock );
			}
			usleep( 20000 );
		}
		if ( ! $got ) {
			return in_array( $index, self::marks_for_party( $party_id ), true );
		}
		$marks = self::marks_for_party( $party_id );
		$on    = in_array( $index, $marks, true );
		if ( $on ) {
			$marks = array_values(
				array_filter(
					$marks,
					static function ( $saved ) use ( $index ) {
						return $saved !== $index;
					}
				)
			);
		} else {
			$marks[] = $index;
		}
		if ( ! add_option( $key, array_values( $marks ), '', 'no' ) ) {
			update_option( $key, array_values( $marks ), false );
		}
		if ( $got ) {
			delete_option( $lock );
		}
		return ! $on;
	}

	/**
	 * First character of a name, uppercased, without splitting a multibyte letter.
	 *
	 * @param string $text Name part.
	 * @return string
	 */
	private static function first_letter( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strtoupper' ) ) {
			return mb_strtoupper( mb_substr( $text, 0, 1, 'UTF-8' ), 'UTF-8' );
		}
		return strtoupper( substr( $text, 0, 1 ) );
	}

	/**
	 * Fisher-Yates shuffle driven by a hash so the card does not change on refresh.
	 *
	 * @param string[] $items Items.
	 * @param string   $seed  Stable seed.
	 * @return string[]
	 */
	private static function shuffle_seeded( array $items, $seed ) {
		$list = array_values( $items );
		$count = count( $list );
		for ( $i = $count - 1; $i > 0; $i-- ) {
			$hash = hexdec( substr( hash( 'sha256', $seed . '|' . $i ), 0, 8 ) );
			$j    = $hash % ( $i + 1 );
			$swap = $list[ $i ];
			$list[ $i ] = $list[ $j ];
			$list[ $j ] = $swap;
		}
		return $list;
	}
}
