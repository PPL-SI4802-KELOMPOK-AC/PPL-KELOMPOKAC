<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0104Test */
class TC0104Test extends PBI01TestCase
{
    /** TC-17-04 | Pengecualian: nama desa/alamat yang memuat kecamatan kosong. */
    public function test_tc_17_04_kolom_wajib_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->fillForm($browser);
            $browser->clear('nama_wilayah')->pause($this->stepPause())
                ->clear('alamat_deskriptif')->pause($this->stepPause())->click('[data-save]')
                ->waitForTextIn('#error-nama_wilayah', 'Nama wilayah wajib diisi.')
                ->assertSeeIn('#error-alamat_deskriptif', 'Alamat lengkap wajib diisi.')
                ->assertAttribute('#nama_wilayah', 'aria-invalid', 'true')->pause($this->stepPause());
            $this->capture($browser, 'TC-17-04-validasi-wajib');
            $browser->click('[data-cancel]')->waitForDialog()->pause($this->stepPause())->acceptDialog();
        });
        $this->assertDatabaseCount('wilayah', 2);
    }
}
