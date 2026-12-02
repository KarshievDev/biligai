const BASE = process.env.NEXT_PUBLIC_API_URL ?? 'http://127.0.0.1:3001/api/v1';
const KEY = 'focus.tokens';

export interface Tokens { accessToken: string; refreshToken: string }
export interface Me { id: string; role: 'ADMIN' | 'TEACHER' | 'STUDENT' | 'PARENT'; fullName: string; phone: string; centerId: string }

export class ApiError extends Error {
  constructor(public status: number, public code: string | undefined, message: string) {
    super(message);
  }
}

export const tokenStore = {
  get(): Tokens | null {
    try {
      const raw = localStorage.getItem(KEY);
      return raw ? (JSON.parse(raw) as Tokens) : null;
    } catch {
      return null;
    }
  },
  set(t: Tokens | null) {
    try {
      if (t) localStorage.setItem(KEY, JSON.stringify(t));
      else localStorage.removeItem(KEY);
    } catch {
      /* private mode */
    }
  },
};

let refreshing: Promise<boolean> | null = null;

async function refresh(): Promise<boolean> {
  const t = tokenStore.get();
  if (!t) return false;
  refreshing ??= (async () => {
    try {
      const r = await fetch(`${BASE}/auth/refresh`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ refreshToken: t.refreshToken }),
      });
      if (!r.ok) {
        tokenStore.set(null);
        return false;
      }
      tokenStore.set((await r.json()) as Tokens);
      return true;
    } catch {
      return false;
    } finally {
      setTimeout(() => (refreshing = null), 0);
    }
  })();
  return refreshing;
}

async function parseError(r: Response): Promise<ApiError> {
  let body: any = null;
  try { body = await r.json(); } catch { /* not json */ }
  const code: string | undefined = body?.error?.code;
  const msg = body?.error?.message ?? (Array.isArray(body?.message) ? body.message.join(', ') : body?.message) ?? r.statusText;
  return new ApiError(r.status, code, String(msg));
}

export async function api<T = unknown>(path: string, opts: { method?: string; body?: unknown; form?: FormData } = {}): Promise<T> {
  const doFetch = () => {
    const headers: Record<string, string> = {};
    const t = tokenStore.get();
    if (t) headers.Authorization = `Bearer ${t.accessToken}`;
    let body: BodyInit | undefined;
    if (opts.form) body = opts.form;
    else if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(opts.body);
    }
    return fetch(`${BASE}${path}`, { method: opts.method ?? (body ? 'POST' : 'GET'), headers, body });
  };
  let r = await doFetch();
  if (r.status === 401 && !path.startsWith('/auth/') && (await refresh())) r = await doFetch();
  if (!r.ok) throw await parseError(r);
  if (r.status === 204) return undefined as T;
  const text = await r.text();
  return (text ? JSON.parse(text) : undefined) as T;
}

export async function login(phone: string, password: string): Promise<Me> {
  const r = await api<Tokens & { user: Me }>('/auth/login', { body: { phone, password } });
  tokenStore.set({ accessToken: r.accessToken, refreshToken: r.refreshToken });
  return r.user;
}

export async function logout() {
  const t = tokenStore.get();
  tokenStore.set(null);
  if (t) await fetch(`${BASE}/auth/logout`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ refreshToken: t.refreshToken }) }).catch(() => undefined);
}

/** Fayl yuklab olish (Authorization sarlavhasi kerak bo'lgani uchun blob orqali). */
export async function fileUrl(id: string): Promise<string> {
  const t = tokenStore.get();
  const r = await fetch(`${BASE}/files/${id}`, { headers: t ? { Authorization: `Bearer ${t.accessToken}` } : {} });
  if (!r.ok) throw await parseError(r);
  return URL.createObjectURL(await r.blob());
}

export const WS_ORIGIN = (() => {
  try { return new URL(BASE).origin; } catch { return ''; }
})();
