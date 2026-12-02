import type {
  AdminCatalog,
  AdminDashboard,
  AdminDevice,
  AdminExam,
  AdminGroup,
  AdminGroupDetail,
  AdminUser,
  AuditLogItem,
  ChildAttendance,
  ChildGrade,
  ChildStatus,
  DeviceResponse,
  EnforcementMode,
  ExamItem,
  HomeworkItem,
  LessonMonitor,
  LockStateResponse,
  LoginResponse,
  MaterialItem,
  NotificationItem,
  ParentChild,
  QrPayload,
  Role,
  ScanResponse,
  ScheduleItem,
  StudentDashboard,
  SyllabusTopic,
  TeacherGroupDetail,
  TeacherGroupSummary,
  TeacherLesson,
  WhitelistContact,
  WhitelistRequest,
} from '../types/api';
import { buildDemoQr, demoApi } from './demoStore';

export interface ChooseAccountResponse {
  chooseAccount: true;
  accounts: Array<{ id: number; centerName: string; roleLabel: string; fullName: string }>;
}

export class ApiError extends Error {
  code: string;
  status: number;

  constructor(code: string, message: string, status = 400) {
    super(message);
    this.code = code;
    this.status = status;
  }
}

export interface ApiConfig {
  baseUrl: string;
  token: string | null;
  demoMode: boolean;
}

function normalizeBaseUrl(url: string): string {
  return url.trim().replace(/\/+$/, '');
}

export async function request<T>(cfg: ApiConfig, path: string, init: RequestInit = {}): Promise<T> {
  const base = normalizeBaseUrl(cfg.baseUrl);
  if (!base) {
    throw new ApiError('NO_SERVER', 'Server URL kiritilmagan', 400);
  }
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(init.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
    ...(cfg.token ? { Authorization: `Bearer ${cfg.token}` } : {}),
    ...(init.headers as Record<string, string> | undefined),
  };

  const res = await fetch(`${base}/api/v1${path}`, { ...init, headers });
  const text = await res.text();
  let json: unknown = null;
  try {
    json = text ? JSON.parse(text) : null;
  } catch {
    json = null;
  }

  if (!res.ok) {
    const errObj = (json as { error?: { code?: string; message?: string }; message?: string } | null)?.error;
    const msg =
      errObj?.message ??
      (json as { message?: string } | null)?.message ??
      `Server xatosi (${res.status})`;
    throw new ApiError(errObj?.code ?? 'HTTP_ERROR', msg, res.status);
  }

  return json as T;
}

