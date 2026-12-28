<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreatePemerintah extends Command
{
    use ValidatesNewAccount;

    protected $signature = 'terangdesa:pemerintah';

    protected $description = 'Buat akun Pemerintah melalui terminal pengelola, tanpa registrasi publik';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Nama pengelola'),
            'email' => $this->ask('Email'),
            'password' => $this->secret('Kata sandi (minimal 12 karakter)'),
            'password_confirmation' => $this->secret('Ulangi kata sandi'),
        ];
        if (! $this->validAccount($data, 12, 255)) {
            return self::FAILURE;
        }
        $user = new User(collect($data)->only(['name', 'email', 'password'])->all());
        $user->role = 'pemerintah';
        $user->save();
        $this->info('Akun Pemerintah berhasil dibuat. Masuk melalui /login.');

        return self::SUCCESS;
    }
}
