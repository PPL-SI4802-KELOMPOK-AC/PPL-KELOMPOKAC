<?php

namespace Tests\Browser\SitiSupport;

use App\Models\User;
use App\Services\StaffPermissionCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait UsesTeamFixtures
{
    protected string $runId;

    protected array $fixturePasswords = [];

    private string $journal;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));
        TeamDatabase::protect($app);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function beginRun(string $directory): void
    {
        $this->runId = bin2hex(random_bytes(8));
        $this->journal = $directory.'/siti-'.$this->runId.'.jsonl';
        $handle = fopen($this->journal, 'x');
        if (! $handle) {
            throw new RuntimeException('Gagal menyiapkan catatan ID fixture.');
        }
        fclose($handle);
        chmod($this->journal, 0600);
        if (isset($this->app)) {
            $this->app->instance('siti.journal', $this->journal);
        }
    }

    protected function fixtureUser(string $name, string $role): User
    {
        $email = strtolower(str_replace(' ', '-', $name)).'-'.$this->runId.'@example.test';
        $this->fixturePasswords[$email] = bin2hex(random_bytes(20));
        $user = User::query()->forceCreate([
            'name' => $name, 'email' => $email, 'password' => $this->fixturePasswords[$email],
            'is_active' => true, 'role' => $role,
        ]);
        $this->remember('users', $user->id, ['email' => $email]);

        return $user;
    }

    protected function grantRegionOnly(User $staff): void
    {
        $name = 'Siti '.$this->runId;
        $key = StaffPermissionCatalog::key($name);
        $profile = DB::table('staff_access_profiles')->insertGetId([
            'name' => $name, 'name_key' => $key, 'is_active' => true, 'ever_assigned' => true,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->remember('staff_access_profiles', $profile, ['name_key' => $key]);
        $permission = ['profile_id' => $profile, 'permission_code' => 'wilayah.view'];
        $assignment = ['profile_id' => $profile, 'user_id' => $staff->id];
        $this->insertOwned('staff_profile_permissions', $permission, $permission);
        $this->insertOwned('staff_profile_assignments', $assignment + ['assigned_at' => now()], $assignment);
    }

    private function insertOwned(string $table, array $values, array $owner): int
    {
        $insert = function () use ($table, $values, $owner) {
            $id = DB::table($table)->insertGetId($values);
            $this->remember($table, $id, $owner);

            return $id;
        };

        return DB::transactionLevel() ? $insert() : DB::transaction($insert);
    }

    private function remember(string $table, int $id, array $owner): void
    {
        TeamDatabase::record($this->journal, $table, $id, $owner);
    }

    // Incoming foreign keys from the team's TiDB metadata, 2026-12-29.
    // Owned children have already been removed in CLEANUP_ORDER.
    private function checkDependents(string $table, int $id): void
    {
        $references = match ($table) {
            'kategori_edukasi' => [
                'artikel' => ['kategori_id'],
            ],
            'pengajuan_plts' => [
                'bukti_pengajuan' => ['pengajuan_id'],
                'inspection_assignments' => ['pengajuan_id'],
                'lokasi_pengajuan' => ['pengajuan_id'],
                'notifikasi' => ['pengajuan_id'],
                'penginputan_plts' => ['pengajuan_id'],
                'progres_elektrifikasi' => ['pengajuan_id'],
                'riwayat_status_pengajuan' => ['pengajuan_id'],
                'tindak_lanjut_pengajuan' => ['pengajuan_id'],
                'verification_results' => ['pengajuan_id'],
            ],
            'riwayat_status_pengajuan' => [
                'notifikasi' => ['riwayat_status_id'],
                'tindak_lanjut_pengajuan' => ['riwayat_status_id'],
            ],
            'staff_access_profiles' => [
                'staff_profile_assignments' => ['profile_id'],
                'staff_profile_permissions' => ['profile_id'],
            ],
            'users' => [
                'admin_activity_logs' => ['actor_id', 'subject_id'],
                'artikel' => ['penulis_id'],
                'artikel_edukasi' => ['author_id'],
                'government_dashboard_views' => ['user_id'],
                'inspection_assignments' => ['assigned_by', 'staff_id'],
                'laporan_elektrifikasi' => ['user_id'],
                'notifikasi' => ['user_id'],
                'pengajuan_plts' => ['user_id'],
                'progres_elektrifikasi' => ['dicatat_oleh', 'finalized_by'],
                'riwayat_status_pengajuan' => ['diubah_oleh'],
                'staff_profile_assignments' => ['assigned_by', 'user_id'],
                'tindak_lanjut_pengajuan' => ['dibuat_oleh_id', 'diterapkan_oleh_id'],
                'verification_results' => ['finalized_by', 'saved_by'],
                'wilayah' => ['created_by'],
            ],
            default => [],
        };

        foreach ($references as $child => $columns) {
            $dependent = DB::table($child)->selectRaw('1')->whereAny($columns, '=', $id);
            if ($dependent->lockForUpdate()->first() !== null) {
                throw new RuntimeException("Relasi ke $child belum dibersihkan. Jurnal dipertahankan.");
            }
        }
    }

    // Keep the ID journal on failure for manual reconciliation. Never sweep by prefix.
    private function cleanFixtures(): void
    {
        if (! isset($this->journal)) {
            return;
        }
        $records = TeamDatabase::records($this->journal);
        DB::transaction(function () use ($records) {
            // An application process may have stopped between INSERT and the created event.
            if (isset($records['users']) && DB::table('kategori_edukasi')->where('nama', 'like', '% '.$this->runId)
                ->whereNotIn('id', array_keys($records['kategori_edukasi'] ?? []))->exists()) {
                throw new RuntimeException('Kategori belum tercatat. Periksa jurnal sebelum melanjutkan.');
            }
            foreach (TeamDatabase::CLEANUP_ORDER as $table) {
                foreach ($records[$table] ?? [] as $id => $owner) {
                    $row = DB::table($table)->where('id', $id);
                    if (! (clone $row)->lockForUpdate()->first(['id'])) {
                        continue; // Already removed by a successful UI action.
                    }
                    $this->checkDependents($table, $id);
                    if ($table === 'kategori_edukasi') {
                        // TC1704 renames the same ID. Both names must belong to this run.
                        $name = (clone $row)->value('nama');
                        if (! str_contains($owner['nama'], $this->runId) || ! str_contains($name, $this->runId)) {
                            throw new RuntimeException('Kategori bukan milik pengujian ini.');
                        }
                        $owner = ['nama' => $name];
                    }
                    if ($table === 'artikel' && ! isset($records['users'][$owner['penulis_id']])) {
                        throw new RuntimeException('Penulis artikel bukan akun fixture.');
                    }
                    foreach ($owner as $column => $value) {
                        $row->where($column, $value);
                    }
                    if ($row->delete() !== 1) {
                        throw new RuntimeException('Kepemilikan fixture berubah. Cleanup dihentikan.');
                    }
                }
            }
        });
        if (! unlink($this->journal)) {
            throw new RuntimeException('Jurnal tidak dapat ditutup.');
        }
        unset($this->journal);
    }
}
