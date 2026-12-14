<?php

namespace Tests\Browser\PBI09;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC0909_PerbaikiDraftDanKirimUlangTest extends DuskTestCase
{
    use PBI09DuskSupport;

    public function test_draft_diperbaiki_lalu_berhasil_dikirim(): void
    {
        $this->assertDraftSubmitted(['photos' => 1, 'latitude' => -7.5812], function (Browser $browser) {
            $browser
                ->waitForText('Data lokasi belum lengkap.')
                ->pause($this->demoPauseDuration())
                ->assertPathIs('/pengajuan/lokasi')->assertSee('Data lokasi belum lengkap.')
                ->type('#longitude', '107.6984')->click('button[name="action"][value="save"]')
                ->waitForText('Draft lokasi berhasil disimpan.')
                ->pause($this->demoPauseDuration())
                ->visit($this->appUrl('/pengajuan/lokasi/ringkasan'))
                ->pause($this->demoPauseDuration())
                ->assertPathIs('/pengajuan/lokasi/ringkasan');
        });
    }
}
