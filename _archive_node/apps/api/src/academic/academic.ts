import {
  BadRequestException,
  Body,
  Controller,
  Delete,
  Get,
  Injectable,
  Module,
  NotFoundException,
  Param,
  Post,
  Put,
  Query,
} from '@nestjs/common';
import { Type } from 'class-transformer';
import { ArrayMaxSize, IsArray, IsInt, IsISO8601, IsOptional, IsString, IsUUID, Matches, Max, Min } from 'class-validator';
import { DateTime } from 'luxon';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { PrismaService } from '../common/infra';

class NameDto { @IsString() name!: string; @IsOptional() @IsInt() capacity?: number }
class GroupDto {
  @IsString() name!: string;
  @IsUUID() subjectId!: string;
  @IsUUID() teacherId!: string;
  @IsOptional() @IsUUID() roomId?: string;
  @IsOptional() @IsISO8601() startsOn?: string;
  @IsOptional() @IsISO8601() endsOn?: string;
}
class StudentsDto { @IsArray() @ArrayMaxSize(500) @IsUUID('all', { each: true }) studentIds!: string[] }
class SlotDto {
  @Type(() => Number) @IsInt() @Min(1) @Max(7) weekday!: number;
  @Matches(/^([01]\d|2[0-3]):[0-5]\d$/) startTime!: string;
  @Matches(/^([01]\d|2[0-3]):[0-5]\d$/) endTime!: string;
  @IsISO8601() validFrom!: string;
  @IsOptional() @IsISO8601() validTo?: string;
  @IsOptional() @IsUUID() roomId?: string;
}
class GenerateDto { @IsISO8601() from!: string; @IsISO8601() to!: string }
class LessonDto {
  @IsUUID() groupId!: string;
  @IsISO8601() plannedStartAt!: string;
  @IsISO8601() plannedEndAt!: string;
  @IsOptional() @IsString() topicTitle?: string;
  @IsOptional() @IsUUID() teacherId?: string;
}
class ExamDto {
  @IsUUID() groupId!: string;
  @IsString() title!: string;
  @IsOptional() @IsString() topics?: string;
  @IsISO8601() scheduledAt!: string;
  @IsOptional() @IsInt() durationMin?: number;
}

@Injectable()
export class AcademicService {
  constructor(private prisma: PrismaService) {}

  private async ensureGroup(u: AuthUser, id: string) {
    const g = await this.prisma.group.findFirst({ where: { id, centerId: u.centerId, deletedAt: null } });
    if (!g) throw new NotFoundException('Guruh topilmadi');
    return g;
  }

  async createGroup(u: AuthUser, dto: GroupDto) {
    const teacher = await this.prisma.user.findFirst({ where: { id: dto.teacherId, centerId: u.centerId, role: 'TEACHER' } });
    const subject = await this.prisma.subject.findFirst({ where: { id: dto.subjectId, centerId: u.centerId } });
    if (!teacher || !subject) throw new BadRequestException('O\'qituvchi yoki fan noto\'g\'ri');
    return this.prisma.group.create({
      data: {
        centerId: u.centerId,
        name: dto.name,
        subjectId: dto.subjectId,
        teacherId: dto.teacherId,
        roomId: dto.roomId,
        startsOn: dto.startsOn ? new Date(dto.startsOn) : undefined,
        endsOn: dto.endsOn ? new Date(dto.endsOn) : undefined,
      },
    });
  }

  async setStudents(u: AuthUser, groupId: string, studentIds: string[]) {
    await this.ensureGroup(u, groupId);
    const valid = await this.prisma.user.findMany({
      where: { id: { in: studentIds }, centerId: u.centerId, role: 'STUDENT' },
      select: { id: true },
    });
    const ids = new Set(valid.map((v) => v.id));
    const now = new Date();
    await this.prisma.$transaction([
      this.prisma.groupStudent.updateMany({ where: { groupId, studentId: { notIn: [...ids] }, leftAt: null }, data: { leftAt: now } }),
      ...[...ids].map((studentId) =>
        this.prisma.groupStudent.upsert({
          where: { groupId_studentId: { groupId, studentId } },
          create: { groupId, studentId },
          update: { leftAt: null },
        }),
      ),
    ]);
    return { count: ids.size };
  }

  async addSlot(u: AuthUser, groupId: string, dto: SlotDto) {
    await this.ensureGroup(u, groupId);
    if (dto.startTime >= dto.endTime) throw new BadRequestException('Tugash vaqti boshlanishdan keyin bo\'lishi kerak');
    return this.prisma.scheduleSlot.create({
      data: {
        groupId,
        weekday: dto.weekday,
        startTime: dto.startTime,
        endTime: dto.endTime,
        roomId: dto.roomId,
        validFrom: new Date(dto.validFrom),
        validTo: dto.validTo ? new Date(dto.validTo) : undefined,
      },
    });
  }

