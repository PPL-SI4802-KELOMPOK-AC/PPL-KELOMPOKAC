<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

final class TC17_03Test extends PBI01TestCase
{
    /** TC-17-03 | Normal: setujui dialog hapus untuk desa tanpa relasi. */
    public function test_tc_17_03_hapus_wilayah(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->openDeleteDialog($browser);
            $browser->acceptDialog();
            $browser->waitForText('Wilayah berhasil dihapus.');
            $browser->waitUntilMissing($this->row('hapus'));
            $browser->assertDontSeeIn('[data-rows]', 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn('[data-rows]', 'Mekarjaya');
            $browser->assertMissing($this->row('hapus'));
            $this->capture($browser, 'TC-17-03-hapus-berhasil');
        });
        $this->assertDatabaseMissing('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
