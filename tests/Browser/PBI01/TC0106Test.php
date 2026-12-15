<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0106Test */
class TC0106Test extends PBI01TestCase
{
    /** TC-17-06 | Pengecualian: batalkan dialog native, data tetap ada. */
    public function test_tc_17_06_batal_hapus(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Hapus Desa Uji Hapus"]')->waitForDialog()
                ->assertDialogOpened('Hapus wilayah “Desa Uji Hapus”? Tindakan ini tidak dapat dibatalkan.')
                ->pause($this->stepPause())->dismissDialog()->assertSeeIn($this->row('hapus'), 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn($this->row('hapus'), 'Desa Uji Hapus');
            $this->capture($browser, 'TC-17-06-batal-hapus-data-utuh');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
