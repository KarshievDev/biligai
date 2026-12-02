import { generateKeyPairSync } from 'crypto';
import { canonicalJson, LockPolicy, loadKeys, offlineCode, signPolicy, verifyOfflineCode, verifyPolicy } from './lock-policy';

const { privateKey, publicKey } = generateKeyPairSync('ed25519');
const privB64 = privateKey.export({ format: 'der', type: 'pkcs8' }).toString('base64');
const pubB64 = publicKey.export({ format: 'der', type: 'spki' }).toString('base64');

const policy: LockPolicy = {
  v: 1,
  lock_session_id: 'l1',
  lesson_session_id: 's1',
  student_id: 'u1',
  issued_server_time_ms: 1,
  remaining_ms: 60_000,
  hard_cap_ms: 120_000,
  allow: { emergency_numbers: ['112'], whitelist: [{ label: 'Ota', e164: '+998901112233' }], sms: true, materials: false },
  offline_unlock_secret: 'sec',
  nonce: 'n',
};

describe('lock-policy', () => {
  const { priv, pub } = loadKeys(privB64, pubB64);

  it('imzo tekshiriladi', () => {
    const { payload, signature } = signPolicy(policy, priv);
    expect(verifyPolicy(payload, signature, pub)).toBe(true);
  });

  it('o\'zgartirilgan policy rad etiladi (remaining_ms uzaytirilsa)', () => {
    const { payload, signature } = signPolicy(policy, priv);
    const tampered = payload.replace('"remaining_ms":60000', '"remaining_ms":99999999');
    expect(tampered).not.toBe(payload);
    expect(verifyPolicy(tampered, signature, pub)).toBe(false);
  });

  it('canonicalJson kalit tartibiga bog\'liq emas', () => {
    expect(canonicalJson({ b: 1, a: { d: 1, c: 2 } })).toBe(canonicalJson({ a: { c: 2, d: 1 }, b: 1 }));
  });

  it('offline kod: joriy va oldingi oyna yaroqli, eski emas', () => {
    const now = 10 * 600_000 + 5_000;
    const code = offlineCode('sec', now);
    expect(code).toMatch(/^\d{8}$/);
    expect(verifyOfflineCode('sec', code, now)).toBe(true);
    expect(verifyOfflineCode('sec', code, now + 600_000)).toBe(true);
    expect(verifyOfflineCode('sec', code, now + 2 * 600_000)).toBe(false);
    expect(verifyOfflineCode('other', code, now)).toBe(false);
  });
});
