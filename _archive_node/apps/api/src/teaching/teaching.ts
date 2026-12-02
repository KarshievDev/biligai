import {
  BadRequestException,
  Body,
  Controller,
  Delete,
  ForbiddenException,
  Get,
  Injectable,
  Module,
  NotFoundException,
  Param,
  Patch,
  Post,
  Query,
  Res,
  StreamableFile,
  UploadedFile,
  UseInterceptors,
} from '@nestjs/common';
import { FileInterceptor } from '@nestjs/platform-express';
import { GradeKind, HomeworkKind, MaterialKind, TopicStatus } from '@prisma/client';
import { IsArray, IsBoolean, IsEnum, IsISO8601, IsInt, IsNumber, IsOptional, IsString, IsUUID, Max, Min } from 'class-validator';
import { Response } from 'express';
import { AccessService } from '../common/access';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { PrismaService, ServerClock } from '../common/infra';
import { StorageService } from '../common/storage';
import { NotificationsService } from '../notifications/notifications';

class TopicDto {
  @IsString() title!: string;
  @IsOptional() @IsString() description?: string;
  @IsOptional() @IsInt() @Min(1) orderNo?: number;
  @IsOptional() @IsISO8601() plannedDate?: string;
}
class TopicStatusDto { @IsEnum(TopicStatus) status!: TopicStatus; @IsOptional() @IsUUID() lessonId?: string }
class MaterialDto {
  @IsUUID() groupId!: string;
  @IsEnum(MaterialKind) kind!: MaterialKind;
  @IsString() title!: string;
  @IsOptional() @IsString() body?: string;
  @IsOptional() @IsUUID() topicId?: string;
  @IsOptional() @IsUUID() lessonId?: string;
  @IsOptional() @IsUUID() fileId?: string;
  @IsOptional() @IsBoolean() visibleDuringLock?: boolean;
}
class GradeDto {
  @IsUUID() studentId!: string;
  @IsUUID() groupId!: string;
  @IsEnum(GradeKind) kind!: GradeKind;
  @IsNumber() @Min(0) score!: number;
  @IsNumber() @Min(1) maxScore!: number;
  @IsOptional() @IsString() comment?: string;
  @IsOptional() @IsUUID() lessonId?: string;
  @IsOptional() @IsUUID() examId?: string;
}
class HomeworkDto {
  @IsUUID() groupId!: string;
  @IsString() title!: string;
  @IsOptional() @IsString() description?: string;
  @IsEnum(HomeworkKind) kind!: HomeworkKind;
  @IsISO8601() dueAt!: string;
  @IsOptional() @IsNumber() @Max(1000) maxScore?: number;
  @IsOptional() @IsUUID() lessonId?: string;
  @IsOptional() @IsArray() @IsUUID('all', { each: true }) studentIds?: string[];
  @IsOptional() @IsArray() @IsUUID('all', { each: true }) fileIds?: string[];
}
class SubmitDto {
  @IsOptional() @IsString() text?: string;
  @IsOptional() @IsArray() @IsUUID('all', { each: true }) fileIds?: string[];
}
class GradeSubmissionDto { @IsNumber() @Min(0) score!: number; @IsOptional() @IsString() comment?: string }

@Injectable()
export class TeachingService {
  constructor(
    private prisma: PrismaService,
    private access: AccessService,
    private clock: ServerClock,
    private notif: NotificationsService,
  ) {}

  async topics(u: AuthUser, groupId: string) {
    await this.access.teacherGroup(u, groupId);
    return this.prisma.syllabusTopic.findMany({ where: { groupId }, orderBy: { orderNo: 'asc' } });
  }

  async addTopic(u: AuthUser, groupId: string, dto: TopicDto) {
    await this.access.teacherGroup(u, groupId);
    const last = await this.prisma.syllabusTopic.aggregate({ where: { groupId }, _max: { orderNo: true } });
    return this.prisma.syllabusTopic.create({
      data: { groupId, title: dto.title, description: dto.description, orderNo: dto.orderNo ?? (last._max.orderNo ?? 0) + 1, plannedDate: dto.plannedDate ? new Date(dto.plannedDate) : undefined },
    });
  }

