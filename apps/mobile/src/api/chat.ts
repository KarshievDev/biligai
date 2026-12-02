import { request, type ApiConfig } from './client';

export type ChatKind = 'TEXT' | 'IMAGE' | 'VIDEO' | 'AUDIO' | 'FILE';

export interface ChatGroup {
  id: number;
  name: string;
  subject: string;
  unread: number;
  members: number;
  last: string | null;
  lastAt: string | null;
}

export interface ChatMessage {
  id: number;
  groupId: number;
  sender: { id: number; name: string; role: string };
  kind: ChatKind;
  body: string | null;
  deleted: boolean;
  file: { id: number; name: string; mime: string; sizeBytes: number } | null;
  durationSec: number | null;
  createdAt: string;
}

export interface ChatAttachment {
  uri: string;
  name: string;
  mimeType: string;
  kind?: 'AUDIO' | 'VIDEO';
  durationSec?: number;
}

/* ---------- Demo rejim (server yo'q): xotirada saqlanadigan oddiy chat ---------- */
const demo = {
  groups: [{ id: 1, name: 'Matematika 9-A', subject: 'Matematika', members: 3 }],
  messages: [] as ChatMessage[],
  nextId: 1,
  seeded: false,
};

function seedDemo() {
  if (demo.seeded) return;
  demo.seeded = true;
  const t = (m: number) => new Date(Date.now() - m * 60_000).toISOString();
  const mk = (sender: ChatMessage['sender'], body: string, ago: number): ChatMessage => ({
    id: demo.nextId++, groupId: 1, sender, kind: 'TEXT', body, deleted: false, file: null, durationSec: null, createdAt: t(ago),
  });
  const teacher = { id: 201, name: 'Dilnoza Rahimova', role: 'TEACHER' };
  const s2 = { id: 102, name: 'Madina Aliyeva', role: 'STUDENT' };
  demo.messages.push(
    mk(teacher, 'Assalomu alaykum! Ertangi dars uchun 12-mashqni tayyorlab keling.', 60),
    mk(s2, 'Rahmat ustoz, tushundim.', 45),
  );
}

export const chatApi = {
  async groups(cfg: ApiConfig): Promise<ChatGroup[]> {
    if (cfg.demoMode) {
      seedDemo();
      const last = demo.messages[demo.messages.length - 1];
      return demo.groups.map((g) => ({ ...g, unread: 0, last: last?.body ?? null, lastAt: last?.createdAt ?? null }));
    }
    return request<ChatGroup[]>(cfg, '/chat/groups');
  },

  async messages(cfg: ApiConfig, groupId: number, opts: { afterId?: number; beforeId?: number; limit?: number } = {}) {
    if (cfg.demoMode) {
      seedDemo();
      const list = demo.messages.filter((m) => m.groupId === groupId && (!opts.afterId || m.id > opts.afterId));
      return { messages: list, hasMore: false };
    }
    const q = new URLSearchParams();
    if (opts.afterId) q.set('afterId', String(opts.afterId));
    if (opts.beforeId) q.set('beforeId', String(opts.beforeId));
    q.set('limit', String(opts.limit ?? 50));
    return request<{ messages: ChatMessage[]; hasMore: boolean }>(cfg, `/chat/groups/${groupId}/messages?${q.toString()}`);
  },

  async send(
    cfg: ApiConfig,
    groupId: number,
    me: { id: number; fullName: string; role: string },
    payload: { body?: string; attachment?: ChatAttachment }
  ): Promise<ChatMessage> {
    if (cfg.demoMode) {
      seedDemo();
      const a = payload.attachment;
      const kind: ChatKind = !a ? 'TEXT' : a.kind ?? (a.mimeType.startsWith('image/') ? 'IMAGE' : a.mimeType.startsWith('video/') ? 'VIDEO' : a.mimeType.startsWith('audio/') ? 'AUDIO' : 'FILE');
      const msg: ChatMessage = {
        id: demo.nextId++, groupId, sender: { id: me.id, name: me.fullName, role: me.role }, kind, body: payload.body ?? null, deleted: false,
        file: a ? { id: -1, name: a.name, mime: a.mimeType, sizeBytes: 0 } : null, durationSec: a?.durationSec ?? null, createdAt: new Date().toISOString(),
      };
      demo.messages.push(msg);
      return msg;
    }
    let fileId: number | undefined;
    if (payload.attachment) {
      const a = payload.attachment;
      const form = new FormData();
      form.append('purpose', 'CHAT');
      form.append('file', { uri: a.uri, name: a.name, type: a.mimeType } as unknown as Blob);
      fileId = (await request<{ id: number }>(cfg, '/files', { method: 'POST', body: form })).id;
    }
    return request<ChatMessage>(cfg, `/chat/groups/${groupId}/messages`, {
      method: 'POST',
      body: JSON.stringify({
        body: payload.body || null, fileId, kind: payload.attachment?.kind, durationSec: payload.attachment?.durationSec,
      }),
    });
  },

  async remove(cfg: ApiConfig, groupId: number, messageId: number): Promise<void> {
    if (cfg.demoMode) {
      const m = demo.messages.find((x) => x.id === messageId);
      if (m) { m.deleted = true; m.body = null; m.file = null; }
      return;
    }
    await request(cfg, `/chat/groups/${groupId}/messages/${messageId}`, { method: 'DELETE' });
  },

  async markRead(cfg: ApiConfig, groupId: number): Promise<void> {
    if (cfg.demoMode) return;
    await request(cfg, `/chat/groups/${groupId}/read`, { method: 'POST' });
  },

  /** Media URL + sarlavha (Image/Video/Audio manbasi uchun). */
  fileSource(cfg: ApiConfig, fileId: number): { uri: string; headers: Record<string, string> } {
    return {
      uri: `${cfg.baseUrl.trim().replace(/\/+$/, '')}/api/v1/files/${fileId}`,
      headers: cfg.token ? { Authorization: `Bearer ${cfg.token}` } : {},
    };
  },
};
