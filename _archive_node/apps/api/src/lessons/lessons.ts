import {
  BadRequestException,
  Body,
  ConflictException,
  Controller,
  Get,
  HttpCode,
  Injectable,
  Logger,
  Module,
  NotFoundException,
  ForbiddenException,
  Param,
  Post,
  Put,
  Query,
  Req,
  UploadedFile,
  UseInterceptors,
} from '@nestjs/common';
import { FileInterceptor } from '@nestjs/platform-express';
import { Interval } from '@nestjs/schedule';
import { AttendanceStatus, EndReason, ScanResult } from '@prisma/client';
import { Type } from 'class-transformer';
import { ArrayMaxSize, IsArray, IsEnum, IsOptional, IsString, IsUUID, ValidateNested } from 'class-validator';
import { Request } from 'express';
import { randomBytes } from 'crypto';
import sharp from 'sharp';
import { DateTime } from 'luxon';
import { AccessService } from '../common/access';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { PrismaService, RedisService, ServerClock } from '../common/infra';
import { readSettings } from '../common/settings';
import { StorageService } from '../common/storage';
import { LockModule, LockService } from '../lock/lock';
import { NotificationsService } from '../notifications/notifications';
import { QrService } from '../qr/qr.service';
import { RealtimeService, rooms } from '../realtime/realtime';

class ScanDto {
  @IsString() qrToken!: string;
  @IsUUID() deviceId!: string;
}
class AttItem {
  @IsUUID() studentId!: string;
  @IsEnum(AttendanceStatus) status!: AttendanceStatus;
  @IsOptional() @IsString() note?: string;
}
class AttDto {
  @IsArray() @ArrayMaxSize(500) @ValidateNested({ each: true }) @Type(() => AttItem) items!: AttItem[];
}
class OverrideAllDto {
  @IsString() reason!: string;
  @IsOptional() @IsArray() @IsUUID('all', { each: true }) studentIds?: string[];
}

const PHOTO_MIMES = new Set(['image/jpeg', 'image/png', 'image/webp']);

@Injectable()
export class LessonsService {
  private log = new Logger('Lessons');

  constructor(
    private prisma: PrismaService,
    private redis: RedisService,
    private clock: ServerClock,
    private storage: StorageService,
    private qr: QrService,
    private locks: LockService,
    private rt: RealtimeService,
    private notif: NotificationsService,
    private access: AccessService,
  ) {}

  // ---------- dars boshlash ----------

  async captureNonce(user: AuthUser, lessonId: string) {
    const lesson = await this.ownLesson(user, lessonId);
    const nonce = randomBytes(16).toString('base64url');
    await this.redis.set(`capture_nonce:${user.id}:${lesson.id}`, nonce, 'EX', 60);
    return { nonce, expiresInSec: 60 };
  }

  private async ownLesson(user: AuthUser, lessonId: string) {
    const lesson = await this.prisma.lesson.findFirst({ where: { id: lessonId, centerId: user.centerId } });
    if (!lesson) throw new NotFoundException('Dars topilmadi');
    if (user.role === 'TEACHER' && lesson.teacherId !== user.id) throw new ForbiddenException('Bu sizning darsingiz emas');
    return lesson;
  }

