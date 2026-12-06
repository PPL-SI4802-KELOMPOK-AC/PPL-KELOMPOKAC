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
        if (! Schema::hasTable('inspection_assignments')) {
            Schema::create('inspection_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts')->cascadeOnDelete();
                $table->foreignId('staff_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
                $table->text('initial_note')->nullable();
                $table->timestamp('assigned_at');
                $table->timestamps();
            });
        }

        DB::table('staff_permissions')->updateOrInsert(['code' => 'antrean.view'], [
            'module' => 'Antrean pemeriksaan', 'label' => 'Melihat antrean dan detail pengajuan',
        ]);
        DB::table('staff_permissions')->updateOrInsert(['code' => 'antrean.assign'], [
            'module' => 'Antrean pemeriksaan', 'label' => 'Menugaskan petugas pemeriksaan',
        ]);

        // The built-in Government profile is the installation's default operating profile.
        $profile = DB::table('staff_access_profiles')->where('name_key', StaffPermissionCatalog::key('Petugas Pemerintah'))->first();
        if ($profile) {
            foreach (['antrean.view', 'antrean.assign'] as $code) {
                DB::table('staff_profile_permissions')->updateOrInsert(['profile_id' => $profile->id, 'permission_code' => $code]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inspection_assignments') && DB::table('inspection_assignments')->exists()) {
            throw new RuntimeException('Penugasan pemeriksaan sudah digunakan; gunakan migrasi aditif untuk mempertahankan data.');
        }
        Schema::dropIfExists('inspection_assignments');
        DB::table('staff_profile_permissions')->whereIn('permission_code', ['antrean.view', 'antrean.assign'])->delete();
        DB::table('staff_permissions')->whereIn('code', ['antrean.view', 'antrean.assign'])->delete();
    }
};
