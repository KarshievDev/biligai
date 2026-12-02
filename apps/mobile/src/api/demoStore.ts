import { computeOfflineCode } from '../lock/offlineCode';
import type {
  AdminCatalog,
  AdminDashboard,
  AdminDevice,
  AdminExam,
  AdminGroup,
  AdminGroupDetail,
  AdminUser,
  AttendanceStatus,
  AuditLogItem,
  ChildAttendance,
  ChildGrade,
  ChildStatus,
  DeviceResponse,
  EnforcementMode,
  ExamItem,
  HomeworkItem,
  LessonMonitor,
  LockPolicy,
  LockStateResponse,
  MaterialItem,
  NotificationItem,
  ParentChild,
  QrPayload,
  Role,
  ScanResponse,
  ScheduleItem,
  StudentDashboard,
  SyllabusTopic,
  TeacherGrade,
  TeacherGroupDetail,
  TeacherGroupSummary,
  TeacherHomework,
  TeacherLesson,
  User,
  WhitelistContact,
  WhitelistRequest,
} from '../types/api';

const nowIso = (offsetMin = 0) => new Date(Date.now() + offsetMin * 60_000).toISOString();
const DEMO_OVERRIDE_SECRET = 'demo_secret_key_for_offline_8digit_code';

const DEMO_USERS: Record<Role, User> = {
  STUDENT: {
    id: 101,
    role: 'STUDENT',
    fullName: 'Azizbek Karimov',
    phone: '+998901112233',
    locale: 'uz',
    centerId: 1,
  },
  TEACHER: {
    id: 201,
    role: 'TEACHER',
    fullName: 'Dilnoza Rahimova',
    phone: '+998902223344',
    locale: 'uz',
    centerId: 1,
  },
  PARENT: {
    id: 301,
    role: 'PARENT',
    fullName: 'Sherzod Karimov',
    phone: '+998903334455',
    locale: 'uz',
    centerId: 1,
  },
  ADMIN: {
    id: 401,
    role: 'ADMIN',
    fullName: 'Jasur Rahimov',
    phone: '+998904445566',
    locale: 'uz',
    centerId: 1,
  },
};

interface DemoState {
  currentUser: User;
  deviceId: number;
  enforcementMode: EnforcementMode;
  lessonStatus: 'SCHEDULED' | 'LIVE' | 'ENDED';
  sessionId: number;
  lessonStartedAt: string;
  lessonPlannedEndMs: number;
  lockId: number | null;
  lockStatus: 'PENDING' | 'LOCKED' | 'UNLOCKED' | 'FAILED' | null;
  lockReason: string | null;
  studentAttendance: Record<number, AttendanceStatus>;
  contacts: WhitelistContact[];
  notifications: NotificationItem[];
  submittedHomeworks: Record<number, { text: string; fileIds: number[]; status: string; submittedAt: string }>;
  topics: SyllabusTopic[];
  grades: TeacherGrade[];
  teacherHomeworks: TeacherHomework[];
  users: AdminUser[];
  catalog: AdminCatalog;
  groups: AdminGroup[];
  groupMembers: Record<number, number[]>;
  groupSlots: Record<number, Array<{ id: number; weekday: number; startTime: string; endTime: string; validFrom: string }>>;
  exams: AdminExam[];
  auditLogs: AuditLogItem[];
}

