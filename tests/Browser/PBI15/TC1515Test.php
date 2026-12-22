<?php

namespace Tests\Browser\PBI15;

use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1515Test extends PBI15TestCase
{
    public function test_tc_15_15_revoked_access_blocks_pending_draft(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)
                ->press('Simpan draf')->waitFor('@ringkasan-draf');
            $draft = DB::table('tindak_lanjut_pengajuan')->sole();
            $url = '/draf/'.$draft->id;
            $assignment = DB::table('inspection_assignments')->where('pengajuan_id', $id);
            $original = (array) $assignment->sole();
            $assignment->delete();
            $this->postFromBrowser($browser, $id, [403], ['versi' => 1], $url.'/terapkan');
            $this->postFromBrowser($browser, $id, [403], ['_method' => 'DELETE', 'versi' => 1], $url);
            DB::table('inspection_assignments')->insert($original);
            DB::table('staff_profile_permissions')->where('permission_code', StaffPermissionCatalog::FOLLOW_UP)->delete();
            $this->postFromBrowser($browser, $id, [403], ['versi' => 1], $url.'/terapkan');
            $this->postFromBrowser($browser, $id, [403], [
                '_method' => 'PUT', 'versi' => 1, 'status_awal' => 'diajukan', 'tindakan' => 'diverifikasi',
            ], $url);
        });

        $this->assertState($id, 'diajukan', 0);
        $this->assertDatabaseHas('tindak_lanjut_pengajuan', ['pengajuan_id' => $id, 'versi' => 1, 'aktif' => true]);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
