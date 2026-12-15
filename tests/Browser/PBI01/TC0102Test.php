<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0102Test */
class TC0102Test extends PBI01TestCase
{
    /** TC-17-02 | Normal: edit KK Mekarjaya; riwayat masyarakat tetap utuh. */
    public function test_tc_17_02_edit_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Edit Mekarjaya"]')
                ->waitUntil('document.querySelector("#nama_wilayah").value === "Mekarjaya" && !document.querySelector("#jumlah_kk_terdampak").disabled')
                ->pause($this->stepPause())
                ->typeSlowly('jumlah_kk_terdampak', '42', $this->typingPause())->pause($this->stepPause())
                ->click('[data-save]')
                ->waitForText('Perubahan wilayah berhasil disimpan.')
                ->waitForTextIn($this->row('mekarjaya'), '42')->pause($this->stepPause());
            $browser->refresh()->waitForTextIn($this->row('mekarjaya'), '42');
            $this->capture($browser, 'TC-17-02-edit-kk-berhasil');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['mekarjaya']->id, 'jumlah_kk_terdampak' => 42,
            'created_by' => $this->fixture['petugas']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
