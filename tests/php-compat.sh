#!/usr/bin/env bash
# PHP compatibility of the module: FreeScout's minimum PHP (7.1) up to the newest.
#
# 1. Static scan with PHPCompatibility (testVersion 7.1-): features, functions and syntax that do
#    not exist in 7.1 or changed later. The tools install themselves into tests/.tools (ignored)
#    on the first run; needs composer.
# 2. Real lint with each binary in $PHP_BINARIES (space separated, default: the php on PATH),
#    error_reporting=E_ALL and display_errors on, so deprecations count too (PHP 8.4 deprecates
#    implicitly nullable parameters, and FreeScout turns deprecations into exceptions).
#    Give at least the oldest and the newest PHP you support, e.g.
#    PHP_BINARIES="/opt/alt/php71/usr/bin/php /usr/bin/php8.4" tests/php-compat.sh
#
# Exit code 0 when everything is clean.
set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd); TOOLS=$ROOT/tests/.tools; FAILED=0
if [ ! -x "$TOOLS/vendor/bin/phpcs" ]; then
	mkdir -p "$TOOLS"; cd "$TOOLS"
	[ -f composer.json ] || cat > composer.json <<'JSON'
{"require": {"squizlabs/php_codesniffer": "^3.10", "phpcompatibility/php-compatibility": "^9.3", "dealerdirect/phpcodesniffer-composer-installer": "^1.0"},
 "config": {"allow-plugins": {"dealerdirect/phpcodesniffer-composer-installer": true}}}
JSON
	composer install -q || { echo "composer install failed"; exit 2; }
fi
cd "$ROOT"
FILES=$(git ls-files --cached --others --exclude-standard '*.php' 2>/dev/null | grep -v '^tests/' | grep -v '\.blade\.php$' || find . -name '*.php' -not -path './tests/*' -not -name '*.blade.php')

echo "1. PHPCompatibility, PHP 7.1 and newer"
if "$TOOLS/vendor/bin/phpcs" --standard=PHPCompatibility --runtime-set testVersion 7.1- -q $FILES; then echo "   clean"; else FAILED=1; fi

for php in ${PHP_BINARIES:-php}; do
	v=$("$php" -r 'echo PHP_VERSION;' 2>/dev/null) || { echo "2. $php: not found"; FAILED=1; continue; }
	bad=$(for f in $FILES; do "$php" -d error_reporting=E_ALL -d display_errors=1 -l "$f" 2>&1; done | grep -v '^No syntax errors detected' | grep -v '^$')
	if [ -n "$bad" ]; then echo "2. lint on PHP $v: FAILED"; echo "$bad"; FAILED=1; else echo "2. lint on PHP $v: $(echo "$FILES" | wc -w) files clean"; fi
done

[ $FAILED = 0 ] && echo "ALL OK" || { echo "SOME CHECKS FAILED"; exit 1; }
