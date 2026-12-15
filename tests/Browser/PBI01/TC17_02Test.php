<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

final class TC17_02Test extends PBI01TestCase
{
    /** TC-17-02 | Normal: edit KK Mekarjaya; riwayat masyarakat tetap utuh. */
    public function test_tc_17_02_edit_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Edit Mekarjaya"]');
            $browser->waitUntil('document.querySelector("#nama_wilayah").value === "Mekarjaya" && !document.querySelector("#jumlah_kk_terdampak").disabled');
            $browser->pause($this->stepPause());
            $browser->typeSlowly('jumlah_kk_terdampak', '42', $this->typingPause())->pause($this->stepPause());
            $browser->click('[data-save]');
            $browser->waitForText('Perubahan wilayah berhasil disimpan.');
            $browser->waitForTextIn($this->row('mekarjaya'), '42');
            $browser->pause($this->stepPause());
            $browser->refresh()->waitForTextIn($this->row('mekarjaya'), '42');
            $this->capture($browser, 'TC-17-02-edit-kk-berhasil');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['mekarjaya']->id, 'jumlah_kk_terdampak' => 42,
            'created_by' => $this->fixture['petugas']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
