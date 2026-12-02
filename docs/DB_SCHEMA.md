> **ESLATMA (joriy stek: PHP/Laravel + MySQL):** bu hujjat 1-bosqich dizayni. Amaldagi API yo'llari srm/routes/api.php da (ID'lar son, WebSocket yo'q — polling; GET /lessons/sessions/{id} monitor, POST /lock/{id}/heartbeat javobida unlockNow). Farqlar: ARCHITECTURE.md §0.

# DB sxema (PostgreSQL 16)

Konvensiyalar: PK `id uuid` (uuidv7), `created_at/updated_at timestamptz`, soft-delete faqat `users`, `groups` da (`deleted_at`). Har bir tenant jadvalida `center_id` (indekslangan, RLS ixtiyoriy). Vaqtlar UTC; dars jadvali `time` + markaz `timezone` (default `Asia/Tashkent`). Prisma sxemasi 2-bosqichda shu hujjatdan yoziladi.

## ER (qisqacha)

```
centers 1─* users 1─1 {teacher|student|parent}_profiles
parents *─* students   (parent_students)
groups *─* students    (group_students);  groups *─1 subjects, teacher, room
groups 1─* schedule_slots;  groups 1─* lessons 1─0..1 lesson_sessions 1─* lock_sessions *─1 device_registrations
lessons 1─* attendance;  lesson_sessions 1─1 lesson_start_photos
groups 1─* syllabus_topics 1─* materials
groups 1─* homeworks 1─* homework_submissions;  grades → (lesson|homework_submission|exam)
students 1─* whitelist_contacts
```

## 1. Identifikatsiya

**centers**: id, name, timezone, settings jsonb (late_after_min=10, lesson_start_window_min=15, lock_hard_cap_min=240, photo_retention_days=90), created_at.

**users**: id, center_id→centers, role enum(`ADMIN`,`TEACHER`,`STUDENT`,`PARENT`), full_name, phone_e164 (unique per center), email (nullable, unique per center), password_hash, status enum(`ACTIVE`,`BLOCKED`,`INVITED`), locale, avatar_file_id, last_login_at, deleted_at.

**teacher_profiles**: user_id PK/FK, bio, specialization.
**student_profiles**: user_id PK/FK, student_code (unique per center), birth_date, school_name.
**parent_profiles**: user_id PK/FK.

**parent_students**: parent_id, student_id (PK composite), relation enum(`FATHER`,`MOTHER`,`GUARDIAN`,`OTHER`), is_primary bool, can_approve_contacts bool default true.

**refresh_tokens**: id, user_id, device_registration_id?, token_hash, expires_at, revoked_at, replaced_by.

**device_registrations**: id, user_id, platform enum(`ANDROID`,`IOS`), device_uid (unique per user+platform), model, os_version, app_version, push_token, **enforcement_mode** enum(`ANDROID_DEVICE_OWNER`,`ANDROID_ACCESSIBILITY`,`IOS_MDM_SINGLE_APP`,`IOS_SCREENTIME`,`NONE`), capabilities jsonb (`{call_screening:true, dnd:true, lock_task:false, ...}`), is_managed bool, managed_by (mdm ref), last_seen_at, revoked_at. *Student bitta faol primary qurilma bilan* (partial unique index `WHERE is_primary AND revoked_at IS NULL`).

## 2. Akademik

**subjects**: id, center_id, name.
**rooms**: id, center_id, name, capacity, proximity_rules jsonb? (`{wifi_bssids:[], ble_uuid:"", geo:{lat,lng,radius_m}}`).
**groups**: id, center_id, name, subject_id, teacher_id→users, room_id?, starts_on, ends_on, status enum(`ACTIVE`,`ARCHIVED`), deleted_at.
**group_students**: group_id, student_id, joined_at, left_at (PK group_id+student_id+joined_at).
**schedule_slots**: id, group_id, weekday smallint(1–7), start_time time, end_time time, room_id?, valid_from date, valid_to date?.
**lessons**: id, center_id, group_id, slot_id?, teacher_id (o'rinbosar bo'lishi mumkin), room_id?, lesson_date date, planned_start_at timestamptz, planned_end_at timestamptz, topic_id?→syllabus_topics, topic_title (denorm), status enum(`SCHEDULED`,`LIVE`,`ENDED`,`CANCELLED`), unique(group_id, planned_start_at). *Lessons slotlardan cron orqali 14 kun oldindan generatsiya qilinadi; admin qo'lda ham qo'sha oladi.*
**exams**: id, center_id, group_id, subject_id, title, topics text, scheduled_at, duration_min, room_id?, max_score, status.

## 3. Ish reja va materiallar