  async start(user: AuthUser, lessonId: string, file: Express.Multer.File | undefined, captureNonce: string, clientMeta: unknown) {
    const lesson = await this.ownLesson(user, lessonId);
    const center = await this.prisma.center.findUniqueOrThrow({ where: { id: user.centerId } });
    const settings = readSettings(center.settings);
    const now = this.clock.now();

    if (lesson.status !== 'SCHEDULED') throw new ConflictException('Dars allaqachon boshlangan yoki yakunlangan');
    if (now < lesson.plannedStartAt.getTime() - settings.lessonStartWindowMin * 60_000 || now >= lesson.plannedEndAt.getTime()) {
      throw new BadRequestException('Darsni hozir boshlash mumkin emas (vaqt oynasidan tashqari)');
    }
    if (!file || !PHOTO_MIMES.has(file.mimetype) || file.size > 8 * 1024 * 1024) throw new BadRequestException('Dars boshlash rasmi kerak (jpeg/png/webp, <= 8MB)');

    // Bir martalik capture nonce: galereyadagi eski rasm yuklab bo'lmaydi.
    const key = `capture_nonce:${user.id}:${lesson.id}`;
    const r = await this.redis.multi().get(key).del(key).exec();
    const stored = r?.[0]?.[1] as string | null | undefined;
    if (!stored || stored !== captureNonce) throw new BadRequestException('Rasm nonce yaroqsiz yoki muddati o\'tgan: kameradan qayta oling');

    const [teacher, group] = await Promise.all([
      this.prisma.user.findUniqueOrThrow({ where: { id: lesson.teacherId } }),
      this.prisma.group.findUniqueOrThrow({ where: { id: lesson.groupId } }),
    ]);
    const stamp = DateTime.fromMillis(now, { zone: center.timezone }).toFormat('yyyy-LL-dd HH:mm:ss');
    const watermark = `${teacher.fullName} | ${group.name} | ${stamp}`;
    const img = sharp(file.buffer).rotate();
    const meta = await img.metadata();
    const w = meta.width ?? 1280;
    const svg = Buffer.from(
      `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="64"><rect width="100%" height="100%" fill="black" fill-opacity="0.55"/>` +
        `<text x="16" y="42" font-size="28" fill="white" font-family="sans-serif">${watermark.replace(/[<>&"']/g, '')}</text></svg>`,
    );
    const out = await img.composite([{ input: svg, gravity: 'southwest' }]).jpeg({ quality: 82 }).toBuffer();

    const objectKey = this.storage.newKey('lesson_start_photo', 'jpg', new Date(now));
    const { sha256, size } = await this.storage.put(objectKey, out);

    const plannedEnd = lesson.plannedEndAt;
    const session = await this.prisma.$transaction(async (tx) => {
      const claimed = await tx.lesson.updateMany({ where: { id: lesson.id, status: 'SCHEDULED' }, data: { status: 'LIVE' } });
      if (claimed.count === 0) throw new ConflictException('Dars allaqachon boshlangan');
      const f = await tx.fileObject.create({
        data: { centerId: user.centerId, ownerId: user.id, purpose: 'LESSON_START_PHOTO', objectKey, mime: 'image/jpeg', sizeBytes: size, sha256 },
      });
      const s = await tx.lessonSession.create({
        data: { centerId: user.centerId, lessonId: lesson.id, teacherId: lesson.teacherId, startedAt: new Date(now), plannedEndAt: plannedEnd, lockOptions: { materials_during_lock: false } },
      });
      await tx.lessonStartPhoto.create({
        data: { sessionId: s.id, fileId: f.id, serverCapturedAt: new Date(now), deviceMeta: (clientMeta ?? {}) as object, sha256, watermarkText: watermark },
      });
      await tx.auditLog.create({ data: { centerId: user.centerId, actorId: user.id, action: 'LESSON_START', entityType: 'LessonSession', entityId: s.id } });
      return s;
    });

    await this.qr.init(session.id, plannedEnd.getTime() - now);
    this.rt.emit(rooms.group(lesson.groupId), 'lesson.started', { lessonId: lesson.id, sessionId: session.id, plannedEndAt: plannedEnd.toISOString() });
    return { sessionId: session.id, plannedEndAt: plannedEnd, qr: await this.qr.current(session.id) };
  }

  // ---------- QR skaner ----------

  private async logAttempt(sessionId: string, studentId: string, deviceId: string | undefined, result: ScanResult, ip?: string) {
    await this.prisma.qrScanAttempt.create({ data: { sessionId, studentId, deviceId, result, ip } });
  }

