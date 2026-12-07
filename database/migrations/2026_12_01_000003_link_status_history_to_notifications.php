<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifikasi', function (Blueprint $table) {
            $table->foreignId('riwayat_status_id')->nullable();
            $table->timestamp('dihapus_pada')->nullable();
            $table->unique('riwayat_status_id', 'uq_notifikasi_riwayat');
            $table->foreign('riwayat_status_id', 'fk_notifikasi_riwayat_status')
                ->references('id')->on('riwayat_status_pengajuan')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notifikasi', function (Blueprint $table) {
            $table->dropForeign('fk_notifikasi_riwayat_status');
            $table->dropUnique('uq_notifikasi_riwayat');
        });
        Schema::table('notifikasi', function (Blueprint $table) {
            $table->dropColumn(['riwayat_status_id', 'dihapus_pada']);
        });
    }
};
