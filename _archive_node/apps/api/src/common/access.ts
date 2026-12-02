import { ForbiddenException, Global, Injectable, Module, NotFoundException } from '@nestjs/common';
import { AuthUser } from './auth';
import { PrismaService } from './infra';

/** Resource-guard: kim qaysi ob'ektga ega ekanini tekshiradi. */
@Injectable()
export class AccessService {
  constructor(private prisma: PrismaService) {}

  async teacherGroup(user: AuthUser, groupId: string) {
    const g = await this.prisma.group.findFirst({ where: { id: groupId, centerId: user.centerId, deletedAt: null } });
    if (!g) throw new NotFoundException('Guruh topilmadi');
    if (user.role === 'TEACHER' && g.teacherId !== user.id) throw new ForbiddenException('Bu sizning guruhingiz emas');
    return g;
  }

  async parentChild(user: AuthUser, studentId: string) {
    const link = await this.prisma.parentStudent.findUnique({
      where: { parentId_studentId: { parentId: user.id, studentId } },
    });
    if (!link) throw new ForbiddenException('Bu farzand sizga bog\'lanmagan');
    return link;
  }

  async childIds(parentId: string): Promise<string[]> {
    const rows = await this.prisma.parentStudent.findMany({ where: { parentId }, select: { studentId: true } });
    return rows.map((r) => r.studentId);
  }

  async parentIds(studentId: string): Promise<string[]> {
    const rows = await this.prisma.parentStudent.findMany({ where: { studentId }, select: { parentId: true } });
    return rows.map((r) => r.parentId);
  }
}

@Global()
@Module({ providers: [AccessService], exports: [AccessService] })
export class AccessModule {}