  private fail(code: string, message: string): never {
    throw new BadRequestException({ error: { code, message } });
  }

  async scan(user: AuthUser, sessionId: string, dto: ScanDto, ip?: string) {
    const rl = await this.redis.incr(`rl:scan:${user.id}`);
    if (rl === 1) await this.redis.expire(`rl:scan:${user.id}`, 60);

    const session = await this.prisma.lessonSession.findFirst({ where: { id: sessionId, centerId: user.centerId }, include: { lesson: true } });
    if (!session) throw new NotFoundException('Sessiya topilmadi');
    const attempt = (r: ScanResult) => this.logAttempt(session.id, user.id, dto.deviceId, r, ip);

    if (rl > 10) {
      await attempt('RATE_LIMITED');
      this.fail('RATE_LIMITED', 'Juda ko\'p urinish. Bir daqiqadan keyin qayta urining');
    }
    const now = this.clock.now();
    if (session.status !== 'LIVE' || session.plannedEndAt.getTime() <= now) {
      await attempt('SESSION_NOT_LIVE');
      this.fail('SESSION_NOT_LIVE', 'Dars faol emas');
    }
    const q = await this.qr.verify(session.id, dto.qrToken, now);
    if (!q.ok) {
      await attempt(q.reason === 'EXPIRED' ? 'EXPIRED' : q.reason === 'MALFORMED' ? 'MALFORMED' : 'BAD_SIGNATURE');
      this.fail(q.reason === 'EXPIRED' ? 'QR_EXPIRED' : 'QR_INVALID', 'QR kod eskirgan yoki noto\'g\'ri. Yangi kodni skaner qiling');
    }
    const member = await this.prisma.groupStudent.findFirst({ where: { groupId: session.lesson.groupId, studentId: user.id, leftAt: null } });
    if (!member) {
      await attempt('NOT_IN_GROUP');
      this.fail('NOT_IN_GROUP', 'Siz bu guruhga tegishli emassiz');
    }
    const device = await this.prisma.deviceRegistration.findFirst({ where: { id: dto.deviceId, userId: user.id, revokedAt: null } });
    if (!device) {
      await attempt('DEVICE_INVALID');
      this.fail('DEVICE_INVALID', 'Qurilma ro\'yxatdan o\'tmagan');
    }
    const other = await this.prisma.lockSession.findFirst({ where: { studentId: user.id, status: { in: ['PENDING', 'LOCKED'] }, sessionId: { not: session.id } } });
    const existing = await this.prisma.lockSession.findUnique({ where: { sessionId_studentId: { sessionId: session.id, studentId: user.id } } });
    if (other || existing?.status === 'UNLOCKED' || (existing && existing.deviceId !== device.id && existing.status !== 'FAILED')) {
      await attempt('ALREADY_LOCKED');
      this.fail('ALREADY_LOCKED', 'Siz allaqachon skaner qilgansiz yoki lock yakunlangan');
    }

    const center = await this.prisma.center.findUniqueOrThrow({ where: { id: user.centerId } });
    const settings = readSettings(center.settings);
    const remaining = session.plannedEndAt.getTime() - now;
    const hardCapMs = Math.min(settings.lockHardCapMin * 60_000, remaining + settings.lockGraceMin * 60_000);

    const lockData = {
      deviceId: device.id,
      status: 'PENDING' as const,
      enforcementMode: device.enforcementMode,
      plannedUnlockAt: session.plannedEndAt,
      hardCapUnlockAt: new Date(now + hardCapMs),
    };
    const lock = existing
      ? await this.prisma.lockSession.update({ where: { id: existing.id }, data: lockData })
      : await this.prisma.lockSession.create({ data: { ...lockData, sessionId: session.id, studentId: user.id, overrideSecret: this.locks.newOverrideSecret() } });

    const late = now > session.lesson.plannedStartAt.getTime() + settings.lateAfterMin * 60_000;
    const status: AttendanceStatus = late ? 'LATE' : 'PRESENT';
    await this.prisma.attendance.upsert({
      where: { lessonId_studentId: { lessonId: session.lessonId, studentId: user.id } },
      create: { lessonId: session.lessonId, studentId: user.id, status, source: 'QR' },
      update: { status, source: 'QR', markedAt: this.clock.date() },
    });
    await attempt('OK');

    const opts = session.lockOptions as { materials_during_lock?: boolean } | null;
    const issued = await this.locks.issuePolicy(lock, session.plannedEndAt, hardCapMs, !!opts?.materials_during_lock);
    this.rt.emit(rooms.session(session.id), 'student.scanned', { studentId: user.id, attendance: status, at: now });
    this.rt.emit(rooms.session(session.id), 'attendance.updated', { studentId: user.id, status });

    // Lock 30s ichida tasdiqlanmasa FAILED bo'ladi (SessionTicker).
    return { lockSessionId: lock.id, attendance: status, policy: issued.policy, payload: issued.payload, signature: issued.signature };
  }

