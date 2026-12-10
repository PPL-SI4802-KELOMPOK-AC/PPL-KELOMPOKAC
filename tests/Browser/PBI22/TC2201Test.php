<?php

namespace Tests\Browser\PBI22;

use Laravel\Dusk\Browser;

class TC2201Test extends PBI22TestCase
{
    public function test_petugas_membuka_halaman_laporan(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser);
            $browser->assertSee('Draf laporan elektrifikasi')->assertSee('Draf laporan saya')->assertSeeLink('Buat laporan');
            $browser->clickLink('Buat laporan')->pause($this->stepPauseMs())->assertPathIs('/pemerintah/laporan/buat')
                ->assertSee('Kriteria laporan')->assertSee('Tampilkan pratinjau');
        });
    }
}
