<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitta telefon raqam bir nechta markazda (turli rol bilan) bo'lishi uchun.
 * Har bir (markaz + rol) uchun alohida `users` qatori = alohida "hisob". FK'lar va tenant
 * izolyatsiyasi o'zgarmaydi. Telefon endi faqat markaz ichida unique; login esa telefon bo'yicha
 * barcha hisoblarni topib, parol mos kelganlarini ko'rsatadi (markaz tanlash sahifasi).
 * SUPERADMIN (center_id NULL) uchun yagonalik kodda (focus:seed-super) tekshiriladi.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique('users_phone_unique');
            $t->unique(['phone', 'center_id'], 'users_phone_center_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique('users_phone_center_unique');
            $t->unique('phone');
        });
    }
};
