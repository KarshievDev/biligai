import { BadRequestException, Body, Controller, Delete, ForbiddenException, Get, Injectable, Module, NotFoundException, Param, Post } from '@nestjs/common';
import { IsBoolean, IsOptional, IsString } from 'class-validator';
import { normalizePhone } from '../auth/auth';
import { AccessService } from '../common/access';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { CryptoService, PrismaService, ServerClock } from '../common/infra';
import { EMERGENCY_NUMBERS, readSettings } from '../common/settings';
import { NotificationsService } from '../notifications/notifications';

class ContactDto {
  @IsString() label!: string;
  @IsString() phone!: string;
  @IsOptional() @IsBoolean() isEmergency?: boolean;
}

@Injectable()
export class ContactsService {
  constructor(
    private prisma: PrismaService,
    private crypto: CryptoService,
    private clock: ServerClock,
    private access: AccessService,
    private notif: NotificationsService,
  ) {}

  private view(c: { id: string; label: string; phoneEnc: string; status: string; isEmergency: boolean }) {
    return { id: c.id, label: c.label, phone: this.crypto.decrypt(c.phoneEnc), status: c.status, isEmergency: c.isEmergency };
  }

  async list(studentId: string) {
    const rows = await this.prisma.whitelistContact.findMany({ where: { studentId, status: { not: 'REMOVED' } }, orderBy: { createdAt: 'asc' } });
    return rows.map((r) => this.view(r));
  }

  async add(user: AuthUser, dto: ContactDto) {
    const phone = normalizePhone(dto.phone);
    if (!/^\+\d{9,15}$/.test(phone)) throw new BadRequestException('Telefon raqami noto\'g\'ri');
    if ((EMERGENCY_NUMBERS as readonly string[]).includes(phone.replace('+', ''))) throw new BadRequestException('Favqulodda raqamlar har doim ruxsat etilgan');
    const center = await this.prisma.center.findUniqueOrThrow({ where: { id: user.centerId } });
    const count = await this.prisma.whitelistContact.count({ where: { studentId: user.id, status: { in: ['PENDING_PARENT', 'APPROVED'] } } });
    if (count >= readSettings(center.settings).maxWhitelistContacts) throw new BadRequestException('Kontaktlar soni chegaradan oshdi');
    const phoneHash = this.crypto.hash(phone);
    const row = await this.prisma.whitelistContact.upsert({
      where: { studentId_phoneHash: { studentId: user.id, phoneHash } },
      create: { studentId: user.id, label: dto.label, phoneEnc: this.crypto.encrypt(phone), phoneHash, isEmergency: dto.isEmergency ?? false, requestedBy: user.id },
      update: { label: dto.label, status: 'PENDING_PARENT', approvedBy: null, approvedAt: null },
    });
    const parents = await this.access.parentIds(user.id);
    await this.notif.notifyMany(parents, 'CONTACT_REQUEST', 'Yangi kontakt so\'rovi', `${dto.label} raqamini dars paytida ruxsat etilganlar ro'yxatiga qo'shish so'raldi.`, { contactId: row.id, studentId: user.id });
    return this.view(row);
  }

  async remove(user: AuthUser, id: string) {
    const res = await this.prisma.whitelistContact.updateMany({ where: { id, studentId: user.id }, data: { status: 'REMOVED' } });
    if (res.count === 0) throw new NotFoundException();
    return { ok: true };
  }

  async pendingForParent(parent: AuthUser) {
    const kids = await this.access.childIds(parent.id);
    const rows = await this.prisma.whitelistContact.findMany({ where: { studentId: { in: kids }, status: 'PENDING_PARENT' } });
    return rows.map((r) => ({ ...this.view(r), studentId: r.studentId }));
  }

  async decide(parent: AuthUser, id: string, approve: boolean) {
    const c = await this.prisma.whitelistContact.findUnique({ where: { id } });
    if (!c) throw new NotFoundException();
    const link = await this.access.parentChild(parent, c.studentId);
    if (!link.canApproveContacts) throw new ForbiddenException();
    await this.prisma.whitelistContact.update({
      where: { id },
      data: approve ? { status: 'APPROVED', approvedBy: parent.id, approvedAt: this.clock.date() } : { status: 'REJECTED', approvedBy: parent.id, approvedAt: this.clock.date() },
    });
    await this.notif.notify(c.studentId, approve ? 'CONTACT_APPROVED' : 'CONTACT_REJECTED', 'Kontakt so\'rovi', approve ? `${c.label} tasdiqlandi.` : `${c.label} rad etildi.`);
    return { ok: true };
  }
}

@Controller()
class ContactsController {
  constructor(private svc: ContactsService) {}

  @Roles('STUDENT') @Get('student/whitelist-contacts') list(@CurrentUser() u: AuthUser) { return this.svc.list(u.id); }
  @Roles('STUDENT') @Post('student/whitelist-contacts') add(@CurrentUser() u: AuthUser, @Body() b: ContactDto) { return this.svc.add(u, b); }
  @Roles('STUDENT') @Delete('student/whitelist-contacts/:id') remove(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.remove(u, id); }

  @Roles('PARENT') @Get('parent/whitelist-requests') pending(@CurrentUser() u: AuthUser) { return this.svc.pendingForParent(u); }
  @Roles('PARENT') @Post('parent/whitelist-requests/:id/approve') approve(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.decide(u, id, true); }
  @Roles('PARENT') @Post('parent/whitelist-requests/:id/reject') reject(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.decide(u, id, false); }
}

@Module({ controllers: [ContactsController], providers: [ContactsService] })
export class ContactsModule {}
