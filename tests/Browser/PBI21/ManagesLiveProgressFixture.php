<?php

namespace Tests\Browser\PBI21;

use App\Models\StaffAccessProfile;
use App\Models\User;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use RuntimeException;

trait ManagesLiveProgressFixture
{
    private function setUpTiDBFixture(): void
    {
        $permissions = ['wilayah.view', 'progres.view', 'progres.create', 'progres.update', 'progres.delete', 'progres.finalize', 'progres.correct'];
        $missing = array_values(array_filter($permissions, fn ($code) => ! DB::table('staff_permissions')->where('code', $code)->exists()));
        if ($missing !== []) {
            throw new RuntimeException('Katalog izin PBI-21 belum tersedia di TiDB: '.implode(', ', $missing));
        }

        $regions = DB::table('wilayah as w')->select(['w.id', 'w.nama_wilayah', 'w.alamat_deskriptif'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('progres_elektrifikasi as e')->whereColumn('e.wilayah_id', 'w.id'));

        // Pilih sumber pengajuan lebih dulu agar satu-satunya kandidat tidak terpakai sebagai tujuan.
        if (static::NEEDS_LOCAL_SUBMISSION || static::NEEDS_OTHER_REGION_SUBMISSION) {
            $source = (clone $regions)->join('pengajuan_plts as p', 'p.wilayah_id', '=', 'w.id')
                ->where('p.status_terkini', '!=', 'draft')->addSelect('p.id as submission_id')
                ->inRandomOrder()->first();
            if (! $source) {
                throw new RuntimeException('Skenario ini memerlukan satu wilayah tanpa progres dengan pengajuan terkirim di TiDB.');
            }
            if (static::NEEDS_OTHER_REGION_SUBMISSION) {
                $this->regionB = (int) $source->id;
                $this->submissionB = (int) $source->submission_id;
                $regions->where('w.id', '!=', $this->regionB);
            } else {
                $this->submissionA = (int) $source->submission_id;
            }
        }

        $target = static::NEEDS_LOCAL_SUBMISSION ? $source : $regions->inRandomOrder()->first();
        if (! $target) {
            throw new RuntimeException(static::NEEDS_OTHER_REGION_SUBMISSION
                ? 'Uji beda wilayah memerlukan wilayah tujuan tanpa progres yang berbeda dari wilayah pengajuan.'
                : 'Tidak ada wilayah tanpa progres untuk pengujian TiDB.');
        }
        $this->regionA = (int) $target->id;
        // Full addresses narrow searches when multiple districts share a village name.
        $this->regionASearch = trim((string) ($target->alamat_deskriptif ?: $target->nama_wilayah));

        $this->pbi21Profile = $this->createTemporaryProfile('Profil otomatis PBI-21', $permissions);
        $staff = $this->createTemporaryGovernmentUser('Petugas Uji PBI-21', $this->pbi21Profile);
        $society = User::query()->where('role', 'masyarakat')->where('is_active', true)->inRandomOrder()->first();
        $admin = User::query()->where('role', 'admin')->where('is_active', true)->inRandomOrder()->first();
        if (! $society || ! $admin) {
            throw new RuntimeException('Test TiDB memerlukan minimal satu akun Masyarakat aktif dan satu akun Admin aktif untuk skenario penolakan akses.');
        }

        $this->fixture = ['staff' => $staff, 'society' => $society, 'admin' => $admin, 'region' => $this->regionA];
    }

    private function createTemporaryProfile(string $name, array $permissions): StaffAccessProfile
    {
        $name .= ' '.strtolower(substr($this->runMarker, -8));
        $profile = new StaffAccessProfile;
        $profile->forceFill([
            'name' => $name, 'name_key' => StaffPermissionCatalog::key($name),
            'description' => 'Profil sementara automated test PBI-21', 'is_active' => true,
            'ever_assigned' => false, 'version' => 1,
        ])->save();
        $this->temporaryProfileIds[] = (int) $profile->id;
        foreach ($permissions as $code) {
            DB::table('staff_profile_permissions')->insert(['profile_id' => $profile->id, 'permission_code' => $code]);
        }

        return $profile;
    }

    private function createTemporaryGovernmentUser(string $name, StaffAccessProfile $profile): User
    {
        $user = new User(['name' => $name.' '.strtolower(substr($this->runMarker, -8)),
            'email' => strtolower($this->runMarker).'-'.count($this->temporaryUserIds).'@example.test',
            'password' => bin2hex(random_bytes(16))]);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->temporaryUserIds[] = (int) $user->id;
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $user->id, 'profile_id' => $profile->id, 'assigned_by' => null, 'assigned_at' => now(),
        ]);

        return $user;
    }

    private function cleanUpTiDBFixture(): void
    {
        if (! isset($this->regionA)) {
            return;
        }
        $regionIds = array_filter([$this->regionA, $this->regionB]);
        $markedIds = DB::table('progres_elektrifikasi')->whereIn('wilayah_id', $regionIds)
            ->where(fn ($query) => $query->where('catatan_progres', 'like', '%'.$this->runMarker.'%')
                ->orWhere('alasan_koreksi', 'like', '%'.$this->runMarker.'%'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pending = array_values(array_unique(array_merge($this->createdProgressIds, $markedIds)));
        $pending = DB::table('progres_elektrifikasi')->whereIn('id', $pending)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Delete only IDs created/tracked by this run, leaf corrections first.
        while ($pending !== []) {
            $leaves = DB::table('progres_elektrifikasi as progress')->whereIn('progress.id', $pending)
                ->whereNotExists(function ($query) use ($pending) {
                    $query->selectRaw('1')->from('progres_elektrifikasi as child')
                        ->whereColumn('child.dikoreksi_dari_id', 'progress.id')->whereIn('child.id', $pending);
                })->pluck('progress.id')->map(fn ($id) => (int) $id)->all();
            if ($leaves === []) {
                throw new RuntimeException('Cleanup TiDB berhenti: relasi koreksi pada data uji tidak dapat dihapus aman. IDs: '.implode(',', $pending));
            }
            DB::table('progres_elektrifikasi')->whereIn('id', $leaves)->delete();
            $pending = array_values(array_diff($pending, $leaves));
        }

        foreach ($this->temporaryUserIds as $userId) {
            DB::table('staff_profile_assignments')->where('user_id', $userId)->delete();
        }
        foreach ($this->temporaryProfileIds as $profileId) {
            DB::table('staff_profile_permissions')->where('profile_id', $profileId)->delete();
            DB::table('staff_access_profiles')->where('id', $profileId)->delete();
        }
        if ($this->temporaryUserIds !== []) {
            DB::table('users')->whereIn('id', $this->temporaryUserIds)->delete();
        }
    }
}
