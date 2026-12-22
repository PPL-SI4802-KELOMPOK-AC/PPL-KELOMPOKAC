<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;

final class TC1517Test extends PBI15TestCase
{
    public function test_tc_15_17_pending_migration_keeps_follow_up_read_only(): void
    {
        $id = $this->submission(self::CONTINUE);
        Schema::drop('tindak_lanjut_pengajuan');
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(rtrim(self::PAGE, '/'))
                ->assertSee('Daftar hanya bisa dibaca')->clickLink('PLTS-UJI-1')
                ->waitForText('Penyimpanan draf belum tersedia.')->assertMissing('@form-tindak-lanjut')
                ->assertSeeIn('@status-pengajuan', 'Diajukan');
            $this->postFromBrowser($browser, $id, [503]);
        });
        $this->assertState($id, 'diajukan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }
}
