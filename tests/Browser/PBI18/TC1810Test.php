<?php

namespace Tests\Browser\PBI18;

use Laravel\Dusk\Browser;

final class TC1810Test extends PBI18TestCase
{
    /** TC-18-10 · Kosong dan autentikasi */
    public function test_tc_18_10_empty_inbox_requires_login(): void
    {
        $this->browse(function (Browser $browser) {
            $this->inbox($browser)->assertSee('Kotak masuk kosong.')->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca')
                ->press('Keluar')->visit('/notifikasi')->assertPathIs('/login');
            $this->inbox($browser)->refresh()->assertSee('Kotak masuk kosong.')
                ->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca');
        });
    }
}
