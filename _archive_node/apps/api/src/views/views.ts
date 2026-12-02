import { Controller, Get, Injectable, Module, NotFoundException, Param, Query } from '@nestjs/common';
import { AccessService } from '../common/access';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { PrismaService, RedisService, ServerClock } from '../common/infra';

@Injectable()
export class ViewsService {
  constructor(private prisma: PrismaService, private clock: ServerClock, private redis: RedisService) {}

  private groupIds(studentId: string) {
    return this.prisma.groupStudent
      .findMany({ where: { studentId, leftAt: null }, select: { groupId: true } })
      .then((r) => r.map((x) => x.groupId));
  }

  async attendancePercent(studentId: string) {
    const rows = await this.prisma.attendance.groupBy({ by: ['status'], where: { studentId }, _count: true });
    const total = rows.reduce((a, r) => a + r._count, 0);
    const present = rows.filter((r) => r.status !== 'ABSENT').reduce((a, r) => a + r._count, 0);
    return { total, percent: total ? Math.round((present / total) * 100) : null, breakdown: rows };
  }

  async dashboard(studentId: string) {
    const gids = await this.groupIds(studentId);
    const now = this.clock.date();
    const dayStart = new Date(now); dayStart.setUTCHours(0, 0, 0, 0);
    const dayEnd = new Date(dayStart.getTime() + 86_400_000);
    const [today, grades, hw, subs, exams, att] = await Promise.all([
      this.prisma.lesson.findMany({ where: { groupId: { in: gids }, plannedStartAt: { gte: dayStart, lt: dayEnd } }, include: { group: { select: { name: true } } }, orderBy: { plannedStartAt: 'asc' } }),
      this.prisma.grade.findMany({ where: { studentId }, select: { score: true, maxScore: true } }),
      this.prisma.homework.findMany({ where: { groupId: { in: gids }, OR: [{ assignMode: 'GROUP' }, { targets: { some: { studentId } } }] } }),
      this.prisma.homeworkSubmission.findMany({ where: { studentId }, select: { homeworkId: true } }),
      this.prisma.exam.findMany({ where: { groupId: { in: gids }, scheduledAt: { gte: now } }, orderBy: { scheduledAt: 'asc' }, take: 5 }),
      this.attendancePercent(studentId),
    ]);
    const done = new Set(subs.map((s) => s.homeworkId));
    const avgPct = grades.length ? Math.round((grades.reduce((a, g) => a + Number(g.score) / Number(g.maxScore), 0) / grades.length) * 100) : null;
    return {
      todayLessons: today,
      averageGradePercent: avgPct,
      attendance: att,
      pendingHomeworks: hw.filter((h) => !done.has(h.id)),
      upcomingExams: exams,
    };
  }

  async schedule(studentId: string, from?: string, to?: string) {
    const gids = await this.groupIds(studentId);
    const start = from ? new Date(from) : this.clock.date();
    const end = to ? new Date(to) : new Date(start.getTime() + 7 * 86_400_000);
    return this.prisma.lesson.findMany({
      where: { groupId: { in: gids }, plannedStartAt: { gte: start, lt: end }, status: { not: 'CANCELLED' } },
      include: { group: { select: { name: true, subject: { select: { name: true } }, teacher: { select: { fullName: true } }, room: { select: { name: true } } } } },
      orderBy: { plannedStartAt: 'asc' },
    });
  }

  async exams(studentId: string) {
    const gids = await this.groupIds(studentId);
    const exams = await this.prisma.exam.findMany({ where: { groupId: { in: gids } }, include: { grades: { where: { studentId } } }, orderBy: { scheduledAt: 'asc' } });
    return exams;
  }

  async materials(studentId: string, groupId?: string) {
    const gids = await this.groupIds(studentId);
    return this.prisma.material.findMany({
      where: { groupId: groupId && gids.includes(groupId) ? groupId : { in: gids }, visibleToStudents: true },
      orderBy: { publishedAt: 'desc' },
      take: 200,
    });
  }

  homeworks(studentId: string) {
    return this.groupIds(studentId).then((gids) =>
      this.prisma.homework.findMany({
        where: { groupId: { in: gids }, OR: [{ assignMode: 'GROUP' }, { targets: { some: { studentId } } }] },
        include: { submissions: { where: { studentId } } },
        orderBy: { dueAt: 'desc' },
        take: 200,
      }),
    );
  }

