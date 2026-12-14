<?php

namespace App\Http\Middleware;

class RequireMasyarakat extends RequireRole
{
    protected const ROLE = 'masyarakat';
    protected const GUEST_MESSAGE = 'Silakan masuk untuk menyimpan lokasi pengajuan.';
    protected const FORBIDDEN_MESSAGE = 'Pengisian lokasi pengajuan tersedia untuk akun masyarakat.';
}
