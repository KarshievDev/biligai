import { Global, Injectable, Module, OnModuleDestroy, OnModuleInit } from '@nestjs/common';
import { PrismaClient } from '@prisma/client';
import Redis from 'ioredis';
import { createCipheriv, createDecipheriv, createHmac, randomBytes } from 'crypto';

@Injectable()
export class PrismaService extends PrismaClient implements OnModuleInit, OnModuleDestroy {
  async onModuleInit() {
    await this.$connect();
  }
  async onModuleDestroy() {
    await this.$disconnect();
  }
}

@Injectable()
export class RedisService extends Redis implements OnModuleDestroy {
  constructor() {
    super(process.env.REDIS_URL ?? 'redis://127.0.0.1:6379', { maxRetriesPerRequest: 3 });
  }
  async onModuleDestroy() {
    await this.quit();
  }
}

/** Yagona vaqt manbai. API kodida Date.now() ni to'g'ridan-to'g'ri ishlatmang. */
@Injectable()
export class ServerClock {
  now(): number {
    return Date.now();
  }
  date(): Date {
    return new Date(this.now());
  }
}

/** AES-256-GCM (telefon raqamlari) + HMAC qidiruv hash. */
@Injectable()
export class CryptoService {
  private key(): Buffer {
    const b64 = process.env.DATA_ENCRYPTION_KEY;
    if (!b64) throw new Error('DATA_ENCRYPTION_KEY is not set');
    const key = Buffer.from(b64, 'base64');
    if (key.length !== 32) throw new Error('DATA_ENCRYPTION_KEY must be 32 bytes (base64)');
    return key;
  }
  encrypt(plain: string): string {
    const iv = randomBytes(12);
    const c = createCipheriv('aes-256-gcm', this.key(), iv);
    const enc = Buffer.concat([c.update(plain, 'utf8'), c.final()]);
    return [iv, c.getAuthTag(), enc].map((b) => b.toString('base64')).join('.');
  }
  decrypt(blob: string): string {
    const [iv, tag, enc] = blob.split('.').map((s) => Buffer.from(s, 'base64'));
    const d = createDecipheriv('aes-256-gcm', this.key(), iv);
    d.setAuthTag(tag);
    return Buffer.concat([d.update(enc), d.final()]).toString('utf8');
  }
  hash(value: string): string {
    return createHmac('sha256', this.key()).update(value).digest('hex');
  }
}

@Global()
@Module({
  providers: [PrismaService, RedisService, ServerClock, CryptoService],
  exports: [PrismaService, RedisService, ServerClock, CryptoService],
})
export class InfraModule {}
