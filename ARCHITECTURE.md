# ARCHITECTURE — SRM / LMS + Classroom Phone Focus

> Holat: **1-bosqich (loyihalash)**. Kod hali yozilmagan. Bu hujjat tasdiqlangach 2-bosqichga o'tiladi.
> Batafsil: [DB sxema](docs/DB_SCHEMA.md) · [API & WebSocket](docs/API.md) · [Native bloklash](docs/NATIVE_LOCK.md)

## 0. JORIY STEK (foydalanuvchi qarori, 1-bosqich hujjatidan USTUN)

Quyidagi bo'limlardagi NestJS/Next.js/Redis/WebSocket/MinIO/Flutter eslatmalari **eskirgan**. Amaldagi stek:

| Qatlam | Amalda |
|---|---|
| Backend + Veb | **PHP 8.2 + Laravel 12**, veb-panel Blade (server-render + oz JS), REST API `/api/v1` |
| DB | **MySQL 8 / MariaDB** (bigint ID, UTC `DATETIME`); Redis YO'Q |
| Real-time | **Polling** (monitor 3 s, telefon heartbeat ~10–15 s, ota-ona 10 s) + Expo Push tezlashtiruvchi; WebSocket yo'q |
| Fon vazifalar | aaPanel Cron: `php artisan focus:tick` har daqiqa (ichida 10 s qadam) + so'rov paytida "lazy" tekshiruv |
| QR secret / capture nonce / rate limit | DB (`lesson_sessions.qr_secret`, Crypt) / Laravel Cache (file) / RateLimiter |
| QR token | `v1.{sessionId}.{slot}.{hmac}` (nonce yo'q; secret sessiyaga xos, slot vaqtdan) |
| Fayllar | `storage/app/private` (S3 keyin) |
| Imzo | Ed25519 (libsodium), `LockPolicy::sign` |
| Mobil | **Expo (React Native)** + Kotlin/Swift Expo Modules (custom dev client / EAS Build) |
| Deploy | Timeweb Cloud + aaPanel, `deploy/install.sh` — [docs/DEPLOY_AAPANEL.md](docs/DEPLOY_AAPANEL.md) |

Lock/QR/fail-safe **mantiqi** (§5–§6) o'zgarmagan; faqat "WS orqali" ko'rsatilgan joylar polling'ga almashgan. Maksimal kechikish: override/dars tugashi telefonga ≤ ~15 s (offline taymer baribir kafolat).

## 1. Maqsad va asosiy tamoyillar

1. **Server — haqiqat manbai**, lekin **telefon serverga qaram bo'lmasdan o'zi blokdan chiqa oladi** (offline fail-safe).
2. **Fail-safe > Fail-secure:** xato holatda o'quvchi telefoni abadiy qulflanib qolmasligi kerak. Har bir lock'ning mutlaq yuqori chegarasi (`hard_cap`) bor.
3. **Platforma cheklovlari haqida halol bo'lish:** BYOD telefonda 100% bloklashni hech qanday ilova kafolatlay olmaydi (qarang §8). Tizim *enforcement darajasini* (`enforcement_mode`) qurilma bo'yicha qayd etadi va o'qituvchi/ota-onaga ko'rsatadi.
4. **Multi-tenant:** har bir jadvalda `center_id`; bir deployment bir nechta o'quv markaziga xizmat qiladi.
5. **Audit:** darsni boshlash, override, lock/unlock, baho o'zgarishi — barchasi `audit_logs` / `lock_events` da.

## 2. Texnologik stek (tasdiqlangan default)

| Qatlam | Tanlov | Sabab |
|---|---|---|
| Backend | **NestJS (TS)** + **Prisma** + PostgreSQL 16 | Modul tuzilmasi, Guards/RBAC, WS gateway, Web bilan umumiy TS tiplari |
| Kesh / real-time | **Redis 7** (+ Socket.io Redis adapter) | QR secret, lesson state, presence, rate-limit |
| Fayllar | **MinIO / S3** (presigned URL) | Dars boshlash rasmi, materiallar, topshiriq fayllari |
| Web | **Next.js 15** App Router + Tailwind + TanStack Query | Admin, O'qituvchi, Ota-ona panellari |
| Mobile | **Expo (React Native)** + Kotlin (Android) / Swift (iOS) Expo Modules + config plugin'lar | *O'zgardi (foydalanuvchi qarori): Flutter o'rniga.* Expo Go emas — custom dev client / EAS Build. iOS extension target'lar (DeviceActivityMonitor, ShieldConfiguration) config plugin bilan qo'shiladi. `Platform Channel` = Expo Module (`requireNativeModule`) + event emitter |
| Push | FCM (Android + iOS APNs orqali) | Override / unlock / ota-ona bildirishnomalari |
| Monorepo | **pnpm workspaces + Turborepo** (Flutter alohida `apps/mobile`) | |
| CI | GitHub Actions | lint, test, build |

## 3. Monorepo struktura

```
project/
├─ CLAUDE.md
├─ ARCHITECTURE.md
├─ docs/
│  ├─ DB_SCHEMA.md
│  ├─ API.md
│  └─ NATIVE_LOCK.md
├─ package.json  pnpm-workspace.yaml  turbo.json
├─ docker-compose.yml            # postgres, redis, minio, mailhog
├─ packages/
│  ├─ contracts/                 # zod sxemalar + OpenAPI-dan generatsiya qilingan tiplar (api <-> web)
│  ├─ config/                    # eslint, tsconfig, prettier
│  └─ qr-token/                  # QR token sign/verify (api va testlar uchun umumiy)
├─ apps/
│  ├─ api/                       # NestJS
│  │  ├─ prisma/ (schema.prisma, migrations/, seed.ts)
│  │  └─ src/
│  │     ├─ main.ts  app.module.ts
│  │     ├─ common/ (guards, decorators, filters, interceptors, time/ServerClock)
│  │     ├─ auth/            # login, refresh, JWT, device binding
│  │     ├─ users/           # admin CRUD, profillar, parent-student link
│  │     ├─ academic/        # subjects, rooms, groups, schedule, exams
│  │     ├─ syllabus/        # ish reja, materiallar
│  │     ├─ grading/         # baholar
│  │     ├─ homework/        # vazifa, topshirish, testlar
│  │     ├─ lessons/         # lesson + live session lifecycle
│  │     ├─ qr/              # dinamik QR generatsiya/verify
│  │     ├─ attendance/
│  │     ├─ lock/            # lock sessions, policy imzolash, override, heartbeat
│  │     ├─ contacts/        # whitelist kontaktlar + ota-ona tasdig'i
│  │     ├─ devices/         # qurilma ro'yxati, MDM hook
│  │     ├─ files/           # presigned upload, watermark
│  │     ├─ notifications/   # push + in-app
│  │     ├─ realtime/        # Socket.io gateways
│  │     └─ scheduler/       # BullMQ: auto-end lesson, reminders
│  ├─ web/                       # Next.js
│  │  └─ src/app/ (admin/, teacher/, parent/, (auth)/)
│  └─ mobile/                    # Flutter
│     ├─ lib/ (core/, features/{student,teacher,parent,auth}/, platform/lock_channel.dart)
│     ├─ android/app/src/main/kotlin/.../lock/   # qarang NATIVE_LOCK.md
│     └─ ios/ (Runner/, FocusShield/ (DeviceActivityMonitor ext), ShieldConfiguration/, ShieldAction/)
└─ infra/ (Dockerfiles, k8s/compose prod, nginx)
```

## 4. Rollar (RBAC)

`ADMIN`, `TEACHER`, `STUDENT`, `PARENT`. Guard'lar 3 qavatli:
1. **Role guard** (`@Roles()`),
2. **Tenant guard** (`center_id` JWT'dan, har query'ga majburiy),
3. **Resource guard** (o'qituvchi faqat o'z guruhi; ota-ona faqat `parent_students` orqali bog'langan farzand; o'quvchi faqat o'zi).

JWT access (15 min) + refresh (30 kun, rotation, `device_id` ga bog'langan, hash qilib saqlanadi).

## 5. Asosiy Live Flow

### 5.1 Dars boshlash (o'qituvchi)
```
POST /lessons/:id/sessions/start   {photoUploadId}
 1. Guard: o'qituvchi shu darsning o'qituvchisi, dars bugun va oynada (planned_start ± 15 min)
 2. Rasm: mobil/web faqat getUserMedia / camera plugin; server tekshiradi:
      - presigned upload `purpose=lesson_start_photo`
      - server_captured_at = server vaqti (klient vaqti ishonchsiz), sha256, EXIF/device meta, watermark (o'qituvchi, guruh, server vaqt) server tomonda qo'shiladi
      - galereya taqiqi: klient faqat live capture; server `capture_nonce` (bir martalik, 60s) talab qiladi → eski rasmni yuklash ishlamaydi
 3. lesson_sessions yaratiladi (status=LIVE), planned_end_at = lesson.planned_end_at
 4. Redis: session:{id}:qr_secret (32B random), session:{id}:state
 5. Davomat qatorlari: barcha guruh o'quvchilari uchun yaratiladi (default ABSENT, "belgilanmagan" = null status)
 6. WS: `lesson.started` → guruh o'quvchilari + ota-onalar
 7. Push: ota-onaga "dars boshlandi" (kelmaganlar uchun keyinroq)
```

### 5.2 Dinamik QR
Token: `v1.<session_id>.<slot>.<nonce>.<hmac>` bu yerda
- `slot = floor(server_unix / 20)` (har **20 s**), `nonce` = 8B random (Redis'da `session:{id}:nonce:{slot}`, TTL 60s),
- `hmac = HMAC-SHA256(qr_secret, "v1|session_id|slot|nonce")`.
- Teacher klienti `WS qr.tick` orqali yangi token oladi (yoki `GET /sessions/:id/qr`), ekranda 20 s taymer bilan chiqaradi.
- Verify: `slot ∈ {current, current-1}` (≈ 20–40 s grace), HMAC mos, nonce Redis'da bor, sessiya LIVE.
- **Screenshot/relay himoyasi:** qisqa TTL + token faqat `lesson_session` ga tegishli o'quvchi (guruh a'zosi) tomonidan skaner qilinishi + har o'quvchi uchun bitta `lock_session` + o'qituvchi live monitorda ko'radi + ixtiyoriy qo'shimcha signal (xona Wi-Fi SSID/BSSID, BLE beacon, GPS radius — `rooms.proximity_rules`, default o'chiq).
- Rate limit: o'quvchi/daqiqa 10 urinish; barcha urinishlar `qr_scan_attempts` da.

### 5.3 Skaner → Lock
```
POST /lessons/sessions/:id/scan {qrToken, deviceId, enforcementCapabilities}
 1. Verify QR (§5.2) + o'quvchi guruh a'zosi + sessiya LIVE + qurilma shu foydalanuvchiga ro'yxatdan o'tgan
 2. Attendance: PRESENT (yoki planned_start+late_after dan keyin LATE), source=QR
 3. lock_sessions yaratiladi (status=PENDING)
 4. Javob: signed LockPolicy (§6) — Ed25519 imzo, server public key ilovada pin qilingan
 5. Klient native lock'ni yoqadi → POST /lock/:id/ack {enforcement_mode, ok} → status=LOCKED
 6. WS: `student.locked` → o'qituvchi, `parent.child.locked` → ota-ona; push ota-onaga
```
Agar `ack` 30 s ichida kelmasa → status=FAILED, o'qituvchiga ko'rinadi ("Lock yoqilmadi").

### 5.4 Darsni yakunlash
- **Qo'lda:** `POST /lessons/sessions/:id/end` yoki **avtomatik:** BullMQ delayed job `planned_end_at` da.
- Server: sessiya ENDED, barcha `lock_sessions` → UNLOCKED(reason), WS `lesson.ended` (room `session:{id}`) + **FCM high-priority data push** (WS uzilgan telefonlar uchun).
- Telefon ham lokal taymer bilan o'zi chiqadi (§6) — server xabari "tezlashtiruvchi", lekin zarur emas.

### 5.5 Override
`POST /lock/sessions/:lockId/override` (bitta o'quvchi) va `POST /lessons/sessions/:id/override` (butun guruh):
sabab majburiy → `lock_events` + `audit_logs`; WS `lock.override` + FCM; ota-onaga bildirishnoma. Telefon oflayn bo'lsa — fail-safe taymer ishlaydi; qo'shimcha: **offline unlock code** (ota-ona/o'qituvchi ko'rsatadigan TOTP-ga o'xshash 8 xonali kod, `lock_session.override_secret` bilan) — *ochiq savol Q4*.

## 6. LockPolicy va Offline Fail-Safe

Server telefonga beradigan imzolangan JSON:

```json
{
  "v": 1,
  "lock_session_id": "uuid",
  "lesson_session_id": "uuid",
  "student_id": "uuid",
  "issued_server_time_ms": 1767000000000,
  "remaining_ms": 4800000,
  "hard_cap_ms": 10800000,
  "allow": {
    "emergency_numbers": ["101","102","103","112"],
    "whitelist": [{"label":"Ota","e164":"+998901234567"}],
    "sms": true,
    "materials": false
  },
  "nonce": "..."
}
```
Imzo: Ed25519 (server private key KMS/secret; public key ilovada pin).

**Muddatni hisoblash (anti-cheat):**
- Qabul vaqtida klient `t0 = SystemClock.elapsedRealtime()` (Android) / `ProcessInfo.systemUptime` / `DispatchTime.uptimeNanoseconds` (iOS) ni oladi.
- `unlock_at_elapsed = t0 + remaining_ms − rtt/2`. Soatni qo'lda o'zgartirish **monotonic soatga ta'sir qilmaydi**.
- Qo'shimcha `unlock_at_wall` saqlanadi (shifrlangan: Android Keystore AES-GCM / iOS Keychain) — *faqat reboot'dan keyin* ishlatiladi, chunki `elapsedRealtime` reboot'da nolga tushadi.
- **Reboot:** `BOOT_COMPLETED` → agar `unlock_at_wall > now_wall` va `now_wall` mantiqiy (`≤ stored_issue_wall + hard_cap`) → lock tiklanadi; qolgan vaqt wall-clock bo'yicha qayta hisoblanib yangi `unlock_at_elapsed` olinadi. Internet bo'lsa — darhol serverdan `GET /lock/:id/state` + vaqt sinxroni.
- **Hard cap:** `lock_started_wall + hard_cap_ms` dan keyin (wall yoki elapsed qaysi biri oldin bo'lsa) *har holda* ochiladi. Reboot + soat o'zgartirish orqali o'tib ketish xavfi **bor** (oflayn bo'lsa) — qabul qilingan trade-off: o'quvchi faqat *oldinga* surib erta ochilishi mumkin; bu `time_changed` hodisasi sifatida qayd qilinadi va internet paydo bo'lishi bilan serverga yuboriladi (o'qituvchi/ota-onaga ogohlantirish).
- Taymer mexanizmlari (ko'p qavatli): `AlarmManager.setExactAndAllowWhileIdle` + `WorkManager` backup + in-process `Handler`; iOS: `DeviceActivitySchedule` + `BGTaskScheduler`.
- `ACTION_TIME_CHANGED` / `ACTION_TIMEZONE_CHANGED` / `AUTO_TIME` o'zgarishi kuzatiladi → `lock_events`.

## 7. Real-time (Socket.io) — qisqacha

Namespace `/rt`, auth: JWT handshake. Roomlar: `user:{id}`, `session:{lessonSessionId}` (o'qituvchi + lock bo'lgan o'quvchilar), `group:{id}`, `child:{studentId}` (ota-onalar).
Eventlar (to'liq ro'yxat [docs/API.md](docs/API.md) da): `lesson.started`, `lesson.ended`, `qr.tick`, `student.scanned`, `student.locked`, `student.unlocked`, `student.tamper`, `lock.override`, `attendance.updated`, `notification.new`.
WS — bu qulaylik; muhim signallar har doim **FCM data push + polling fallback** bilan ham yetkaziladi.

## 8. Platforma imkoniyatlari va cheklovlari (qisqa xulosa)

| Imkoniyat | Android Device Owner | Android BYOD (Accessibility) | iOS MDM Supervised | iOS BYOD (Screen Time) |
|---|---|---|---|---|
| Boshqa ilovalarni bloklash | ✅ to'liq (Lock Task) | ⚠️ overlay+qaytarish, foydalanuvchi o'chirib qo'yishi mumkin | ✅ Single App Mode | ⚠️ Shield; foydalanuvchi Screen Time ruxsatini Settings'dan qaytarib olishi mumkin |
| Status bar / Home / Recents | ✅ | ❌ (faqat reaktiv) | ✅ | ❌ |
| Uninstall/Force Stop oldini olish | ✅ | ❌ (DeviceAdmin faqat uninstall'ni qiyinlashtiradi) | ✅ (MDM) | ❌ |
| Kiruvchi qo'ng'iroq whitelist | ✅ CallScreeningService | ✅ CallScreeningService (rol so'raladi) | ⚠️ cheklangan | ❌ dasturiy emas — Focus qo'lda (Apple API yo'q) |
| SMS ruxsat, boshqa bildirishnomalar yashirish | ✅ DND | ✅ DND (policy access) | ⚠️ | ⚠️ Shield bildirishnomalarni emas, ilovalarni yopadi |
| Magazin | Enterprise/MDM | **Google Play AccessibilityService siyosati** xavfi → APK to'g'ridan-to'g'ri / managed distribution | MDM | **Apple `family-controls` entitlement** so'rovi kerak (TestFlight/App Store) |

Tizim har bir `device_registration` uchun `enforcement_mode` + `capabilities` yozadi va o'qituvchi live monitorida *"to'liq bloklangan" / "qisman" / "bloklanmagan"* deb ko'rsatadi. Tafsilot: [docs/NATIVE_LOCK.md](docs/NATIVE_LOCK.md).

## 9. Xavfsizlik

- Parollar: argon2id. Rate-limit (Redis), brute-force lock.
- Presigned URL qisqa TTL; rasm/materiallar xususiy bucket, faqat ruxsatli rollarga.
- Voyaga yetmaganlar ma'lumoti: ota-ona roziligi, ma'lumotni minimallashtirish (GPS/BLE default o'chiq), saqlash muddati (rasmlar 90 kun, sozlanadi). O'zbekiston "Shaxsiy ma'lumotlar to'g'risida"gi qonuni talablariga moslash — huquqshunos bilan tekshirilishi kerak.
- Whitelist kontaktlar: telefon raqami E.164, DB'da shifrlangan (pgcrypto/app-level AES), ota-ona tasdig'i (`PENDING_PARENT` → `APPROVED`).
- Native kanal: Platform Channel metodlari faqat ilova ichidan; policy imzosi tekshirilmasa lock yoqilmaydi/uzaytirilmaydi (replay oldini olish: `nonce` + `lock_session_id`).
- Play Integrity / App Attest — qurilma haqiqiyligi (2-fazadan keyin, ixtiyoriy).

## 10. Test strategiyasi (5-bosqich uchun reja)

- API: Jest unit + supertest e2e (testcontainers Postgres/Redis).
- QR: vaqt siljishi, takroriy, eskirgan, boshqa guruh, tugagan sessiya, begona sessiya secret.
- Native: Android instrumented (offline unlock, reboot, time change), iOS UI test + manual qurilma test matritsasi.
- Fail-safe stsenariylari: internet yo'q + app killed + reboot + soat oldinga/orqaga.

## 11. Bosqichlar xaritasi

1. ✅ Rejalashtirish (shu hujjatlar)
2. Backend core
3. Web panel
4. Mobile + native
5. Tekshiruv

## 12. Ochiq savollar (default taklif bilan)

| # | Savol | Default |
|---|---|---|
| Q1 | Backend: NestJS yoki FastAPI | **NestJS** |
| Q2 | Mobile: Flutter yoki React Native | **Flutter** |
| Q3 | Asosiy BYOD platforma Android bo'ladimi? iOS faqat MDM/Screen Time bilan "qisman"mi? | Android to'liq, iOS qisman |
| Q4 | Oflayn "favqulodda ochish kodi" kerakmi? | Ha, 8 xonali, o'qituvchi/ota-ona ko'radi |
| Q5 | Android distribution: Play Store (Accessibility siyosati xavfi) yoki to'g'ridan-to'g'ri APK / MDM | APK + Device Owner (markaz telefonlari) |
| Q6 | QR qo'shimcha proximity (Wi-Fi/BLE/GPS) | Default o'chiq, xona bo'yicha yoqiladi |
| Q7 | Til: UI o'zbek (lotin) + rus + ingliz | uz asosiy, ru/en keyin (i18n tayyor) |
| Q8 | Dars oynasi: o'qituvchi darsni qachon boshlay oladi | planned_start − 15 min … planned_end |
