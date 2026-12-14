<?php

namespace Tests\Browser\PBI20;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class CandidateSchema
{
    public static function createUserAndRegionTables(bool $withLocation): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role');
            $table->boolean('is_active');
        });
        Schema::create('wilayah', function (Blueprint $table) use ($withLocation) {
            $table->id();
            $table->string('nama_wilayah', 150);
            $table->string('kode_referensi', 32)->nullable()->unique();
            if ($withLocation) {
                $table->string('tingkat_wilayah', 50)->default('desa_kelurahan');
                $table->text('alamat_deskriptif')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 11, 7)->nullable();
            }
            $table->string('kondisi_listrik')->nullable();
            $table->unsignedInteger('jumlah_kk_terdampak')->nullable();
            $table->unsignedInteger('jumlah_warga_terdampak')->nullable();
            $table->string('sumber_data')->nullable();
            $table->date('data_per_tanggal')->nullable();
        });
    }
}
