#!/usr/bin/env bash
# Verify the release version gate and exclusions without touching the working distribution.
set -euo pipefail

SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FIXTURE="$(mktemp -d "${TMPDIR:-/tmp}/assinafy-build-test.XXXXXX")"
trap 'rm -rf "$FIXTURE"' EXIT

mkdir -p "$FIXTURE/bin" "$FIXTURE/vendor-prefixed" "$FIXTURE/.cache" "$FIXTURE/.agents" "$FIXTURE/.claude" "$FIXTURE/docs" "$FIXTURE/tests" "$FIXTURE/addons/assinafy-example/tests"
cp "$SOURCE/bin/build-zip.sh" "$FIXTURE/bin/build-zip.sh"
cp "$SOURCE/.distignore" "$FIXTURE/.distignore"
touch "$FIXTURE/addons/assinafy-example/assinafy-example.php" "$FIXTURE/vendor-prefixed/autoload.php" "$FIXTURE/.cache/private" "$FIXTURE/.agents/private" "$FIXTURE/.claude/private" "$FIXTURE/docs/private.md" "$FIXTURE/tests/private.php" "$FIXTURE/AGENTS.md" "$FIXTURE/CLAUDE.md" "$FIXTURE/phpstan.neon"
touch "$FIXTURE/.env" "$FIXTURE/.env.production.local"
cat > "$FIXTURE/assinafy.php" <<'PHP'
<?php
/**
 * Version: 1.0.0
 */
define( 'ASSINAFY_VERSION', '2.0.0' );
PHP
printf 'Stable tag: 1.0.0\n' > "$FIXTURE/readme.txt"

if bash "$FIXTURE/bin/build-zip.sh" > "$FIXTURE/result.log" 2>&1; then
	printf 'The build accepted a mismatched runtime version.\n' >&2
	exit 1
fi
grep -q 'ASSINAFY_VERSION says 2.0.0' "$FIXTURE/result.log"
test ! -d "$FIXTURE/dist"

sed 's/2.0.0/1.0.0/' "$FIXTURE/assinafy.php" > "$FIXTURE/fixed.php"
mv "$FIXTURE/fixed.php" "$FIXTURE/assinafy.php"
rm "$FIXTURE/result.log"
mkdir -p "$FIXTURE/vendor-prefixed/assinafy/php-sdk/src/Resources"
touch "$FIXTURE/vendor-prefixed/assinafy/php-sdk/src/Resources/AuthResource.php"
if bash "$FIXTURE/bin/build-zip.sh" > "$FIXTURE/result.log" 2>&1; then
	printf 'The build accepted an obsolete SDK AuthResource.\n' >&2
	exit 1
fi
grep -q 'Obsolete SDK AuthResource found' "$FIXTURE/result.log"
rm "$FIXTURE/vendor-prefixed/assinafy/php-sdk/src/Resources/AuthResource.php" "$FIXTURE/result.log"
printf '%s\n' '<?php final class UserResource { public function mfaMethods(): array { return array(); } }' > "$FIXTURE/vendor-prefixed/assinafy/php-sdk/src/Resources/UserResource.php"
if bash "$FIXTURE/bin/build-zip.sh" > "$FIXTURE/result.log" 2>&1; then
	printf 'The build accepted an obsolete SDK credential-management method.\n' >&2
	exit 1
fi
grep -q 'Obsolete SDK user-authentication or API-key management method found' "$FIXTURE/result.log"
rm "$FIXTURE/vendor-prefixed/assinafy/php-sdk/src/Resources/UserResource.php" "$FIXTURE/result.log"
bash "$FIXTURE/bin/build-zip.sh"
test -f "$FIXTURE/dist/assinafy-1.0.0.zip"
test -f "$FIXTURE/dist/assinafy/vendor-prefixed/autoload.php"
test ! -e "$FIXTURE/dist/assinafy/.cache"
test ! -e "$FIXTURE/dist/assinafy/.agents"
for excluded in .claude docs tests AGENTS.md CLAUDE.md .env .env.production.local; do
	test ! -e "$FIXTURE/dist/assinafy/$excluded"
done
test ! -e "$FIXTURE/dist/assinafy/addons"
test ! -e "$FIXTURE/dist/assinafy/phpstan.neon"

cp "$SOURCE/bin/build-addons.sh" "$FIXTURE/bin/build-addons.sh"
cat > "$FIXTURE/addons/assinafy-example/assinafy-example.php" <<'PHP'
<?php
/**
 * Version: 1.0.0
 */
PHP
printf 'Stable tag: 1.0.0\n' > "$FIXTURE/addons/assinafy-example/readme.txt"
touch "$FIXTURE/addons/assinafy-example/LICENSE"
touch "$FIXTURE/addons/assinafy-example/README.en.md"
mkdir -p "$FIXTURE/addons/assinafy-example/src" "$FIXTURE/dist/addons/assinafy-example"
touch "$FIXTURE/addons/assinafy-example/.env" "$FIXTURE/addons/assinafy-example/src/.env.production.local"
touch "$FIXTURE/dist/addons/assinafy-example/.env.stale"
bash "$FIXTURE/bin/build-addons.sh"
test -f "$FIXTURE/dist/addons/assinafy-example-1.0.0.zip"
for excluded in .env .env.stale src/.env.production.local tests README.en.md; do
	test ! -e "$FIXTURE/dist/addons/assinafy-example/$excluded"
done
printf 'Build version and exclusion checks passed.\n'
