import {
  BadRequestException,
  Body,
  Controller,
  ForbiddenException,
  Get,
  HttpCode,
  Injectable,
  Module,
  NotFoundException,
  Param,
  Post,
} from '@nestjs/common';
import { EnforcementMode, LockEventType, LockSession, UnlockReason } from '@prisma/client';
import { Type } from 'class-transformer';
import { ArrayMaxSize, IsArray, IsBoolean, IsEnum, IsInt, IsObject, IsOptional, IsString, ValidateNested } from 'class-validator';
import { randomBytes, randomUUID } from 'crypto';
import { AccessService } from '../common/access';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { CryptoService, PrismaService, RedisService, ServerClock } from '../common/infra';
import { EMERGENCY_NUMBERS } from '../common/settings';
import { NotificationsService } from '../notifications/notifications';
import { RealtimeService, rooms } from '../realtime/realtime';
import { LockPolicy, loadKeys, offlineCode, signPolicy } from './lock-policy';

class AckDto {
  @IsEnum(EnforcementMode) enforcementMode!: EnforcementMode;
  @IsBoolean() ok!: boolean;
  @IsOptional() @IsString() error?: string;
}
class LockEventDto {
  @IsEnum(LockEventType) type!: LockEventType;
  @IsOptional() @IsObject() payload?: Record<string, unknown>;
  @IsOptional() @IsInt() deviceElapsedMs?: number;
  @IsOptional() @IsInt() deviceWallMs?: number;
}
class EventsDto {
  @IsArray() @ArrayMaxSize(200) @ValidateNested({ each: true }) @Type(() => LockEventDto) events!: LockEventDto[];
}
class HeartbeatDto extends EventsDto {
  @IsOptional() @IsInt() elapsedMs?: number;
  @IsOptional() @IsInt() wallMs?: number;
}
class UnlockReportDto {
  @IsEnum(['TIMER_FAILSAFE', 'OFFLINE_CODE', 'DEVICE_ERROR']) reason!: 'TIMER_FAILSAFE' | 'OFFLINE_CODE' | 'DEVICE_ERROR';
}
class OverrideDto {
  @IsString() reason!: string;
}

const TAMPER: LockEventType[] = ['ESCAPE_ATTEMPT', 'ACCESSIBILITY_DISABLED', 'OVERLAY_REVOKED', 'TIME_CHANGED'];
const PARENT_ALERT: LockEventType[] = ['ACCESSIBILITY_DISABLED', 'TIME_CHANGED'];

@Injectable()
export class LockService {
  private keys = loadKeys(process.env.LOCK_SIGNING_PRIVATE_KEY, process.env.LOCK_SIGNING_PUBLIC_KEY);

  constructor(
    private prisma: PrismaService,
    private redis: RedisService,
    private clock: ServerClock,
    private crypto: CryptoService,
    private rt: RealtimeService,
    private notif: NotificationsService,
    private access: AccessService,
  ) {}

  newOverrideSecret(): string {
    return randomBytes(24).toString('base64url');
  }

  async issuePolicy(lock: LockSession, plannedEnd: Date, hardCapMs: number, materials: boolean) {
    const now = this.clock.now();
    const contacts = await this.prisma.whitelistContact.findMany({ where: { studentId: lock.studentId, status: 'APPROVED' } });
    const policy: LockPolicy = {
      v: 1,
      lock_session_id: lock.id,
      lesson_session_id: lock.sessionId,
      student_id: lock.studentId,
      issued_server_time_ms: now,
      remaining_ms: Math.max(0, plannedEnd.getTime() - now),
      hard_cap_ms: hardCapMs,
      allow: {
        emergency_numbers: [...EMERGENCY_NUMBERS],
        whitelist: contacts.map((c) => ({ label: c.label, e164: this.crypto.decrypt(c.phoneEnc) })),
        sms: true,
        materials,
      },
      offline_unlock_secret: lock.overrideSecret,
      nonce: randomUUID(),
    };
    const signed = signPolicy(policy, this.keys.priv);
    await this.prisma.lockSession.update({ where: { id: lock.id }, data: { policyHash: signed.signature.slice(0, 64) } });
    return { policy, ...signed };
  }

