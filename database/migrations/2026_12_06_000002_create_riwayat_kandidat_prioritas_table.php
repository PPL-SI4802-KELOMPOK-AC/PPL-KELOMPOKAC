<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historical IDs are retained even when the candidate or actor is deleted.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                CREATE TABLE `riwayat_kandidat_prioritas` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `kandidat_id` BIGINT UNSIGNED NOT NULL,
                    `user_id` BIGINT UNSIGNED NOT NULL,
                    `jenis_aktivitas` VARCHAR(50) NOT NULL,
                    `waktu_aktivitas` TIMESTAMP NOT NULL,
                    `data_sebelum` JSON NULL,
                    `data_sesudah` JSON NULL,
                    KEY `riwayat_kandidat_prioritas_kandidat_waktu_index` (`kandidat_id`, `waktu_aktivitas`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                SQL);

            return;
        }

        Schema::create('riwayat_kandidat_prioritas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kandidat_id');
            $table->unsignedBigInteger('user_id');
            $table->string('jenis_aktivitas', 50);
            $table->timestamp('waktu_aktivitas');
            $table->json('data_sebelum')->nullable();
            $table->json('data_sesudah')->nullable();
            $table->index(
                ['kandidat_id', 'waktu_aktivitas'],
                'riwayat_kandidat_prioritas_kandidat_waktu_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_kandidat_prioritas');
    }
};