  async setTopicStatus(u: AuthUser, id: string, dto: TopicStatusDto) {
    const t = await this.prisma.syllabusTopic.findUnique({ where: { id } });
    if (!t) throw new NotFoundException();
    await this.access.teacherGroup(u, t.groupId);
    return this.prisma.syllabusTopic.update({
      where: { id },
      data: { status: dto.status, lessonId: dto.lessonId, doneAt: dto.status === 'DONE' ? this.clock.date() : null },
    });
  }

  async addMaterial(u: AuthUser, dto: MaterialDto) {
    await this.access.teacherGroup(u, dto.groupId);
    return this.prisma.material.create({
      data: { centerId: u.centerId, ownerId: u.id, groupId: dto.groupId, kind: dto.kind, title: dto.title, body: dto.body, topicId: dto.topicId, lessonId: dto.lessonId, fileId: dto.fileId, visibleDuringLock: dto.visibleDuringLock ?? false },
    });
  }

  async grade(u: AuthUser, dto: GradeDto) {
    await this.access.teacherGroup(u, dto.groupId);
    if (dto.score > dto.maxScore) throw new BadRequestException('Ball maksimaldan oshmasligi kerak');
    const member = await this.prisma.groupStudent.findFirst({ where: { groupId: dto.groupId, studentId: dto.studentId, leftAt: null } });
    if (!member) throw new BadRequestException('O\'quvchi bu guruhda emas');
    const g = await this.prisma.grade.create({
      data: { centerId: u.centerId, studentId: dto.studentId, groupId: dto.groupId, kind: dto.kind, score: dto.score, maxScore: dto.maxScore, comment: dto.comment, lessonId: dto.lessonId, examId: dto.examId, gradedBy: u.id },
    });
    await this.notifyGrade(dto.studentId, dto.score, dto.maxScore, dto.kind);
    return g;
  }

  private async notifyGrade(studentId: string, score: number, max: number, kind: GradeKind) {
    const pct = (score / max) * 100;
    const student = await this.prisma.user.findUniqueOrThrow({ where: { id: studentId } });
    const text = `${student.fullName}: ${score}/${max} (${kind})`;
    await this.notif.notify(studentId, 'GRADE_NEW', 'Yangi baho', text);
    if (pct < 50 || pct >= 90) await this.notif.notifyMany(await this.access.parentIds(studentId), 'GRADE_NEW', pct < 50 ? 'Past baho' : 'A\'lo baho', text, { studentId });
  }

  async updateGrade(u: AuthUser, id: string, dto: { score?: number; comment?: string }) {
    const g = await this.prisma.grade.findFirst({ where: { id, centerId: u.centerId } });
    if (!g) throw new NotFoundException();
    await this.access.teacherGroup(u, g.groupId);
    const updated = await this.prisma.grade.update({ where: { id }, data: { score: dto.score, comment: dto.comment } });
    await this.prisma.auditLog.create({ data: { centerId: u.centerId, actorId: u.id, action: 'GRADE_UPDATE', entityType: 'Grade', entityId: id, meta: { before: Number(g.score), after: dto.score ?? null } } });
    return updated;
  }

  async gradebook(u: AuthUser, groupId: string) {
    await this.access.teacherGroup(u, groupId);
    return this.prisma.grade.findMany({ where: { groupId }, orderBy: { gradedAt: 'desc' }, take: 1000 });
  }

  async assignHomework(u: AuthUser, dto: HomeworkDto) {
    await this.access.teacherGroup(u, dto.groupId);
    const individual = !!dto.studentIds?.length;
    const hw = await this.prisma.homework.create({
      data: {
        centerId: u.centerId, groupId: dto.groupId, teacherId: u.id, title: dto.title, description: dto.description, kind: dto.kind,
        dueAt: new Date(dto.dueAt), maxScore: dto.maxScore ?? 100, lessonId: dto.lessonId, fileIds: dto.fileIds ?? [],
        assignMode: individual ? 'INDIVIDUAL' : 'GROUP',
        targets: individual ? { create: dto.studentIds!.map((studentId) => ({ studentId })) } : undefined,
      },
    });
    const targets = individual ? dto.studentIds! : (await this.prisma.groupStudent.findMany({ where: { groupId: dto.groupId, leftAt: null } })).map((m) => m.studentId);
    await this.notif.notifyMany(targets, 'HOMEWORK_NEW', 'Yangi uyga vazifa', dto.title, { homeworkId: hw.id });
    return hw;
  }

