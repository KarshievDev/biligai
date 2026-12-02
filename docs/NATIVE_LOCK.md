# Native bloklash arxitekturasi (Android Kotlin / iOS Swift)

**Expo (React Native) ↔ native:** `modules/focus-lock` — Expo Module (Kotlin: `FocusLockModule.kt`, Swift: `FocusLockModule.swift`), JS tomonda `requireNativeModule('FocusLock')` (buyruqlar) + `EventEmitter` (holat/tamper oqimi). Manifest ruxsatlari, servislar, receiver'lar va iOS extension target'lari **config plugin** (`app.plugin.js`) orqali prebuild'da qo'shiladi. **Expo Go'da ishlamaydi** — `expo-dev-client` + EAS Build (yoki lokal `expo prebuild`). **Barcha enforcement mantiqi native tomonda**; JS faqat UI. Lock JS runtime o'lsa (ilova yopilsa) ham davom etishi kerak. Quyida "Channel API" — shu native modul funksiyalari.

## 0. Umumiy holat mashinasi (ikkala platforma)

```
IDLE ──scan ok + policy verified──▶ ARMING ──native enforce ok──▶ LOCKED
LOCKED ──timer(elapsed) / server end / override / hard_cap──▶ UNLOCKING ──▶ IDLE
LOCKED ──reboot──▶ RESTORING ──policy valid──▶ LOCKED | (muddat o'tgan) ──▶ IDLE
```
Persistent store (shifrlangan): `lock_session_id`, `policy_json`, `signature`, `unlock_at_elapsed`, `boot_count_at_issue`, `unlock_at_wall`, `hard_cap_wall`, `issue_wall`, `enforcement_mode`.
**Unlock yo'li doim ishlashi shart:** har bir unlock sababi (taymer, server, override, hard cap, offline code, xatolik) mustaqil yo'l; biri ishlamasa boshqasi ishlaydi.

### Channel API
`prepare(capabilities)`, `engage(policyJson, signature)`, `disengage(reason)`, `getState()`, `requestPermissions(kind)`, `openCallScreeningRoleRequest()`, `syncTime(serverMs)`.

## 1. Android

