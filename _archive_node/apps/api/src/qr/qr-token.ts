import { createHmac, timingSafeEqual } from 'crypto';

export const QR_SLOT_SECONDS = 20;
export const QR_VERSION = 'v1';

export interface QrParts {
  sessionId: string;
  slot: number;
  nonce: string;
}

export type QrVerifyResult =
  | { ok: true; parts: QrParts }
  | { ok: false; reason: 'MALFORMED' | 'EXPIRED' | 'BAD_SIGNATURE' };

export const slotOf = (serverMs: number): number => Math.floor(serverMs / 1000 / QR_SLOT_SECONDS);
export const slotEndsAtMs = (slot: number): number => (slot + 1) * QR_SLOT_SECONDS * 1000;

const mac = (secret: string, p: QrParts): Buffer =>
  createHmac('sha256', secret).update(`${QR_VERSION}|${p.sessionId}|${p.slot}|${p.nonce}`).digest();

export function signQr(secret: string, p: QrParts): string {
  return [QR_VERSION, p.sessionId, p.slot, p.nonce, mac(secret, p).toString('base64url')].join('.');
}

export function parseQr(token: string): { parts: QrParts; sig: Buffer } | null {
  const seg = token.split('.');
  if (seg.length !== 5 || seg[0] !== QR_VERSION) return null;
  const slot = Number(seg[2]);
  if (!Number.isSafeInteger(slot) || !seg[1] || !seg[3]) return null;
  return { parts: { sessionId: seg[1], slot, nonce: seg[3] }, sig: Buffer.from(seg[4], 'base64url') };
}

/**
 * HMAC va slot oynasini tekshiradi (joriy va oldingi slot).
 * Nonce'ning Redis'da borligi alohida tekshiriladi (QrService).
 */
export function verifyQr(secret: string, token: string, serverMs: number): QrVerifyResult {
  const parsed = parseQr(token);
  if (!parsed) return { ok: false, reason: 'MALFORMED' };
  const expected = mac(secret, parsed.parts);
  if (parsed.sig.length !== expected.length || !timingSafeEqual(parsed.sig, expected)) {
    return { ok: false, reason: 'BAD_SIGNATURE' };
  }
  const cur = slotOf(serverMs);
  if (parsed.parts.slot > cur || parsed.parts.slot < cur - 1) return { ok: false, reason: 'EXPIRED' };
  return { ok: true, parts: parsed.parts };
}
