<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $allowed = fn (User $user): bool => $this->canSignIn($user, $credentials['password']);
        if (! Auth::attemptWhen($credentials, $allowed)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah']);
        }

        $request->session()->regenerate();
        $user = $request->user();
        $intended = $request->session()->pull('url.intended');

        return $this->canRedirectTo($user, $intended)
            ? redirect()->to($intended)
            : redirect()->route($this->defaultDestination($user));
    }

    private function canSignIn(User $user, string $password): bool
    {
        if ($user->is_active === false) {
            return false;
        }
        if ($user->deletion_eligible !== true) {
            return true;
        }

        return $user->cancelDeletionOnLogin($password);
    }

    private function defaultDestination(User $user): string
    {
        return match ($user->role) {
            'pemerintah' => match (true) {
                $user->can('staff.permission', 'dashboard.view') => 'pemerintah.dashboard',
                $user->can('staff.permission', 'wilayah.view') => 'wilayah.index',
                default => 'wilayah.map',
            },
            'masyarakat' => 'wilayah.map',
            'admin' => 'admin.dashboard',
            default => 'home',
        };
    }

    private function canRedirectTo(User $user, mixed $url): bool
    {
        if (! is_string($url) || ! $this->matchesSection($url, url('/'))) {
            return false;
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return false;
        }
        if (in_array($path, ['/', '/peta-wilayah'], true)) {
            return true;
        }

        return match ($user->role) {
            'masyarakat' => $path === '/pengajuan/riwayat' || $this->matchesSection($path, '/pengajuan/lokasi'),
            'pemerintah' => $this->canVisitStaffPage($user, $path),
            'admin' => $this->matchesSection($path, '/admin'),
            default => false,
        };
    }

    private function canVisitStaffPage(User $user, string $path): bool
    {
        return ($path === '/pemerintah/dashboard' && $user->can('staff.permission', 'dashboard.view'))
            || ($this->matchesSection($path, '/pemerintah/wilayah') && $user->can('staff.permission', 'wilayah.view'));
    }

    private function matchesSection(string $url, string $base): bool
    {
        return $url === $base || str_starts_with($url, $base.'/');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
