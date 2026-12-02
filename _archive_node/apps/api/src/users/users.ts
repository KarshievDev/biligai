import {
  Body,
  ConflictException,
  Controller,
  Delete,
  Get,
  Injectable,
  Module,
  NotFoundException,
  Param,
  Patch,
  Post,
  Query,
} from '@nestjs/common';
import { Relation, Role } from '@prisma/client';
import * as argon2 from 'argon2';
import { IsBoolean, IsEnum, IsOptional, IsString, MinLength } from 'class-validator';
import { normalizePhone } from '../auth/auth';
import { AuthUser, CurrentUser, Roles } from '../common/auth';
import { PrismaService } from '../common/infra';

class CreateUserDto {
  @IsEnum(Role) role!: Role;
  @IsString() fullName!: string;
  @IsString() phone!: string;
  @IsString() @MinLength(8) password!: string;
  @IsOptional() @IsString() email?: string;
  @IsOptional() @IsString() studentCode?: string;
  @IsOptional() @IsString() birthDate?: string;
}
class UpdateUserDto {
  @IsOptional() @IsString() fullName?: string;
  @IsOptional() @IsString() email?: string;
  @IsOptional() @IsEnum(['ACTIVE', 'BLOCKED']) status?: 'ACTIVE' | 'BLOCKED';
  @IsOptional() @IsString() @MinLength(8) password?: string;
}
class LinkParentDto {
  @IsOptional() @IsEnum(Relation) relation?: Relation;
  @IsOptional() @IsBoolean() isPrimary?: boolean;
}

const SAFE = { id: true, role: true, fullName: true, phone: true, email: true, status: true, studentCode: true, birthDate: true, createdAt: true } as const;

@Injectable()
export class UsersService {
  constructor(private prisma: PrismaService) {}

  async create(admin: AuthUser, dto: CreateUserDto) {
    const phone = normalizePhone(dto.phone);
    if (await this.prisma.user.findUnique({ where: { phone } })) throw new ConflictException('Bu telefon band');
    return this.prisma.user.create({
      data: {
        centerId: admin.centerId,
        role: dto.role,
        fullName: dto.fullName,
        phone,
        email: dto.email,
        studentCode: dto.role === 'STUDENT' ? dto.studentCode : undefined,
        birthDate: dto.birthDate ? new Date(dto.birthDate) : undefined,
        passwordHash: await argon2.hash(dto.password, { type: argon2.argon2id }),
      },
      select: SAFE,
    });
  }

  list(admin: AuthUser, role?: Role, q?: string) {
    return this.prisma.user.findMany({
      where: {
        centerId: admin.centerId,
        deletedAt: null,
        ...(role ? { role } : {}),
        ...(q ? { OR: [{ fullName: { contains: q, mode: 'insensitive' } }, { phone: { contains: q } }] } : {}),
      },
      select: SAFE,
      orderBy: { fullName: 'asc' },
      take: 200,
    });
  }

  async update(admin: AuthUser, id: string, dto: UpdateUserDto) {
    const u = await this.prisma.user.findFirst({ where: { id, centerId: admin.centerId, deletedAt: null } });
    if (!u) throw new NotFoundException();
    const { password, ...rest } = dto;
    return this.prisma.user.update({
      where: { id },
      data: { ...rest, ...(password ? { passwordHash: await argon2.hash(password, { type: argon2.argon2id }) } : {}) },
      select: SAFE,
    });
  }

  async link(admin: AuthUser, studentId: string, parentId: string, dto: LinkParentDto) {
    const [s, p] = await Promise.all([
      this.prisma.user.findFirst({ where: { id: studentId, centerId: admin.centerId, role: 'STUDENT' } }),
      this.prisma.user.findFirst({ where: { id: parentId, centerId: admin.centerId, role: 'PARENT' } }),
    ]);
    if (!s || !p) throw new NotFoundException('O\'quvchi yoki ota-ona topilmadi');
    return this.prisma.parentStudent.upsert({
      where: { parentId_studentId: { parentId, studentId } },
      create: { parentId, studentId, relation: dto.relation ?? 'GUARDIAN', isPrimary: dto.isPrimary ?? false },
      update: { relation: dto.relation, isPrimary: dto.isPrimary },
    });
  }

  async unlink(admin: AuthUser, studentId: string, parentId: string) {
    const s = await this.prisma.user.findFirst({ where: { id: studentId, centerId: admin.centerId } });
    if (!s) throw new NotFoundException();
    await this.prisma.parentStudent.deleteMany({ where: { studentId, parentId } });
    return { ok: true };
  }
}

@Controller('admin')
@Roles('ADMIN')
class UsersController {
  constructor(private users: UsersService, private prisma: PrismaService) {}

  @Post('users') create(@CurrentUser() u: AuthUser, @Body() b: CreateUserDto) { return this.users.create(u, b); }
  @Get('users') list(@CurrentUser() u: AuthUser, @Query('role') role?: Role, @Query('q') q?: string) { return this.users.list(u, role, q); }
  @Patch('users/:id') update(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: UpdateUserDto) { return this.users.update(u, id, b); }

  @Post('students/:studentId/parents/:parentId')
  link(@CurrentUser() u: AuthUser, @Param('studentId') s: string, @Param('parentId') p: string, @Body() b: LinkParentDto) {
    return this.users.link(u, s, p, b);
  }
  @Delete('students/:studentId/parents/:parentId')
  unlink(@CurrentUser() u: AuthUser, @Param('studentId') s: string, @Param('parentId') p: string) {
    return this.users.unlink(u, s, p);
  }

  @Get('devices')
  devices(@CurrentUser() u: AuthUser, @Query('studentId') studentId?: string) {
    return this.prisma.deviceRegistration.findMany({
      where: { user: { centerId: u.centerId }, ...(studentId ? { userId: studentId } : {}) },
      orderBy: { lastSeenAt: 'desc' },
      take: 200,
    });
  }

  @Get('audit-logs')
  audit(@CurrentUser() u: AuthUser) {
    return this.prisma.auditLog.findMany({ where: { centerId: u.centerId }, orderBy: { createdAt: 'desc' }, take: 200 });
  }
}

@Module({ controllers: [UsersController], providers: [UsersService], exports: [UsersService] })
export class UsersModule {}