### 1.1 Komponentlar (`android/app/src/main/kotlin/uz/.../lock/`)
| Fayl | Vazifa |
|---|---|
| `LockChannel.kt` | MethodChannel handler, EventChannel |
| `LockStateStore.kt` | EncryptedSharedPreferences / Keystore AES-GCM |
| `PolicyVerifier.kt` | Ed25519 imzo tekshirish (pinned public key) |
| `LockController.kt` | rejimni tanlaydi (Device Owner → LockTask, aks holda Accessibility), engage/disengage |
| `KioskActivity.kt` | lock ekrani (taymer, favqulodda qo'ng'iroq, ruxsat etilgan materiallar); `showWhenLocked`, `turnScreenOn` |
| `LockTaskManager.kt` | `DevicePolicyManager.setLockTaskPackages`, `startLockTask()`, `setLockTaskFeatures(...)` (HOME/OVERVIEW/NOTIFICATIONS o'chiriladi, `LOCK_TASK_FEATURE_SYSTEM_INFO` yoq emas) |
| `FocusAccessibilityService.kt` | foreground paketni kuzatish (`TYPE_WINDOW_STATE_CHANGED`), boshqa ilova/Settings → `KioskActivity` ga qaytarish (`GLOBAL_ACTION_HOME` + launch) |
| `OverlayBlocker.kt` | `TYPE_APPLICATION_OVERLAY` (SYSTEM_ALERT_WINDOW) — Settings/Installer ekranlarida to'siq |
| `AppDeviceAdminReceiver.kt` | `DeviceAdminReceiver`; Device Owner provisioning callbacklar |
| `FocusCallScreeningService.kt` | `CallScreeningService` — whitelist/favqulodda; qolganini `setDisallowCall(true).setRejectCall(true).setSkipNotification(true)` yoki `setSilenceCall(true)` (sozlanadi) |
| `DndController.kt` | `NotificationManager.setInterruptionFilter(INTERRUPTION_FILTER_PRIORITY)` + `NotificationManager.Policy` (calls: SELECTED/starred, messages: ANY, repeat callers: false); `isNotificationPolicyAccessGranted` so'raladi. Unlock'da oldingi filter tiklanadi |
| `UnlockScheduler.kt` | `AlarmManager.setExactAndAllowWhileIdle` (+ `USE_EXACT_ALARM`/`SCHEDULE_EXACT_ALARM`), `WorkManager` zaxira, in-process `Handler` |
| `BootReceiver.kt` | `BOOT_COMPLETED`, `LOCKED_BOOT_COMPLETED` (directBootAware), `MY_PACKAGE_REPLACED` → RESTORING |
| `TimeTamperReceiver.kt` | `ACTION_TIME_CHANGED`, `ACTION_TIMEZONE_CHANGED`; `Settings.Global.AUTO_TIME` kuzatuv |
| `HeartbeatWorker.kt` | tarmoq bor bo'lsa heartbeat + oflayn event navbatini yuborish; FCM bilan `lock.override`/`lesson.ended` |
| `LockFirebaseService.kt` | high-priority data push → `disengage()` |

### 1.2 Mode A — Device Owner (markaz qurilmalari, to'liq lock)
- Provisioning: QR (`adb`/`dpm set-device-owner` faqat test uchun) yoki zero-touch/Android Enterprise, factory reset'dan keyin. `DeviceAdminReceiver` komponenti manifestda.
- Lock Task: `dpm.setLockTaskPackages(admin, [pkg])`; `setLockTaskFeatures(admin, LOCK_TASK_FEATURE_NONE)` (+ `LOCK_TASK_FEATURE_HOME` kerak bo'lmasa o'chiq); `startLockTask()` `KioskActivity`dan. Qo'ng'iroq uchun dialer paketi `setLockTaskPackages` ga qo'shiladi (favqulodda qo'ng'iroq in-app `ACTION_CALL` intent bilan).
- Himoya: `setUninstallBlocked(admin, pkg, true)`, `addUserRestriction(DISALLOW_SAFE_BOOT, DISALLOW_FACTORY_RESET, DISALLOW_ADD_USER)` lock paytida; `setKeyguardDisabled`/`setStatusBarDisabled` (API 28+).
- Unlock: `stopLockTask()`, cheklovlar qaytariladi, `setLockTaskPackages([])`.

### 1.3 Mode B — BYOD fallback (Accessibility + Overlay + Screen Pinning)
- Foydalanuvchi qo'lda yoqadigan ruxsatlar (onboarding wizard): Accessibility service, "Display over other apps", Notification policy (DND), Call screening role (`RoleManager.ROLE_CALL_SCREENING`), exact alarm, battery optimization exemption, (ixtiyoriy) Device Admin.
- Mexanizm: Accessibility paket o'zgarishini ushlaydi → `KioskActivity` ni oldinga olib chiqadi; overlay Settings → Apps/Accessibility ekranlarini yopadi; `startLockTask()` (Screen Pinning, foydalanuvchi tasdig'i bilan) qo'shimcha qatlam sifatida.
- **Cheklovlar (hujjatlash shart):** foydalanuvchi Accessibility'ni o'chirsa/force-stop qilsa/safe mode ishlatsa to'liq bloklash yo'qoladi. Bunday hodisalar `ACCESSIBILITY_DISABLED`/`OVERLAY_REVOKED` sifatida o'qituvchiga (`student.tamper`) va ota-onaga yuboriladi. `enforcement_mode=ANDROID_ACCESSIBILITY` → monitorda "qisman".
- **Distribution xavfi:** Google Play `AccessibilityService` siyosati faqat nogironlar uchun vositalarga ruxsat beradi; BYOD fallback uchun APK to'g'ridan-to'g'ri yoki MDM-managed distribution tavsiya (Q5).

