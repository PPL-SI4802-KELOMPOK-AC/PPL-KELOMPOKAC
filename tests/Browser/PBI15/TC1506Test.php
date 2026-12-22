<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1506Test extends PBI15TestCase
{
    public function test_tc_15_06_duplicate_submission_creates_one_history_entry(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $browser->press('Simpan draf')->waitFor('@ringkasan-draf');
            $draft = DB::table('tindak_lanjut_pengajuan')->sole();
            $this->postFromBrowser($browser, $id, [200, 200], ['versi' => 1], "/draf/{$draft->id}/terapkan");
            $this->assertDatabaseCount('notifikasi', 1);
            $browser->refresh()->assertSeeIn('@status-pengajuan', 'Diverifikasi')
                ->assertScript('document.querySelectorAll(\'[dusk="entri-tindak-lanjut"]\').length', 1);
        });
        $this->assertState($id, 'diverifikasi', 1);
    }
}
