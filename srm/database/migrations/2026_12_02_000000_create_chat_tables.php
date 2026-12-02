<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Guruh chati: har guruhga bitta chat (a'zolar = guruh o'quvchilari + o'qituvchi). Vaqtlar UTC. */
return new class extends Migration {
    public function up(): void
    {
        // Yuklangan fayl asl nomi (chatda ko'rsatish uchun)
        Schema::table('files', function (Blueprint $t) {
            $t->string('original_name', 255)->nullable()->after('mime');
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('center_id')->constrained('centers');
            $t->foreignId('group_id')->constrained('groups');
            $t->foreignId('sender_id')->constrained('users');
            $t->string('kind', 8); // TEXT|IMAGE|VIDEO|AUDIO|FILE
            $t->text('body')->nullable();
            $t->unsignedBigInteger('file_id')->nullable()->unique();
            $t->unsignedInteger('duration_sec')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('deleted_at')->nullable();
            $t->index(['group_id', 'id']);
        });

        Schema::create('chat_reads', function (Blueprint $t) {
            $t->foreignId('group_id')->constrained('groups');
            $t->foreignId('user_id')->constrained('users');
            $t->unsignedBigInteger('last_read_id')->default(0);
            $t->primary(['group_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
        Schema::table('files', function (Blueprint $t) {
            $t->dropColumn('original_name');
        });
    }
};