  async childStatus(studentId: string) {
    const [lock, gids] = await Promise.all([
      this.prisma.lockSession.findFirst({ where: { studentId, status: { in: ['PENDING', 'LOCKED'] } }, include: { session: { include: { lesson: { include: { group: { select: { name: true } } } } } } } }),
      this.groupIds(studentId),
    ]);
    const live = await this.prisma.lessonSession.findFirst({ where: { status: 'LIVE', lesson: { groupId: { in: gids } } }, include: { lesson: { include: { group: { select: { name: true } } } } } });
    const device = await this.prisma.deviceRegistration.findFirst({ where: { userId: studentId, revokedAt: null }, orderBy: { lastSeenAt: 'desc' } });
    return {
      inLesson: !!live,
      lessonGroup: live?.lesson.group.name ?? null,
      lessonPlannedEndAt: live?.plannedEndAt ?? null,
      lock: lock ? { status: lock.status, lockedAt: lock.lockedAt, plannedUnlockAt: lock.plannedUnlockAt, enforcementMode: lock.enforcementMode } : null,
      device: device ? { platform: device.platform, enforcementMode: device.enforcementMode, lastSeenAt: device.lastSeenAt } : null,
      online: !!(await this.redis.get(`presence:${studentId}`)),
    };
  }
}

@Controller()
class ViewsController {
  constructor(private v: ViewsService, private access: AccessService, private prisma: PrismaService) {}

  @Roles('STUDENT') @Get('student/dashboard') dash(@CurrentUser() u: AuthUser) { return this.v.dashboard(u.id); }
  @Roles('STUDENT') @Get('student/schedule') sch(@CurrentUser() u: AuthUser, @Query('from') f?: string, @Query('to') t?: string) { return this.v.schedule(u.id, f, t); }
  @Roles('STUDENT') @Get('student/exams') ex(@CurrentUser() u: AuthUser) { return this.v.exams(u.id); }
  @Roles('STUDENT') @Get('student/materials') mat(@CurrentUser() u: AuthUser, @Query('groupId') g?: string) { return this.v.materials(u.id, g); }
  @Roles('STUDENT') @Get('student/homeworks') hw(@CurrentUser() u: AuthUser) { return this.v.homeworks(u.id); }

  @Roles('PARENT') @Get('parent/children')
  async children(@CurrentUser() u: AuthUser) {
    const links = await this.prisma.parentStudent.findMany({ where: { parentId: u.id }, include: { student: { select: { id: true, fullName: true } } } });
    return links.map((l) => ({ id: l.student.id, fullName: l.student.fullName, relation: l.relation }));
  }
  @Roles('PARENT') @Get('parent/children/:id/status')
  async status(@CurrentUser() u: AuthUser, @Param('id') id: string) { await this.access.parentChild(u, id); return this.v.childStatus(id); }
  @Roles('PARENT') @Get('parent/children/:id/attendance')
  async att(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.access.parentChild(u, id);
    const [summary, rows] = await Promise.all([
      this.v.attendancePercent(id),
      this.prisma.attendance.findMany({ where: { studentId: id }, include: { lesson: { select: { plannedStartAt: true, group: { select: { name: true } } } } }, orderBy: { markedAt: 'desc' }, take: 200 }),
    ]);
    return { summary, rows };
  }
  @Roles('PARENT') @Get('parent/children/:id/grades')
  async grades(@CurrentUser() u: AuthUser, @Param('id') id: string) { await this.access.parentChild(u, id); return this.prisma.grade.findMany({ where: { studentId: id }, orderBy: { gradedAt: 'desc' }, take: 200 }); }
  @Roles('PARENT') @Get('parent/children/:id/homeworks')
  async hws(@CurrentUser() u: AuthUser, @Param('id') id: string) { await this.access.parentChild(u, id); return this.v.homeworks(id); }
  @Roles('PARENT') @Get('parent/children/:id/exams')
  async exams(@CurrentUser() u: AuthUser, @Param('id') id: string) { await this.access.parentChild(u, id); return this.v.exams(id); }
  @Roles('PARENT') @Get('parent/children/:id/contacts')
  async contacts(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.access.parentChild(u, id);
    const rows = await this.prisma.whitelistContact.findMany({ where: { studentId: id, status: { not: 'REMOVED' } } });
    if (!rows) throw new NotFoundException();
    return rows.map((r) => ({ id: r.id, label: r.label, status: r.status }));
  }
}

@Module({ controllers: [ViewsController], providers: [ViewsService] })
export class ViewsModule {}
