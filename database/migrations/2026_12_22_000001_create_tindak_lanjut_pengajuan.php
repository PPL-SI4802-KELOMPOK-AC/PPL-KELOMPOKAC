<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tindak_lanjut_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts')->restrictOnDelete();
            $table->foreignId('hasil_verifikasi_id')->constrained('verification_results')->restrictOnDelete();
            $table->string('status_asal', 30);
            $table->string('status_tujuan', 30);
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('diterapkan_oleh_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('diterapkan_pada')->nullable();
            $table->foreignId('riwayat_status_id')->nullable()->unique()->constrained('riwayat_status_pengajuan')->restrictOnDelete();
            $table->unsignedInteger('versi')->default(1);
            // NULL setelah diterapkan agar banyak tindakan selesai bisa merujuk tiket yang sama.
            $table->boolean('aktif')->nullable()->default(true);
            $table->unique(['pengajuan_id', 'aktif'], 'uq_tindak_lanjut_aktif');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('tindak_lanjut_pengajuan')->exists()) {
            throw new RuntimeException('Masih ada draf atau riwayat penerapan tindak lanjut.');
        }

        Schema::dropIfExists('tindak_lanjut_pengajuan');
    }
};
