import {
  Body,
  Controller,
  Get,
  HttpCode,
  Injectable,
  Module,
  Param,
  Patch,
  Post,
  UnauthorizedException,
} from '@nestjs/common';
import { JwtModule, JwtService } from '@nestjs/jwt';
import { EnforcementMode, Platform, User } from '@prisma/client';
import * as argon2 from 'argon2';
import { IsEnum, IsObject, IsOptional, IsString, MinLength } from 'class-validator';
import { createHash, randomBytes } from 'crypto';
import { AuthUser, CurrentUser, Public } from '../common/auth';
import { PrismaService, ServerClock } from '../common/infra';

class LoginDto {
  @IsString() phone!: string;
  @IsString() @MinLength(6) password!: string;
}
class RefreshDto {
  @IsString() refreshToken!: string;
}
class ChangePasswordDto {
  @IsString() oldPassword!: string;
  @IsString() @MinLength(8) newPassword!: string;
}
class RegisterDeviceDto {
  @IsEnum(Platform) platform!: Platform;
  @IsString() deviceUid!: string;
  @IsOptional() @IsString() model?: string;
  @IsOptional() @IsString() osVersion?: string;
  @IsOptional() @IsString() appVersion?: string;
  @IsOptional() @IsString() pushToken?: string;
  @IsOptional() @IsEnum(EnforcementMode) enforcementMode?: EnforcementMode;
  @IsOptional() @IsObject() capabilities?: Record<string, unknown>;
}
class UpdateDeviceDto {
  @IsOptional() @IsString() pushToken?: string;
  @IsOptional() @IsString() appVersion?: string;
  @IsOptional() @IsEnum(EnforcementMode) enforcementMode?: EnforcementMode;
  @IsOptional() @IsObject() capabilities?: Record<string, unknown>;
}

const sha256 = (s: string) => createHash('sha256').update(s).digest('hex');

export function normalizePhone(raw: string): string {
  const digits = raw.replace(/[^\d+]/g, '');
  if (digits.startsWith('+')) return digits;
  if (digits.length === 9) return `+998${digits}`;
  return `+${digits}`;
}

@Injectable()
export class AuthService {
  constructor(private prisma: PrismaService, private jwt: JwtService, private clock: ServerClock) {}

  private async issue(user: User, deviceId?: string) {
    const accessToken = await this.jwt.signAsync({ sub: user.id, role: user.role, cid: user.centerId });
    const refreshToken = randomBytes(48).toString('base64url');
    const days = Number(process.env.JWT_REFRESH_TTL_DAYS ?? 30);
    await this.prisma.refreshToken.create({
      data: {
        userId: user.id,
        tokenHash: sha256(refreshToken),
        deviceId,
        expiresAt: new Date(this.clock.now() + days * 86_400_000),
      },
    });
    return { accessToken, refreshToken };
  }

  async login(phone: string, password: string) {
    const user = await this.prisma.user.findUnique({ where: { phone: normalizePhone(phone) } });
    const ok = user && user.status === 'ACTIVE' && !user.deletedAt && (await argon2.verify(user.passwordHash, password));
    if (!user || !ok) throw new UnauthorizedException('Telefon yoki parol noto\'g\'ri');
    await this.prisma.user.update({ where: { id: user.id }, data: { lastLoginAt: this.clock.date() } });
    return { ...(await this.issue(user)), user: this.publicUser(user) };
  }

  async refresh(token: string) {
    const row = await this.prisma.refreshToken.findUnique({ where: { tokenHash: sha256(token) } });
    if (!row) throw new UnauthorizedException();
    if (row.revokedAt) {
      // qayta ishlatilgan token => hamma sessiyalarni bekor qilamiz
      await this.prisma.refreshToken.updateMany({ where: { userId: row.userId, revokedAt: null }, data: { revokedAt: this.clock.date() } });
      throw new UnauthorizedException();
    }
    if (row.expiresAt.getTime() < this.clock.now()) throw new UnauthorizedException();
    const user = await this.prisma.user.findUnique({ where: { id: row.userId } });
    if (!user || user.status !== 'ACTIVE' || user.deletedAt) throw new UnauthorizedException();
    await this.prisma.refreshToken.update({ where: { id: row.id }, data: { revokedAt: this.clock.date() } });
    return this.issue(user, row.deviceId ?? undefined);
  }