function createInitialState(): DemoState {
  return {
    currentUser: DEMO_USERS.STUDENT,
    deviceId: 501,
    enforcementMode: 'NONE',
    lessonStatus: 'LIVE',
    sessionId: 77,
    lessonStartedAt: nowIso(-10),
    lessonPlannedEndMs: Date.now() + 35 * 60_000,
    lockId: null,
    lockStatus: null,
    lockReason: null,
    studentAttendance: { 101: 'PRESENT', 102: 'PRESENT', 103: null },
    contacts: [
      { id: 1, label: 'Otam (Sherzod)', phone: '+998903334455', status: 'APPROVED', isEmergency: false },
      { id: 2, label: 'Onam (Malika)', phone: '+998905556677', status: 'PENDING_PARENT', isEmergency: false },
    ],
    notifications: [
      {
        id: 1,
        type: 'LESSON_STARTED',
        title: 'Dars boshlandi',
        body: 'Matematika-A guruhida jonli dars boshlandi. QR kodni skaner qiling.',
        data: { sessionId: 77 },
        readAt: null,
        createdAt: nowIso(-10),
      },
      {
        id: 2,
        type: 'GRADE_NEW',
        title: 'Yangi baho',
        body: 'Algebra nazorat ishi: 92 / 100 ball.',
        data: {},
        readAt: nowIso(-120),
        createdAt: nowIso(-180),
      },
    ],
    submittedHomeworks: {
      2: { text: 'Konspekt tayyor', fileIds: [], status: 'SUBMITTED', submittedAt: nowIso(-600) },
    },
    topics: [
      { id: 1, orderNo: 1, title: 'Kvadrat tenglamalar', description: 'Diskriminant va Viyet teoremasi', status: 'DONE', doneAt: nowIso(-2880) },
      { id: 2, orderNo: 2, title: 'Logarifmlar', description: 'Asosiy xossalar', status: 'PLANNED', doneAt: null },
    ],
    grades: [
      { id: 1, studentId: 101, studentName: 'Azizbek Karimov', kind: 'EXAM', score: 92, maxScore: 100, comment: "A'lo natija", gradedAt: nowIso(-180) },
      { id: 2, studentId: 102, studentName: 'Madina Sobirova', kind: 'ACTIVITY', score: 9, maxScore: 10, comment: 'Faol ishtirok', gradedAt: nowIso(-120) },
    ],
    teacherHomeworks: [
      {
        id: 1,
        title: 'Kvadrat tenglamalar — 15 ta misol',
        description: '45-betdan 1–15 misollarni yechib yuboring.',
        kind: 'FILE',
        dueAt: nowIso(1440),
        maxScore: 100,
        submissions: [
          {
            id: 10,
            studentId: 102,
            studentName: 'Madina Sobirova',
            text: 'Barcha misollar yechildi',
            fileIds: [701],
            status: 'SUBMITTED',
            maxScore: 100,
            submittedAt: nowIso(-30),
          },
        ],
      },
    ],
    users: [
      {
        id: 101,
        role: 'STUDENT',
        fullName: 'Azizbek Karimov',
        phone: '+998901112233',
        status: 'ACTIVE',
        studentCode: 'ST-101',
        parents: [{ id: 301, fullName: 'Sherzod Karimov', relation: 'FATHER' }],
      },
      { id: 102, role: 'STUDENT', fullName: 'Madina Sobirova', phone: '+998901112244', status: 'ACTIVE', studentCode: 'ST-102', parents: [] },
      { id: 103, role: 'STUDENT', fullName: 'Jasur Aliyev', phone: '+998901112255', status: 'ACTIVE', studentCode: 'ST-103', parents: [] },
      { id: 201, role: 'TEACHER', fullName: 'Dilnoza Rahimova', phone: '+998902223344', status: 'ACTIVE', studentCode: null, parents: [] },
      { id: 301, role: 'PARENT', fullName: 'Sherzod Karimov', phone: '+998903334455', status: 'ACTIVE', studentCode: null, parents: [] },
      { id: 401, role: 'ADMIN', fullName: 'Jasur Rahimov', phone: '+998904445566', status: 'ACTIVE', studentCode: null, parents: [] },
    ],
    catalog: {
      subjects: [
        { id: 1, name: 'Matematika' },
        { id: 2, name: 'Ingliz tili' },
      ],
      rooms: [
        { id: 1, name: '204-xona' },
        { id: 2, name: '108-xona' },
      ],
    },
    groups: [
      { id: 1, name: 'Matematika-A', subject: 'Matematika', teacher: 'Dilnoza Rahimova', room: '204-xona', studentsCount: 3 },
      { id: 2, name: 'Matematika-B', subject: 'Matematika', teacher: 'Dilnoza Rahimova', room: '108-xona', studentsCount: 2 },
    ],
    groupMembers: { 1: [101, 102, 103], 2: [102, 103] },
    groupSlots: {
      1: [
        { id: 1, weekday: 1, startTime: '14:00', endTime: '15:30', validFrom: '2026-09-01' },
        { id: 2, weekday: 3, startTime: '14:00', endTime: '15:30', validFrom: '2026-09-01' },
      ],
      2: [{ id: 3, weekday: 2, startTime: '16:00', endTime: '17:30', validFrom: '2026-09-01' }],
    },
    exams: [
      {
        id: 1,
        groupId: 1,
        groupName: 'Matematika-A',
        title: 'Oylik nazorat: Algebra',
        topics: 'Trigonometriya va logarifmlar',
        scheduledAt: nowIso(4320),
        durationMin: 60,
      },
    ],
    auditLogs: [
      { id: 1, action: 'LESSON_START', entityType: 'LessonSession', entityId: 77, actorName: 'Dilnoza Rahimova', createdAt: nowIso(-10) },
    ],
  };
}