  /** Slotlardan markaz vaqt zonasida darslar yaratadi (idempotent: unique groupId+plannedStartAt). */
  async generateLessons(u: AuthUser, groupId: string, dto: GenerateDto) {
    const group = await this.ensureGroup(u, groupId);
    const center = await this.prisma.center.findUniqueOrThrow({ where: { id: u.centerId } });
    const slots = await this.prisma.scheduleSlot.findMany({ where: { groupId } });
    const from = DateTime.fromISO(dto.from, { zone: center.timezone }).startOf('day');
    const to = DateTime.fromISO(dto.to, { zone: center.timezone }).endOf('day');
    if (!from.isValid || !to.isValid || to.diff(from, 'days').days > 120) throw new BadRequestException('Oraliq noto\'g\'ri (maks 120 kun)');

    const rows: { centerId: string; groupId: string; slotId: string; teacherId: string; roomId: string | null; plannedStartAt: Date; plannedEndAt: Date }[] = [];
    for (let d = from; d <= to; d = d.plus({ days: 1 })) {
      for (const s of slots) {
        if (s.weekday !== d.weekday) continue;
        const day = d.toISODate() as string;
        if (new Date(day) < s.validFrom || (s.validTo && new Date(day) > s.validTo)) continue;
        const [sh, sm] = s.startTime.split(':').map(Number);
        const [eh, em] = s.endTime.split(':').map(Number);
        rows.push({
          centerId: u.centerId,
          groupId,
          slotId: s.id,
          teacherId: group.teacherId,
          roomId: s.roomId ?? group.roomId,
          plannedStartAt: d.set({ hour: sh, minute: sm }).toJSDate(),
          plannedEndAt: d.set({ hour: eh, minute: em }).toJSDate(),
        });
      }
    }
    const res = await this.prisma.lesson.createMany({ data: rows, skipDuplicates: true });
    return { created: res.count };
  }

  async createLesson(u: AuthUser, dto: LessonDto) {
    const g = await this.ensureGroup(u, dto.groupId);
    const start = new Date(dto.plannedStartAt);
    const end = new Date(dto.plannedEndAt);
    if (!(end > start)) throw new BadRequestException('Tugash vaqti boshlanishdan keyin bo\'lishi kerak');
    return this.prisma.lesson.create({
      data: { centerId: u.centerId, groupId: g.id, teacherId: dto.teacherId ?? g.teacherId, roomId: g.roomId, plannedStartAt: start, plannedEndAt: end, topicTitle: dto.topicTitle },
    });
  }

  async createExam(u: AuthUser, dto: ExamDto) {
    const g = await this.ensureGroup(u, dto.groupId);
    return this.prisma.exam.create({
      data: { centerId: u.centerId, groupId: g.id, subjectId: g.subjectId, title: dto.title, topics: dto.topics, scheduledAt: new Date(dto.scheduledAt), durationMin: dto.durationMin ?? 60 },
    });
  }
}

@Controller('admin')
@Roles('ADMIN')
class AcademicController {
  constructor(private svc: AcademicService, private prisma: PrismaService) {}

  @Post('subjects') subject(@CurrentUser() u: AuthUser, @Body() b: NameDto) { return this.prisma.subject.create({ data: { centerId: u.centerId, name: b.name } }); }
  @Get('subjects') subjects(@CurrentUser() u: AuthUser) { return this.prisma.subject.findMany({ where: { centerId: u.centerId }, orderBy: { name: 'asc' } }); }
  @Post('rooms') room(@CurrentUser() u: AuthUser, @Body() b: NameDto) { return this.prisma.room.create({ data: { centerId: u.centerId, name: b.name, capacity: b.capacity } }); }
  @Get('rooms') rooms(@CurrentUser() u: AuthUser) { return this.prisma.room.findMany({ where: { centerId: u.centerId }, orderBy: { name: 'asc' } }); }

  @Post('groups') createGroup(@CurrentUser() u: AuthUser, @Body() b: GroupDto) { return this.svc.createGroup(u, b); }
  @Get('groups') groups(@CurrentUser() u: AuthUser) {
    return this.prisma.group.findMany({ where: { centerId: u.centerId, deletedAt: null }, include: { subject: true, teacher: { select: { id: true, fullName: true } }, _count: { select: { students: true } } } });
  }
  @Delete('groups/:id') async delGroup(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.prisma.group.updateMany({ where: { id, centerId: u.centerId }, data: { deletedAt: new Date(), status: 'ARCHIVED' } });
    return { ok: true };
  }
  @Put('groups/:id/students') setStudents(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: StudentsDto) { return this.svc.setStudents(u, id, b.studentIds); }
  @Post('groups/:id/schedule-slots') addSlot(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: SlotDto) { return this.svc.addSlot(u, id, b); }
  @Get('groups/:id/schedule-slots') slots(@Param('id') id: string) { return this.prisma.scheduleSlot.findMany({ where: { groupId: id } }); }
  @Post('groups/:id/generate-lessons') gen(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: GenerateDto) { return this.svc.generateLessons(u, id, b); }

  @Post('lessons') lesson(@CurrentUser() u: AuthUser, @Body() b: LessonDto) { return this.svc.createLesson(u, b); }
  @Get('lessons') lessons(@CurrentUser() u: AuthUser, @Query('groupId') groupId?: string, @Query('from') from?: string, @Query('to') to?: string) {
    return this.prisma.lesson.findMany({
      where: {
        centerId: u.centerId,
        ...(groupId ? { groupId } : {}),
        ...(from || to ? { plannedStartAt: { ...(from ? { gte: new Date(from) } : {}), ...(to ? { lte: new Date(to) } : {}) } } : {}),
      },
      orderBy: { plannedStartAt: 'asc' },
      take: 500,
    });
  }
  @Post('exams') exam(@CurrentUser() u: AuthUser, @Body() b: ExamDto) { return this.svc.createExam(u, b); }
  @Get('exams') exams(@CurrentUser() u: AuthUser) { return this.prisma.exam.findMany({ where: { centerId: u.centerId }, orderBy: { scheduledAt: 'asc' } }); }
}

@Module({ controllers: [AcademicController], providers: [AcademicService] })
export class AcademicModule {}