  // ---------- davomat ----------

  async setAttendance(user: AuthUser, lessonId: string, dto: AttDto) {
    const lesson = await this.ownLesson(user, lessonId);
    const members = await this.prisma.groupStudent.findMany({ where: { groupId: lesson.groupId, leftAt: null }, select: { studentId: true } });
    const ok = new Set(members.map((m) => m.studentId));
    const items = dto.items.filter((i) => ok.has(i.studentId));
    await this.prisma.$transaction(
      items.map((i) =>
        this.prisma.attendance.upsert({
          where: { lessonId_studentId: { lessonId, studentId: i.studentId } },
          create: { lessonId, studentId: i.studentId, status: i.status, source: 'MANUAL', markedBy: user.id, note: i.note },
          update: { status: i.status, source: 'MANUAL', markedBy: user.id, note: i.note, markedAt: this.clock.date() },
        }),
      ),
    );
    for (const i of items) {
      this.rt.emit(rooms.session(lessonId), 'attendance.updated', { studentId: i.studentId, status: i.status });
      this.rt.emit(rooms.child(i.studentId), 'attendance.updated', { lessonId, status: i.status });
    }
    return { updated: items.length };
  }

  // ---------- yakunlash ----------

  async endSession(sessionId: string, actor: AuthUser | null, reason: EndReason) {
    const session = await this.prisma.lessonSession.findUnique({ where: { id: sessionId }, include: { lesson: true } });
    if (!session) throw new NotFoundException();
    if (actor) {
      if (session.centerId !== actor.centerId) throw new NotFoundException();
      if (actor.role === 'TEACHER' && session.teacherId !== actor.id) throw new ForbiddenException();
    }
    const claimed = await this.prisma.lessonSession.updateMany({
      where: { id: sessionId, status: 'LIVE' },
      data: { status: 'ENDED', endedAt: this.clock.date(), endedBy: actor?.id ?? null, endReason: reason },
    });
    if (claimed.count === 0) return { ended: false };

    await this.prisma.lesson.update({ where: { id: session.lessonId }, data: { status: 'ENDED' } });
    await this.qr.end(sessionId);
    const opened = await this.locks.unlockAll(sessionId, 'LESSON_ENDED');

    // Skaner qilmaganlar / belgilanmaganlar => ABSENT
    const members = await this.prisma.groupStudent.findMany({ where: { groupId: session.lesson.groupId, leftAt: null }, select: { studentId: true } });
    const marked = await this.prisma.attendance.findMany({ where: { lessonId: session.lessonId }, select: { studentId: true } });
    const done = new Set(marked.map((m) => m.studentId));
    const absent = members.map((m) => m.studentId).filter((id) => !done.has(id));
    if (absent.length) {
      await this.prisma.attendance.createMany({
        data: absent.map((studentId) => ({ lessonId: session.lessonId, studentId, status: 'ABSENT' as const, source: 'SYSTEM' as const })),
        skipDuplicates: true,
      });
      const students = await this.prisma.user.findMany({ where: { id: { in: absent } }, select: { id: true, fullName: true } });
      for (const s of students) {
        const parents = await this.access.parentIds(s.id);
        await this.notif.notifyMany(parents, 'CHILD_ABSENT', 'Darsga kelmadi', `${s.fullName} bugungi darsga kelmadi.`, { studentId: s.id, lessonId: session.lessonId });
      }
    }

    const payload = { sessionId, endedAt: this.clock.now(), reason };
    this.rt.emit(rooms.session(sessionId), 'lesson.ended', payload);
    this.rt.emit(rooms.group(session.lesson.groupId), 'lesson.ended', payload);
    await this.notif.push(opened.map((l) => l.studentId), { type: 'LESSON_ENDED', sessionId, title: '', body: '' }, true);
    return { ended: true, unlocked: opened.length };
  }