  /** O'quvchi uchun: vazifa unga tegishlimi? */
  private async homeworkFor(studentId: string, id: string) {
    const hw = await this.prisma.homework.findUnique({ where: { id }, include: { targets: true } });
    if (!hw) throw new NotFoundException();
    const member = await this.prisma.groupStudent.findFirst({ where: { groupId: hw.groupId, studentId, leftAt: null } });
    if (!member || (hw.assignMode === 'INDIVIDUAL' && !hw.targets.some((t) => t.studentId === studentId))) throw new ForbiddenException();
    return hw;
  }

  async submit(u: AuthUser, homeworkId: string, dto: SubmitDto) {
    const hw = await this.homeworkFor(u.id, homeworkId);
    if (!dto.text && !dto.fileIds?.length) throw new BadRequestException('Matn yoki fayl kerak');
    const now = this.clock.date();
    const status = now > hw.dueAt ? 'LATE' : 'SUBMITTED';
    return this.prisma.homeworkSubmission.upsert({
      where: { homeworkId_studentId: { homeworkId, studentId: u.id } },
      create: { homeworkId, studentId: u.id, text: dto.text, fileIds: dto.fileIds ?? [], status, submittedAt: now },
      update: { text: dto.text, fileIds: dto.fileIds ?? [], status, submittedAt: now },
    });
  }

  async submissions(u: AuthUser, homeworkId: string) {
    const hw = await this.prisma.homework.findUnique({ where: { id: homeworkId } });
    if (!hw) throw new NotFoundException();
    await this.access.teacherGroup(u, hw.groupId);
    return this.prisma.homeworkSubmission.findMany({ where: { homeworkId }, orderBy: { submittedAt: 'asc' } });
  }

  async gradeSubmission(u: AuthUser, id: string, dto: GradeSubmissionDto) {
    const s = await this.prisma.homeworkSubmission.findUnique({ where: { id }, include: { homework: true } });
    if (!s) throw new NotFoundException();
    await this.access.teacherGroup(u, s.homework.groupId);
    const max = Number(s.homework.maxScore);
    if (dto.score > max) throw new BadRequestException('Ball maksimaldan oshmasligi kerak');
    await this.prisma.homeworkSubmission.update({ where: { id }, data: { status: 'GRADED' } });
    const grade = await this.prisma.grade.create({
      data: { centerId: u.centerId, studentId: s.studentId, groupId: s.homework.groupId, kind: 'HOMEWORK', score: dto.score, maxScore: max, comment: dto.comment, submissionId: id, gradedBy: u.id },
    });
    await this.notifyGrade(s.studentId, dto.score, max, 'HOMEWORK');
    return grade;
  }
}

@Controller()
class TeachingController {
  constructor(private svc: TeachingService, private prisma: PrismaService, private access: AccessService) {}

  @Roles('TEACHER', 'ADMIN') @Get('teacher/groups')
  groups(@CurrentUser() u: AuthUser) {
    return this.prisma.group.findMany({
      where: { centerId: u.centerId, deletedAt: null, ...(u.role === 'TEACHER' ? { teacherId: u.id } : {}) },
      include: { subject: true, _count: { select: { students: true } } },
    });
  }
  @Roles('TEACHER', 'ADMIN') @Get('teacher/groups/:id')
  async group(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.access.teacherGroup(u, id);
    const [group, avg, att] = await Promise.all([
      this.prisma.group.findUniqueOrThrow({ where: { id }, include: { subject: true, students: { where: { leftAt: null }, include: { student: { select: { id: true, fullName: true, phone: true } } } } } }),
      this.prisma.grade.aggregate({ where: { groupId: id }, _avg: { score: true } }),
      this.prisma.attendance.groupBy({ by: ['status'], where: { lesson: { groupId: id } }, _count: true }),
    ]);
    return { group, stats: { avgScore: avg._avg.score, attendance: att } };
  }

  @Roles('TEACHER', 'ADMIN') @Get('groups/:id/syllabus-topics') topics(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.topics(u, id); }
  @Roles('TEACHER', 'ADMIN') @Post('groups/:id/syllabus-topics') addTopic(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: TopicDto) { return this.svc.addTopic(u, id, b); }
  @Roles('TEACHER', 'ADMIN') @Patch('syllabus-topics/:id/status') topicStatus(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: TopicStatusDto) { return this.svc.setTopicStatus(u, id, b); }

