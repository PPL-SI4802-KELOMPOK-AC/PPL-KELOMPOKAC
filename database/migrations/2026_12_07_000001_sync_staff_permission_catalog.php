<?php

use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'progres.view',
            'progres.create',
            'progres.update',
            'progres.delete',
            'progres.finalize',
            'progres.correct',
        ] as $code) {
            $item = StaffPermissionCatalog::ITEMS[$code];
            DB::table('staff_permissions')->updateOrInsert(
                ['code' => $code],
                ['module' => $item['module'], 'label' => $item['label']],
            );
        }
    }

    public function down(): void
    {
        // Keep catalog entries on rollback: profiles may already reference them.
    }
};
