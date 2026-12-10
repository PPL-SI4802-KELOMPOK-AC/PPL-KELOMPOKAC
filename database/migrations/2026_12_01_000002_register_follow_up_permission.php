<?php

use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('staff_permissions')->updateOrInsert(
            ['code' => StaffPermissionCatalog::FOLLOW_UP],
            ['module' => 'Tindak lanjut', 'label' => 'Menindaklanjuti pengajuan yang ditugaskan'],
        );
    }

    public function down(): void
    {
        DB::table('staff_profile_permissions')->where('permission_code', StaffPermissionCatalog::FOLLOW_UP)->delete();
        DB::table('staff_permissions')->where('code', StaffPermissionCatalog::FOLLOW_UP)->delete();
    }
};
