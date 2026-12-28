<?php

namespace Tests\Browser\PBI10;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC1002_RiwayatHanyaMilikPenggunaLoginTest extends DuskTestCase
{
    use PBI10DuskSupport;

    public function test_riwayat_hanya_memuat_pengajuan_pengguna_login(): void
    {
        $account = $this->makeUser('Pemilik Login PBI10');
        $other = $this->makeUser('Pemilik Lain PBI10');
        $owned = $this->makeSubmission($account['user'], ['ticket' => 'PBI10-MILIK-LOGIN']);
        $notOwned = $this->makeSubmission($other['user'], ['ticket' => 'PBI10-MILIK-ORANG-LAIN']);

        $this->browse(function (Browser $browser) use ($account, $owned, $notOwned) {
            $this->openHistory($browser, $account);
            $this->assertHistoryVisibility($browser, $owned, $notOwned);
        });
    }
}
