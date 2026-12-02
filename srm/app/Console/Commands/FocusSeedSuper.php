<?php

namespace App\Console\Commands;

use App\Support\DbUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class FocusSeedSuper extends Command
{
    protected $signature = 'focus:seed-super {phone} {--name=Superadmin}';
    protected $description = 'Platforma superadminini yaratadi (center_id yo\'q; parol so\'raladi)';

    public function handle(): int
    {
        $phone = DbUtil::normalizePhone($this->argument('phone'));
        if (DB::table('users')->where('phone', $phone)->exists()) {
            $this->error('Bu telefon allaqachon mavjud');
            return self::FAILURE;
        }
        $password = $this->secret('Parol (kamida 12 belgi)');
        if (!$password || strlen($password) < 12) {
            $this->error('Parol juda qisqa');
            return self::FAILURE;
        }
        DbUtil::insert('users', [
            'center_id' => null, 'role' => 'SUPERADMIN', 'full_name' => $this->option('name'), 'phone' => $phone,
            'password' => Hash::make($password), 'updated_at' => DbUtil::nowStr(),
        ]);
        $this->info("Superadmin yaratildi: {$phone}. Kirish: /login → /super");
        return self::SUCCESS;
    }
}