  private async own(user: AuthUser, lockId: string): Promise<LockSession> {
    const lock = await this.prisma.lockSession.findUnique({ where: { id: lockId } });
    if (!lock || lock.studentId !== user.id) throw new NotFoundException('Lock topilmadi');
    return lock;
  }

  private async sessionOf(sessionId: string) {
    return this.prisma.lessonSession.findUniqueOrThrow({ where: { id: sessionId } });
  }

  async ack(user: AuthUser, lockId: string, dto: AckDto) {
    const lock = await this.own(user, lockId);
    if (lock.status === 'UNLOCKED') return this.state(user, lockId);
    const now = this.clock.date();
    const session = await this.sessionOf(lock.sessionId);
    if (dto.ok) {
      await this.prisma.lockSession.update({
        where: { id: lockId },
        data: { status: 'LOCKED', lockedAt: now, enforcementMode: dto.enforcementMode, lastHeartbeatAt: now },
      });
      await this.prisma.lockEvent.create({ data: { lockId, type: 'ACK', payload: { mode: dto.enforcementMode } } });
      this.rt.emit(rooms.session(lock.sessionId), 'student.locked', { studentId: lock.studentId, lockId, mode: dto.enforcementMode });
      const student = await this.prisma.user.findUniqueOrThrow({ where: { id: lock.studentId } });
      const full = dto.enforcementMode === 'ANDROID_DEVICE_OWNER' || dto.enforcementMode === 'IOS_MDM_SINGLE_APP';
      const parents = await this.access.parentIds(lock.studentId);
      this.parentsEmit(lock.studentId, 'parent.child.locked', { studentId: lock.studentId, mode: dto.enforcementMode });
      await this.notif.notifyMany(
        parents,
        'CHILD_LOCKED',
        'Dars boshlandi',
        `${student.fullName} darsga keldi, telefon ${full ? 'bloklandi' : 'qisman bloklandi'}.`,
        { studentId: lock.studentId, sessionId: session.id },
      );
    } else {
      await this.prisma.lockSession.update({ where: { id: lockId }, data: { status: 'FAILED' } });
      await this.prisma.lockEvent.create({ data: { lockId, type: 'FAILSAFE_TRIGGERED', payload: { error: dto.error ?? 'enforce failed' } } });
      this.rt.emit(rooms.session(lock.sessionId), 'student.tamper', { studentId: lock.studentId, type: 'LOCK_FAILED', at: now.getTime() });
    }
    return this.state(user, lockId);
  }

  private parentsEmit(studentId: string, event: string, payload: unknown) {
    this.rt.emit(rooms.child(studentId), event, payload);
  }

  async recordEvents(lock: LockSession, events: LockEventDto[]) {
    if (events.length === 0) return;
    await this.prisma.lockEvent.createMany({
      data: events.map((e) => ({
        lockId: lock.id,
        type: e.type,
        payload: (e.payload ?? {}) as object,
        deviceElapsedMs: e.deviceElapsedMs != null ? BigInt(e.deviceElapsedMs) : null,
        deviceWallMs: e.deviceWallMs != null ? BigInt(e.deviceWallMs) : null,
      })),
    });
    const tamper = events.filter((e) => TAMPER.includes(e.type));
    if (tamper.length === 0) return;
    await this.prisma.lockSession.update({ where: { id: lock.id }, data: { tamperCount: { increment: tamper.length } } });
    for (const t of tamper) {
      this.rt.emit(rooms.session(lock.sessionId), 'student.tamper', { studentId: lock.studentId, type: t.type, at: this.clock.now() });
    }
    const alert = tamper.find((t) => PARENT_ALERT.includes(t.type));
    if (alert) {
      const first = await this.redis.set(`tamper_notified:${lock.id}:${alert.type}`, '1', 'EX', 600, 'NX');
      if (first) {
        const parents = await this.access.parentIds(lock.studentId);
        await this.notif.notifyMany(parents, 'CHILD_TAMPER', 'Ogohlantirish', 'Farzandingiz telefonidagi dars bloki buzilgan bo\'lishi mumkin.', {
          studentId: lock.studentId,
          type: alert.type,
        });
      }
    }
  }

