<?php

namespace Tests\Browser\PBI15;

use Laravel\Dusk\Browser;

final class TC1507Test extends PBI15TestCase
{
    public function test_tc_15_07_stale_form_preserves_new_status(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id);
            $this->postFromBrowser($browser, $id);
            $this->postFromBrowser($browser, $id, transition: ['tindakan' => 'diproses', 'status_awal' => 'diverifikasi']);
            $this->assertState($id, 'diproses', 2);
            $browser->press('Konfirmasi verifikasi')->assertSee('Status pengajuan sudah berubah.')
                ->assertSeeIn('@status-pengajuan', 'Diproses');
        });
        $this->assertState($id, 'diproses', 2);
    }
}
