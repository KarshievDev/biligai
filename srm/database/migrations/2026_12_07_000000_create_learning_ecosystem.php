<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ta'lim ekotizimi: markazga bog'lanmagan o'quvchilar (LEARNER) va mustaqil o'qituvchilar
 * (TEACHER, center_id NULL — super admin tasdiqlaydi), kurslar katalogi, daraja aniqlash testi,
 * ketma-ket ochiladigan darsliklar + topshiriqlar, pullik/bepul yozilish va "Darsxonam" hisob ulanishlari.
 *
 * Eslatma: users.phone unikalligi (phone, center_id) bo'yicha; center_id NULL qatorlar uchun
 * MySQL unique NULL'larni farqlaydi, shuning uchun markazsiz telefon yagonaligi kodda tekshiriladi
 * (AccountService::phoneTaken).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('course_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('slug', 100)->unique();
            $t->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('center_id')->nullable()->index(); // NULL = mustaqil o'qituvchi kursi
            $t->unsignedBigInteger('author_id')->index();
            $t->unsignedBigInteger('category_id')->nullable()->index();
            $t->string('title');
            $t->string('summary', 500)->nullable();
            $t->text('description')->nullable();
            $t->string('level', 12)->default('ALL'); // ALL|BEGINNER|INTERMEDIATE|ADVANCED (kurs auditoriyasi)
            $t->unsignedBigInteger('price')->default(0); // so'm; 0 = bepul
            $t->string('status', 10)->default('DRAFT'); // DRAFT|PUBLISHED|HIDDEN
            $t->unsignedTinyInteger('pass_percent')->default(60); // topshiriqdan o'tish bali
            $t->unsignedInteger('lessons_count')->default(0);
            $t->unsignedInteger('students_count')->default(0);
            $t->dateTime('published_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->dateTime('deleted_at')->nullable();
            $t->index(['status', 'deleted_at', 'category_id']);
        });

        Schema::create('course_placement_questions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('course_id')->index();
            $t->unsignedTinyInteger('level')->default(1); // 1 BEGINNER, 2 INTERMEDIATE, 3 ADVANCED
            $t->text('question');
            $t->json('options');
            $t->unsignedTinyInteger('correct_index');
            $t->unsignedInteger('position')->default(0);
        });

        Schema::create('course_lessons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('course_id')->index();
            $t->unsignedInteger('position')->default(0);
            $t->string('title');
            $t->string('level', 12)->default('ALL'); // ALL|BEGINNER|INTERMEDIATE|ADVANCED
            $t->longText('content')->nullable();
            $t->string('video_url', 500)->nullable();
            $t->boolean('is_preview')->default(false); // pullik kursda ham ro'yxatdan oldin ochiq
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('lesson_tasks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('lesson_id')->index();
            $t->string('kind', 6)->default('QUIZ'); // QUIZ (avto baholanadi) | TEXT (erkin javob)
            $t->text('prompt');
            $t->json('options')->nullable();
            $t->unsignedTinyInteger('correct_index')->nullable();
            $t->text('explanation')->nullable();
            $t->unsignedInteger('position')->default(0);
        });

        Schema::create('course_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('course_id')->index();
            $t->unsignedBigInteger('amount');
            $t->string('provider', 10); // CLICK|PAYME|DEMO
            $t->string('status', 10)->default('PENDING'); // PENDING|PAID|CANCELED
            $t->string('external_id', 100)->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('paid_at')->nullable();
        });

        Schema::create('course_enrollments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('course_id');
            $t->unsignedBigInteger('user_id')->index();
            $t->string('level', 12)->nullable(); // aniqlangan daraja (NULL = hali aniqlanmagan)
            $t->unsignedTinyInteger('placement_score')->nullable(); // foiz
            $t->string('status', 10)->default('ACTIVE'); // ACTIVE|COMPLETED
            $t->unsignedBigInteger('order_id')->nullable();
            $t->unsignedBigInteger('paid_amount')->default(0);
            $t->dateTime('created_at')->nullable();
            $t->dateTime('completed_at')->nullable();
            $t->unique(['course_id', 'user_id']);
        });

        Schema::create('lesson_progress', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('enrollment_id');
            $t->unsignedBigInteger('lesson_id');
            $t->unsignedTinyInteger('score')->default(0); // foiz (eng yaxshi urinish)
            $t->json('answers')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->dateTime('completed_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->unique(['enrollment_id', 'lesson_id']);
        });

        // Darsxonam: markazga bog'lanmagan hisob (LEARNER) o'z markaz hisoblarini (parolni tasdiqlab) ulaydi
        Schema::create('account_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('owner_id');
            $t->unsignedBigInteger('linked_user_id');
            $t->dateTime('created_at')->nullable();
            $t->unique(['owner_id', 'linked_user_id']);
        });

        // Mustaqil o'qituvchi arizasi: super admin tasdiqlaydi
        Schema::create('teacher_applications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('specialty', 150);
            $t->text('about')->nullable();
            $t->unsignedTinyInteger('experience_years')->default(0);
            $t->string('status', 10)->default('PENDING'); // PENDING|APPROVED|REJECTED
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->dateTime('created_at')->nullable();
        });

        $now = now('UTC')->format('Y-m-d H:i:s');
        $cats = ['Ingliz tili', 'Matematika', 'Dasturlash', 'Rus tili', 'IELTS / CEFR', 'Dizayn', 'Biznes va marketing', 'Maktab fanlari', 'Boshqa'];
        foreach ($cats as $i => $name) {
            DB::table('course_categories')->insert(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'sort' => $i]);
        }
    }

    public function down(): void
    {
        foreach (['teacher_applications', 'account_links', 'lesson_progress', 'course_enrollments', 'course_orders', 'lesson_tasks', 'course_lessons', 'course_placement_questions', 'courses', 'course_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