  async heartbeat(user: AuthUser, lockId: string, dto: HeartbeatDto) {
    const lock = await this.own(user, lockId);
    await this.prisma.lockSession.update({ where: { id: lockId }, data: { lastHeartbeatAt: this.clock.date() } });
    await this.recordEvents(lock, [
      { type: 'HEARTBEAT', deviceElapsedMs: dto.elapsedMs, deviceWallMs: dto.wallMs },
      ...(dto.events ?? []),
    ]);
    return this.state(user, lockId);
  }

  async events(user: AuthUser, lockId: string, dto: EventsDto) {
    const lock = await this.own(user, lockId);
    await this.recordEvents(lock, dto.events);
    return { ok: true };
  }

  /** Qurilma serverdagi haqiqiy holatni ko'radi (reboot/qayta ulanishdan keyin ham). */
  async state(user: AuthUser, lockId: string) {
    const lock = await this.own(user, lockId);
    const session = await this.sessionOf(lock.sessionId);
    const now = this.clock.now();
    const ended = lock.status === 'UNLOCKED' || lock.status === 'FAILED' || session.status === 'ENDED';
    return {
      status: lock.status,
      unlockNow: ended,
      unlockReason: lock.unlockReason,
      serverTimeMs: now,
      remainingMs: ended ? 0 : Math.max(0, session.plannedEndAt.getTime() - now),
      hardCapRemainingMs: Math.max(0, lock.hardCapUnlockAt.getTime() - now),
    };
  }

  async unlockReport(user: AuthUser, lockId: string, reason: UnlockReport) {
    const lock = await this.own(user, lockId);
    if (lock.status === 'LOCKED' || lock.status === 'PENDING') {
      await this.finish(lock, reason);
      await this.recordEvents(lock, [{ type: 'UNLOCKED_LOCAL', payload: { reason } }]);
    }
    return { ok: true };
  }

  /** Bitta lock'ni tugatadi va tegishli eventlarni yuboradi. */
  async finish(lock: LockSession, reason: UnlockReason) {
    const res = await this.prisma.lockSession.updateMany({
      where: { id: lock.id, status: { in: ['PENDING', 'LOCKED'] } },
      data: { status: 'UNLOCKED', unlockedAt: this.clock.date(), unlockReason: reason },
    });
    if (res.count === 0) return false;
    this.rt.emit(rooms.session(lock.sessionId), 'student.unlocked', { studentId: lock.studentId, lockId: lock.id, reason });
    this.parentsEmit(lock.studentId, 'parent.child.unlocked', { studentId: lock.studentId, reason });
    return true;
  }

  /** Dars tugaganda: hamma faol lock'lar ochiladi, qurilmalarga signal yuboriladi. */
  async unlockAll(sessionId: string, reason: UnlockReason, ids?: string[]) {
    const locks = await this.prisma.lockSession.findMany({
      where: { sessionId, status: { in: ['PENDING', 'LOCKED'] }, ...(ids ? { studentId: { in: ids } } : {}) },
    });
    const opened: LockSession[] = [];
    for (const l of locks) if (await this.finish(l, reason)) opened.push(l);
    return opened;
  }