  @Roles('TEACHER', 'ADMIN') @Post('materials') material(@CurrentUser() u: AuthUser, @Body() b: MaterialDto) { return this.svc.addMaterial(u, b); }

  @Roles('TEACHER', 'ADMIN') @Post('grades') grade(@CurrentUser() u: AuthUser, @Body() b: GradeDto) { return this.svc.grade(u, b); }
  @Roles('TEACHER', 'ADMIN') @Patch('grades/:id') updGrade(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: { score?: number; comment?: string }) { return this.svc.updateGrade(u, id, b); }
  @Roles('TEACHER', 'ADMIN') @Get('groups/:id/gradebook') gradebook(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.gradebook(u, id); }

  @Roles('TEACHER', 'ADMIN') @Get('groups/:id/homeworks')
  async groupHomeworks(@CurrentUser() u: AuthUser, @Param('id') id: string) {
    await this.access.teacherGroup(u, id);
    return this.prisma.homework.findMany({ where: { groupId: id }, include: { _count: { select: { submissions: true } } }, orderBy: { dueAt: 'desc' }, take: 100 });
  }

  @Roles('TEACHER', 'ADMIN') @Post('homeworks') hw(@CurrentUser() u: AuthUser, @Body() b: HomeworkDto) { return this.svc.assignHomework(u, b); }
  @Roles('TEACHER', 'ADMIN') @Get('homeworks/:id/submissions') subs(@CurrentUser() u: AuthUser, @Param('id') id: string) { return this.svc.submissions(u, id); }
  @Roles('TEACHER', 'ADMIN') @Post('homework-submissions/:id/grade') gradeSub(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: GradeSubmissionDto) { return this.svc.gradeSubmission(u, id, b); }

  @Roles('STUDENT') @Post('homeworks/:id/submissions') submit(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: SubmitDto) { return this.svc.submit(u, id, b); }
}

// ---------- Fayllar (material / vazifa) ----------

@Controller('files')
class FilesController {
  constructor(private prisma: PrismaService, private storage: StorageService, private clock: ServerClock, private access: AccessService) {}

  @Post()
  @UseInterceptors(FileInterceptor('file', { limits: { fileSize: 25 * 1024 * 1024 } }))
  async upload(@CurrentUser() u: AuthUser, @UploadedFile() file: Express.Multer.File | undefined, @Query('purpose') purpose?: string) {
    const allowed = u.role === 'STUDENT' ? ['SUBMISSION'] : ['MATERIAL', 'HOMEWORK', 'AVATAR'];
    if (!file) throw new BadRequestException('Fayl kerak');
    if (!purpose || !allowed.includes(purpose)) throw new BadRequestException(`purpose: ${allowed.join('|')}`);
    const ext = (file.originalname.split('.').pop() ?? 'bin').toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 8) || 'bin';
    const key = this.storage.newKey(purpose, ext, this.clock.date());
    const { sha256, size } = await this.storage.put(key, file.buffer);
    return this.prisma.fileObject.create({
      data: { centerId: u.centerId, ownerId: u.id, purpose: purpose as 'MATERIAL', objectKey: key, mime: file.mimetype, sizeBytes: size, sha256 },
      select: { id: true, mime: true, sizeBytes: true, purpose: true },
    });
  }

  @Get(':id')
  async download(@CurrentUser() u: AuthUser, @Param('id') id: string, @Res({ passthrough: true }) res: Response) {
    const f = await this.prisma.fileObject.findFirst({ where: { id, centerId: u.centerId } });
    if (!f) throw new NotFoundException();
    if (f.purpose === 'LESSON_START_PHOTO' && u.role !== 'ADMIN' && f.ownerId !== u.id) throw new ForbiddenException();
    if (f.purpose === 'SUBMISSION' && u.role === 'STUDENT' && f.ownerId !== u.id) throw new ForbiddenException();
    if (f.purpose === 'SUBMISSION' && u.role === 'PARENT') {
      const kids = await this.access.childIds(u.id);
      if (!kids.includes(f.ownerId)) throw new ForbiddenException();
    }
    res.set({ 'Content-Type': f.mime, 'X-Content-Type-Options': 'nosniff', 'Content-Disposition': 'attachment' });
    return new StreamableFile(await this.storage.stream(f.objectKey));
  }
}

@Module({ controllers: [TeachingController, FilesController], providers: [TeachingService] })
export class TeachingModule {}
