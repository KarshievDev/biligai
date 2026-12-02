/** Server qaytaradigan texnik kodlarni foydalanuvchiga o'zbekcha ko'rsatish. */
const STATUS: Record<string, string> = {
  ACTIVE: 'Faol',
  BLOCKED: 'Bloklangan',
  PENDING: 'Kutilmoqda',
  APPROVED: 'Tasdiqlangan',
  REJECTED: 'Rad etilgan',
  PRESENT: 'Keldi',
  ABSENT: 'Kelmadi',
  LATE: 'Kechikdi',
  PLANNED: 'Rejada',
  SCHEDULED: 'Rejada',
  UPCOMING: 'Kutilmoqda',
  LIVE: 'Davom etmoqda',
  IN_PROGRESS: 'Davom etmoqda',
  ENDED: 'Tugagan',
  FINISHED: 'Tugagan',
  COMPLETED: 'Tugagan',
  CANCELED: 'Bekor qilingan',
  CANCELLED: 'Bekor qilingan',
  DONE: 'Bajarilgan',
  SKIPPED: "O'tkazib yuborilgan",
  SUBMITTED: 'Topshirilgan',
  GRADED: 'Baholangan',
  MISSED: 'Topshirilmagan',
  LOCKED: 'Bloklangan',
  UNLOCKED: 'Ochilgan',
  FAILED: 'Xatolik',
};

const ROLE: Record<string, string> = {
  SUPERADMIN: 'Bosh administrator',
  DIRECTOR: 'Direktor',
  ADMIN: 'Administrator',
  TEACHER: "O'qituvchi",
  STUDENT: "O'quvchi",
  PARENT: 'Ota-ona',
  LEARNER: "Mustaqil o'quvchi",
};

const GRADE_KIND: Record<string, string> = {
  ACTIVITY: 'Faollik',
  HOMEWORK: 'Uyga vazifa',
  EXAM: 'Imtihon',
};

const LOCK_MODE: Record<string, string> = {
  ANDROID_DEVICE_OWNER: "To'liq nazorat (Android)",
  ANDROID_ACCESSIBILITY: 'Maxsus imkoniyatlar (Android)',
  IOS_MDM_SINGLE_APP: 'Yagona ilova rejimi (iOS)',
  IOS_SCREENTIME: 'Ekran vaqti (iOS)',
  NONE: "Bloklash yo'q",
};

const pick = (map: Record<string, string>) => (code: string | null | undefined): string =>
  code ? (map[code] ?? code) : '—';

export const uz = {
  status: pick(STATUS),
  role: pick(ROLE),
  gradeKind: pick(GRADE_KIND),
  lockMode: pick(LOCK_MODE),
};
