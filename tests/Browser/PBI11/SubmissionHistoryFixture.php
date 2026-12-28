<?php

namespace Tests\Browser\PBI11;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait SubmissionHistoryFixture
{
    private function createSubmissionTables(): void
    {
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket', 50)->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('wilayah_id')->nullable();
            $table->string('ringkasan_pengajuan');

            $table->enum('status_terkini', [
                'draft',
                'diajukan',
                'diperiksa',
                'diverifikasi',
                'diproses',
                'selesai',
                'ditolak',
            ]);

            $table->timestamp('status_diperbarui_pada')->useCurrent();
        });

        Schema::create('lokasi_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')
                ->unique()
                ->constrained('pengajuan_plts');
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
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

    private function seedLocations(int $pengajuan, int $pengajuanLain): void
    {
        DB::table('lokasi_pengajuan')->insert([
            [
                'pengajuan_id' => $pengajuan,
                'alamat_deskriptif' => 'Desa Uji, Kabupaten Bandung',
                'latitude' => -6.9175,
                'longitude' => 107.6191,
            ],
            [
                'pengajuan_id' => $pengajuanLain,
                'alamat_deskriptif' => 'Desa Lain, Kabupaten Bandung',
                'latitude' => -6.9200,
                'longitude' => 107.6200,
            ],
        ]);
    }

    private function seedHistory(array $submissions, array $owners): void
    {
        [$pengajuan, $pengajuanLain] = $submissions;
        [$owner, $other] = $owners;
        DB::table('riwayat_status_pengajuan')->insert([
            [
                'pengajuan_id' => $pengajuan,
                'diubah_oleh' => $owner->id,
                'status_sebelumnya' => null,
                'status_baru' => 'diajukan',
                'jenis_tindakan' => 'pengajuan_baru',
                'hasil_verifikasi' => null,
                'catatan' => 'Pengajuan berhasil dikirim.',
                'created_at' => '2026-11-15 08:00:00',
            ],
            [
                'pengajuan_id' => $pengajuan,
                'diubah_oleh' => $owner->id,
                'status_sebelumnya' => 'diajukan',
                'status_baru' => 'diperiksa',
                'jenis_tindakan' => 'perubahan_status',
                'hasil_verifikasi' => null,
                'catatan' => 'Pengajuan sedang diperiksa.',
                'created_at' => '2026-11-17 09:00:00',
            ],
            [
                'pengajuan_id' => $pengajuanLain,
                'diubah_oleh' => $other->id,
                'status_sebelumnya' => null,
                'status_baru' => 'diajukan',
                'jenis_tindakan' => 'pengajuan_baru',
                'hasil_verifikasi' => null,
                'catatan' => 'Pengajuan berhasil dikirim.',
                'created_at' => '2026-11-17 08:00:00',
            ],
        ]);
    }

    private function createFixtureUser(string $name, string $email): User
    {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD,
        ]);

        $user->role = 'masyarakat';
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function createDetailTables(): void
    {
        Schema::create('bukti_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->string('path_file');
            $table->string('nama_file_asli');
            $table->string('mime_type');
            $table->unsignedBigInteger('ukuran_byte');
            $table->text('keterangan')->nullable();
        });

        Schema::create('verification_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts');
            $table->string('outcome', 30)->nullable();
            $table->text('reason')->nullable();
            $table->boolean('is_final')->default(false);
            $table->timestamp('finalized_at')->nullable();
        });
    }
}
