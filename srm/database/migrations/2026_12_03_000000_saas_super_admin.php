<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS: markazlar holati (ACTIVE|SUSPENDED), obuna muddati va SUPERADMIN uchun center_id = NULL.
 * Rollar: SUPERADMIN (center_id NULL) | DIRECTOR | ADMIN | TEACHER | STUDENT | PARENT
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('centers', function (Blueprint $t) {
            $t->string('status', 10)->default('ACTIVE')->after('timezone'); // ACTIVE|SUSPENDED
            $t->string('phone', 20)->nullable()->after('status');
            $t->string('address')->nullable()->after('phone');
            $t->date('valid_until')->nullable()->after('address'); // obuna tugashi (NULL = cheksiz)
            $t->text('note')->nullable()->after('valid_until');
            $t->dateTime('updated_at')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('center_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('center_id')->nullable(false)->change();
        });
        Schema::table('centers', function (Blueprint $t) {
            $t->dropColumn(['status', 'phone', 'address', 'valid_until', 'note', 'updated_at']);
        });
    }
};