### 1.4 Qo'ng'iroq/SMS
- `CallScreeningService.onScreenCall(details)`: raqam `details.handle` → E.164 normalizatsiya → (a) davlat favqulodda raqamlari, (b) `whitelist` (policy'dagi E.164 yoki hash) bo'lsa — ruxsat; aks holda rad/ovozsiz. Faqat LOCKED holatda ishlaydi; boshqa vaqtda `CallResponse` bo'sh. Yashirin raqam — rad etiladi (sozlanadi).
- Chiquvchi qo'ng'iroq: `KioskActivity` ichidagi tugmalar faqat whitelist + favqulodda; tizim dialeri LockTask rejimida cheklanadi.
- SMS: DND `messages` ruxsat; SMS ilovasi (default) `LockTask` paketlariga kiritiladi (Mode A) — kiruvchi SMS bildirishnomasi ko'rinadi. Android Mode B da SMS ilova ochilishi bloklanadi (foreground kuzatuv), faqat bildirishnoma ko'rinadi — *bu cheklov mahsulot qarori sifatida tasdiqlanishi kerak*.
- Rad etilgan qo'ng'iroqlar call log'da (`setSkipCallLog(false)`, default) qoladi.

### 1.5 Fail-safe & Anti-cheat
1. `engage()` da `UnlockScheduler` 3 ta mustaqil mexanizm bilan o'rnatiladi: `unlock_at_elapsed`.
2. Tekshiruv har joyda: `SystemClock.elapsedRealtime() >= unlock_at_elapsed` yoki `now_wall >= hard_cap_wall`.
3. Reboot: `boot_count` (`Settings.Global.BOOT_COUNT`) o'zgargan → `elapsedRealtime` ishonchsiz → wall-clock + (internet bo'lsa) `GET /lock/:id/state`. Wall vaqt `issue_wall` dan *orqaga* ketgan bo'lsa → `TIME_CHANGED` event, qolgan vaqt `hard_cap` bilan cheklanadi.
4. Server vaqti: `/time` bilan `server_offset = serverMs − elapsedRealtime` har heartbeat'da yangilanadi.
5. Doze/App Standby: exact alarm + foreground service (`specialUse`/`systemExempted` — Android 14 talablari tekshiriladi) + battery exemption.
6. Har qanday exception `LockController` da → **disengage** (yopilish tomoniga xato), `UNLOCKED_LOCAL/DEVICE_ERROR` event.

## 2. iOS

### 2.1 Cheklovlar (asos)
App Store ilovasi foydalanuvchini o'z ichida majburan ushlab tura olmaydi. Faqat:
1. **Supervised + MDM** → Single App Mode (Autonomous Single App Mode ham mumkin: `UIAccessibility.requestGuidedAccessSession(enabled:)` faqat ASAM-ga ruxsat berilgan ilovalarga).
2. **BYOD** → Screen Time API (`FamilyControls`, `ManagedSettings`, `DeviceActivity`).

### 2.2 Target'lar (Xcode)
| Target | Vazifa |
|---|---|
| `Runner` | Flutter + `LockChannel.swift` (MethodChannel), `FocusController.swift`, `PolicyVerifier.swift` (CryptoKit Curve25519 imzo), `LockStore.swift` (Keychain) |
| `DeviceActivityMonitorExtension` | `intervalDidStart/End` — `DeviceActivitySchedule` bilan **oflayn avtomatik unlock** (`store.clearAllSettings()`), `eventDidReachThreshold` |
| `ShieldConfigurationExtension` | `ShieldConfigurationDataSource` — bloklangan ilovalar ekrani ("Dars tugaguncha: HH:MM") |
| `ShieldActionExtension` | `ShieldActionDelegate` — tugmalarni boshqarish |
| App Group `group.uz.xxx.focus` | extension'lar bilan umumiy holat (UserDefaults suite/Keychain group) |

