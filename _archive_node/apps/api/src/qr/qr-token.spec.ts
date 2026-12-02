import { QR_SLOT_SECONDS, signQr, slotOf, verifyQr } from './qr-token';

const secret = 'test-secret';
const base = 1_800_000_000_000;
const mk = (ms: number) => signQr(secret, { sessionId: 's1', slot: slotOf(ms), nonce: 'abc' });

describe('qr-token', () => {
  it('joriy slotdagi token yaroqli', () => {
    const r = verifyQr(secret, mk(base), base);
    expect(r.ok).toBe(true);
  });

  it('oldingi slot (grace) yaroqli', () => {
    const r = verifyQr(secret, mk(base), base + QR_SLOT_SECONDS * 1000);
    expect(r.ok).toBe(true);
  });

  it('2 slot eski token EXPIRED', () => {
    const r = verifyQr(secret, mk(base), base + 2 * QR_SLOT_SECONDS * 1000 + 1000);
    expect(r).toEqual({ ok: false, reason: 'EXPIRED' });
  });

  it('kelajak slotdagi token EXPIRED', () => {
    const r = verifyQr(secret, mk(base + 5 * QR_SLOT_SECONDS * 1000), base);
    expect(r).toEqual({ ok: false, reason: 'EXPIRED' });
  });

  it('boshqa secret bilan imzolangan BAD_SIGNATURE', () => {
    const t = signQr('other', { sessionId: 's1', slot: slotOf(base), nonce: 'abc' });
    expect(verifyQr(secret, t, base)).toEqual({ ok: false, reason: 'BAD_SIGNATURE' });
  });

  it('o\'zgartirilgan nonce BAD_SIGNATURE', () => {
    const parts = mk(base).split('.');
    parts[3] = 'zzz';
    expect(verifyQr(secret, parts.join('.'), base)).toEqual({ ok: false, reason: 'BAD_SIGNATURE' });
  });

  it('noto\'g\'ri format MALFORMED', () => {
    expect(verifyQr(secret, 'garbage', base)).toEqual({ ok: false, reason: 'MALFORMED' });
    expect(verifyQr(secret, 'v2.a.1.b.c', base)).toEqual({ ok: false, reason: 'MALFORMED' });
  });
});
