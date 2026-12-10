<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_07_MengeluarkanKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_07(): void
    {
        $actor = $this->user();
        $this->actingAs($actor);
        $removed = $this->candidate('A');
        $remaining = $this->candidate('B');
        $region = DB::table('wilayah')->where('kode_referensi', 'A')->value('id');
        $submission = DB::table('pengajuan_plts')->insertGetId(['wilayah_id' => $region, 'status_terkini' => 'diajukan']);
        $row = '[data-candidate-id="'.$removed.'"]';
        $dialog = '[data-remove-dialog]';

        $this->browse(function (Browser $browser) use ($actor, $row, $dialog, $remaining) {
            $this->open($browser, $actor);
            $browser->waitFor($row)->click($row.' summary')->press('Keluarkan')
                ->waitFor($dialog.'[open]')->assertSeeIn($dialog, 'Desa A')
                ->within($dialog, fn (Browser $dialog) => $dialog->press('Batal'))
                ->waitUntilMissing($dialog.'[open]')->assertSeeIn($row, 'Desa A');
            $this->assertDatabaseCount('kandidat_prioritas', 2);
            $this->assertDatabaseMissing('riwayat_kandidat_prioritas', ['jenis_aktivitas' => 'dikeluarkan']);

            $browser->press('Keluarkan')->waitFor($dialog.'[open]')
                ->within($dialog, fn (Browser $dialog) => $dialog->pressForChange('Keluarkan kandidat'))
                ->waitForTextIn('[data-total]', '1')->assertMissing($row)
                ->assertSeeIn('[data-candidate-id="'.$remaining.'"] th', '1');
            $browser->click('[data-open-history]')->waitForTextIn('[data-history-rows]', 'Kandidat dikeluarkan');
        });

        $this->assertDatabaseMissing('kandidat_prioritas', ['id' => $removed]);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $remaining, 'posisi' => 1]);
        $this->assertDatabaseHas('wilayah', ['id' => $region]);
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'wilayah_id' => $region]);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $removed, 'jenis_aktivitas' => 'dikeluarkan']);
    }
}
