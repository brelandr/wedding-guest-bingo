#!/usr/bin/env bash
# LTWD zip hygiene: no ._*, .DS_Store, .git, node_modules, .cursor*, backups or secrets in any zip built here.
[ -r "$HOME/wordpress-plugins/_shared/zip-hygiene.sh" ] && . "$HOME/wordpress-plugins/_shared/zip-hygiene.sh"
# Create distribution zip for Wedding Guest Bingo.
# Uses rsync into a temp dir (excludes hidden / dotfiles) then zips.
# Run from the plugin root: ./create-plugin-zip.sh
#
# The zip MUST have a single top-level folder named wedding-guest-bingo/
# (wedding-guest-bingo/wedding-guest-bingo.php). A flat zip installs as a
# second folder when that folder already exists.

set -euo pipefail

PLUGIN_SLUG="wedding-guest-bingo"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DIST_DIR="${SCRIPT_DIR}/Dist"
TEMP_DIR="${SCRIPT_DIR}/.zip-temp-$$"
TEMP_PLUGIN="${TEMP_DIR}/${PLUGIN_SLUG}"
trap 'rm -rf "${TEMP_DIR}"' EXIT

wgbgo_resolve_zip_version() {
	local ver=""
	if [[ -f "${SCRIPT_DIR}/wedding-guest-bingo.php" ]]; then
		ver="$(grep -m1 -E '^\s*\*?\s*Version:' "${SCRIPT_DIR}/wedding-guest-bingo.php" | sed -E 's/.*Version:[[:space:]]*//' | tr -d '\r' | xargs)"
	fi
	if [[ -z "${ver}" ]]; then
		echo "✗ Error: could not determine plugin version from wedding-guest-bingo.php." >&2
		exit 1
	fi
	echo "${ver}"
}

PLUGIN_VERSION="$(wgbgo_resolve_zip_version)"
ZIP_NAME="${PLUGIN_SLUG}-${PLUGIN_VERSION}.zip"
ZIP_PATH="${DIST_DIR}/${ZIP_NAME}"

if ! command -v rsync >/dev/null 2>&1; then
	echo "✗ Error: rsync is required." >&2
	exit 1
fi
if ! command -v zip >/dev/null 2>&1; then
	echo "✗ Error: zip is required." >&2
	exit 1
fi

echo "Creating distribution zip: Dist/${ZIP_NAME} (folder inside: ${PLUGIN_SLUG}/)"

mkdir -p "${DIST_DIR}"
rm -f "${ZIP_PATH}"
mkdir -p "${TEMP_PLUGIN}"

rsync -a \
	--exclude='Dist/' \
	--exclude='dist/' \
	--exclude='.[!.]*' \
	--exclude='.zip-temp-*' \
	--exclude='*.DS_Store' \
	--exclude='node_modules/' \
	--exclude='vendor/' \
	--exclude='*.log' \
	--exclude='*.tmp' \
	--exclude='*.temp' \
	--exclude='*.swp' \
	--exclude='*.swo' \
	--exclude='*~' \
	--exclude='*.zip' \
	--exclude='*.sh' \
	--exclude='*.md' \
	"${SCRIPT_DIR}/" "${TEMP_PLUGIN}/"

(
	cd "${TEMP_DIR}" || exit 1
	zip -qr "${ZIP_PATH}" "${PLUGIN_SLUG}"
)

echo "Created: ${ZIP_PATH} ($(ls -lh "${ZIP_PATH}" | awk '{print $5}'))"
echo "Verifying exclusions..."
ZIP_LISTING=$( unzip -l "${ZIP_PATH}" 2>/dev/null || true )

for required in \
	"${PLUGIN_SLUG}/wedding-guest-bingo.php" \
	"${PLUGIN_SLUG}/readme.txt" \
	"${PLUGIN_SLUG}/uninstall.php" \
	"${PLUGIN_SLUG}/includes/class-wgbgo-cards.php" \
	"${PLUGIN_SLUG}/includes/class-wgbgo-public.php" \
	"${PLUGIN_SLUG}/includes/class-wgbgo-admin.php" \
	"${PLUGIN_SLUG}/assets/css/wgbgo-card.css" \
	"${PLUGIN_SLUG}/assets/js/wgbgo-card.js" \
	"${PLUGIN_SLUG}/assets/js/wgbgo-print.js" \
	"${PLUGIN_SLUG}/assets/lib/qrcode/qrcode.js" \
	"${PLUGIN_SLUG}/assets/lib/qrcode/LICENSE" \
	"${PLUGIN_SLUG}/assets/lib/qrcode/README.txt"
do
	if ! echo "${ZIP_LISTING}" | grep -qF "${required}"; then
		echo "✗ ERROR: ${required} must be in the distribution zip." >&2
		exit 1
	fi
done
echo "OK: Plugin files and runtime assets present."

if echo "${ZIP_LISTING}" | grep -qE '(\.cursorrules|\.DS_Store|\.git/|\.github|create-plugin-zip\.sh|[^ ]+\.sh)'; then
	echo "✗ ERROR: Excluded paths still present in zip:" >&2
	echo "${ZIP_LISTING}" | grep -E '(\.cursorrules|\.DS_Store|\.git/|\.github|create-plugin-zip|[^ ]+\.sh)' >&2 || true
	exit 1
fi
echo "OK: Excluded patterns not found in zip."

if command -v zipinfo >/dev/null 2>&1; then
	if zipinfo -1 "${ZIP_PATH}" 2>/dev/null | grep -qE "${PLUGIN_SLUG}/(Dist|dist)/"; then
		echo "✗ ERROR: Dist/ must not be in the distribution zip." >&2
		exit 1
	fi
	echo "OK: No Dist/ in zip."
	if zipinfo -1 "${ZIP_PATH}" 2>/dev/null | grep -qE '(^|/)\.[^/]+'; then
		echo "✗ ERROR: Hidden (dot-prefixed) paths in zip." >&2
		zipinfo -1 "${ZIP_PATH}" 2>/dev/null | grep -E '(^|/)\.[^/]+' >&2 || true
		exit 1
	fi
	echo "OK: No hidden dotfile paths in zip."
fi
