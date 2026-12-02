<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Onlayn imtihon: savollar (test), o'quvchi urinishi va javoblari. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->unsignedSmallInteger('order_no');
            $t->text('text');
            $t->json('options');                      // ["variant A", "variant B", ...]
            $t->unsignedTinyInteger('correct_index'); // faqat serverda; o'quvchiga yuborilmaydi
            $t->decimal('points', 5, 2)->default(1);
            $t->index(['exam_id', 'order_no']);
        });

        Schema::create('exam_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('users');
            $t->dateTime('started_at');
            $t->dateTime('deadline_at');
            $t->dateTime('submitted_at')->nullable();
            $t->decimal('score', 6, 2)->nullable();      // exams.max_score shkalasida
            $t->unsignedSmallInteger('correct_count')->nullable();
            $t->unsignedSmallInteger('total_count')->nullable();
            $t->string('status', 16)->default('IN_PROGRESS'); // IN_PROGRESS|SUBMITTED
            $t->unique(['exam_id', 'student_id']);
        });

        Schema::create('exam_answers', function (Blueprint $t) {
            $t->foreignId('attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $t->foreignId('question_id')->constrained('exam_questions')->cascadeOnDelete();
            $t->unsignedTinyInteger('choice');
            $t->boolean('is_correct')->nullable();
            $t->primary(['attempt_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_answers');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_questions');
    }
};
