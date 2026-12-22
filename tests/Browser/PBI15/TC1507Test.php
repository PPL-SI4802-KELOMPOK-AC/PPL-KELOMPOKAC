<?php

namespace Tests\Browser\PBI15;

use App\Models\PengajuanPlts;
use Laravel\Dusk\Browser;

final class TC1507Test extends PBI15TestCase
{
    public function test_tc_15_07_stale_form_preserves_new_status(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $browser->press('Simpan draf')->waitFor('@ringkasan-draf');
            $ticket = PengajuanPlts::findOrFail($id);
            $ticket->recordFollowUp('diverifikasi', $this->fixture['staff']->id, null);
            $ticket->recordFollowUp('diproses', $this->fixture['staff']->id, null);
            $browser->press('Terapkan perubahan')->waitForDialog()->acceptDialog()
                ->waitForText('Status pengajuan sudah berubah.')
                ->assertSeeIn('@status-pengajuan', 'Diproses');
        });
        $this->assertState($id, 'diproses', 2);
    }
}
