<?php

namespace App\Http\Middleware;

class RequireAdmin extends RequireRole
{
    protected const ROLE = 'admin';
    protected const GUEST_MESSAGE = 'Silakan masuk sebagai admin.';
    protected const FORBIDDEN_MESSAGE = 'Halaman ini hanya tersedia untuk admin.';
}
