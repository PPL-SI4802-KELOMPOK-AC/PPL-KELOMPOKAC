<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artikel', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->text('ringkasan')->nullable();
            $table->longText('isi');
            $table->string('slug')->unique();
            $table->foreignId('penulis_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['draft', 'terbit'])->default('draft');
            $table->timestamp('waktu_terbit')->nullable();
            $table->timestamp('waktu_terbit_pertama')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artikel');
    }
};
