<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1514Test extends PBI15TestCase
{
    public function test_tc_15_14_history_failure_preserves_draft_and_allows_retry(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->press('Simpan draf')
                ->waitFor('@ringkasan-draf');
            $draft = DB::table('tindak_lanjut_pengajuan')->sole();
            DB::unprepared("CREATE TRIGGER fail_history BEFORE INSERT ON riwayat_status_pengajuan BEGIN SELECT RAISE(ABORT, 'uji rollback'); END");
            try {
                $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                    ->waitForText('Perubahan gagal disimpan. Draf tetap tersedia.')
                    ->assertSeeIn('@status-pengajuan', 'Diajukan')->assertPresent('@ringkasan-draf');
                $this->assertState($id, 'diajukan', 0);
                $this->assertDatabaseCount('notifikasi', 0);
                $this->assertDatabaseHas('tindak_lanjut_pengajuan', [
                    'id' => $draft->id, 'diterapkan_pada' => null, 'riwayat_status_id' => null,
                ]);
            } finally {
                DB::unprepared('DROP TRIGGER fail_history');
            }
            $browser->refresh()->assertPresent('@ringkasan-draf')->press('Terapkan perubahan')
                ->waitForDialog()->acceptDialog()->waitForTextIn('@status-pengajuan', 'Diverifikasi');
        });
        $this->assertState($id, 'diverifikasi', 1);
        $this->assertDatabaseCount('notifikasi', 1);
    }
}
