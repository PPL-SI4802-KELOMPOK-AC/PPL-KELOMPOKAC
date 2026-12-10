<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_elektrifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('judul', 150);
            $table->string('kabupaten', 4)->nullable();
            $table->string('status_filter', 32)->nullable();
            $table->date('periode_awal');
            $table->date('periode_akhir');
            $table->timestamps();
            $table->index(['user_id', 'updated_at'], 'laporan_elektrifikasi_owner_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_elektrifikasi');
    }
};
