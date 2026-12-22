<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1510Test extends PBI15TestCase
{
    /** TC-15-10 · Rollback jika riwayat gagal ditulis */
    public function test_tc_15_10_rollback_jika_riwayat_gagal_ditulis(): void
    {
        $id = $this->submission(self::CONTINUE);

        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->press('Simpan draf')
                ->waitFor('@ringkasan-draf');
            $draft = (array) DB::table('tindak_lanjut_pengajuan')->sole();
            $this->assertState($id, 'diajukan', 0);
            $this->assertNull($draft['diterapkan_pada']);

            DB::unprepared("CREATE TRIGGER fail_history BEFORE INSERT ON riwayat_status_pengajuan BEGIN SELECT RAISE(ABORT, 'uji rollback'); END");
            try {
                $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                    ->waitForText('Perubahan gagal disimpan. Draf tetap tersedia.')
                    ->assertDontSee('uji rollback')->assertSeeIn('@status-pengajuan', 'Diajukan')
                    ->assertPresent('@ringkasan-draf');
            } finally {
                DB::unprepared('DROP TRIGGER fail_history');
            }

            $this->assertDatabaseHas('tindak_lanjut_pengajuan', $draft);
        });

        $this->assertState($id, 'diajukan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
