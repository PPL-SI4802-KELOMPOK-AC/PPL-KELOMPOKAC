<?php

namespace Tests\Browser\PBI20;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_05_MengelolaCatatanPertimbanganTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_05(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $id = $this->candidate('A');

        $this->browse(function (Browser $browser) use ($actor, $id) {
            $this->open($browser, $actor);
            $this->openDetail($browser, $id);
            $browser->assertSeeIn('[data-note-text]', 'Belum ada catatan.')
                ->click('[data-switch-edit]')->type('#pbi20-edit-note', 'Perlu peninjauan')
                ->pressForChange('Simpan catatan')->waitForTextIn('[data-note-text]', 'Perlu peninjauan')
                ->click('[data-switch-edit]')
                ->waitUntil('document.querySelector("#pbi20-edit-note").disabled === false')
                ->assertInputValue('#pbi20-edit-note', 'Perlu peninjauan')
                ->type('#pbi20-edit-note', 'Peninjauan telah dijadwalkan')
                ->pressForChange('Simpan catatan')->waitForTextIn('[data-note-text]', 'Peninjauan telah dijadwalkan');

            $this->open($browser, $actor);
            $this->openDetail($browser, $id);
            $browser->assertSeeIn('[data-note-text]', 'Peninjauan telah dijadwalkan');
        });

        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $id, 'catatan_pertimbangan' => 'Peninjauan telah dijadwalkan']);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $id, 'user_id' => $actor->id, 'jenis_aktivitas' => 'catatan_diubah']);
    }
}
