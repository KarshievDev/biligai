<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class FocusGenKeys extends Command
{
    protected $signature = 'focus:gen-keys';
    protected $description = 'Lock policy imzosi uchun Ed25519 kalit juftligini yaratadi (.env ga qo\'lda qo\'shing)';

    public function handle(): int
    {
        $kp = sodium_crypto_sign_keypair();
        $this->line('# .env ga qo\'shing. SECRET kalitni hech qachon ulashmang va zaxiralang.');
        $this->line('LOCK_SIGNING_SECRET_KEY='.base64_encode(sodium_crypto_sign_secretkey($kp)));
        $this->line('LOCK_SIGNING_PUBLIC_KEY='.base64_encode(sodium_crypto_sign_publickey($kp)));
        $this->line('# PUBLIC kalitni mobil ilovaga pin qilish uchun saqlang.');
        return self::SUCCESS;
    }
}
