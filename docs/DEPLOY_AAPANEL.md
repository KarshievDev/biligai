# Deploy: Timeweb Cloud + aaPanel (PHP 8.2 + MySQL, Laravel 12)

Tizim bitta Laravel ilovasi: **veb-panel** (Blade) + **REST API** (`/api/v1`, mobil ilova va veb JS uchun). Node/Docker kerak emas.

> Serverga kirish ma'lumotlarini (SSH parol, kalit, DB paroli) menga yubormang — buyruqlarni o'zingiz bajarasiz.

## 0. aaPanel'da tayyorlash
| Nima | Qanday |
|---|---|
| **PHP 8.2 yoki 8.3** | App Store → PHP |
| PHP kengaytmalari | PHP → Install extensions: **fileinfo, gd, mbstring, openssl, pdo_mysql, sodium (odatda ichida), curl, zip** |
| **Disabled functions** | PHP → Disable functions ro'yxatidan **`proc_open`, `putenv`, `exec`** ni olib tashlang (Composer va artisan ularni ishlatadi) |
| **MySQL 8 / MariaDB 10.6+** | App Store → MySQL |
| **Composer** | aaPanel → PHP → Composer (yoki `curl -sS https://getcomposer.org/installer \| php`) |
| Nginx | aaPanel bilan |

PHP **CLI** versiyasi ham 8.2+ bo'lishi kerak: `php -v`. Boshqa versiya chiqsa: `/www/server/php/82/bin/php` ni to'liq yo'l bilan ishlating yoki `alias php=/www/server/php/82/bin/php`.

## 1. MySQL
aaPanel → **Database → Add database**: nom `focus`, foydalanuvchi `focus`, kuchli parol, **Access: Local (127.0.0.1)**, kodirovka `utf8mb4`. MySQL'ni tashqariga ochmang.

## 2. O'rnatish
Loyiha papkasini (shu repozitoriy, `srm/` va `deploy/` bilan) serverga yuklang, masalan `/root/focus-src`. Keyin:

```bash
cd /root/focus-src
bash deploy/install.sh /www/wwwroot/focus
```
Birinchi ishga tushirish Laravel 12 skeleton'ni yaratadi, bizning kodni ustiga qo'yadi, `.env` ni tayyorlaydi (kalitlar avtomatik) va to'xtaydi. So'ng:
```bash
nano /www/wwwroot/focus/.env      # APP_URL=https://panel.SIZNING-DOMEN.uz, DB_DATABASE/DB_USERNAME/DB_PASSWORD
bash deploy/install.sh /www/wwwroot/focus     # ikkinchi marta: composer, migrate, cache
cd /www/wwwroot/focus && php artisan focus:seed-admin +998901234567
```
Yangilash (kod o'zgarganda): `bash deploy/install.sh /www/wwwroot/focus` (`.env`, `storage/`, DB saqlanadi).

> `.env` dagi `LOCK_SIGNING_SECRET_KEY` — lock policy imzosi uchun maxfiy kalit. Zaxiralang va hech kimga bermang. `LOCK_SIGNING_PUBLIC_KEY` mobil ilovaga pin qilinadi.

## 3. Sayt (aaPanel → Website → Add site)
1. Domen: `panel.SIZNING-DOMEN.uz` (API ham shu domenda: `/api/v1`). PHP: 8.2. **Site root = `/www/wwwroot/focus/public`** (Running directory → `/public`, yoki sayt yaratgandan so'ng "Site directory" ni o'zgartiring). "Anti-XSS/open_basedir" cheklovini o'chiring (`.user.ini` ni olib tashlash tugmasi) — aks holda Laravel `storage/` ga yoza olmaydi.
2. **URL rewrite → Laravel 5** shablonini tanlang (yoki: `location / { try_files $uri $uri/ /index.php?$query_string; }`).
3. **SSL → Let's Encrypt**, **Force HTTPS**. HTTPS shart: brauzer kamerasi (dars boshlash) faqat HTTPS'da ishlaydi.
4. Nginx config'ga yuklash hajmi: `client_max_body_size 30m;` (rasm va fayllar uchun). PHP `upload_max_filesize` va `post_max_size` ≥ 30M.
5. Ruxsatlar: `chown -R www:www /www/wwwroot/focus/storage /www/wwwroot/focus/bootstrap/cache`.

Tekshiruv: `curl https://panel.SIZNING-DOMEN.uz/api/v1/time` → `{"serverTimeMs":...}`; brauzerda `/login`.

## 4. Cron (muhim: dars avtomatik tugashi va fail-safe)
aaPanel → **Cron → Shell Script**, har daqiqa:
```bash
cd /www/wwwroot/focus && php artisan focus:tick
```
Kunlik (03:30): `cd /www/wwwroot/focus && php artisan focus:cleanup` (eski rasm va tokenlarni tozalaydi).
`focus:tick` bir daqiqa ichida 6 marta (10 s qadam) ishlaydi. Qo'shimcha: telefon va o'qituvchi monitori so'rov yuborganda ham tekshiruv ishlaydi (`housekeepingThrottled`), shuning uchun cron to'xtasa ham dars tugashi kechikishi mumkin, lekin qurilmaning o'z offline taymeri baribir ochadi.

## 5. Real-time o'rniga polling
PHP-FPM uzoq WebSocket ulanishlari uchun mos emas, shuning uchun:
- O'qituvchi monitori `GET /lessons/sessions/{id}` ni 3 s da, QR ni slot tugashida so'raydi.
- Telefon `POST /lock/{id}/heartbeat` ni ~10–15 s da yuboradi, javobda `unlockNow` bo'ladi → override/dars tugashi ≤ ~15 s ichida yetib boradi. Push (Expo) tezlashtiruvchi, zarur emas.
- Ota-ona paneli holatni 10 s da yangilaydi.

## 6. Xavfsizlik va zaxira
- aaPanel panelga 2FA + IP cheklov; 3306 port tashqariga yopiq (Timeweb firewall).
- Zaxira: aaPanel → Cron → "Backup database" (kunlik) va `storage/app/private` (rasmlar/fayllar) papkasi.
- `.env` zaxirasi (APP_KEY o'zgarsa, shifrlangan telefon raqamlari va QR secretlar o'qilmaydi!). **APP_KEY ni hech qachon almashtirmang.**
- Server soati: `timedatectl set-ntp true`.
- `APP_DEBUG=false` bo'lib qolsin.

## 7. Ma'lum cheklovlar
- `focus:tick` har daqiqa; cron o'chsa avtomatik tugash faqat monitor/telefon so'rovlari bilan ishlaydi.
- QR kutubxonasi (`qrcode-generator`) CDN'dan (jsdelivr) yuklanadi. Offline muhit uchun faylni `public/assets/` ga ko'chirib, `teacher/session.blade.php` dagi `<script src>` ni almashtiring.
