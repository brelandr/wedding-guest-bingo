=== Wedding Guest Bingo ===
Contributors: brelandr
Tags: wedding, bingo, guests, qr-code, rsvp
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Print a QR code for each household. Guests open a bingo card of other guests and tick off people they find.

== Description ==

Wedding Guest Bingo works with Wedding Party RSVP. It reads accepted guests from the guest list and gives each Party ID a stable 5×5 card. The center square is Free. The household on the card is left off that card. With Wedding Party RSVP Pro, the card pool can be limited to guests attending one sub-event, such as the reception.

Activate Wedding Party RSVP first, then open Wedding RSVP → Guest Bingo to print the QR sheet.

How-to videos for the Wedding RSVP suite: https://www.youtube.com/@Wedding-RSVP

The card shows first names, plus a last initial when two first names match. It does not show email addresses, phone numbers, meals, or allergies. Anyone who has a household’s QR code can see the names on that card.

== Installation ==

1. Install and activate Wedding Party RSVP.
2. Upload this folder to `/wp-content/plugins/` and activate Wedding Guest Bingo.
3. Mark guests Accepted, then open Wedding RSVP → Guest Bingo and print the sheet.

== Changelog ==

= 1.0.5 =
* Security: Bingo links stop working when a household has no accepted guest. Concurrent square taps no longer overwrite each other.
* Fix: Admin and readme copy now say cards show a last initial when two first names match.

= 1.0.4 =
* Security: Each household’s bingo marks are stored in their own option. Cards list accepted guests only.
* Security: A printed QR visit reuses the token already on the link instead of minting a new one. Square toggles are rate-limited.
* Fix: The accepted-guest pool query binds event guest IDs with `$wpdb->prepare()` placeholders instead of interpolating the ID list.

= 1.0.3 =
* Fix: Admin filler/pool-event save passes the event ID after nonce verification instead of reading $_POST again.
* Fix: Plugin Check SQL/caching annotations for the guest-pool query.

= 1.0.2 =
* Security: Bingo QR tokens now include an expiry (wgbgo_exp) bound into the HMAC. Default lifetime is one year (filter wgbgo_token_ttl). Older party-only tokens stay valid for 90 days after upgrade (filter wgbgo_legacy_token_grace_until).

= 1.0.1 =
* Add an event choice so cards can list guests attending one sub-event, such as the reception, instead of every accepted guest.

= 1.0.0 =
* Add printable per-party QR cards and a tappable 5×5 guest bingo grid.

== Third-party libraries ==

* QR Code Generator for JavaScript (MIT) by Kazuhiko Arase, bundled in `assets/lib/qrcode/`. Source: https://github.com/kazuhikoarase/qrcode-generator
