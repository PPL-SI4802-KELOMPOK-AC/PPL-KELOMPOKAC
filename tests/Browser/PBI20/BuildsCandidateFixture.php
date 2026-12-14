<?php

namespace Tests\Browser\PBI20;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;

trait BuildsCandidateFixture
{
    private function createSubmissionTables(): void
    {
        Schema::create('pengajuan_plts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah');
            $table->string('status_terkini')->nullable();
            $table->timestamp('status_diperbarui_pada')->nullable();
            $table->string('nomor_tiket')->nullable();
        });
        Schema::create('bukti_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->string('path_file');
            $table->string('mime_type');
            $table->text('keterangan')->nullable();
        });
        Schema::create('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users');
            $table->string('jenis_tindakan');
            $table->string('status_sebelumnya')->nullable();
            $table->string('status_baru');
            $table->string('hasil_verifikasi')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at');
        });
    }

    protected function user(string $role = 'pemerintah', bool $active = true): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Petugas uji', 'role' => $role, 'is_active' => $active]);

        return User::findOrFail($id);
    }

    protected function region(string $code): int
    {
        return DB::table('wilayah')->insertGetId(['nama_wilayah' => 'Desa '.$code, 'kode_referensi' => $code]);
    }

    protected function candidate(string $code): int
    {
        return $this->postJson(self::URL, ['wilayah_id' => $this->region($code)])->assertCreated()->json('id');
    }

    private function actingOfficer(): User
    {
        $actor = $this->user();
        $this->actingAs($actor);

        return $actor;
    }
}
