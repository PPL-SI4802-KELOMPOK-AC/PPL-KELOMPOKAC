<?php

namespace Tests\Browser\PBI21;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

trait ProgressFixture
{
    private function createProgressTable(): void
    {
        Schema::create('progres_elektrifikasi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wilayah_id');
            $table->unsignedBigInteger('pengajuan_id')->nullable();
            $table->unsignedBigInteger('dicatat_oleh');
            $table->string('tahap_progres', 50)->nullable();
            $table->text('catatan_progres')->nullable();
            $table->date('tanggal_progres')->nullable();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('capaian_kk')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedBigInteger('dikoreksi_dari_id')->nullable();
            $table->text('alasan_koreksi')->nullable();
        });
    }

    private function createAccessTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi')->nullable()->unique();
            $table->string('nama_wilayah');
            $table->string('tingkat_wilayah');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
            $table->unsignedInteger('jumlah_warga_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wilayah_id')->nullable();
            $table->string('status_terkini');
            $table->timestamp('status_diperbarui_pada');
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->string('status_baru');
            $table->string('jenis_tindakan');
            $table->timestamp('created_at');
        });
    }

    private function buildPBI21AccessFixture(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Fixture SQLite PBI-21 hanya boleh menulis ke database uji sementara.');
        }

        $this->resetStaffAccessFixture();
        foreach (['progres_elektrifikasi', 'riwayat_status_pengajuan', 'pengajuan_plts', 'wilayah', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createAccessTables();

        $users = [];
        foreach ([
            'admin' => ['Admin Uji PBI-21', 'admin', true],
            'staff' => ['Petugas Uji PBI-21', 'pemerintah', true],
            'society' => ['Masyarakat Uji PBI-21', 'masyarakat', true],
            'inactive' => ['Petugas Nonaktif Uji PBI-21', 'pemerintah', false],
        ] as $key => [$name, $role, $active]) {
            $user = new User(['name' => $name, 'email' => $key.'@pbi21.example.test', 'password' => 'password-khusus-uji']);
            $user->role = $role;
            $user->is_active = $active;
            $user->save();
            $users[$key] = $user;
        }
        (require database_path('migrations/2026_11_07_000002_create_admin_activity_logs_table.php'))->up();
        (require database_path('migrations/2026_11_27_000001_create_staff_access_profiles.php'))->up();
        $region = DB::table('wilayah')->insertGetId([
            'nama_wilayah' => 'Mekarjaya', 'tingkat_wilayah' => 'desa_kelurahan',
            'alamat_deskriptif' => 'Mekarjaya, Kabupaten Bandung, Jawa Barat',
            'latitude' => -6.9175, 'longitude' => 107.6191, 'jumlah_kk_terdampak' => 25,
        ]);

        return $users + ['region' => $region];
    }

    protected function createGovernmentUser(string $email): User
    {
        if ($this->liveTiDB) {
            return $this->createTemporaryGovernmentUser('Petugas Uji Kedua', $this->pbi21Profile);
        }
        $user = new User(['name' => 'Petugas Uji Kedua', 'email' => $email, 'password' => 'password-khusus-uji']);
        $user->role = 'pemerintah';
        $user->is_active = true;
        $user->save();
        $this->grantStaffFixture($user);
        $this->assignPbi21Profile($user);

        return $user;
    }

    protected function assignPbi21Profile(User $user): void
    {
        DB::table('staff_profile_assignments')->updateOrInsert(['user_id' => $user->id], [
            'profile_id' => $this->pbi21Profile->id, 'assigned_by' => null, 'assigned_at' => now(),
        ]);
    }

    protected function submissionForRegion(int $regionId, string $localTicket): int
    {
        if ($this->liveTiDB) {
            $submissionId = $regionId === $this->regionA ? $this->submissionA : $this->submissionB;
            if ($submissionId === null || $submissionId < 1) {
                throw new RuntimeException('Pengajuan uji acak tidak tersedia untuk wilayah yang dipilih.');
            }

            return $submissionId;
        }

        return (int) DB::table('pengajuan_plts')->insertGetId([
            'wilayah_id' => $regionId, 'status_terkini' => 'diajukan', 'status_diperbarui_pada' => now(), 'nomor_tiket' => $localTicket,
        ]);
    }
}
