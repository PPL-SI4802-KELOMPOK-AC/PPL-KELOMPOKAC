<?php

use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['laporan.view', 'laporan.create', 'laporan.update', 'laporan.delete'] as $code) {
            $item = StaffPermissionCatalog::ITEMS[$code];
            DB::table('staff_permissions')->updateOrInsert(
                ['code' => $code],
                ['module' => $item['module'], 'label' => $item['label']],
            );
        }
    }

    public function down(): void
    {
        // Keep catalog entries on rollback because access profiles may reference them.
    }
};
