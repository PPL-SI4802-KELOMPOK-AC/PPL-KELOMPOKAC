<?php

namespace Tests\Browser\PBI12;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use RuntimeException;

trait BuildsLoginFixture
{
    private function rebuildFixture(): array
    {
        $connection = DB::connection();
        $path = $connection->getDatabaseName();
        $directory = realpath(__DIR__.'/.runtime');

        if (
            $connection->getDriverName() !== 'sqlite'
            || ! $directory
            || realpath(dirname($path)) !== $directory
            || ! preg_match(
                '/^pbi12-dusk-[a-f0-9]+\.sqlite$/',
                basename($path)
            )
        ) {
            throw new RuntimeException(
                'PBI-12 hanya boleh menggunakan SQLite uji terisolasi.'
            );
        }

        Schema::dropIfExists('riwayat_status_pengajuan');
        $this->resetStaffAccessFixture();
        Schema::dropIfExists('pengajuan_plts');
        Schema::dropIfExists('wilayah');
        Schema::dropIfExists('users');

        $this->createUserAndRegionTables();
        $this->createSubmissionTables();

        $masyarakat = $this->createFixtureUser(
            'Masyarakat Uji',
            'masyarakat.uji@example.test',
            self::PASSWORD_MASYARAKAT,
            'masyarakat'
        );

        $pemerintah = $this->createFixtureUser(
            'Pemerintah Uji',
            'sep@mail.com',
            self::PASSWORD_PEMERINTAH,
            'pemerintah'
        );

        $this->grantRegionAccess($pemerintah);

        $admin = $this->createFixtureUser(
            'Admin Uji',
            'tom@mail.com',
            self::PASSWORD_ADMIN,
            'admin'
        );

        return compact('masyarakat', 'pemerintah', 'admin');
    }

    private function createFixtureUser(
        string $name,
        string $email,
        string $password,
        string $role
    ): User {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function createSubmissionTables(): void
    {
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket', 50)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah')->restrictOnDelete();
            $table->text('ringkasan_pengajuan');
            $table->string('status_terkini');
            $table->timestamp('status_diperbarui_pada')->nullable();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 150);
            $table->foreignId('subject_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_name', 150);
            $table->string('action', 40)->index();
            $table->json('changes');
            $table->timestamp('created_at')->index();
        });

        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')
                ->constrained('pengajuan_plts');
            $table->foreignId('diubah_oleh')->constrained('users');

            $table->enum('status_sebelumnya', [
                'diajukan',
                'diperiksa',
                'diverifikasi',
                'diproses',
                'selesai',
                'ditolak',
            ])->nullable();

            $table->enum('status_baru', [
                'diajukan',
                'diperiksa',
                'diverifikasi',
                'diproses',
                'selesai',
                'ditolak',
            ]);

            $table->string('jenis_tindakan', 50);
            $table->string('hasil_verifikasi', 50)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    private function createUserAndRegionTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('kode_referensi', 32)->nullable()->unique();
            $table->string('nama_wilayah', 150);
            $table->string('tingkat_wilayah', 50);
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
            $table->string('kondisi_listrik')->nullable();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
            $table->unsignedInteger('jumlah_warga_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
        });
    }

    private function grantRegionAccess(User $staff): void
    {
        // TC-12-02 exercises the wilayah fallback for staff without dashboard access.
        $this->grantStaffFixture($staff);
        $profile = DB::table('staff_profile_assignments')->where('user_id', $staff->id)->value('profile_id');
        DB::table('staff_profile_permissions')->where('profile_id', $profile)
            ->where('permission_code', '!=', 'wilayah.view')->delete();
    }
}
