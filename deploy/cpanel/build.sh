#!/usr/bin/env bash
set -euo pipefail
project="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
output="${1:?Use: bash deploy/cpanel/build.sh /absolute/path/gamestore-cpanel-extract.zip}"
[[ "$output" = /* && ! -e "$output" ]]
mode="${2:-clean}"
[[ "$mode" == clean || "$mode" == snapshot ]]
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/gamestore" "$stage/public_html"
rsync -a --exclude='.env' --exclude='database.sqlite*' --exclude='node_modules' \
    --exclude='*.log' --exclude='bootstrap/cache/*.php' --exclude='storage/app/*' \
    --exclude='storage/framework/cache/data/*' --exclude='storage/framework/views/*' \
    --exclude='storage/framework/sessions/*' --exclude='.phpunit.result.cache' \
    --exclude='.git' "$project/" "$stage/gamestore/"
if [[ "$mode" == snapshot ]]; then
    php "$project/deploy/cpanel/export-snapshot.php" "$stage/gamestore/storage/app"
    if [[ -d "$project/storage/app/private/merchantpro/images" ]]; then
        mkdir -p "$stage/gamestore/storage/app/private/merchantpro/images"
        rsync -a "$project/storage/app/private/merchantpro/images/" "$stage/gamestore/storage/app/private/merchantpro/images/"
    fi
fi
cd "$stage/gamestore"
composer install --no-dev --optimize-autoloader --no-interaction
php -r 'umask(0077); if (file_put_contents("storage/app/install-token.txt", bin2hex(random_bytes(32)).PHP_EOL) === false) exit(1);'
cp public/.htaccess "$stage/public_html/"
cp -R public/assets "$stage/public_html/"
cp deploy/cpanel/{index,install}.php "$stage/public_html/"
if [[ "$mode" == snapshot ]]; then
    cp deploy/cpanel/PRENOS.md "$stage/INSTALACIJA.md"
else
    cp deploy/cpanel/INSTALACIJA.md "$stage/INSTALACIJA.md"
fi
cd "$stage"
zip -qr "$output" gamestore public_html INSTALACIJA.md
unzip -tq "$output"
