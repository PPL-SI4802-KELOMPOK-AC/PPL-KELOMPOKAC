<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

final class TC17_04Test extends PBI01TestCase
{
    /** TC-17-04 | Pengecualian: nama desa/alamat yang memuat kecamatan kosong. */
    public function test_tc_17_04_kolom_wajib_kosong(): void
    {
        $this->assertFormRejected([
            'nama_wilayah' => 'Nama wilayah wajib diisi.',
            'alamat_deskriptif' => 'Alamat lengkap wajib diisi.',
        ], 'TC-17-04-validasi-wajib', function (Browser $browser) {
            $browser->clear('nama_wilayah')->pause($this->stepPause());
            $browser->clear('alamat_deskriptif')->pause($this->stepPause());
        });
    }
}
