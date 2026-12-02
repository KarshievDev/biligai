import { Injectable } from '@nestjs/common';
import { randomBytes } from 'crypto';
import { RedisService, ServerClock } from '../common/infra';
import { QrVerifyResult, signQr, slotEndsAtMs, slotOf, verifyQr } from './qr-token';

@Injectable()
export class QrService {
  private lastTick = new Map<string, number>();

  constructor(private redis: RedisService, private clock: ServerClock) {}

  /** Sessiya boshlanganda: secret va holat Redis'ga (DB'ga emas). */
  async init(sessionId: string, remainingMs: number) {
    const ttl = Math.max(60, Math.ceil(remainingMs / 1000) + 3600);
    await this.redis.set(`session:${sessionId}:qr_secret`, randomBytes(32).toString('base64'), 'EX', ttl);
    await this.redis.set(`session:${sessionId}:state`, 'LIVE', 'EX', ttl);
    await this.redis.sadd('live_sessions', sessionId);
  }

  async end(sessionId: string) {
    await this.redis.del(`session:${sessionId}:state`, `session:${sessionId}:qr_secret`);
    await this.redis.srem('live_sessions', sessionId);
  }

  private async nonceFor(sessionId: string, slot: number): Promise<string> {
    const key = `session:${sessionId}:nonce:${slot}`;
    await this.redis.set(key, randomBytes(8).toString('base64url'), 'EX', 90, 'NX');
    return (await this.redis.get(key)) as string;
  }

  async current(sessionId: string) {
    const secret = await this.redis.get(`session:${sessionId}:qr_secret`);
    if (!secret) return null;
    const slot = slotOf(this.clock.now());
    const nonce = await this.nonceFor(sessionId, slot);
    return { token: signQr(secret, { sessionId, slot, nonce }), expiresAt: slotEndsAtMs(slot), serverTimeMs: this.clock.now() };
  }

  /** Faqat yangi slot boshlanganda token qaytaradi (WS qr.tick uchun). */
  async tickIfNew(sessionId: string) {
    const slot = slotOf(this.clock.now());
    if (this.lastTick.get(sessionId) === slot) return null;
    this.lastTick.set(sessionId, slot);
    return this.current(sessionId);
  }

  async verify(sessionId: string, token: string, serverMs: number): Promise<QrVerifyResult> {
    const secret = await this.redis.get(`session:${sessionId}:qr_secret`);
    if (!secret) return { ok: false, reason: 'EXPIRED' };
    const r = verifyQr(secret, token, serverMs);
    if (!r.ok) return r;
    if (r.parts.sessionId !== sessionId) return { ok: false, reason: 'BAD_SIGNATURE' };
    const stored = await this.redis.get(`session:${sessionId}:nonce:${r.parts.slot}`);
    if (!stored || stored !== r.parts.nonce) return { ok: false, reason: 'EXPIRED' };
    return r;
  }
}
