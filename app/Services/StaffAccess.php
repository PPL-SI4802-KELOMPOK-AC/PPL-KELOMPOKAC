<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StaffAccess
{
    public function allows(User $user, string $code): bool
    {
        if (! isset(StaffPermissionCatalog::ITEMS[$code]) || $user->role !== 'pemerintah' || $user->is_active === false) {
            return false;
        }
        $codes = $this->permissionCodes($user);
        foreach ([$code, ...StaffPermissionCatalog::ITEMS[$code]['requires']] as $required) {
            if (! in_array($required, $codes, true)) {
                return false;
            }
        }

        return true;
    }

    private function permissionCodes(User $user): array
    {
        // Share the menu and middleware lookup only within this GET. Writes always recheck grants.
        $request = request();
        $key = 'staff.permissions.'.$user->id;
        if ($request->isMethod('GET') && $request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $codes = $this->activeGrants()->where('u.id', $user->id)->pluck('g.permission_code')->all();
        if ($request->isMethod('GET')) {
            $request->attributes->set($key, $codes);
        }

        return $codes;
    }

    public function assignableStaff(): Collection
    {
        $required = ['antrean.assign', ...StaffPermissionCatalog::ITEMS['antrean.assign']['requires']];

        return $this->activeGrants()
            ->whereIn('g.permission_code', $required)
            ->groupBy('u.id', 'u.name')
            ->havingRaw('COUNT(DISTINCT g.permission_code) = ?', [count($required)])
            ->orderBy('u.name')->orderBy('u.id')
            ->get(['u.id', 'u.name']);
    }

    private function activeGrants(): Builder
    {
        return DB::table('staff_profile_assignments as a')
            ->join('staff_access_profiles as p', 'p.id', '=', 'a.profile_id')
            ->join('staff_profile_permissions as g', 'g.profile_id', '=', 'p.id')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('u.role', 'pemerintah')->where('u.is_active', true)->where('p.is_active', true);
    }
}
