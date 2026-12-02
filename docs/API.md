> **ESLATMA (joriy stek: PHP/Laravel + MySQL):** bu hujjat 1-bosqich dizayni. Amaldagi API yo'llari srm/routes/api.php da (ID'lar son, WebSocket yo'q — polling; GET /lessons/sessions/{id} monitor, POST /lock/{id}/heartbeat javobida unlockNow). Farqlar: ARCHITECTURE.md §0.

# API kontraktlari (REST + WebSocket)

Base: `/api/v1`. Auth: `Authorization: Bearer <jwt>`. Xatolar: `{ "error": { "code": "QR_EXPIRED", "message": "...", "details": {} } }`. Ro'yxatlar: `?page=&limit=` (cursor — 2-bosqichda aniqlanadi). Kontraktlar `packages/contracts` da zod bilan yoziladi, OpenAPI avtomatik generatsiya.

Rol belgisi: **A** admin, **T** o'qituvchi, **S** o'quvchi, **P** ota-ona.

## Auth
| Metod | Yo'l | Rol | Izoh |
|---|---|---|---|
| POST | /auth/login | * | `{phone, password, device?}` → access+refresh |
| POST | /auth/refresh | * | rotation |
| POST | /auth/logout | * | |
| POST | /auth/change-password | * | |
| GET | /me | * | profil + rol ma'lumotlari |
| POST | /me/devices | S,T,P | qurilma ro'yxatdan o'tkazish (platform, push_token, enforcement_mode, capabilities) |
| PATCH | /me/devices/:id | S,T,P | capabilities / push_token yangilash |

## Admin
| Metod | Yo'l | Izoh |
|---|---|---|
| CRUD | /admin/users (?role=) | foydalanuvchilar |
| POST/DELETE | /admin/students/:id/parents/:parentId | bog'lash |
| CRUD | /admin/subjects, /admin/rooms, /admin/groups | |
| PUT | /admin/groups/:id/students | a'zolar |
| CRUD | /admin/groups/:id/schedule-slots | |
| CRUD | /admin/lessons, /admin/exams | |
| GET | /admin/devices?studentId= | enforcement_mode ko'rish |
| POST | /admin/devices/:id/mdm-bind | MDM/Device Owner bog'lash (hook) |
| GET | /admin/audit-logs | |

