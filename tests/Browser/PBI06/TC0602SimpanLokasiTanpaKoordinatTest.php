<?php

namespace Tests\Browser\PBI06;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0602SimpanLokasiTanpaKoordinatTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-02: koordinat opsional, keduanya disimpan NULL. */
    public function test_tc_06_02_location_without_coordinates(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $browser->clear('latitude')->clear('longitude')->press('Simpan draft')
                ->waitForText('Draft lokasi berhasil disimpan.')->assertPathIs('/pengajuan/lokasi');
            $this->assertDatabaseCount('pengajuan_plts', 1);
            $this->assertDatabaseCount('lokasi_pengajuan', 1);
            $this->assertDatabaseHas('lokasi_pengajuan', [
                'pengajuan_id' => DB::table('pengajuan_plts')->sole()->id,
                'latitude' => null, 'longitude' => null,
            ]);
            $browser->screenshot('TC0602SimpanLokasiTanpaKoordinatTest');
        });
    }
}
