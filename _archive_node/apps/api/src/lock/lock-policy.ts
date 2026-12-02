import { createHmac, createPrivateKey, createPublicKey, KeyObject, sign, verify } from 'crypto';

export interface LockPolicy {
  v: 1;
  lock_session_id: string;
  lesson_session_id: string;
  student_id: string;
  issued_server_time_ms: number;
  remaining_ms: number;
  hard_cap_ms: number;
  allow: {
    emergency_numbers: string[];
    whitelist: { label: string; e164: string }[];
    sms: boolean;
    materials: boolean;
  };
  /** Offline favqulodda kod (TOTP-ga o'xshash) uchun qurilma ichida saqlanadigan sir. */
  offline_unlock_secret: string;
  nonce: string;
}

/** Kalitlarni env'dan yuklaydi (base64 DER yoki PEM). */
export function loadKeys(privB64?: string, pubB64?: string): { priv: KeyObject; pub: KeyObject } {
  if (!privB64) throw new Error('LOCK_SIGNING_PRIVATE_KEY is not set (pnpm --filter api gen-keys)');
  const priv = createPrivateKey({ key: Buffer.from(privB64, 'base64'), format: 'der', type: 'pkcs8' });
  const pub = pubB64 ? createPublicKey({ key: Buffer.from(pubB64, 'base64'), format: 'der', type: 'spki' }) : createPublicKey(priv);
  return { priv, pub };
}

/** Deterministik JSON (kalitlar tartiblangan) — klient ham xuddi shu baytlarni tekshiradi. */
export function canonicalJson(v: unknown): string {
  if (Array.isArray(v)) return `[${v.map(canonicalJson).join(',')}]`;
  if (v && typeof v === 'object') {
    const o = v as Record<string, unknown>;
    return `{${Object.keys(o).sort().map((k) => `${JSON.stringify(k)}:${canonicalJson(o[k])}`).join(',')}}`;
  }
  return JSON.stringify(v);
}

export function signPolicy(policy: LockPolicy, priv: KeyObject): { payload: string; signature: string } {
  const payload = canonicalJson(policy);
  return { payload, signature: sign(null, Buffer.from(payload), priv).toString('base64') };
}

export function verifyPolicy(payload: string, signature: string, pub: KeyObject): boolean {
  return verify(null, Buffer.from(payload), pub, Buffer.from(signature, 'base64'));
}

/** Offline favqulodda kod: 8 xonali, 10 daqiqalik oynalar (oldingi oyna ham yaroqli). */
export const OFFLINE_WINDOW_MS = 10 * 60 * 1000;

export function offlineCode(secret: string, nowMs: number, windowOffset = 0): string {
  const w = Math.floor(nowMs / OFFLINE_WINDOW_MS) + windowOffset;
  const h = createHmac('sha256', secret).update(String(w)).digest();
  const n = h.readUInt32BE(h.length - 4) & 0x7fffffff;
  return String(n % 100_000_000).padStart(8, '0');
}

export function verifyOfflineCode(secret: string, code: string, nowMs: number): boolean {
  return [0, -1].some((o) => offlineCode(secret, nowMs, o) === code);
}