**syllabus_topics**: id, group_id, order_no, title, description, planned_date?, status enum(`PLANNED`,`DONE`,`SKIPPED`), lesson_id? (qaysi darsda o'tilgan), done_at.
**materials**: id, center_id, owner_id (teacher), group_id?, topic_id?, lesson_id?, kind enum(`NOTE`,`FILE`,`LINK`,`EXERCISE`,`TEST`), title, body, file_id?, visible_to_students bool, **visible_during_lock** bool (dars paytida lock ekranda ko'rsatish), published_at.
**files**: id, center_id, owner_id, bucket, object_key, mime, size_bytes, sha256, purpose enum(`AVATAR`,`MATERIAL`,`HOMEWORK`,`SUBMISSION`,`LESSON_START_PHOTO`), status enum(`PENDING`,`READY`,`REJECTED`), created_at.

## 4. Baholash, uyga vazifa, testlar

**grades**: id, center_id, student_id, group_id, kind enum(`ACTIVITY`,`HOMEWORK`,`EXAM`), score numeric(6,2), max_score numeric(6,2), comment, lesson_id?, submission_id?, exam_id?, graded_by, graded_at. CHECK: kind ga mos bitta FK to'ldirilgan.
**homeworks**: id, center_id, group_id, lesson_id?, teacher_id, title, description, kind enum(`TEXT`,`FILE`,`TEST`), test_id?, due_at, max_score, assign_mode enum(`GROUP`,`INDIVIDUAL`), published_at.
**homework_targets**: homework_id, student_id (assign_mode=INDIVIDUAL uchun; GROUP da guruh a'zolari dinamik).
**homework_attachments**: homework_id, file_id.
**homework_submissions**: id, homework_id, student_id, text, status enum(`SUBMITTED`,`LATE`,`GRADED`,`RETURNED`), submitted_at, unique(homework_id, student_id).
**submission_files**: submission_id, file_id.
**tests**: id, center_id, owner_id, title, time_limit_min?, shuffle bool.
**test_questions**: id, test_id, order_no, type enum(`SINGLE`,`MULTI`,`TEXT`), body, options jsonb, correct jsonb, points.
**test_attempts**: id, test_id, homework_id?, student_id, answers jsonb, score, started_at, finished_at.

## 5. Live dars, davomat, QR

**lesson_sessions**: id, center_id, lesson_id (unique — bir darsga bitta faol sessiya), teacher_id, status enum(`LIVE`,`ENDED`), started_at (server), planned_end_at, ended_at?, ended_by?, end_reason enum(`TEACHER`,`AUTO_SCHEDULE`,`ADMIN`,`CANCELLED`)?, start_photo_id→lesson_start_photos, lock_options jsonb (`{materials_during_lock:false, allow_sms:true}`), qr_epoch int (secret rotatsiyasi uchun). *QR secret DB'da emas, Redis'da.*
**lesson_start_photos**: id, session_id (unique), file_id, server_captured_at, capture_nonce_used, device_meta jsonb (model, os, app_version, exif subset), sha256, watermark_text, geo jsonb?.
**attendance**: id, lesson_id, student_id, status enum(`PRESENT`,`ABSENT`,`LATE`), source enum(`QR`,`MANUAL`,`SYSTEM`), marked_by?, marked_at, note, unique(lesson_id, student_id).
**qr_scan_attempts**: id, lesson_session_id, student_id, device_id?, result enum(`OK`,`EXPIRED`,`BAD_SIGNATURE`,`NOT_IN_GROUP`,`SESSION_NOT_LIVE`,`ALREADY_LOCKED`,`RATE_LIMITED`,`PROXIMITY_FAILED`), ip, created_at.

## 6. Lock / Kontaktlar

**lock_sessions**: id, lesson_session_id, student_id, device_id, status enum(`PENDING`,`LOCKED`,`UNLOCKED`,`FAILED`), enforcement_mode (device'dan nusxa), locked_at?, planned_unlock_at, hard_cap_unlock_at, unlocked_at?, unlock_reason enum(`LESSON_ENDED`,`TEACHER_OVERRIDE`,`ADMIN_OVERRIDE`,`TIMER_FAILSAFE`,`OFFLINE_CODE`,`DEVICE_ERROR`)?, policy_hash, override_secret (shifrlangan), last_heartbeat_at, tamper_count int default 0, unique(lesson_session_id, student_id).
**lock_events** (append-only): id, lock_session_id, type enum(`ACK`,`HEARTBEAT`,`ESCAPE_ATTEMPT`,`ACCESSIBILITY_DISABLED`,`OVERLAY_REVOKED`,`TIME_CHANGED`,`REBOOT`,`NETWORK_LOST`,`NETWORK_RESTORED`,`UNLOCKED_LOCAL`,`FAILSAFE_TRIGGERED`), payload jsonb, device_elapsed_ms, device_wall_ms, server_received_at.
**whitelist_contacts**: id, student_id, label, phone_e164_enc (shifrlangan), phone_hash (qidirish uchun HMAC), is_emergency bool, status enum(`PENDING_PARENT`,`APPROVED`,`REJECTED`,`REMOVED`), requested_by, approved_by?, approved_at?. Maks. 10 ta/o'quvchi (sozlanadi). Davlat favqulodda raqamlari (101, 102, 103, 112) kod darajasida har doim ruxsat — jadvalda saqlanmaydi.

## 7. Umumiy

**notifications**: id, user_id, type, title, body, data jsonb, created_at, read_at?, push_status.
**notification_prefs**: user_id, type, push bool, in_app bool.
**audit_logs**: id, center_id, actor_id?, action, entity_type, entity_id, before jsonb?, after jsonb?, ip, user_agent, created_at.

## 8. Indekslar (asosiylari)

- `lessons(center_id, planned_start_at)`, `lessons(group_id, lesson_date)`
- `attendance(student_id, lesson_id)`; `grades(student_id, group_id, graded_at)`
- `lock_sessions(student_id, status) WHERE status IN ('PENDING','LOCKED')`
- `lock_events(lock_session_id, server_received_at)`
- `homework_submissions(homework_id, status)`; `homeworks(group_id, due_at)`
- `notifications(user_id, read_at, created_at)`

## 9. Redis kalitlari

| Kalit | Mazmun | TTL |
|---|---|---|
| `session:{id}:qr_secret` | 32B random | sessiya + 1h |
| `session:{id}:nonce:{slot}` | nonce | 60s |
| `session:{id}:state` | LIVE/ENDED, planned_end | sessiya + 1h |
| `lock:student:{id}` | faol lock_session_id | planned_end + hard_cap |
| `presence:{userId}` | WS ulanish | 90s |
| `rl:scan:{studentId}` | rate limit | 60s |
| `capture_nonce:{teacherId}` | rasm bir martalik nonce | 60s |
