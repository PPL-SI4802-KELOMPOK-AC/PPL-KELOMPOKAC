<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0101Test */
class TC0101Test extends PBI01TestCase
{
    /** TC-17-01 | Normal: tambah desa dengan koordinat dan KK yang valid. */
    public function test_tc_17_01_tambah_wilayah(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->click('[data-save]')->waitForText('Wilayah berhasil ditambahkan.')
                ->waitForTextIn('[data-rows]', 'Desa Harapan Uji')->pause($this->stepPause());
            $this->assertDatabaseHas('wilayah', ['nama_wilayah' => 'Desa Harapan Uji',
                'jumlah_kk_terdampak' => 25, 'created_by' => $this->fixture['petugas']->id]);
            $browser->refresh()->waitForTextIn('[data-rows]', 'Desa Harapan Uji');
            $this->capture($browser, 'TC-17-01-tambah-berhasil');
        });
    }
}
