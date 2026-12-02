<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barcha vaqtlar UTC, DATETIME (TIMESTAMP emas — server vaqt zonasiga bog'liq bo'lmasligi uchun).
 * created_at ni ilova yozadi (App\Support\DbUtil::insert).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('centers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('timezone', 64)->default('Asia/Tashkent');
            $t->json('settings')->nullable();
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->string('role', 10); // ADMIN|TEACHER|STUDENT|PARENT
            $t->string('full_name');
            $t->string('phone', 20)->unique();
            $t->string('email')->nullable();
            $t->string('password');
            $t->string('status', 10)->default('ACTIVE'); // ACTIVE|BLOCKED
            $t->string('locale', 5)->default('uz');
            $t->string('student_code', 32)->nullable();
            $t->date('birth_date')->nullable();
            $t->dateTime('last_login_at')->nullable();
            $t->rememberToken();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->dateTime('deleted_at')->nullable();
            $t->unique(['center_id', 'student_code']);
            $t->index(['center_id', 'role']);
        });

        Schema::create('parent_student', function (Blueprint $t) {
            $t->foreignId('parent_id')->constrained('users');
            $t->foreignId('student_id')->constrained('users');
            $t->string('relation', 10)->default('GUARDIAN');
            $t->boolean('is_primary')->default(false);
            $t->boolean('can_approve_contacts')->default(true);
            $t->primary(['parent_id', 'student_id']);
            $t->index('student_id');
        });

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('name', 64)->nullable();
            $t->dateTime('expires_at');
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('platform', 8); // ANDROID|IOS
            $t->string('device_uid', 128);
            $t->string('model')->nullable();
            $t->string('os_version', 32)->nullable();
            $t->string('app_version', 32)->nullable();
            $t->string('push_token')->nullable();
            // ANDROID_DEVICE_OWNER|ANDROID_ACCESSIBILITY|IOS_MDM_SINGLE_APP|IOS_SCREENTIME|NONE
            $t->string('enforcement_mode', 32)->default('NONE');
            $t->json('capabilities')->nullable();
            $t->boolean('is_managed')->default(false);
            $t->dateTime('last_seen_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->unique(['user_id', 'platform', 'device_uid']);
        });

        Schema::create('subjects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->string('name');
        });
        Schema::create('rooms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->string('name');
            $t->unsignedInteger('capacity')->nullable();
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->string('name');
            $t->foreignId('subject_id')->constrained('subjects');
            $t->foreignId('teacher_id')->constrained('users');
            $t->foreignId('room_id')->nullable()->constrained('rooms');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('status', 10)->default('ACTIVE');
            $t->dateTime('deleted_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->index(['center_id', 'teacher_id']);
        });

        Schema::create('group_student', function (Blueprint $t) {
            $t->foreignId('group_id')->constrained('groups');
            $t->foreignId('student_id')->constrained('users');
            $t->dateTime('joined_at')->nullable();
            $t->dateTime('left_at')->nullable();
            $t->primary(['group_id', 'student_id']);
            $t->index('student_id');
        });

        Schema::create('schedule_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained('groups');
            $t->unsignedTinyInteger('weekday'); // 1..7
            $t->char('start_time', 5);
            $t->char('end_time', 5);
            $t->foreignId('room_id')->nullable()->constrained('rooms');
            $t->date('valid_from');
            $t->date('valid_to')->nullable();
        });

        Schema::create('lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('group_id')->constrained('groups');
            $t->foreignId('slot_id')->nullable()->constrained('schedule_slots');
            $t->foreignId('teacher_id')->constrained('users');
            $t->foreignId('room_id')->nullable()->constrained('rooms');
            $t->dateTime('planned_start_at');
            $t->dateTime('planned_end_at');
            $t->unsignedBigInteger('topic_id')->nullable();
            $t->string('topic_title')->nullable();
            $t->string('status', 10)->default('SCHEDULED'); // SCHEDULED|LIVE|ENDED|CANCELLED
            $t->dateTime('created_at')->nullable();
            $t->unique(['group_id', 'planned_start_at']);
            $t->index(['center_id', 'planned_start_at']);
            $t->index(['teacher_id', 'planned_start_at']);
        });

        Schema::create('exams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('group_id')->constrained('groups');
            $t->foreignId('subject_id')->constrained('subjects');
            $t->string('title');
            $t->text('topics')->nullable();
            $t->dateTime('scheduled_at');
            $t->unsignedInteger('duration_min')->default(60);
            $t->decimal('max_score', 6, 2)->default(100);
        });

        Schema::create('syllabus_topics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained('groups');
            $t->unsignedInteger('order_no');
            $t->string('title');
            $t->text('description')->nullable();
            $t->date('planned_date')->nullable();
            $t->string('status', 10)->default('PLANNED'); // PLANNED|DONE|SKIPPED
            $t->unsignedBigInteger('lesson_id')->nullable();
            $t->dateTime('done_at')->nullable();
            $t->index(['group_id', 'order_no']);
        });

        Schema::create('files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('owner_id')->constrained('users');
            $t->string('purpose', 24);
            $t->string('object_key');
            $t->string('mime', 100);
            $t->unsignedInteger('size_bytes');
            $t->char('sha256', 64);
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('owner_id')->constrained('users');
            $t->foreignId('group_id')->nullable()->constrained('groups');
            $t->unsignedBigInteger('topic_id')->nullable();
            $t->unsignedBigInteger('lesson_id')->nullable();
            $t->string('kind', 10);
            $t->string('title');
            $t->text('body')->nullable();
            $t->unsignedBigInteger('file_id')->nullable();
            $t->boolean('visible_to_students')->default(true);
            $t->boolean('visible_during_lock')->default(false);
            $t->dateTime('published_at')->nullable();
        });

        Schema::create('grades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('student_id')->constrained('users');
            $t->foreignId('group_id')->constrained('groups');
            $t->string('kind', 10); // ACTIVITY|HOMEWORK|EXAM
            $t->decimal('score', 6, 2);
            $t->decimal('max_score', 6, 2);
            $t->text('comment')->nullable();
            $t->unsignedBigInteger('lesson_id')->nullable();
            $t->unsignedBigInteger('submission_id')->nullable();
            $t->unsignedBigInteger('exam_id')->nullable();
            $t->foreignId('graded_by')->constrained('users');
            $t->dateTime('graded_at');
            $t->index(['student_id', 'group_id', 'graded_at']);
        });

        Schema::create('homeworks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('group_id')->constrained('groups');
            $t->unsignedBigInteger('lesson_id')->nullable();
            $t->foreignId('teacher_id')->constrained('users');
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('kind', 10)->default('TEXT'); // TEXT|FILE
            $t->dateTime('due_at');
            $t->decimal('max_score', 6, 2)->default(100);
            $t->string('assign_mode', 12)->default('GROUP'); // GROUP|INDIVIDUAL
            $t->json('file_ids')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->index(['group_id', 'due_at']);
        });
        Schema::create('homework_targets', function (Blueprint $t) {
            $t->foreignId('homework_id')->constrained('homeworks');
            $t->foreignId('student_id')->constrained('users');
            $t->primary(['homework_id', 'student_id']);
        });
        Schema::create('homework_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('homework_id')->constrained('homeworks');
            $t->foreignId('student_id')->constrained('users');
            $t->text('text')->nullable();
            $t->json('file_ids')->nullable();
            $t->string('status', 10)->default('SUBMITTED'); // SUBMITTED|LATE|GRADED
            $t->dateTime('submitted_at');
            $t->unique(['homework_id', 'student_id']);
        });

        Schema::create('lesson_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('lesson_id')->unique()->constrained('lessons');
            $t->foreignId('teacher_id')->constrained('users');
            $t->string('status', 10)->default('LIVE'); // LIVE|ENDED
            $t->dateTime('started_at');
            $t->dateTime('planned_end_at');
            $t->dateTime('ended_at')->nullable();
            $t->unsignedBigInteger('ended_by')->nullable();
            $t->string('end_reason', 16)->nullable(); // TEACHER|AUTO_SCHEDULE|ADMIN
            $t->json('lock_options')->nullable();
            $t->text('qr_secret'); // Crypt bilan shifrlangan
            $t->index(['status', 'planned_end_at']);
        });
        Schema::create('lesson_start_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->unique()->constrained('lesson_sessions');
            $t->foreignId('file_id')->constrained('files');
            $t->dateTime('server_captured_at');
            $t->json('device_meta')->nullable();
            $t->char('sha256', 64);
            $t->string('watermark_text');
        });

        Schema::create('attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lesson_id')->constrained('lessons');
            $t->foreignId('student_id')->constrained('users');
            $t->string('status', 8); // PRESENT|ABSENT|LATE
            $t->string('source', 8); // QR|MANUAL|SYSTEM
            $t->unsignedBigInteger('marked_by')->nullable();
            $t->dateTime('marked_at');
            $t->text('note')->nullable();
            $t->unique(['lesson_id', 'student_id']);
            $t->index('student_id');
        });

        Schema::create('qr_scan_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('lesson_sessions');
            $t->foreignId('student_id')->constrained('users');
            $t->unsignedBigInteger('device_id')->nullable();
            $t->string('result', 20);
            $t->string('ip', 45)->nullable();
            $t->dateTime('created_at')->nullable();
            $t->index(['session_id', 'student_id']);
        });

        Schema::create('lock_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('lesson_sessions');
            $t->foreignId('student_id')->constrained('users');
            $t->foreignId('device_id')->constrained('devices');
            $t->string('status', 10)->default('PENDING'); // PENDING|LOCKED|UNLOCKED|FAILED
            $t->string('enforcement_mode', 32)->default('NONE');
            $t->dateTime('locked_at')->nullable();
            $t->dateTime('planned_unlock_at');
            $t->dateTime('hard_cap_unlock_at');
            $t->dateTime('unlocked_at')->nullable();
            $t->string('unlock_reason', 20)->nullable();
            $t->string('policy_hash', 64)->nullable();
            $t->text('override_secret'); // Crypt bilan shifrlangan
            $t->dateTime('last_heartbeat_at')->nullable();
            $t->unsignedInteger('tamper_count')->default(0);
            $t->dateTime('created_at')->nullable();
            $t->unique(['session_id', 'student_id']);
            $t->index(['student_id', 'status']);
        });
        Schema::create('lock_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lock_id')->constrained('lock_sessions');
            $t->string('type', 32);
            $t->json('payload')->nullable();
            $t->bigInteger('device_elapsed_ms')->nullable();
            $t->bigInteger('device_wall_ms')->nullable();
            $t->dateTime('server_received_at');
            $t->index(['lock_id', 'server_received_at']);
        });

        Schema::create('whitelist_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('users');
            $t->string('label');
            $t->text('phone_enc');
            $t->char('phone_hash', 64);
            $t->boolean('is_emergency')->default(false);
            $t->string('status', 16)->default('PENDING_PARENT'); // PENDING_PARENT|APPROVED|REJECTED|REMOVED
            $t->unsignedBigInteger('requested_by');
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->unique(['student_id', 'phone_hash']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('type', 32);
            $t->string('title');
            $t->text('body');
            $t->json('data')->nullable();
            $t->dateTime('read_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 48);
            $t->string('entity_type', 48);
            $t->string('entity_id', 32);
            $t->json('meta')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->index(['center_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_logs', 'notifications', 'whitelist_contacts', 'lock_events', 'lock_sessions', 'qr_scan_attempts',
            'attendance', 'lesson_start_photos', 'lesson_sessions', 'homework_submissions', 'homework_targets',
            'homeworks', 'grades', 'materials', 'files', 'syllabus_topics', 'exams', 'lessons', 'schedule_slots',
            'group_student', 'groups', 'rooms', 'subjects', 'devices', 'api_tokens', 'parent_student', 'users', 'centers',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