  // ---------- monitor ----------

  async monitor(user: AuthUser, sessionId: string) {
    const session = await this.prisma.lessonSession.findFirst({ where: { id: sessionId, centerId: user.centerId }, include: { lesson: true, locks: true } });
    if (!session) throw new NotFoundException();
    if (user.role === 'TEACHER' && session.teacherId !== user.id) throw new ForbiddenException();
    const [members, att] = await Promise.all([
      this.prisma.groupStudent.findMany({ where: { groupId: session.lesson.groupId, leftAt: null }, include: { student: { select: { id: true, fullName: true } } } }),
      this.prisma.attendance.findMany({ where: { lessonId: session.lessonId } }),
    ]);
    return {
      session: { id: session.id, status: session.status, startedAt: session.startedAt, plannedEndAt: session.plannedEndAt, lessonId: session.lessonId },
      students: members.map((m) => {
        const lock = session.locks.find((l) => l.studentId === m.studentId);
        const a = att.find((x) => x.studentId === m.studentId);
        return {
          studentId: m.studentId,
          fullName: m.student.fullName,
          attendance: a?.status ?? null,
          lockId: lock?.id ?? null,
          lockStatus: lock?.status ?? null,
          enforcementMode: lock?.enforcementMode ?? null,
          tamperCount: lock?.tamperCount ?? 0,
          lastHeartbeatAt: lock?.lastHeartbeatAt ?? null,
        };
      }),
    };
  }

  // ---------- fon vazifalar ----------

  @Interval(10_000)
  async autoEnd() {
    try {
      const due = await this.prisma.lessonSession.findMany({ where: { status: 'LIVE', plannedEndAt: { lte: this.clock.date() } }, select: { id: true } });
      for (const s of due) await this.endSession(s.id, null, 'AUTO_SCHEDULE');
    } catch (e) {
      this.log.error(`autoEnd: ${(e as Error).message}`);
    }
  }

  /** Ack kelmagan (30s) lock'lar FAILED; hard cap o'tgan lock'lar server tomonda yopiladi. */
  @Interval(10_000)
  async lockHousekeeping() {
    try {
      const now = this.clock.now();
      const stale = await this.prisma.lockSession.updateMany({
        where: { status: 'PENDING', createdAt: { lt: new Date(now - 30_000) } },
        data: { status: 'FAILED' },
      });
      if (stale.count) this.log.warn(`${stale.count} ta lock ack olmadi (FAILED)`);
      const over = await this.prisma.lockSession.findMany({ where: { status: 'LOCKED', hardCapUnlockAt: { lte: new Date(now) } } });
      for (const l of over) await this.locks.finish(l, 'TIMER_FAILSAFE');
    } catch (e) {
      this.log.error(`housekeeping: ${(e as Error).message}`);
    }
  }

