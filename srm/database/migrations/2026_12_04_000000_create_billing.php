<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Obuna tizimi: tariflar, to'lovlar, markazning joriy tarifi. Narxlar so'mda (UZS). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->unsignedInteger('student_limit')->nullable(); // NULL = cheksiz
            $t->unsignedBigInteger('price_month');
            $t->json('features')->nullable();
            $t->unsignedTinyInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
        });

        Schema::table('centers', function (Blueprint $t) {
            $t->foreignId('plan_id')->nullable()->after('status')->constrained('plans')->nullOnDelete();
            $t->boolean('is_trial')->default(false)->after('plan_id');
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('plan_id')->constrained('plans');
            $t->string('provider', 10); // CLICK|PAYME|MANUAL
            $t->boolean('is_demo')->default(false);
            $t->unsignedTinyInteger('months');
            $t->unsignedBigInteger('amount');
            $t->string('status', 10)->default('PENDING'); // PENDING|PAID|CANCELLED
            $t->string('external_id', 64)->nullable();
            $t->json('meta')->nullable();
            $t->dateTime('paid_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->index(['center_id', 'status']);
        });

        $feat = ['Dars davomati va jonli QR', 'Telefon fokus rejimi', "Ota-onalar paneli", "Baho va uy vazifalari"];
        $rows = [
            ['code' => 'starter', 'name' => "Boshlang'ich", 'student_limit' => 50, 'price_month' => 149000, 'sort' => 1, 'features' => json_encode($feat)],
            ['code' => 'standard', 'name' => 'Standart', 'student_limit' => 200, 'price_month' => 349000, 'sort' => 2, 'features' => json_encode(array_merge($feat, ['Imtihonlar jadvali', 'Guruh chatlari']))],
            ['code' => 'pro', 'name' => 'Katta markaz', 'student_limit' => 600, 'price_month' => 749000, 'sort' => 3, 'features' => json_encode(array_merge($feat, ['Imtihonlar jadvali', 'Guruh chatlari', 'Ustuvor yordam']))],
        ];
        DB::table('plans')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('centers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('plan_id');
            $t->dropColumn('is_trial');
        });
        Schema::dropIfExists('plans');
    }
};