### 2.3 Oqim (BYOD)
1. `AuthorizationCenter.shared.requestAuthorization(for: .individual)` (onboarding). Entitlement: `com.apple.developer.family-controls` — **Apple'dan alohida so'rov va tasdiq kerak** (distribution uchun).
2. `FamilyActivityPicker` (bir martalik): "barcha ilovalar" tanlovi `FamilyActivitySelection` sifatida saqlanadi (yoki `ManagedSettingsStore().shield.applicationCategories = .all(except: [])`, `webDomainCategories = .all()`).
3. `engage()`: `DeviceActivityCenter().startMonitoring(name, during: schedule)` — jadval `now ... unlock_at` (oflayn ham tugaydi) + `ManagedSettingsStore` shield. Telefon, Messages tizim ilovalari shield qilinmaydi.
4. `disengage()`/schedule end: `store.clearAllSettings()`.
- **Cheklov:** `.individual` ruxsatni foydalanuvchi Settings → Screen Time dan istalgan payt qaytarib olishi mumkin → iOS BYOD **"qisman"** (bu Apple'ning dizayni). Bolalar uchun `.child` ruxsat Family Sharing + ota-ona tasdig'i orqali — ota-ona iCloud oilasi bilan bog'langan bo'lishi kerak (kuchliroq himoya, lekin Apple ID tuzilmasiga bog'liq) — *mahsulot qarori kerak (Q3)*.
- Qo'shimcha: Shield "bildirishnomalarni" yashirmaydi; bildirishnoma cheklovi uchun Focus (Do Not Disturb) foydalanuvchi tomonidan sozlanadi (`Focus Filters` / `SetFocusFilterIntent` faqat ilova-ichi filtr; tizim Focus'ini dasturiy yoqish **mumkin emas**).

### 2.4 Qo'ng'iroq/SMS whitelist (iOS)
- `CallKit Call Directory Extension` faqat *aniq raqamlarni bloklash/identifikatsiya* qiladi (whitelist "hammasini bloklab, bu raqamlarga ruxsat" ni qo'llab-quvvatlamaydi) → to'liq whitelist **dasturiy mumkin emas**.
- Realistik yechim: onboarding'da o'quvchi/ota-ona uchun **"Dars" Focus** yaratish yo'riqnomasi (Allowed People = whitelist, Allowed Apps = Messages) + ilova `Focus` holatini (`INFocusStatusCenter`, ruxsat bilan) tekshiradi va monitorda ko'rsatadi.
- **Supervised + MDM:** Restrictions payload orqali cheklovlar (masalan, ilova bloklash, Single App Mode); ma'lum raqamlarni bloklash `Content Filter / Call Directory` bilan cheklangan. To'liq whitelist ham MDM bilan kafolatlanmaydi — hujjatda ochiq cheklov sifatida qoladi.
- Favqulodda qo'ng'iroq iOS da har doim ishlaydi (tizim darajasida).

### 2.5 MDM Single App Mode hook
`MdmBridge.swift`: protokol `ManagedLockProvider { func enter(policy) ; func exit() }`; implementatsiya `UIAccessibility.requestGuidedAccessSession` (ASAM) yoki MDM buyrug'ini kutadi (`EnableLostMode`/`Single App Mode` profile'ini server `POST /admin/devices/:id/mdm-bind` orqali MDM provayderiga yuboradi). MDM provayder tanlanmagan → interfeys + stub; 4-bosqichda tanlanadi.

### 2.6 iOS fail-safe
`DeviceActivitySchedule` tugashi oflayn unlock'ning asosiy yo'li; qo'shimcha `BGTaskScheduler` va ilova ochilganda `now ≥ unlock` tekshiruvi. Monotonic: `ProcessInfo.processInfo.systemUptime` (reboot'da nolga tushadi — `kern.boottime` bilan birga ishlatiladi).

## 3. Sinov matritsasi (5-bosqich)

| Stsenariy | Kutilgan natija |
|---|---|
| Wi-Fi/Data o'chiq, ilova yopilgan, `unlock_at` yetdi | Telefon ochiladi (Alarm/Schedule) |
| Soat +3 soat oldinga (auto-time o'chirilgan) | Monotonic bo'yicha ochilmaydi; `TIME_CHANGED` event |
| Reboot lock paytida | Lock tiklanadi / muddati o'tgan bo'lsa ochiq |
| Reboot + soat oldinga (oflayn) | Ochilishi mumkin (ma'lum cheklov), event qayd etiladi, hard_cap |
| O'qituvchi override, telefon online | < 3 s ichida ochiladi (WS yoki FCM) |
| Accessibility o'chirildi (Mode B) | `student.tamper` + lock ekrani qayta yoqishga urinadi |
| Raqam whitelist'da emas | Rad / ovozsiz; favqulodda raqam har doim o'tadi |
| Ilova force-stop (Mode B) | Alarm saqlanadi; ochilish tekshiruvi bajariladi; himoya yo'q (ma'lum) |
