#!/usr/bin/env bash
#
# Replaces the bundled MCP Adapter (libraries/mcp-adapter/) with a release
# from WordPress.org.
#
# Usage: bin/update-mcp-adapter.sh <version>     e.g. bin/update-mcp-adapter.sh 0.7.3
#
# Only the runtime files are kept: includes/, vendor/ and LICENSE.md. The
# adapter's main plugin file and readme are left out on purpose, so WordPress
# never sees a second plugin header inside AgentMod. After updating, change
# the "Bundled version" line in includes/Services/Mcp/McpBootstrap.php and
# test both with and without the standalone MCP Adapter plugin active.

set -euo pipefail

VERSION="${1:-}"
if [ -z "$VERSION" ]; then
	echo "Usage: $0 <version>" >&2
	exit 1
fi

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
TARGET="$PLUGIN_DIR/libraries/mcp-adapter"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

URL="https://downloads.wordpress.org/plugin/mcp-adapter.${VERSION}.zip"
echo "Downloading $URL"
curl -fsSL "$URL" -o "$TMP/mcp-adapter.zip"
unzip -q "$TMP/mcp-adapter.zip" -d "$TMP"

SRC="$TMP/mcp-adapter"
for path in includes vendor LICENSE.md; do
	if [ ! -e "$SRC/$path" ]; then
		echo "Missing $path in the release archive; nothing was changed." >&2
		exit 1
	fi
done

rm -rf "$TARGET"
mkdir -p "$TARGET"
cp -r "$SRC/includes" "$SRC/vendor" "$SRC/LICENSE.md" "$TARGET/"

grep -m1 "const VERSION" "$TARGET/includes/Core/McpAdapter.php" || true
echo "Bundled MCP Adapter updated to $VERSION in $TARGET"
