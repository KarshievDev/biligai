export type Role = 'ADMIN' | 'TEACHER' | 'STUDENT' | 'PARENT';

export type EnforcementMode =
  | 'ANDROID_DEVICE_OWNER'
  | 'ANDROID_ACCESSIBILITY'
  | 'IOS_MDM_SINGLE_APP'
  | 'IOS_SCREENTIME'
  | 'NONE';

export type AttendanceStatus = 'PRESENT' | 'ABSENT' | 'LATE' | null;
export type LockStatus = 'PENDING' | 'LOCKED' | 'UNLOCKED' | 'FAILED';

export interface User {
  id: number;
  role: Role | 'LEARNER';
  fullName: string;
  phone: string;
  locale: string;
  centerId: number | null;
}

export interface LoginResponse {
  token: string;
  expiresAt: string;
  user: User;
}

export interface DeviceResponse {
  id: number;
  platform: 'ANDROID' | 'IOS';
  enforcementMode: EnforcementMode;
}

export interface TodayLesson {
  id: number;
  group: string;
  status: string;
  plannedStartAt: string;
  plannedEndAt: string;
  sessionId?: number | null;
}

export interface HomeworkItem {
  id: number;
  title: string;
  description: string | null;
  kind: string;
  dueAt: string;
  maxScore: number;
  submission?: {
    status: string;
    submittedAt: string;
  } | null;
}

export interface ExamItem {
  id: number;
  title: string;
  topics: string | null;
  scheduledAt: string;
  durationMin: number;
  result?: {
    score: number;
    maxScore: number;
  } | null;
}

export interface MaterialItem {
  id: number;
  kind: string;
  title: string;
  body: string | null;
  fileId: number | null;
  visibleDuringLock: boolean;
}

export interface ScheduleItem {
  id: number;
  plannedStartAt: string;
  plannedEndAt: string;
  status: string;
  group: string;
  subject: string;
  teacher: string;
  room: string | null;
}

export interface StudentDashboard {
  todayLessons: TodayLesson[];
  averageGradePercent: number | null;
  attendance: {
    total: number;
    percent: number | null;
    breakdown: Record<string, number>;
  };
  pendingHomeworks: HomeworkItem[];
  upcomingExams: ExamItem[];
}

export interface WhitelistContact {
  id: number;
  label: string;
  phone: string;
  status: 'PENDING_PARENT' | 'APPROVED' | 'REJECTED' | 'REMOVED';
  isEmergency: boolean;
}

export interface LockPolicy {
  v: number;
  lock_session_id: number;
  lesson_session_id: number;
  student_id: number;
  issued_server_time_ms: number;
  remaining_ms: number;
  hard_cap_ms: number;
  allow: {
    emergency_numbers: string[];
    whitelist: Array<{ label: string; e164: string }>;
    sms: boolean;
    materials: boolean;
  };
  offline_unlock_secret: string;
  nonce: string;
}

export interface ScanResponse {
  lockSessionId: number;
  attendance: 'PRESENT' | 'LATE';
  policy: LockPolicy;
  payload: string;
  signature: string;
}

export interface LockStateResponse {
  status: LockStatus;
  unlockNow: boolean;
  unlockReason: string | null;
  serverTimeMs: number;
  remainingMs: number;
  hardCapRemainingMs: number;
}

export interface TeacherLesson {
  id: number;
  plannedStartAt: string;
  plannedEndAt: string;
  status: string;
  group: { id: number; name: string };
  session: { id: number; status: string } | null;
}

export interface QrPayload {
  token: string;
  expiresAt: number;
  serverTimeMs: number;
}

export interface MonitorStudent {
  studentId: number;
  fullName: string;
  attendance: AttendanceStatus;
  lockId: number | null;
  lockStatus: LockStatus | null;
  enforcementMode: EnforcementMode | null;
  tamperCount: number;
  lastHeartbeatAt: string | null;
}

export interface LessonMonitor {
  session: {
    id: number;
    status: 'LIVE' | 'ENDED';
    lessonId: number;
    startedAt: string;
    plannedEndAt: string;
    serverTimeMs: number;
  };
  students: MonitorStudent[];
}