export const api = {
  /** Bir telefon bir nechta markaz/rolda bo'lsa `chooseAccount` qaytadi — mijoz `userId` bilan qayta so'raydi. */
  login(
    cfg: ApiConfig,
    phone: string,
    password: string,
    deviceName: string,
    userId?: number
  ): Promise<LoginResponse | ChooseAccountResponse> {
    return request<LoginResponse | ChooseAccountResponse>(cfg, '/auth/login', {
      method: 'POST',
      body: JSON.stringify({ phone, password, deviceName, userId }),
    });
  },

  async logout(cfg: ApiConfig): Promise<void> {
    if (cfg.demoMode) return;
    await request(cfg, '/auth/logout', { method: 'POST' });
  },

  async changePassword(cfg: ApiConfig, oldPassword: string, newPassword: string): Promise<void> {
    if (cfg.demoMode) return;
    await request(cfg, '/auth/change-password', {
      method: 'POST',
      body: JSON.stringify({ oldPassword, newPassword }),
    });
  },

  async registerDevice(
    cfg: ApiConfig,
    payload: {
      platform: 'ANDROID' | 'IOS';
      deviceUid: string;
      model: string | null;
      osVersion: string | null;
      appVersion: string | null;
      enforcementMode: EnforcementMode;
      capabilities: Record<string, unknown>;
    }
  ): Promise<DeviceResponse> {
    if (cfg.demoMode) {
      return demoApi.registerDevice(payload.platform, payload.enforcementMode);
    }
    return request<DeviceResponse>(cfg, '/me/devices', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async uploadFile(
    cfg: ApiConfig,
    file: { uri: string; name: string; mimeType?: string },
    purpose: 'SUBMISSION' | 'MATERIAL' | 'HOMEWORK' | 'AVATAR' | 'CHAT'
  ): Promise<{ id: number; purpose: string; sizeBytes: number }> {
    if (cfg.demoMode) return demoApi.uploadFile();
    const form = new FormData();
    form.append('purpose', purpose);
    form.append('file', {
      uri: file.uri,
      name: file.name,
      type: file.mimeType ?? 'application/octet-stream',
    } as unknown as Blob);
    return request<{ id: number; purpose: string; sizeBytes: number }>(cfg, '/files', {
      method: 'POST',
      body: form,
    });
  },

  async notifications(cfg: ApiConfig): Promise<NotificationItem[]> {
    if (cfg.demoMode) return demoApi.notifications();
    return request<NotificationItem[]>(cfg, '/notifications');
  },

  async readAllNotifications(cfg: ApiConfig): Promise<void> {
    if (cfg.demoMode) {
      demoApi.markAllRead();
      return;
    }
    await request(cfg, '/notifications/read-all', { method: 'POST' });
  },

  // ---- O'quvchi ----
  async studentDashboard(cfg: ApiConfig): Promise<StudentDashboard> {
    if (cfg.demoMode) return demoApi.studentDashboard();
    return request<StudentDashboard>(cfg, '/student/dashboard');
  },

  async studentSchedule(cfg: ApiConfig): Promise<ScheduleItem[]> {
    if (cfg.demoMode) return demoApi.studentSchedule();
    return request<ScheduleItem[]>(cfg, '/student/schedule');
  },

  async studentHomeworks(cfg: ApiConfig): Promise<HomeworkItem[]> {
    if (cfg.demoMode) return demoApi.studentHomeworks();
    return request<HomeworkItem[]>(cfg, '/student/homeworks');
  },

  async submitHomework(cfg: ApiConfig, id: number, text: string, fileIds: number[] = []): Promise<{ status: string }> {
    if (cfg.demoMode) return demoApi.submitHomework(id, text, fileIds);
    return request<{ status: string }>(cfg, `/homeworks/${id}/submissions`, {
      method: 'POST',
      body: JSON.stringify({ text: text || null, fileIds }),
    });
  },

  async studentExams(cfg: ApiConfig): Promise<ExamItem[]> {
    if (cfg.demoMode) return demoApi.studentExams();
    return request<ExamItem[]>(cfg, '/student/exams');
  },

  async studentMaterials(cfg: ApiConfig): Promise<MaterialItem[]> {
    if (cfg.demoMode) return demoApi.studentMaterials();
    return request<MaterialItem[]>(cfg, '/student/materials');
  },

  async studentContacts(cfg: ApiConfig): Promise<WhitelistContact[]> {
    if (cfg.demoMode) return demoApi.studentContacts();
    return request<WhitelistContact[]>(cfg, '/student/whitelist-contacts');
  },

  async addContact(cfg: ApiConfig, label: string, phone: string): Promise<WhitelistContact> {
    if (cfg.demoMode) return demoApi.addContact(label, phone);
    return request<WhitelistContact>(cfg, '/student/whitelist-contacts', {
      method: 'POST',
      body: JSON.stringify({ label, phone }),
    });
  },

  async removeContact(cfg: ApiConfig, id: number): Promise<void> {
    if (cfg.demoMode) {
      demoApi.removeContact(id);
      return;
    }
    await request(cfg, `/student/whitelist-contacts/${id}`, { method: 'DELETE' });
  },

  async scanQr(cfg: ApiConfig, sessionId: number, qrToken: string, deviceId: number): Promise<ScanResponse> {
    if (cfg.demoMode) return demoApi.scanQr(sessionId, qrToken);
    return request<ScanResponse>(cfg, `/lessons/sessions/${sessionId}/scan`, {
      method: 'POST',
      body: JSON.stringify({ qrToken, deviceId }),
    });
  },

  async lockAck(
    cfg: ApiConfig,
    lockId: number,
    enforcementMode: EnforcementMode,
    ok: boolean,
    error?: string
  ): Promise<LockStateResponse> {
    if (cfg.demoMode) return demoApi.ackLock(enforcementMode);
    return request<LockStateResponse>(cfg, `/lock/${lockId}/ack`, {
      method: 'POST',
      body: JSON.stringify({ enforcementMode, ok, error }),
    });
  },

  async lockHeartbeat(cfg: ApiConfig, lockId: number, wallMs: number): Promise<LockStateResponse> {
    if (cfg.demoMode) return demoApi.lockState();
    return request<LockStateResponse>(cfg, `/lock/${lockId}/heartbeat`, {
      method: 'POST',
      body: JSON.stringify({ wallMs, events: [] }),
    });
  },

  async unlockReport(
    cfg: ApiConfig,
    lockId: number,
    reason: 'TIMER_FAILSAFE' | 'OFFLINE_CODE' | 'DEVICE_ERROR'
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.unlockReport(reason);
      return;
    }
    await request(cfg, `/lock/${lockId}/unlock-report`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    });
  },

  async verifyOfflineCode(cfg: ApiConfig, lockId: number, code: string): Promise<LockStateResponse> {
    if (cfg.demoMode) return demoApi.verifyOfflineCode(code);
    return request<LockStateResponse>(cfg, `/lock/${lockId}/offline-code/verify`, {
      method: 'POST',
      body: JSON.stringify({ code }),
    });
  },

  // ---- O'qituvchi ----
  async teacherLessons(cfg: ApiConfig): Promise<TeacherLesson[]> {
    if (cfg.demoMode) return demoApi.teacherLessons();
    return request<TeacherLesson[]>(cfg, '/teacher/lessons');
  },

  async captureNonce(cfg: ApiConfig, lessonId: number): Promise<{ nonce: string; expiresInSec: number }> {
    if (cfg.demoMode) return { nonce: 'demo_nonce', expiresInSec: 60 };
    return request<{ nonce: string; expiresInSec: number }>(cfg, `/lessons/${lessonId}/capture-nonce`, {
      method: 'POST',
    });
  },

  async startLesson(
    cfg: ApiConfig,
    lessonId: number,
    photoUri: string,
    captureNonce: string,
    clientMeta: Record<string, unknown>
  ): Promise<{ sessionId: number; plannedEndAt: string; qr: QrPayload | null }> {
    if (cfg.demoMode) return demoApi.startLesson();
    const form = new FormData();
    form.append('captureNonce', captureNonce);
    form.append('clientMeta', JSON.stringify(clientMeta));
    form.append('photo', {
      uri: photoUri,
      name: 'lesson-start.jpg',
      type: 'image/jpeg',
    } as unknown as Blob);
    return request<{ sessionId: number; plannedEndAt: string; qr: QrPayload | null }>(
      cfg,
      `/lessons/${lessonId}/sessions/start`,
      { method: 'POST', body: form }
    );
  },

  async sessionMonitor(cfg: ApiConfig, sessionId: number): Promise<LessonMonitor> {
    if (cfg.demoMode) return demoApi.monitor();
    return request<LessonMonitor>(cfg, `/lessons/sessions/${sessionId}`);
  },

  async sessionQr(cfg: ApiConfig, sessionId: number): Promise<QrPayload | null> {
    if (cfg.demoMode) return buildDemoQr();
    return request<QrPayload | null>(cfg, `/lessons/sessions/${sessionId}/qr`);
  },

  async setAttendance(
    cfg: ApiConfig,
    lessonId: number,
    items: Array<{ studentId: number; status: 'PRESENT' | 'ABSENT' | 'LATE'; note?: string }>
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.setAttendance(items);
      return;
    }
    await request(cfg, `/lessons/${lessonId}/attendance`, {
      method: 'PUT',
      body: JSON.stringify({ items }),
    });
  },

  async overrideSession(cfg: ApiConfig, sessionId: number, reason: string, studentIds?: number[]): Promise<void> {
    if (cfg.demoMode) {
      demoApi.overrideLock();
      return;
    }
    await request(cfg, `/lessons/sessions/${sessionId}/override`, {
      method: 'POST',
      body: JSON.stringify({ reason, studentIds }),
    });
  },

  async overrideLock(cfg: ApiConfig, lockId: number, reason: string): Promise<void> {
    if (cfg.demoMode) {
      demoApi.overrideLock();
      return;
    }
    await request(cfg, `/lock/${lockId}/override`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    });
  },

  async offlineCode(cfg: ApiConfig, lockId: number): Promise<{ code: string; validForMs: number }> {
    if (cfg.demoMode) return demoApi.offlineCode();
    return request<{ code: string; validForMs: number }>(cfg, `/lock/${lockId}/offline-code`);
  },

  async endSession(cfg: ApiConfig, sessionId: number): Promise<void> {
    if (cfg.demoMode) {
      demoApi.endLesson();
      return;
    }
    await request(cfg, `/lessons/sessions/${sessionId}/end`, { method: 'POST' });
  },

  async teacherGroups(cfg: ApiConfig): Promise<TeacherGroupSummary[]> {
    if (cfg.demoMode) return demoApi.teacherGroups();
    return request<TeacherGroupSummary[]>(cfg, '/teacher/groups');
  },

  async teacherGroupDetail(cfg: ApiConfig, groupId: number): Promise<TeacherGroupDetail> {
    if (cfg.demoMode) return demoApi.teacherGroupDetail(groupId);
    return request<TeacherGroupDetail>(cfg, `/teacher/groups/${groupId}`);
  },

  async addSyllabusTopic(cfg: ApiConfig, groupId: number, title: string, description?: string): Promise<SyllabusTopic> {
    if (cfg.demoMode) return demoApi.addTopic(title, description);
    return request<SyllabusTopic>(cfg, `/groups/${groupId}/syllabus-topics`, {
      method: 'POST',
      body: JSON.stringify({ title, description }),
    });
  },

  async setTopicStatus(
    cfg: ApiConfig,
    groupId: number,
    topicId: number,
    status: 'PLANNED' | 'DONE' | 'SKIPPED'
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.setTopicStatus(topicId, status);
      return;
    }
    await request(cfg, `/groups/${groupId}/syllabus-topics/${topicId}`, {
      method: 'PATCH',
      body: JSON.stringify({ status }),
    });
  },

  async addGrade(
    cfg: ApiConfig,
    payload: {
      groupId: number;
      studentId: number;
      kind: 'ACTIVITY' | 'HOMEWORK' | 'EXAM';
      score: number;
      maxScore: number;
      comment?: string;
    }
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.addGrade(payload.studentId, payload.kind, payload.score, payload.maxScore, payload.comment);
      return;
    }
    await request(cfg, '/grades', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async addHomework(
    cfg: ApiConfig,
    groupId: number,
    payload: { title: string; description?: string; kind: 'TEXT' | 'FILE'; dueAt: string; maxScore: number }
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.addHomework(payload.title, payload.description, payload.kind, payload.dueAt, payload.maxScore);
      return;
    }
    await request(cfg, `/groups/${groupId}/homeworks`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async gradeSubmission(cfg: ApiConfig, submissionId: number, score: number, comment?: string): Promise<void> {
    if (cfg.demoMode) {
      demoApi.gradeSubmission(submissionId, score, comment);
      return;
    }
    await request(cfg, `/homework-submissions/${submissionId}/grade`, {
      method: 'POST',
      body: JSON.stringify({ score, comment }),
    });
  },

  // ---- Ota-ona ----
  async parentChildren(cfg: ApiConfig): Promise<ParentChild[]> {
    if (cfg.demoMode) return demoApi.parentChildren();
    return request<ParentChild[]>(cfg, '/parent/children');
  },

  async childStatus(cfg: ApiConfig, childId: number): Promise<ChildStatus> {
    if (cfg.demoMode) return demoApi.childStatus();
    return request<ChildStatus>(cfg, `/parent/children/${childId}/status`);
  },

  async childAttendance(cfg: ApiConfig, childId: number): Promise<ChildAttendance> {
    if (cfg.demoMode) return demoApi.childAttendance();
    return request<ChildAttendance>(cfg, `/parent/children/${childId}/attendance`);
  },

  async childGrades(cfg: ApiConfig, childId: number): Promise<ChildGrade[]> {
    if (cfg.demoMode) return demoApi.childGrades();
    return request<ChildGrade[]>(cfg, `/parent/children/${childId}/grades`);
  },

  async childHomeworks(cfg: ApiConfig, childId: number): Promise<HomeworkItem[]> {
    if (cfg.demoMode) return demoApi.studentHomeworks();
    return request<HomeworkItem[]>(cfg, `/parent/children/${childId}/homeworks`);
  },

  async childExams(cfg: ApiConfig, childId: number): Promise<ExamItem[]> {
    if (cfg.demoMode) return demoApi.studentExams();
    return request<ExamItem[]>(cfg, `/parent/children/${childId}/exams`);
  },

  async whitelistRequests(cfg: ApiConfig): Promise<WhitelistRequest[]> {
    if (cfg.demoMode) return demoApi.whitelistRequests();
    return request<WhitelistRequest[]>(cfg, '/parent/whitelist-requests');
  },

  async decideWhitelistRequest(cfg: ApiConfig, id: number, approve: boolean): Promise<void> {
    if (cfg.demoMode) {
      demoApi.decideContact(id, approve);
      return;
    }
    await request(cfg, `/parent/whitelist-requests/${id}/${approve ? 'approve' : 'reject'}`, {
      method: 'POST',
    });
  },

  // ---- Admin ----
  async adminDashboard(cfg: ApiConfig): Promise<AdminDashboard> {
    if (cfg.demoMode) return demoApi.adminDashboard();
    return request<AdminDashboard>(cfg, '/admin/dashboard');
  },

  async adminUsers(cfg: ApiConfig, role?: Role, q?: string): Promise<AdminUser[]> {
    if (cfg.demoMode) return demoApi.adminUsers(role, q);
    const params = new URLSearchParams();
    if (role) params.set('role', role);
    if (q?.trim()) params.set('q', q.trim());
    const qs = params.toString();
    return request<AdminUser[]>(cfg, `/admin/users${qs ? `?${qs}` : ''}`);
  },

  async createUser(
    cfg: ApiConfig,
    payload: { role: Role; fullName: string; phone: string; password: string; studentCode?: string }
  ): Promise<AdminUser> {
    if (cfg.demoMode) return demoApi.createUser(payload);
    return request<AdminUser>(cfg, '/admin/users', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async toggleUser(cfg: ApiConfig, userId: number): Promise<{ id: number; status: 'ACTIVE' | 'BLOCKED' }> {
    if (cfg.demoMode) return demoApi.toggleUser(userId);
    return request<{ id: number; status: 'ACTIVE' | 'BLOCKED' }>(cfg, `/admin/users/${userId}/toggle`, {
      method: 'POST',
    });
  },

  async resetUserPassword(cfg: ApiConfig, userId: number, password: string): Promise<void> {
    if (cfg.demoMode) return;
    await request(cfg, `/admin/users/${userId}/reset-password`, {
      method: 'POST',
      body: JSON.stringify({ password }),
    });
  },

  async linkParent(
    cfg: ApiConfig,
    studentId: number,
    parentId: number,
    relation: 'FATHER' | 'MOTHER' | 'GUARDIAN' | 'OTHER'
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.linkParent(studentId, parentId, relation);
      return;
    }
    await request(cfg, `/admin/students/${studentId}/parents`, {
      method: 'POST',
      body: JSON.stringify({ parentId, relation }),
    });
  },

  async adminCatalog(cfg: ApiConfig): Promise<AdminCatalog> {
    if (cfg.demoMode) return demoApi.adminCatalog();
    return request<AdminCatalog>(cfg, '/admin/catalog');
  },

  async createSubject(cfg: ApiConfig, name: string): Promise<{ id: number; name: string }> {
    if (cfg.demoMode) return demoApi.createSubject(name);
    return request<{ id: number; name: string }>(cfg, '/admin/subjects', {
      method: 'POST',
      body: JSON.stringify({ name }),
    });
  },

  async createRoom(cfg: ApiConfig, name: string): Promise<{ id: number; name: string }> {
    if (cfg.demoMode) return demoApi.createRoom(name);
    return request<{ id: number; name: string }>(cfg, '/admin/rooms', {
      method: 'POST',
      body: JSON.stringify({ name }),
    });
  },

  async adminGroups(cfg: ApiConfig): Promise<AdminGroup[]> {
    if (cfg.demoMode) return demoApi.adminGroups();
    return request<AdminGroup[]>(cfg, '/admin/groups');
  },

  async createGroup(
    cfg: ApiConfig,
    payload: { name: string; subjectId: number; teacherId: number; roomId?: number }
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.createGroup(payload);
      return;
    }
    await request(cfg, '/admin/groups', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async adminGroupDetail(cfg: ApiConfig, groupId: number): Promise<AdminGroupDetail> {
    if (cfg.demoMode) return demoApi.adminGroupDetail(groupId);
    return request<AdminGroupDetail>(cfg, `/admin/groups/${groupId}`);
  },

  async syncGroupStudents(cfg: ApiConfig, groupId: number, studentIds: number[]): Promise<{ count: number }> {
    if (cfg.demoMode) return { count: demoApi.syncGroupStudents(groupId, studentIds) };
    return request<{ count: number }>(cfg, `/admin/groups/${groupId}/students`, {
      method: 'PUT',
      body: JSON.stringify({ studentIds }),
    });
  },

  async addScheduleSlot(
    cfg: ApiConfig,
    groupId: number,
    payload: { weekday: number; startTime: string; endTime: string; validFrom: string }
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.addScheduleSlot(groupId, payload);
      return;
    }
    await request(cfg, `/admin/groups/${groupId}/slots`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async generateLessons(cfg: ApiConfig, groupId: number, from: string, to: string): Promise<{ created: number }> {
    if (cfg.demoMode) return { created: 6 };
    return request<{ created: number }>(cfg, `/admin/groups/${groupId}/generate`, {
      method: 'POST',
      body: JSON.stringify({ from, to }),
    });
  },

  async adminExams(cfg: ApiConfig): Promise<AdminExam[]> {
    if (cfg.demoMode) return demoApi.adminExams();
    return request<AdminExam[]>(cfg, '/admin/exams');
  },

  async createExam(
    cfg: ApiConfig,
    payload: { groupId: number; title: string; topics?: string; scheduledAt: string; durationMin: number }
  ): Promise<void> {
    if (cfg.demoMode) {
      demoApi.createExam(payload);
      return;
    }
    await request(cfg, '/admin/exams', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  async adminDevices(cfg: ApiConfig): Promise<AdminDevice[]> {
    if (cfg.demoMode) return demoApi.adminDevices();
    return request<AdminDevice[]>(cfg, '/admin/devices');
  },

  async adminAuditLogs(cfg: ApiConfig): Promise<AuditLogItem[]> {
    if (cfg.demoMode) return demoApi.adminAuditLogs();
    return request<AuditLogItem[]>(cfg, '/admin/audit-logs');
  },
};
