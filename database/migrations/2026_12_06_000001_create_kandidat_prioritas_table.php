<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Keep the foreign key and unique indexes in the same TiDB DDL statement.
            DB::statement(<<<'SQL'
                CREATE TABLE `kandidat_prioritas` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `wilayah_id` BIGINT UNSIGNED NULL,
                    `posisi` BIGINT NOT NULL,
                    `catatan_pertimbangan` TEXT NULL,
                    `nama_wilayah_snapshot` VARCHAR(150) NOT NULL,
                    `kode_referensi_snapshot` VARCHAR(32) NULL,
                    `created_at` TIMESTAMP NULL DEFAULT NULL,
                    `updated_at` TIMESTAMP NULL DEFAULT NULL,
                    UNIQUE KEY `kandidat_prioritas_wilayah_id_unique` (`wilayah_id`),
                    UNIQUE KEY `kandidat_prioritas_posisi_unique` (`posisi`),
                    CONSTRAINT `kandidat_prioritas_wilayah_id_foreign`
                        FOREIGN KEY (`wilayah_id`) REFERENCES `wilayah` (`id`) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                SQL);

            return;
        }

        Schema::create('kandidat_prioritas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wilayah_id')->nullable()->constrained('wilayah')->nullOnDelete();
            $table->bigInteger('posisi');
            $table->text('catatan_pertimbangan')->nullable();
            $table->string('nama_wilayah_snapshot', 150);
            $table->string('kode_referensi_snapshot', 32)->nullable();
            $table->timestamps();
            $table->unique('wilayah_id');
            $table->unique('posisi');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kandidat_prioritas');
    }
};