  @Interval(2_000)
  async qrTick() {
    try {
      const ids = await this.redis.smembers('live_sessions');
      for (const id of ids) {
        const st = await this.redis.get(`session:${id}:state`);
        if (!st) {
          await this.redis.srem('live_sessions', id);
          continue;
        }
        const tick = await this.qr.tickIfNew(id);
        if (tick) this.rt.emit(rooms.session(id), 'qr.tick', tick);
      }
    } catch (e) {
      this.log.error(`qrTick: ${(e as Error).message}`);
    }
  }
}

@Controller()
class LessonsController {
  constructor(private svc: LessonsService, private qr: QrService, private prisma: PrismaService, private locks: LockService) {}

  @Roles('TEACHER', 'ADMIN') @Post('lessons/:id/capture-nonce') @HttpCode(200)
  nonce(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.captureNonce(u, id); }

  @Roles('TEACHER', 'ADMIN') @Post('lessons/:id/sessions/start')
  @UseInterceptors(FileInterceptor('photo', { limits: { fileSize: 8 * 1024 * 1024 } }))
  start(@CurrentUser() u: AuthUser, @Param('id') id: string, @UploadedFile() photo: Express.Multer.File | undefined, @Body() b: { captureNonce?: string; clientMeta?: string }) {
    let meta: unknown = {};
    try { meta = b.clientMeta ? JSON.parse(b.clientMeta) : {}; } catch { throw new BadRequestException('clientMeta JSON emas'); }
    return this.svc.start(u, id, photo, b.captureNonce ?? '', meta);
  }

  @Roles('TEACHER', 'ADMIN') @Get('lessons/:id')
  async lessonOne(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    const l = await this.prisma.lesson.findFirst({
      where: { id, centerId: u.centerId, ...(u.role === 'TEACHER' ? { teacherId: u.id } : {}) },
      include: { group: { select: { id: true, name: true } }, session: { select: { id: true, status: true } } },
    });
    if (!l) throw new NotFoundException('Dars topilmadi');
    return l;
  }

  @Roles('TEACHER', 'ADMIN') @Get('lessons/sessions/:id')
  monitor(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.monitor(u, id); }

  @Roles('TEACHER', 'ADMIN') @Get('lessons/sessions/:id/qr')
  async qrNow(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.svc.monitor(u, id);
    return this.qr.current(id);
  }

  @Roles('TEACHER', 'ADMIN') @Put('lessons/:id/attendance')
  att(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: AttDto) { return this.svc.setAttendance(u, id, b); }

  @Roles('TEACHER', 'ADMIN') @Post('lessons/sessions/:id/end') @HttpCode(200)
  end(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.endSession(id, u, 'TEACHER'); }

  @Roles('TEACHER', 'ADMIN') @Post('lessons/sessions/:id/override') @HttpCode(200)
  override(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: OverrideAllDto) { return this.locks.override(u, id, b.studentIds, b.reason); }

  @Roles('STUDENT') @Post('lessons/sessions/:id/scan') @HttpCode(200)
  scan(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: ScanDto, @Req() req: Request) { return this.svc.scan(u, id, b, req.ip); }

  @Roles('TEACHER', 'ADMIN') @Get('teacher/lessons')
  async myLessons(@CurrentUser() u: AuthUser, @Query('date') date?: string) {
    const center = await this.prisma.center.findUniqueOrThrow({ where: { id: u.centerId } });
    const day = (date ? DateTime.fromISO(date, { zone: center.timezone }) : DateTime.now().setZone(center.timezone)).startOf('day');
    return this.prisma.lesson.findMany({
      where: { centerId: u.centerId, ...(u.role === 'TEACHER' ? { teacherId: u.id } : {}), plannedStartAt: { gte: day.toJSDate(), lt: day.plus({ days: 1 }).toJSDate() } },
      include: { group: { select: { id: true, name: true } }, session: { select: { id: true, status: true } } },
      orderBy: { plannedStartAt: 'asc' },
    });
  }
}

@Module({ imports: [LockModule], controllers: [LessonsController], providers: [LessonsService, QrService], exports: [LessonsService] })
export class LessonsModule {}