## O'qituvchi
| Metod | Yo'l | Izoh |
|---|---|---|
| GET | /teacher/groups, /teacher/groups/:id (o'quvchilar, statistika) | |
| CRUD | /groups/:id/syllabus-topics | ish reja; PATCH status |
| CRUD | /materials | biriktirish (topic/lesson/group) |
| POST | /grades, PATCH /grades/:id | baho + izoh |
| GET | /groups/:id/gradebook | |
| CRUD | /homeworks; GET /homeworks/:id/submissions; POST /homework-submissions/:id/grade | |
| CRUD | /tests | |
| GET | /teacher/lessons?date= | bugungi darslar |

## Live dars
| Metod | Yo'l | Rol | Izoh |
|---|---|---|---|
| POST | /lessons/:id/capture-nonce | T | rasm uchun bir martalik nonce (60s) |
| POST | /files/presign | * | `{purpose, mime, size, captureNonce?}` → upload URL |
| POST | /lessons/:id/sessions/start | T | `{photoFileId, clientMeta}` → session |
| GET | /lessons/sessions/:id | T | holat, o'quvchilar, lock statuslari |
| GET | /lessons/sessions/:id/qr | T | joriy token + `expiresAt` (zaxira; asosan WS) |
| PUT | /lessons/:lessonId/attendance | T | `[{studentId,status,note}]` qo'lda |
| POST | /lessons/sessions/:id/end | T | darsni tugatish |
| POST | /lessons/sessions/:id/override | T | butun guruh `{reason, studentIds?}` |
| POST | /lock/sessions/:lockId/override | T | bitta o'quvchi `{reason}` |
| POST | /lessons/sessions/:id/scan | S | `{qrToken, deviceId}` → `{lockSession, policy, signature}` |
| POST | /lock/:lockId/ack | S | `{enforcementMode, ok, error?}` |
| POST | /lock/:lockId/heartbeat | S | `{elapsedMs, wallMs, state, tamper[]}` (har 60s, oflaynda navbatga olinadi) |
| POST | /lock/:lockId/events | S | batch lock_events (oflayn yig'ilganlar) |
| GET | /lock/:lockId/state | S | server holati (reboot/qayta ulanishda) + yangi vaqt sinxroni |
| POST | /lock/:lockId/unlock-report | S | lokal unlock (fail-safe) haqida hisobot |
| POST | /lock/:lockId/offline-code/verify | S | (Q4) |
| GET | /time | * | `{serverTimeMs}` — vaqt sinxroni |

## O'quvchi
| Metod | Yo'l | Izoh |
|---|---|---|
| GET | /student/dashboard | bugungi darslar, o'rtacha baho, davomat %, vazifalar, imtihonlar |
| GET | /student/schedule?from=&to= | |
| GET | /student/exams | |
| GET | /student/materials?groupId= | |
| GET | /student/homeworks; POST /homeworks/:id/submissions | topshirish |
| GET/POST/DELETE | /student/whitelist-contacts | ota-ona tasdig'iga yuboriladi |

## Guruh chati (STUDENT, TEACHER — faqat shu guruh a'zolari; admin/ota-ona kirmaydi)
- `GET /chat/groups` — chatlar: `{id,name,subject,unread,members,last,lastAt}`
- `GET /chat/groups/{id}/messages?afterId=&beforeId=&limit=` — polling (`afterId`) yoki tarix (`beforeId`); `{messages,hasMore}`
- `POST /chat/groups/{id}/messages` `{body?, fileId?, kind?: AUDIO|VIDEO, durationSec?}` — matn va/yoki fayl
- `DELETE /chat/groups/{id}/messages/{mid}` — o'zining xabari (o'qituvchi — istalgan); soft-delete + `audit_logs`
- `POST /chat/groups/{id}/read`, `GET /chat/groups/{id}/members`
- Fayl: avval `POST /files` (`purpose=CHAT`, maks 50 MB), keyin `fileId` bilan xabar. Turi (`IMAGE|VIDEO|AUDIO|FILE`) serverda mime bo'yicha. Yuklab olish `GET /files/{id}` — faqat shu chat a'zolari.
- Push: `CHAT_MESSAGE {groupId,messageId}` (DB bildirishnomasiz).

## Ota-ona
| Metod | Yo'l | Izoh |
|---|---|---|
| GET | /parent/children | |
| GET | /parent/children/:id/status | hozir darsdami, lock holati, enforcement_mode |
| GET | /parent/children/:id/attendance, /grades, /homeworks, /exams | |
| GET | /parent/whitelist-requests; POST .../:id/approve|reject | |
| GET/PUT | /notification-prefs | |

## WebSocket (Socket.io, namespace `/rt`)
Handshake: `auth: { token }`. Server → klient eventlari (payload qisqartirilgan):

| Event | Kimga | Payload |
|---|---|---|
| `lesson.started` | group, child:* | `{lessonId, sessionId, plannedEndAt}` |
| `qr.tick` | teacher | `{token, expiresAt}` (har 20s) |
| `student.scanned` | teacher | `{studentId, attendance, at}` |
| `student.locked` / `student.unlocked` | teacher, parent | `{studentId, lockId, mode, reason?}` |
| `student.tamper` | teacher | `{studentId, type, at}` |
| `lock.override` | student device | `{lockId, reason}` → lokal unlock |
| `lesson.ended` | session room, child:* | `{sessionId, endedAt, reason}` |
| `attendance.updated` | teacher, parent | |
| `notification.new` | user | |

Klient → server: `session.join {sessionId}`, `presence.ping`.
Barcha `lock.override` / `lesson.ended` signallari **FCM high-priority data push** bilan dublikatlanadi.

## Push turlari (ota-ona)
`CHILD_ABSENT`, `CHILD_LOCKED`, `CHILD_UNLOCKED`, `CHILD_OVERRIDE`, `GRADE_NEW` (past/yuqori chegara markaz sozlamasida), `HOMEWORK_MISSED`, `HOMEWORK_DUE_SOON`, `CONTACT_REQUEST`, `CHILD_TAMPER`.

## Ta'lim ekotizimi (`/api/v1`)
Ommaviy (token shart emas): `POST auth/register` {fullName, phone, password, role: LEARNER|TEACHER, specialty?, about?, experienceYears?} — LEARNER: token qaytadi; TEACHER: `202 {pending:true}` (kirish super admin tasdiqlagach; login `TEACHER_PENDING`/`TEACHER_REJECTED` xatosini beradi) · `GET catalog/home` · `GET catalog/categories` · `GET catalog/courses?q&categoryId&price=free|paid&level&centerId&sort=new|popular|price_asc|price_desc&page&limit` · `GET catalog/courses/{id}` (token bo'lsa `enrollment` ham).

Token bilan (LEARNER, STUDENT, TEACHER, PARENT, ADMIN): `POST courses/{id}/enroll` (bepul; pullik uchun `402 PAYMENT_REQUIRED`) · `POST courses/{id}/checkout` → `{orderId, amount, demo}` · `POST course-orders/{id}/confirm-demo` (faqat `BILLING_DEMO=true`) · `GET|POST courses/{id}/placement` (savollar to'g'ri javobsiz; `answers: {savolId: index}` → daraja) · `POST courses/{id}/level` {level} · `GET my/courses` · `GET courses/{id}/learn` (darslar: DONE|OPEN|LOCKED) · `GET course-lessons/{id}` (xato: `LESSON_LOCKED`, `LEVEL_REQUIRED`, `NOT_ENROLLED`) · `POST course-lessons/{id}/submit` {answers: {topshiriqId: index|matn}} → `{score, passed, results, nextLessonId, courseCompleted}`.

Darsxonam: `GET darsxona` · (faqat LEARNER) `POST darsxona/links` {phone, password} · `DELETE darsxona/links/{userId}` · `POST darsxona/links/{userId}/token` → ulangan markaz hisobi tokeni.