  async override(actor: AuthUser, sessionId: string, studentIds: string[] | undefined, reason: string) {
    const s = await this.prisma.lessonSession.findFirst({ where: { id: sessionId, centerId: actor.centerId } });
    if (!s) throw new NotFoundException();
    if (actor.role === 'TEACHER' && s.teacherId !== actor.id) throw new ForbiddenException();
    const why: UnlockReason = actor.role === 'ADMIN' ? 'ADMIN_OVERRIDE' : 'TEACHER_OVERRIDE';
    const opened = await this.unlockAll(sessionId, why, studentIds);
    for (const l of opened) {
      this.rt.emit(rooms.user(l.studentId), 'lock.override', { lockId: l.id, reason });
      await this.notif.push([l.studentId], { type: 'LOCK_OVERRIDE', lockId: l.id, title: '', body: '' }, true);
      const parents = await this.access.parentIds(l.studentId);
      await this.notif.notifyMany(parents, 'CHILD_OVERRIDE', 'Telefon blokdan chiqarildi', `O'qituvchi farzandingiz telefonini muddatidan oldin ochdi: ${reason}`, { studentId: l.studentId });
    }
    await this.prisma.auditLog.create({
      data: { centerId: actor.centerId, actorId: actor.id, action: 'LOCK_OVERRIDE', entityType: 'LessonSession', entityId: sessionId, meta: { reason, studentIds: opened.map((l) => l.studentId) } },
    });
    return { unlocked: opened.length };
  }

  async overrideOne(actor: AuthUser, lockId: string, reason: string) {
    const l = await this.prisma.lockSession.findUnique({ where: { id: lockId } });
    if (!l) throw new NotFoundException();
    return this.override(actor, l.sessionId, [l.studentId], reason);
  }

  /** O'qituvchi yoki ota-ona ko'rsatadigan offline kod. */
  async offlineCodeFor(actor: AuthUser, lockId: string) {
    const l = await this.prisma.lockSession.findUnique({ where: { id: lockId }, include: { session: true } });
    if (!l) throw new NotFoundException();
    if (actor.role === 'PARENT') await this.access.parentChild(actor, l.studentId);
    else if (actor.role === 'TEACHER' && l.session.teacherId !== actor.id) throw new ForbiddenException();
    else if (actor.role === 'ADMIN' && l.session.centerId !== actor.centerId) throw new ForbiddenException();
    if (l.status === 'UNLOCKED') throw new BadRequestException('Allaqachon ochilgan');
    return { code: offlineCode(l.overrideSecret, this.clock.now()), validForMs: 10 * 60 * 1000 };
  }
}

type UnlockReport = 'TIMER_FAILSAFE' | 'OFFLINE_CODE' | 'DEVICE_ERROR';

@Controller('lock')
class LockController {
  constructor(private svc: LockService) {}

  @Roles('STUDENT') @Post(':id/ack') @HttpCode(200)
  ack(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: AckDto) { return this.svc.ack(u, id, b); }

  @Roles('STUDENT') @Post(':id/heartbeat') @HttpCode(200)
  hb(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: HeartbeatDto) { return this.svc.heartbeat(u, id, b); }

  @Roles('STUDENT') @Post(':id/events') @HttpCode(200)
  events(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: EventsDto) { return this.svc.events(u, id, b); }

  @Roles('STUDENT') @Get(':id/state')
  state(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.state(u, id); }

  @Roles('STUDENT') @Post(':id/unlock-report') @HttpCode(200)
  report(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: UnlockReportDto) { return this.svc.unlockReport(u, id, b.reason); }

  @Roles('TEACHER', 'ADMIN') @Post('sessions/:id/override') @HttpCode(200)
  override(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: OverrideDto) { return this.svc.overrideOne(u, id, b.reason); }

  @Roles('TEACHER', 'PARENT', 'ADMIN') @Get(':id/offline-code')
  code(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.offlineCodeFor(u, id); }
}

@Module({ controllers: [LockController], providers: [LockService], exports: [LockService] })
export class LockModule {}
