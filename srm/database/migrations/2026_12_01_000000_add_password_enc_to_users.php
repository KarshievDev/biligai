<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'password_enc')) {
            Schema::table('users', function (Blueprint $t) {
                $t->text('password_enc')->nullable()->after('password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'password_enc')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('password_enc');
            });
        }
    }
};
