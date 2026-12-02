import { Body, Controller, Get, Global, Injectable, Logger, Module, Param, Post, Query } from '@nestjs/common';
import * as admin from 'firebase-admin';
import { CurrentUser, AuthUser } from '../common/auth';
import { PrismaService } from '../common/infra';
import { RealtimeModule, RealtimeService, rooms } from '../realtime/realtime';

@Injectable()
export class NotificationsService {
  private log = new Logger('Notifications');
  private fcm?: admin.messaging.Messaging;

  constructor(private prisma: PrismaService, private rt: RealtimeService) {
    const b64 = process.env.FCM_SERVICE_ACCOUNT_B64;
    if (b64) {
      const cred = JSON.parse(Buffer.from(b64, 'base64').toString('utf8'));
      const app = admin.apps.length ? admin.app() : admin.initializeApp({ credential: admin.credential.cert(cred) });
      this.fcm = app.messaging();
    } else {
      this.log.warn('FCM_SERVICE_ACCOUNT_B64 yo\'q: push yuborilmaydi (faqat in-app + WebSocket)');
    }
  }

  /** In-app yozuv + WS + (sozlangan bo'lsa) push. */
  async notify(userId: string, type: string, title: string, body: string, data: Record<string, string> = {}) {
    const n = await this.prisma.notification.create({ data: { userId, type, title, body, data } });
    this.rt.emit(rooms.user(userId), 'notification.new', { id: n.id, type, title, body, data });
    await this.push([userId], { type, title, body, ...data });
    return n;
  }

  async notifyMany(userIds: string[], type: string, title: string, body: string, data: Record<string, string> = {}) {
    await Promise.all(userIds.map((u) => this.notify(u, type, title, body, data)));
  }

  /** High-priority data push (lock.override, lesson.ended kabi signallar uchun ham). */
  async push(userIds: string[], data: Record<string, string>, silent = false) {
    if (!this.fcm || userIds.length === 0) return;
    const devices = await this.prisma.deviceRegistration.findMany({
      where: { userId: { in: userIds }, revokedAt: null, pushToken: { not: null } },
      select: { pushToken: true, platform: true },
    });
    for (const d of devices) {
      try {
        await this.fcm.send({
          token: d.pushToken as string,
          data,
          ...(silent ? {} : { notification: { title: data.title, body: data.body } }),
          android: { priority: 'high' },
          apns: { headers: { 'apns-priority': '10' }, payload: { aps: { 'content-available': 1 } } },
        });
      } catch (e) {
        this.log.warn(`push failed: ${(e as Error).message}`);
      }
    }
  }
}

@Controller('notifications')
class NotificationsController {
  constructor(private prisma: PrismaService) {}

  @Get()
  list(@CurrentUser() u: AuthUser, @Query('unread') unread?: string) {
    return this.prisma.notification.findMany({
      where: { userId: u.id, ...(unread === '1' ? { readAt: null } : {}) },
      orderBy: { createdAt: 'desc' },
      take: 100,
    });
  }

  @Post(':id/read')
  async read(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.prisma.notification.updateMany({ where: { id, userId: u.id }, data: { readAt: new Date() } });
    return { ok: true };
  }

  @Post('read-all')
  async readAll(@CurrentUser() u: AuthUser, @Body() _b: unknown) {
    await this.prisma.notification.updateMany({ where: { userId: u.id, readAt: null }, data: { readAt: new Date() } });
    return { ok: true };
  }
}

@Global()
@Module({
  imports: [RealtimeModule],
  controllers: [NotificationsController],
  providers: [NotificationsService],
  exports: [NotificationsService],
})
export class NotificationsModule {}
