#!/usr/bin/env bash
# Focus SRM (Laravel 11 + MySQL) ni aaPanel serverida o'rnatish.
# Foydalanish:  bash deploy/install.sh /www/wwwroot/focus
# Talablar: PHP 8.2+ (aaPanel), Composer, MySQL (aaPanel). Skript sirlarni (parol) so'ramaydi: DB ma'lumotlarini .env ga o'zingiz yozasiz.
set -euo pipefail

TARGET="${1:-/www/wwwroot/focus}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OVERLAY="$HERE/srm"

command -v php >/dev/null      || { echo "php topilmadi (aaPanel: PHP 8.2+ ni o'rnating va PATH'ga qo'shing)"; exit 1; }
command -v composer >/dev/null || { echo "composer topilmadi (aaPanel: Composer ni o'rnating)"; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || { echo "PHP 8.2+ kerak"; exit 1; }
for ext in gd fileinfo mbstring openssl pdo_mysql sodium curl; do
  php -m | grep -qi "^$ext$" || { echo "PHP kengaytmasi yo'q: $ext (aaPanel > PHP > Install extensions)"; exit 1; }
done

export COMPOSER_ALLOW_SUPERUSER=1

if [ -f "$TARGET/artisan" ] && [ -f "$TARGET/composer.json" ]; then
  echo "== Mavjud o'rnatish topildi: faqat kod yangilanadi (.env va storage saqlanadi)"
else
  if [ -d "$TARGET" ] && [ -n "$(ls -A "$TARGET" 2>/dev/null)" ]; then
    echo "XATO: $TARGET bo'sh emas va Laravel o'rnatilmagan. Uni tozalang: rm -rf $TARGET"; exit 1
  fi
  # Laravel 11 xavfsizlik zaifliklari tufayli Composer tomonidan bloklanadi: 12, bo'lmasa 13 ishlatiladi
  created=0
  for v in '^12.0' '^13.0'; do
    echo "== Laravel $v skeleton yaratilmoqda: $TARGET"
    rm -rf "$TARGET"
    if composer create-project "laravel/laravel:$v" "$TARGET" --prefer-dist --no-interaction; then created=1; break; fi
  done
  [ "$created" = 1 ] || { echo "XATO: Laravel o'rnatilmadi (yuqoridagi Composer xabarini yuboring)"; rm -rf "$TARGET"; exit 1; }
  # Standart users/cache/jobs migratsiyalari bizning sxemamiz bilan to'qnashadi
  rm -f "$TARGET"/database/migrations/0001_01_01_00000*
fi

echo "== Kod ustiga qo'yilmoqda"
cp -r "$OVERLAY"/. "$TARGET"/
cd "$TARGET"

if [ ! -f vendor/autoload.php ]; then
  echo "== vendor/ yo'q: composer install"
  composer install --no-interaction
fi
[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

if ! grep -q '^LOCK_SIGNING_SECRET_KEY=' .env; then
  echo "== .env sozlanmoqda"
  # Kalitlar avval o'zgaruvchiga olinadi: artisan xato bersa .env ga hech narsa yozilmaydi
  KEYS="$(php artisan focus:gen-keys)" || { echo "XATO: focus:gen-keys ishlamadi (yuqoridagi xabarni yuboring)"; exit 1; }
  echo "$KEYS" | grep -q '^LOCK_SIGNING_SECRET_KEY=' || { echo "XATO: kalit yaratilmadi:"; echo "$KEYS"; exit 1; }
  sed -i -E '/^#?[[:space:]]*(DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD|SESSION_DRIVER|CACHE_STORE|QUEUE_CONNECTION|APP_ENV|APP_DEBUG|APP_LOCALE|APP_FALLBACK_LOCALE|LOG_LEVEL)=/d' .env
  cat >> .env <<'EOF'

APP_ENV=production
APP_DEBUG=false
APP_LOCALE=uz
APP_FALLBACK_LOCALE=en
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=focus
DB_USERNAME=focus
DB_PASSWORD=CHANGE_ME

SESSION_DRIVER=file
SESSION_LIFETIME=480
CACHE_STORE=file
QUEUE_CONNECTION=sync
API_TOKEN_TTL_DAYS=30
EOF
  echo "$KEYS" | grep -E '^(#|LOCK_SIGNING_)' >> .env
  echo ">>> Endi .env dagi APP_URL, DB_DATABASE, DB_USERNAME, DB_PASSWORD ni to'g'rilang (nano .env), so'ng qayta ishga tushiring: bash deploy/install.sh $TARGET"
  exit 0
fi

echo "== Composer (production)"
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

mkdir -p storage/app/private
chmod -R ug+rwX storage bootstrap/cache
echo "== Tayyor. Birinchi admin:  php artisan focus:seed-admin +998901234567"
echo "== Cron (aaPanel > Cron):    * * * * *  cd $TARGET && php artisan focus:tick"