let state: DemoState = createInitialState();

export function resetDemoState(role: Role): User {
  state.currentUser = DEMO_USERS[role];
  return state.currentUser;
}

export function buildDemoQr(): QrPayload {
  const nowMs = Date.now();
  const slot = Math.floor(nowMs / 20_000);
  return {
    token: `v1.${state.sessionId}.${slot}.demo_hmac_${slot}`,
    expiresAt: (slot + 1) * 20_000,
    serverTimeMs: nowMs,
  };
}

export const demoApi = {
  registerDevice(platform: 'ANDROID' | 'IOS', enforcementMode: EnforcementMode): DeviceResponse {
    state.enforcementMode = enforcementMode;
    return { id: state.deviceId, platform, enforcementMode };
  },

  uploadFile(): { id: number; purpose: string; sizeBytes: number } {
    return { id: Math.floor(Date.now() % 100000), purpose: 'SUBMISSION', sizeBytes: 12480 };
  },

  studentDashboard(): StudentDashboard {
    return {
      todayLessons: [
        {
          id: 11,
          group: 'Matematika-A',
          status: state.lessonStatus,
          plannedStartAt: state.lessonStartedAt,
          plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
          sessionId: state.lessonStatus !== 'SCHEDULED' ? state.sessionId : null,
        },
        {
          id: 12,
          group: 'Ingliz tili B1',
          status: 'SCHEDULED',
          plannedStartAt: nowIso(120),
          plannedEndAt: nowIso(210),
          sessionId: null,
        },
      ],
      averageGradePercent: 89,
      attendance: { total: 24, percent: 92, breakdown: { PRESENT: 20, LATE: 2, ABSENT: 2 } },
      pendingHomeworks: demoApi.studentHomeworks().filter((h) => !h.submission),
      upcomingExams: demoApi.studentExams(),
    };
  },

  studentSchedule(): ScheduleItem[] {
    return [
      {
        id: 11,
        plannedStartAt: state.lessonStartedAt,
        plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
        status: state.lessonStatus,
        group: 'Matematika-A',
        subject: 'Matematika',
        teacher: 'Dilnoza Rahimova',
        room: '204-xona',
      },
      {
        id: 12,
        plannedStartAt: nowIso(120),
        plannedEndAt: nowIso(210),
        status: 'SCHEDULED',
        group: 'Ingliz tili B1',
        subject: 'Ingliz tili',
        teacher: 'Kamola Tursunova',
        room: '108-xona',
      },
    ];
  },

  studentHomeworks(): HomeworkItem[] {
    return [
      {
        id: 1,
        title: 'Kvadrat tenglamalar — 15 ta misol',
        description: "Darslikdagi 45-betdan 1–15 misollarni yechib, rasm yoki matn yuboring.",
        kind: 'FILE',
        dueAt: nowIso(1440),
        maxScore: 100,
        submission: state.submittedHomeworks[1] ?? null,
      },
      {
        id: 2,
        title: 'Logarifmlar takrorlash',
        description: 'Formulalarni konspekt qilish.',
        kind: 'TEXT',
        dueAt: nowIso(2880),
        maxScore: 50,
        submission: state.submittedHomeworks[2] ?? null,
      },
    ];
  },

  submitHomework(id: number, text: string, fileIds: number[]): { status: string } {
    state.submittedHomeworks[id] = { text, fileIds, status: 'SUBMITTED', submittedAt: nowIso(0) };
    const hw = state.teacherHomeworks.find((h) => h.id === id);
    if (hw) {
      hw.submissions.unshift({
        id: Date.now(),
        studentId: 101,
        studentName: 'Azizbek Karimov',
        text,
        fileIds,
        status: 'SUBMITTED',
        maxScore: hw.maxScore,
        submittedAt: nowIso(0),
      });
    }
    return { status: 'SUBMITTED' };
  },

  studentExams(): ExamItem[] {
    return state.exams.map((e) => ({
      id: e.id,
      title: e.title,
      topics: e.topics,
      scheduledAt: e.scheduledAt,
      durationMin: e.durationMin,
      result: e.id === 1 ? { score: 92, maxScore: 100 } : null,
    }));
  },

  studentMaterials(): MaterialItem[] {
    return [
      {
        id: 1,
        kind: 'NOTE',
        title: 'Asosiy formulalar jadvali',
        body: 'sin²(x) + cos²(x) = 1; log_a(b·c) = log_a(b) + log_a(c)',
        fileId: null,
        visibleDuringLock: true,
      },
      {
        id: 2,
        kind: 'LINK',
        title: 'Uyga vazifa namunasi',
        body: 'Darsdan keyin yechimlar bilan solishtiring.',
        fileId: null,
        visibleDuringLock: false,
      },
    ];
  },

  studentContacts(): WhitelistContact[] {
    return state.contacts.filter((c) => c.status !== 'REMOVED');
  },

  addContact(label: string, phone: string): WhitelistContact {
    const item: WhitelistContact = {
      id: Date.now(),
      label,
      phone,
      status: 'PENDING_PARENT',
      isEmergency: false,
    };
    state.contacts.push(item);
    return item;
  },

  removeContact(id: number): void {
    state.contacts = state.contacts.filter((c) => c.id !== id);
  },

  scanQr(sessionId: number, qrToken: string): ScanResponse {
    if (!qrToken.startsWith('v1.')) {
      throw new Error("QR format noto'g'ri (v1.{sessionId}.{slot}.{hmac} kutiladi)");
    }
    if (state.lessonStatus !== 'LIVE') {
      state.lessonStatus = 'LIVE';
      state.lessonPlannedEndMs = Date.now() + 35 * 60_000;
    }
    const lockId = 901;
    state.lockId = lockId;
    state.lockStatus = 'PENDING';
    state.lockReason = null;
    state.studentAttendance[101] = 'PRESENT';

    const nowMs = Date.now();
    const remainingMs = Math.max(60_000, state.lessonPlannedEndMs - nowMs);
    const policy: LockPolicy = {
      v: 1,
      lock_session_id: lockId,
      lesson_session_id: sessionId || state.sessionId,
      student_id: DEMO_USERS.STUDENT.id,
      issued_server_time_ms: nowMs,
      remaining_ms: remainingMs,
      hard_cap_ms: remainingMs + 15 * 60_000,
      allow: {
        emergency_numbers: ['101', '102', '103'],
        whitelist: state.contacts
          .filter((c) => c.status === 'APPROVED')
          .map((c) => ({ label: c.label, e164: c.phone })),
        sms: true,
        materials: true,
      },
      offline_unlock_secret: DEMO_OVERRIDE_SECRET,
      nonce: `demo-${nowMs}`,
    };
    return {
      lockSessionId: lockId,
      attendance: 'PRESENT',
      policy,
      payload: JSON.stringify(policy),
      signature: 'demo-ed25519-signature',
    };
  },

  ackLock(enforcementMode: EnforcementMode): LockStateResponse {
    state.lockStatus = 'LOCKED';
    state.enforcementMode = enforcementMode;
    return demoApi.lockState();
  },

  lockState(): LockStateResponse {
    const nowMs = Date.now();
    const ended = state.lessonStatus === 'ENDED' || state.lockStatus === 'UNLOCKED';
    return {
      status: state.lockStatus ?? 'UNLOCKED',
      unlockNow: ended,
      unlockReason: state.lockReason,
      serverTimeMs: nowMs,
      remainingMs: ended ? 0 : Math.max(0, state.lessonPlannedEndMs - nowMs),
      hardCapRemainingMs: ended ? 0 : Math.max(0, state.lessonPlannedEndMs + 15 * 60_000 - nowMs),
    };
  },

  unlockReport(reason: string): void {
    state.lockStatus = 'UNLOCKED';
    state.lockReason = reason;
  },

  verifyOfflineCode(code: string): LockStateResponse {
    const expected = computeOfflineCode(DEMO_OVERRIDE_SECRET, Date.now());
    const prev = computeOfflineCode(DEMO_OVERRIDE_SECRET, Date.now(), -1);
    if (code.trim() !== expected && code.trim() !== prev) {
      throw new Error("Oflayn kod noto'g'ri yoki muddati o'tgan");
    }
    state.lockStatus = 'UNLOCKED';
    state.lockReason = 'OFFLINE_CODE';
    return demoApi.lockState();
  },

  offlineCode(): { code: string; validForMs: number } {
    return {
      code: computeOfflineCode(DEMO_OVERRIDE_SECRET, Date.now()),
      validForMs: 600_000,
    };
  },

  teacherLessons(): TeacherLesson[] {
    return [
      {
        id: 11,
        plannedStartAt: state.lessonStartedAt,
        plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
        status: state.lessonStatus,
        group: { id: 1, name: 'Matematika-A' },
        session: state.lessonStatus !== 'SCHEDULED' ? { id: state.sessionId, status: state.lessonStatus } : null,
      },
      {
        id: 12,
        plannedStartAt: nowIso(90),
        plannedEndAt: nowIso(180),
        status: 'SCHEDULED',
        group: { id: 2, name: 'Matematika-B' },
        session: null,
      },
    ];
  },

  startLesson(): { sessionId: number; plannedEndAt: string; qr: QrPayload } {
    state.lessonStatus = 'LIVE';
    state.lessonStartedAt = nowIso(0);
    state.lessonPlannedEndMs = Date.now() + 45 * 60_000;
    return {
      sessionId: state.sessionId,
      plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
      qr: buildDemoQr(),
    };
  },

  monitor(): LessonMonitor {
    return {
      session: {
        id: state.sessionId,
        status: state.lessonStatus === 'ENDED' ? 'ENDED' : 'LIVE',
        lessonId: 11,
        startedAt: state.lessonStartedAt,
        plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
        serverTimeMs: Date.now(),
      },
      students: [
        {
          studentId: 101,
          fullName: 'Azizbek Karimov',
          attendance: state.studentAttendance[101] ?? null,
          lockId: state.lockId ?? 901,
          lockStatus: state.lockStatus ?? 'LOCKED',
          enforcementMode: state.enforcementMode,
          tamperCount: 0,
          lastHeartbeatAt: nowIso(0),
        },
        {
          studentId: 102,
          fullName: 'Madina Sobirova',
          attendance: state.studentAttendance[102] ?? 'PRESENT',
          lockId: 902,
          lockStatus: state.lessonStatus === 'ENDED' ? 'UNLOCKED' : 'LOCKED',
          enforcementMode: 'IOS_SCREENTIME',
          tamperCount: 0,
          lastHeartbeatAt: nowIso(-1),
        },
        {
          studentId: 103,
          fullName: 'Jasur Aliyev',
          attendance: state.studentAttendance[103] ?? null,
          lockId: null,
          lockStatus: null,
          enforcementMode: null,
          tamperCount: 0,
          lastHeartbeatAt: null,
        },
      ],
    };
  },

  setAttendance(items: Array<{ studentId: number; status: 'PRESENT' | 'ABSENT' | 'LATE' }>): void {
    for (const item of items) {
      state.studentAttendance[item.studentId] = item.status;
    }
  },

  overrideLock(): void {
    state.lockStatus = 'UNLOCKED';
    state.lockReason = 'TEACHER_OVERRIDE';
  },

  endLesson(): void {
    state.lessonStatus = 'ENDED';
    state.lockStatus = 'UNLOCKED';
    state.lockReason = 'LESSON_ENDED';
  },

  teacherGroups(): TeacherGroupSummary[] {
    return state.groups.map((g) => ({
      id: g.id,
      name: g.name,
      subject: g.subject,
      studentsCount: g.studentsCount,
    }));
  },

  teacherGroupDetail(groupId: number): TeacherGroupDetail {
    const g = state.groups.find((x) => x.id === groupId) ?? state.groups[0];
    const memberIds = state.groupMembers[g.id] ?? [101, 102];
    const students = state.users
      .filter((u) => u.role === 'STUDENT' && memberIds.includes(u.id))
      .map((u) => ({ id: u.id, fullName: u.fullName, phone: u.phone }));
    return {
      group: { id: g.id, name: g.name, subject: g.subject },
      stats: { averagePercent: 91, attendancePercent: 92 },
      students,
      topics: state.topics,
      grades: state.grades,
      homeworks: state.teacherHomeworks,
    };
  },

  addTopic(title: string, description?: string): SyllabusTopic {
    const t: SyllabusTopic = {
      id: Date.now(),
      orderNo: state.topics.length + 1,
      title,
      description: description ?? null,
      status: 'PLANNED',
      doneAt: null,
    };
    state.topics.push(t);
    return t;
  },

  setTopicStatus(topicId: number, status: 'PLANNED' | 'DONE' | 'SKIPPED'): void {
    state.topics = state.topics.map((t) =>
      t.id === topicId ? { ...t, status, doneAt: status === 'DONE' ? nowIso(0) : null } : t
    );
  },

  addGrade(studentId: number, kind: 'ACTIVITY' | 'HOMEWORK' | 'EXAM', score: number, maxScore: number, comment?: string): void {
    const st = state.users.find((u) => u.id === studentId);
    state.grades.unshift({
      id: Date.now(),
      studentId,
      studentName: st?.fullName ?? "O'quvchi",
      kind,
      score,
      maxScore,
      comment: comment ?? null,
      gradedAt: nowIso(0),
    });
  },

  addHomework(title: string, description: string | undefined, kind: 'TEXT' | 'FILE', dueAt: string, maxScore: number): void {
    state.teacherHomeworks.unshift({
      id: Date.now(),
      title,
      description: description ?? null,
      kind,
      dueAt,
      maxScore,
      submissions: [],
    });
  },

  gradeSubmission(submissionId: number, score: number, comment?: string): void {
    for (const hw of state.teacherHomeworks) {
      const sub = hw.submissions.find((s) => s.id === submissionId);
      if (sub) {
        sub.status = 'GRADED';
        demoApi.addGrade(sub.studentId, 'HOMEWORK', score, hw.maxScore, comment);
      }
    }
  },

  parentChildren(): ParentChild[] {
    return [{ id: 101, fullName: 'Azizbek Karimov', relation: "O'g'lim" }];
  },

  childStatus(): ChildStatus {
    return {
      inLesson: state.lessonStatus === 'LIVE',
      lessonGroup: state.lessonStatus === 'LIVE' ? 'Matematika-A' : null,
      lessonPlannedEndAt: state.lessonStatus === 'LIVE' ? new Date(state.lessonPlannedEndMs).toISOString() : null,
      lock:
        state.lockStatus === 'LOCKED'
          ? {
              id: state.lockId ?? 901,
              status: 'LOCKED',
              lockedAt: state.lessonStartedAt,
              plannedUnlockAt: new Date(state.lessonPlannedEndMs).toISOString(),
              enforcementMode: state.enforcementMode,
            }
          : null,
      device: {
        platform: 'IOS',
        enforcementMode: state.enforcementMode,
        lastSeenAt: nowIso(0),
      },
      online: true,
    };
  },

  childAttendance(): ChildAttendance {
    return {
      summary: { total: 24, percent: 92, breakdown: { PRESENT: 20, LATE: 2, ABSENT: 2 } },
      rows: [
        {
          id: 1,
          status: 'PRESENT',
          source: 'QR',
          markedAt: nowIso(-10),
          lessonStartAt: nowIso(-10),
          group: 'Matematika-A',
        },
        {
          id: 2,
          status: 'LATE',
          source: 'QR',
          markedAt: nowIso(-1440),
          lessonStartAt: nowIso(-1450),
          group: 'Ingliz tili B1',
        },
      ],
    };
  },

  childGrades(): ChildGrade[] {
    return state.grades
      .filter((g) => g.studentId === 101)
      .map((g) => ({
        id: g.id,
        kind: g.kind,
        score: g.score,
        maxScore: g.maxScore,
        comment: g.comment,
        gradedAt: g.gradedAt,
      }));
  },

  whitelistRequests(): WhitelistRequest[] {
    return state.contacts
      .filter((c) => c.status === 'PENDING_PARENT')
      .map((c) => ({ id: c.id, studentId: 101, label: c.label, phone: c.phone }));
  },

  decideContact(id: number, approve: boolean): void {
    state.contacts = state.contacts.map((c) =>
      c.id === id ? { ...c, status: approve ? 'APPROVED' : 'REJECTED' } : c
    );
  },

  notifications(): NotificationItem[] {
    return state.notifications;
  },

  markAllRead(): void {
    state.notifications = state.notifications.map((n) => ({ ...n, readAt: n.readAt ?? nowIso(0) }));
  },

  // ---- Admin ----
  adminDashboard(): AdminDashboard {
    const counts: Record<Role, number> = { ADMIN: 0, TEACHER: 0, STUDENT: 0, PARENT: 0 };
    for (const u of state.users) counts[u.role]++;
    return {
      counts,
      groupsCount: state.groups.length,
      liveSessionsCount: state.lessonStatus === 'LIVE' ? 1 : 0,
      devicesCount: 3,
    };
  },

  adminUsers(role?: Role, search?: string): AdminUser[] {
    return state.users.filter((u) => {
      if (role && u.role !== role) return false;
      if (search?.trim()) {
        const s = search.trim().toLowerCase();
        return u.fullName.toLowerCase().includes(s) || u.phone.toLowerCase().includes(s);
      }
      return true;
    });
  },

  createUser(payload: { role: Role; fullName: string; phone: string; studentCode?: string }): AdminUser {
    const created: AdminUser = {
      id: Date.now(),
      role: payload.role,
      fullName: payload.fullName,
      phone: payload.phone,
      status: 'ACTIVE',
      studentCode: payload.studentCode ?? null,
      parents: [],
    };
    state.users.unshift(created);
    return created;
  },

  toggleUser(id: number): { id: number; status: 'ACTIVE' | 'BLOCKED' } {
    let next: 'ACTIVE' | 'BLOCKED' = 'ACTIVE';
    state.users = state.users.map((u) => {
      if (u.id === id) {
        next = u.status === 'ACTIVE' ? 'BLOCKED' : 'ACTIVE';
        return { ...u, status: next };
      }
      return u;
    });
    return { id, status: next };
  },

  linkParent(studentId: number, parentId: number, relation: string): void {
    const p = state.users.find((u) => u.id === parentId);
    if (!p) return;
    state.users = state.users.map((u) =>
      u.id === studentId
        ? { ...u, parents: [...u.parents.filter((x) => x.id !== parentId), { id: parentId, fullName: p.fullName, relation }] }
        : u
    );
  },

  adminCatalog(): AdminCatalog {
    return state.catalog;
  },

  createSubject(name: string): { id: number; name: string } {
    const item = { id: Date.now(), name };
    state.catalog.subjects.push(item);
    return item;
  },

  createRoom(name: string): { id: number; name: string } {
    const item = { id: Date.now(), name };
    state.catalog.rooms.push(item);
    return item;
  },

  adminGroups(): AdminGroup[] {
    return state.groups;
  },

  createGroup(payload: { name: string; subjectId: number; teacherId: number; roomId?: number }): void {
    const subj = state.catalog.subjects.find((s) => s.id === payload.subjectId)?.name ?? 'Fan';
    const teacher = state.users.find((u) => u.id === payload.teacherId)?.fullName ?? "O'qituvchi";
    const room = state.catalog.rooms.find((r) => r.id === payload.roomId)?.name ?? null;
    const id = Date.now();
    state.groups.push({ id, name: payload.name, subject: subj, teacher, room, studentsCount: 0 });
    state.groupMembers[id] = [];
    state.groupSlots[id] = [];
  },

  adminGroupDetail(groupId: number): AdminGroupDetail {
    const g = state.groups.find((x) => x.id === groupId) ?? state.groups[0];
    return {
      group: { id: g.id, name: g.name },
      memberIds: state.groupMembers[g.id] ?? [],
      slots: state.groupSlots[g.id] ?? [],
      lessons: [
        {
          id: 11,
          status: state.lessonStatus,
          plannedStartAt: state.lessonStartedAt,
          plannedEndAt: new Date(state.lessonPlannedEndMs).toISOString(),
        },
      ],
    };
  },

  syncGroupStudents(groupId: number, studentIds: number[]): number {
    state.groupMembers[groupId] = studentIds;
    state.groups = state.groups.map((g) => (g.id === groupId ? { ...g, studentsCount: studentIds.length } : g));
    return studentIds.length;
  },

  addScheduleSlot(groupId: number, slot: { weekday: number; startTime: string; endTime: string; validFrom: string }): void {
    state.groupSlots[groupId] = [...(state.groupSlots[groupId] ?? []), { id: Date.now(), ...slot }];
  },

  adminExams(): AdminExam[] {
    return state.exams;
  },

  createExam(payload: { groupId: number; title: string; topics?: string; scheduledAt: string; durationMin: number }): void {
    const g = state.groups.find((x) => x.id === payload.groupId);
    state.exams.push({
      id: Date.now(),
      groupId: payload.groupId,
      groupName: g?.name ?? 'Guruh',
      title: payload.title,
      topics: payload.topics ?? null,
      scheduledAt: payload.scheduledAt,
      durationMin: payload.durationMin,
    });
  },

  adminDevices(): AdminDevice[] {
    return [
      {
        id: 501,
        userId: 101,
        userName: 'Azizbek Karimov',
        userRole: 'STUDENT',
        platform: 'IOS',
        model: 'iPhone 15',
        osVersion: '18.2',
        enforcementMode: state.enforcementMode,
        lastSeenAt: nowIso(0),
      },
      {
        id: 502,
        userId: 102,
        userName: 'Madina Sobirova',
        userRole: 'STUDENT',
        platform: 'IOS',
        model: 'iPhone 14',
        osVersion: '18.1',
        enforcementMode: 'IOS_SCREENTIME',
        lastSeenAt: nowIso(-2),
      },
    ];
  },

  adminAuditLogs(): AuditLogItem[] {
    return state.auditLogs;
  },
};