  async logout(token: string) {
    await this.prisma.refreshToken.updateMany({ where: { tokenHash: sha256(token), revokedAt: null }, data: { revokedAt: this.clock.date() } });
  }

  async changePassword(userId: string, oldPassword: string, newPassword: string) {
    const user = await this.prisma.user.findUniqueOrThrow({ where: { id: userId } });
    if (!(await argon2.verify(user.passwordHash, oldPassword))) throw new UnauthorizedException('Eski parol noto\'g\'ri');
    await this.prisma.user.update({ where: { id: userId }, data: { passwordHash: await argon2.hash(newPassword, { type: argon2.argon2id }) } });
    await this.prisma.refreshToken.updateMany({ where: { userId, revokedAt: null }, data: { revokedAt: this.clock.date() } });
  }

  publicUser(u: User) {
    return { id: u.id, role: u.role, fullName: u.fullName, phone: u.phone, locale: u.locale, centerId: u.centerId };
  }
}

@Controller()
class AuthController {
  constructor(private auth: AuthService, private prisma: PrismaService, private clock: ServerClock) {}

  @Public() @Post('auth/login') @HttpCode(200)
  login(@Body() b: LoginDto) {
    return this.auth.login(b.phone, b.password);
  }

  @Public() @Post('auth/refresh') @HttpCode(200)
  refresh(@Body() b: RefreshDto) {
    return this.auth.refresh(b.refreshToken);
  }

  @Public() @Post('auth/logout') @HttpCode(200)
  async logout(@Body() b: RefreshDto) {
    await this.auth.logout(b.refreshToken);
    return { ok: true };
  }

  @Post('auth/change-password') @HttpCode(200)
  async changePassword(@CurrentUser() u: AuthUser, @Body() b: ChangePasswordDto) {
    await this.auth.changePassword(u.id, b.oldPassword, b.newPassword);
    return { ok: true };
  }

  @Get('me')
  async me(@CurrentUser() u: AuthUser) {
    const user = await this.prisma.user.findUniqueOrThrow({ where: { id: u.id } });
    return this.auth.publicUser(user);
  }

  @Public() @Get('time')
  time() {
    return { serverTimeMs: this.clock.now() };
  }

  @Post('me/devices')
  registerDevice(@CurrentUser() u: AuthUser, @Body() b: RegisterDeviceDto) {
    const data = {
      model: b.model,
      osVersion: b.osVersion,
      appVersion: b.appVersion,
      pushToken: b.pushToken,
      enforcementMode: b.enforcementMode ?? 'NONE',
      capabilities: (b.capabilities ?? {}) as object,
      lastSeenAt: this.clock.date(),
      revokedAt: null,
    };
    return this.prisma.deviceRegistration.upsert({
      where: { userId_platform_deviceUid: { userId: u.id, platform: b.platform, deviceUid: b.deviceUid } },
      create: { userId: u.id, platform: b.platform, deviceUid: b.deviceUid, ...data },
      update: data,
    });
  }

  @Patch('me/devices/:id')
  async updateDevice(@CurrentUser() u: AuthUser, @Param('id') id: string, @Body() b: UpdateDeviceDto) {
    await this.prisma.deviceRegistration.updateMany({
      where: { id, userId: u.id },
      data: { ...b, capabilities: b.capabilities as object | undefined, lastSeenAt: this.clock.date() },
    });
    return this.prisma.deviceRegistration.findFirst({ where: { id, userId: u.id } });
  }
}

@Module({
  imports: [
    JwtModule.registerAsync({
      useFactory: () => ({
        secret: process.env.JWT_ACCESS_SECRET,
        signOptions: { expiresIn: process.env.JWT_ACCESS_TTL ?? '15m' },
      }),
    }),
  ],
  controllers: [AuthController],
  providers: [AuthService],
  exports: [JwtModule, AuthService],
})
export class AuthModule {}
