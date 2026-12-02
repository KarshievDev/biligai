import { Global, Injectable, Logger, Module } from '@nestjs/common';
import { JwtModule, JwtService } from '@nestjs/jwt';
import {
  ConnectedSocket,
  MessageBody,
  OnGatewayConnection,
  OnGatewayDisconnect,
  SubscribeMessage,
  WebSocketGateway,
  WebSocketServer,
} from '@nestjs/websockets';
import { Role } from '@prisma/client';
import { Server, Socket } from 'socket.io';
import { PrismaService, RedisService } from '../common/infra';

export const rooms = {
  user: (id: string) => `user:${id}`,
  session: (id: string) => `session:${id}`,
  group: (id: string) => `group:${id}`,
  child: (id: string) => `child:${id}`,
};

/** Boshqa modullar shu servis orqali event yuboradi. */
@Injectable()
export class RealtimeService {
  server?: Server;
  emit(room: string, event: string, payload: unknown) {
    this.server?.to(room).emit(event, payload);
  }
}

interface SockUser {
  id: string;
  role: Role;
  centerId: string;
}

@WebSocketGateway({ namespace: '/rt', cors: { origin: (process.env.CORS_ORIGINS ?? '').split(',').filter(Boolean) } })
export class RealtimeGateway implements OnGatewayConnection, OnGatewayDisconnect {
  @WebSocketServer() server!: Server;
  private log = new Logger('Realtime');

  constructor(
    private jwt: JwtService,
    private prisma: PrismaService,
    private redis: RedisService,
    private rt: RealtimeService,
  ) {}

  afterInit() {
    this.rt.server = this.server;
  }

  async handleConnection(client: Socket) {
    try {
      const token = (client.handshake.auth?.token as string | undefined) ?? '';
      const p = await this.jwt.verifyAsync<{ sub: string; role: Role; cid: string }>(token);
      const user: SockUser = { id: p.sub, role: p.role, centerId: p.cid };
      client.data.user = user;
      await client.join(rooms.user(user.id));
      if (user.role === 'PARENT') {
        const kids = await this.prisma.parentStudent.findMany({ where: { parentId: user.id } });
        for (const k of kids) await client.join(rooms.child(k.studentId));
      }
      if (user.role === 'STUDENT') {
        const gs = await this.prisma.groupStudent.findMany({ where: { studentId: user.id, leftAt: null } });
        for (const g of gs) await client.join(rooms.group(g.groupId));
      }
      await this.redis.set(`presence:${user.id}`, '1', 'EX', 90);
    } catch {
      client.disconnect(true);
    }
  }

  handleDisconnect(client: Socket) {
    const u = client.data.user as SockUser | undefined;
    if (u) this.log.debug(`disconnect ${u.id}`);
  }

  @SubscribeMessage('presence.ping')
  async ping(@ConnectedSocket() client: Socket) {
    const u = client.data.user as SockUser | undefined;
    if (u) await this.redis.set(`presence:${u.id}`, '1', 'EX', 90);
    return { ok: true };
  }

  /** Faqat dars o'qituvchisi (yoki admin) sessiya xonasiga qo'shila oladi. */
  @SubscribeMessage('session.join')
  async join(@ConnectedSocket() client: Socket, @MessageBody() body: { sessionId: string }) {
    const u = client.data.user as SockUser | undefined;
    if (!u) return { ok: false };
    const s = await this.prisma.lessonSession.findFirst({ where: { id: body?.sessionId, centerId: u.centerId } });
    if (!s || (u.role === 'TEACHER' && s.teacherId !== u.id) || (u.role !== 'TEACHER' && u.role !== 'ADMIN')) {
      return { ok: false };
    }
    await client.join(rooms.session(s.id));
    return { ok: true };
  }
}

@Global()
@Module({
  imports: [
    JwtModule.registerAsync({
      useFactory: () => ({ secret: process.env.JWT_ACCESS_SECRET, signOptions: { expiresIn: process.env.JWT_ACCESS_TTL ?? '15m' } }),
    }),
  ],
  providers: [RealtimeService, RealtimeGateway],
  exports: [RealtimeService],
})
export class RealtimeModule {}
