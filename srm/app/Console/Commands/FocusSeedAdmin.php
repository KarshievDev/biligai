<?php

namespace App\Console\Commands;

use App\Support\DbUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class FocusSeedAdmin extends Command
{
    protected $signature = 'focus:seed-admin {phone} {--name=Administrator} {--center=O\'quv markaz}';
    protected $description = 'Birinchi markaz va admin yaratadi (parol so\'raladi)';

    public function handle(): int
    {
        $phone = DbUtil::normalizePhone($this->argument('phone'));
        $centerId = DB::table('centers')->value('id');
        if (\App\Services\AccountService::phoneTaken($phone, $centerId ? (int) $centerId : null)) {
            $this->error('Bu telefon shu markazda allaqachon mavjud');
            return self::FAILURE;
        }
        $password = $this->secret('Parol (kamida 10 belgi)');
        if (!$password || strlen($password) < 10) {
            $this->error('Parol juda qisqa');
            return self::FAILURE;
        }
        $centerId ??= DbUtil::insert('centers', ['name' => $this->option('center'), 'timezone' => 'Asia/Tashkent']);
        DbUtil::insert('users', [
            'center_id' => $centerId, 'role' => 'ADMIN', 'full_name' => $this->option('name'), 'phone' => $phone,
            'password' => Hash::make($password), 'updated_at' => DbUtil::nowStr(),
        ]);
        $this->info("Admin yaratildi: {$phone} (markaz #{$centerId})");
        return self::SUCCESS;
    }
}
