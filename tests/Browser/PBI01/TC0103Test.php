<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC0103Test */
class TC0103Test extends PBI01TestCase
{
    /** TC-17-03 | Normal: setujui dialog hapus untuk desa tanpa relasi. */
    public function test_tc_17_03_hapus_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $browser->click('button[aria-label="Hapus Desa Uji Hapus"]')->waitForDialog()
                ->assertDialogOpened('Hapus wilayah “Desa Uji Hapus”? Tindakan ini tidak dapat dibatalkan.')
                ->pause($this->stepPause())->acceptDialog()->waitForText('Wilayah berhasil dihapus.')
                ->waitUntilMissing($this->row('hapus'))->assertDontSeeIn('[data-rows]', 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn('[data-rows]', 'Mekarjaya')->assertMissing($this->row('hapus'));
            $this->capture($browser, 'TC-17-03-hapus-berhasil');
        });
        $this->assertDatabaseMissing('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
