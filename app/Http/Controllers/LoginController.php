<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        if (! Auth::attemptWhen($credentials, function (User $user) use ($credentials) {
            if ($user->is_active === false) {
                return false;
            }
            if ($user->deletion_eligible !== true) {
                return true;
            }

            return DB::transaction(function () use ($user, $credentials) {
                $current = User::query()->lockForUpdate()->find($user->id);
                if (! $current || $current->is_active === false
                    || ! Hash::check($credentials['password'], $current->getAuthPassword())) {
                    return false;
                }
                if ($current->deletion_eligible === true) {
                    $current->deletion_eligible = false;
                    $current->save();
                }

                return true;
            }, 3);
        })) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah']);
        }
        $request->session()->regenerate();

        $role = $request->user()->role;
        $destination = match ($role) {
            'pemerintah' => $request->user()->can('staff.permission', 'dashboard.view') ? 'pemerintah.dashboard'
                : ($request->user()->can('staff.permission', 'wilayah.view') ? 'wilayah.index' : 'wilayah.map'),
            'masyarakat' => 'wilayah.map',
            'admin' => 'admin.dashboard',
            default => 'home',
        };
        $intended = $request->session()->pull('url.intended');
        $path = $intended ? parse_url($intended, PHP_URL_PATH) : null;
        $local = is_string($intended) && ($intended === url('/') || str_starts_with($intended, url('/').'/'));
        $allowed = in_array($path, ['/', '/peta-wilayah'], true)
            || ($role === 'masyarakat' && ($path === '/pengajuan/riwayat' || $path === '/pengajuan/lokasi' || str_starts_with($path ?? '', '/pengajuan/lokasi/')))
            || ($role === 'pemerintah' && (($path === '/pemerintah/dashboard' && $request->user()->can('staff.permission', 'dashboard.view'))
                || (($path === '/pemerintah/wilayah' || str_starts_with($path ?? '', '/pemerintah/wilayah/')) && $request->user()->can('staff.permission', 'wilayah.view'))))
            || ($role === 'admin' && ($path === '/admin' || str_starts_with($path ?? '', '/admin/')));

        return $local && $allowed ? redirect()->to($intended) : redirect()->route($destination);
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
