<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Imtihon savollariga mavzu (topic) ustuni: xato qilingan mavzularni aniqlash uchun. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_questions', function (Blueprint $t) {
            $t->string('topic', 200)->nullable()->after('order_no');
            $t->index(['exam_id', 'topic']);
        });

        // Mavjud demo bank savollariga mavzu teglarini avtomatik to'ldirish
        $path = base_path('database/seed-data/exam_bank.php');
        if (is_file($path)) {
            $bank = require $path;
            $map = [];
            foreach ($bank as $qs) {
                foreach ($qs as $q) {
                    if (!empty($q[3])) {
                        $map[$q[0]] = $q[3];
                    }
                }
            }
            foreach ($map as $text => $topic) {
                DB::table('exam_questions')->whereNull('topic')->where('text', $text)->update(['topic' => $topic]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('exam_questions', function (Blueprint $t) {
            $t->dropIndex(['exam_id', 'topic']);
            $t->dropColumn('topic');
        });
    }
};