export interface TeacherGroupSummary {
  id: number;
  name: string;
  subject: string;
  studentsCount: number;
}

export interface SyllabusTopic {
  id: number;
  orderNo: number;
  title: string;
  description: string | null;
  status: 'PLANNED' | 'DONE' | 'SKIPPED';
  doneAt: string | null;
}

export interface TeacherGrade {
  id: number;
  studentId: number;
  studentName: string;
  kind: 'ACTIVITY' | 'HOMEWORK' | 'EXAM';
  score: number;
  maxScore: number;
  comment: string | null;
  gradedAt: string;
}

export interface HomeworkSubmissionItem {
  id: number;
  studentId: number;
  studentName: string;
  text: string | null;
  fileIds: number[];
  status: string;
  maxScore: number;
  submittedAt: string;
}

export interface TeacherHomework {
  id: number;
  title: string;
  description: string | null;
  kind: string;
  dueAt: string;
  maxScore: number;
  submissions: HomeworkSubmissionItem[];
}

export interface TeacherGroupDetail {
  group: { id: number; name: string; subject: string };
  stats: { averagePercent: number | null; attendancePercent: number | null };
  students: Array<{ id: number; fullName: string; phone: string }>;
  topics: SyllabusTopic[];
  grades: TeacherGrade[];
  homeworks: TeacherHomework[];
}

export interface ParentChild {
  id: number;
  fullName: string;
  relation: string;
}

export interface ChildStatus {
  inLesson: boolean;
  lessonGroup: string | null;
  lessonPlannedEndAt: string | null;
  lock: {
    id?: number;
    status: LockStatus;
    lockedAt: string | null;
    plannedUnlockAt: string | null;
    enforcementMode: EnforcementMode;
  } | null;
  device: {
    platform: 'ANDROID' | 'IOS';
    enforcementMode: EnforcementMode;
    lastSeenAt: string | null;
  } | null;
  online: boolean;
}

export interface ChildAttendance {
  summary: {
    total: number;
    percent: number | null;
    breakdown: Record<string, number>;
  };
  rows: Array<{
    id: number;
    status: string;
    source: string;
    markedAt: string;
    lessonStartAt: string;
    group: string;
  }>;
}

export interface ChildGrade {
  id: number;
  kind: string;
  score: number;
  maxScore: number;
  comment: string | null;
  gradedAt: string;
}

export interface WhitelistRequest {
  id: number;
  studentId: number;
  label: string;
  phone: string;
}

export interface NotificationItem {
  id: number;
  type: string;
  title: string;
  body: string;
  data: Record<string, unknown>;
  readAt: string | null;
  createdAt: string;
}

export interface AdminDashboard {
  counts: Record<Role, number>;
  groupsCount: number;
  liveSessionsCount: number;
  devicesCount: number;
}

export interface AdminUser {
  id: number;
  role: Role;
  fullName: string;
  phone: string;
  status: 'ACTIVE' | 'BLOCKED';
  studentCode: string | null;
  parents: Array<{ id: number; fullName: string; relation: string }>;
}

export interface AdminCatalog {
  subjects: Array<{ id: number; name: string }>;
  rooms: Array<{ id: number; name: string }>;
}

export interface AdminGroup {
  id: number;
  name: string;
  subject: string;
  teacher: string;
  room: string | null;
  studentsCount: number;
}

export interface AdminGroupDetail {
  group: { id: number; name: string };
  memberIds: number[];
  slots: Array<{ id: number; weekday: number; startTime: string; endTime: string; validFrom: string }>;
  lessons: Array<{ id: number; status: string; plannedStartAt: string; plannedEndAt: string }>;
}

export interface AdminExam {
  id: number;
  groupId: number;
  groupName: string;
  title: string;
  topics: string | null;
  scheduledAt: string;
  durationMin: number;
}

export interface AdminDevice {
  id: number;
  userId: number;
  userName: string;
  userRole: Role;
  platform: 'ANDROID' | 'IOS';
  model: string | null;
  osVersion: string | null;
  enforcementMode: EnforcementMode;
  lastSeenAt: string | null;
}

export interface AuditLogItem {
  id: number;
  action: string;
  entityType: string;
  entityId: number;
  actorName: string | null;
  createdAt: string;
}
