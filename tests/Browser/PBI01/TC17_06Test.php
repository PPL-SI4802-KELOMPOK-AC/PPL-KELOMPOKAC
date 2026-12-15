<?php

namespace Tests\Browser\PBI01;

use Laravel\Dusk\Browser;

final class TC17_06Test extends PBI01TestCase
{
    /** TC-17-06 | Pengecualian: batalkan dialog native, data tetap ada. */
    public function test_tc_17_06_batal_hapus(): void
    {
        $history = $this->submissionHistory();
        $this->browse(function (Browser $browser) {
            $this->openManager($browser);
            $this->openDeleteDialog($browser);
            $browser->dismissDialog()->assertSeeIn($this->row('hapus'), 'Desa Uji Hapus');
            $browser->refresh()->waitForTextIn($this->row('hapus'), 'Desa Uji Hapus');
            $this->capture($browser, 'TC-17-06-batal-hapus-data-utuh');
        });
        $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['hapus']->id]);
        $this->assertSame($history, $this->submissionHistory());
    }
}
