<?php

use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('verification_results')) {
            Schema::create('verification_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts')->cascadeOnDelete();
                $table->string('outcome', 30)->nullable();
                $table->text('reason')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_final')->default(false)->index();
                $table->foreignId('saved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('saved_at')->nullable();
                $table->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('finalized_at')->nullable();
                $table->timestamps();
            });
        }

        foreach (['verifikasi.view', 'verifikasi.manage'] as $code) {
            $label = $code === 'verifikasi.view' ? 'Melihat pekerjaan verifikasi yang ditugaskan' : 'Menyimpan dan memfinalkan hasil verifikasi';
            DB::table('staff_permissions')->updateOrInsert(['code' => $code], ['module' => 'Hasil verifikasi', 'label' => $label]);
        }

        $profile = DB::table('staff_access_profiles')->where('name_key', StaffPermissionCatalog::key('Petugas Pemerintah'))->first();
        if ($profile) {
            foreach (['verifikasi.view', 'verifikasi.manage'] as $code) {
                DB::table('staff_profile_permissions')->updateOrInsert(['profile_id' => $profile->id, 'permission_code' => $code]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('verification_results') && DB::table('verification_results')->exists()) {
            throw new RuntimeException('Hasil verifikasi sudah digunakan; gunakan migrasi aditif untuk mempertahankan data.');
        }
        Schema::dropIfExists('verification_results');
        DB::table('staff_profile_permissions')->whereIn('permission_code', ['verifikasi.view', 'verifikasi.manage'])->delete();
        DB::table('staff_permissions')->whereIn('code', ['verifikasi.view', 'verifikasi.manage'])->delete();
    }
};
