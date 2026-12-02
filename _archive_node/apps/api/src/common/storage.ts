import { Global, Injectable, Module, NotFoundException } from '@nestjs/common';
import { createHash, randomUUID } from 'crypto';
import { createReadStream, promises as fs } from 'fs';
import { dirname, join, normalize, sep } from 'path';
import { Readable } from 'stream';

/**
 * Mahalliy disk storage (aaPanel serveri uchun). Interfeys S3/MinIO ga almashtirishga mos:
 * put/stream/remove. Kalitlar `purpose/yyyy/mm/uuid.ext` ko'rinishida.
 */
@Injectable()
export class StorageService {
  private root = process.env.UPLOAD_DIR ?? join(process.cwd(), 'uploads');

  private resolve(key: string): string {
    const p = normalize(join(this.root, key));
    if (!p.startsWith(normalize(this.root) + sep)) throw new Error('bad key');
    return p;
  }

  newKey(purpose: string, ext: string, now: Date): string {
    const m = String(now.getUTCMonth() + 1).padStart(2, '0');
    return `${purpose.toLowerCase()}/${now.getUTCFullYear()}/${m}/${randomUUID()}.${ext}`;
  }

  async put(key: string, data: Buffer): Promise<{ sha256: string; size: number }> {
    const path = this.resolve(key);
    await fs.mkdir(dirname(path), { recursive: true });
    await fs.writeFile(path, data, { mode: 0o640 });
    return { sha256: createHash('sha256').update(data).digest('hex'), size: data.length };
  }

  async stream(key: string): Promise<Readable> {
    const path = this.resolve(key);
    try {
      await fs.access(path);
    } catch {
      throw new NotFoundException('Fayl topilmadi');
    }
    return createReadStream(path);
  }

  async remove(key: string): Promise<void> {
    await fs.rm(this.resolve(key), { force: true });
  }
}

@Global()
@Module({ providers: [StorageService], exports: [StorageService] })
export class StorageModule {}
