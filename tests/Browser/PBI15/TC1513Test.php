<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1513Test extends PBI15TestCase
{
    public function test_tc_15_13_stale_revision_and_wrong_ticket_cannot_apply(): void
    {
        $id = $this->submission(self::CONTINUE);
        $second = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id, $second) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->press('Simpan draf')
                ->waitForLink('Ubah draf')->clickLink('Ubah draf')->waitFor('#alasan')
                ->type('alasan', 'Versi kedua')->press('Simpan perubahan')->waitForText('Versi kedua');
            $url = '/draf/'.DB::table('tindak_lanjut_pengajuan')->sole()->id.'/terapkan';
            $this->postFromBrowser($browser, $id, [422], ['versi' => 1], $url);
            $this->postFromBrowser($browser, $second, [404], ['versi' => 2], $url);
            DB::table('verification_results')->where('pengajuan_id', $id)->update(['is_final' => false]);
            $this->postFromBrowser($browser, $id, [422], ['versi' => 2], $url);
            $browser->refresh()->assertMissing('@terapkan-draf')->assertSee('Hapus draf');
        });
        $this->assertState($id, 'diajukan', 0);
        $this->assertState($second, 'diajukan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
