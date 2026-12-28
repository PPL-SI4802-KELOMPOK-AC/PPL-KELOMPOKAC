<?php

namespace App\Http\Middleware;

class RequirePemerintah extends RequireRole
{
    protected const ROLE = 'pemerintah';
    protected const GUEST_MESSAGE = 'Sesi berakhir. Silakan masuk kembali.';
    protected const FORBIDDEN_MESSAGE = 'Hanya akun Pemerintah yang dapat mengelola data wilayah.';
}
