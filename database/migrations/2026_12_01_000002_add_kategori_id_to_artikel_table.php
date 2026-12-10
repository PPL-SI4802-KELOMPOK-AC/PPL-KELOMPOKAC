<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artikel', function (Blueprint $table) {
            $table->foreignId('kategori_id')
                ->nullable()
                ->constrained('kategori_edukasi', 'id')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('artikel', function (Blueprint $table) {
            $table->dropForeign(['kategori_id']);
        });

        Schema::table('artikel', function (Blueprint $table) {
            $table->dropColumn('kategori_id');
        });
    }
};
