import { Module } from '@nestjs/common';
import { APP_GUARD } from '@nestjs/core';
import { ScheduleModule } from '@nestjs/schedule';
import { AcademicModule } from './academic/academic';
import { AuthModule } from './auth/auth';
import { AccessModule } from './common/access';
import { JwtAuthGuard, RolesGuard } from './common/auth';
import { InfraModule } from './common/infra';
import { StorageModule } from './common/storage';
import { ContactsModule } from './contacts/contacts';
import { LessonsModule } from './lessons/lessons';
import { LockModule } from './lock/lock';
import { NotificationsModule } from './notifications/notifications';
import { RealtimeModule } from './realtime/realtime';
import { TeachingModule } from './teaching/teaching';
import { UsersModule } from './users/users';
import { ViewsModule } from './views/views';

@Module({
  imports: [
    ScheduleModule.forRoot(),
    InfraModule,
    AccessModule,
    StorageModule,
    RealtimeModule,
    NotificationsModule,
    AuthModule,
    UsersModule,
    AcademicModule,
    TeachingModule,
    LockModule,
    LessonsModule,
    ContactsModule,
    ViewsModule,
  ],
  providers: [
    { provide: APP_GUARD, useClass: JwtAuthGuard },
    { provide: APP_GUARD, useClass: RolesGuard },
  ],
})
export class AppModule {}
