<?php

namespace Tests\Browser\PBI20;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_03_MenambahkanKandidatWilayahTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_03(): void
    {
        $region = $this->region('A');
        $actor = $this->user();
        $secondActor = $this->user();
        $selection = '[data-search-results] input[value="'.$region.'"]';

        $this->browse(function (Browser $browser, Browser $second) use ($actor, $secondActor, $selection) {
            // Kedua petugas memilih wilayah yang sama sebelum petugas pertama menyimpannya.
            $this->open($second, $secondActor);
            $second->click('[data-open-add]')->waitFor($selection)->click($selection);

            $this->open($browser, $actor);
            $browser->click('[data-open-add]')->waitFor($selection)->click($selection)->pressForChange('Tambahkan kandidat')
                ->waitUntilMissing('[data-add-dialog][open]')->waitForTextIn('[data-rows]', 'Desa A')
                ->assertSeeIn('[data-total]', '1');

            $second->pressForChange('Tambahkan kandidat')->waitForTextIn('[data-add-error]', 'Wilayah sudah menjadi kandidat.');
            $second->click('[data-add-dialog] [data-close]')->click('[data-open-add]')
                ->waitForTextIn('[data-search-results]', 'Sudah ditambahkan')
                ->assertDisabled($selection);
        });

        $this->assertDatabaseCount('kandidat_prioritas', 1);
        $this->assertDatabaseHas('kandidat_prioritas', ['wilayah_id' => $region, 'posisi' => 1]);
        $this->assertDatabaseCount('riwayat_kandidat_prioritas', 1);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['user_id' => $actor->id, 'jenis_aktivitas' => 'ditambahkan']);
    }
}
