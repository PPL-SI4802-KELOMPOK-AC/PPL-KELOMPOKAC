<?php

namespace Tests\Browser\PBI06;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/** SCRUM-11: test mandiri; server dan SQLite sementara disiapkan otomatis. */
class TC0601LokasiLengkapLanjutBuktiFotoTest extends DuskTestCase
{
    use PBI06LocationSupport;

    /** TC-06-01: data lengkap dan koordinat valid, lanjut ke bukti foto. */
    public function test_tc_06_01_complete_location_with_coordinates(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillLocation($browser);
            $browser->type('latitude', '-7.5812')->type('longitude', '107.6984')
                ->press('Lanjut ke bukti foto')->waitForLocation('/pengajuan/lokasi/bukti')
                ->assertSee('Tunjukkan kondisi di lapangan');
            $this->assertDatabaseCount('pengajuan_plts', 1);
            $draft = DB::table('pengajuan_plts')->sole();
            $this->assertSame($this->owner->id, $draft->user_id);
            $this->assertSame('draft', $draft->status_terkini);
            $this->assertDatabaseHas('lokasi_pengajuan', [
                'pengajuan_id' => $draft->id,
                'alamat_deskriptif' => 'Kampung Uji, RT 03 / RW 02, Awassagara, Cikelet, Kabupaten Garut, Jawa Barat',
                'latitude' => -7.5812, 'longitude' => 107.6984,
            ]);
            $browser->screenshot('TC0601LokasiLengkapLanjutBuktiFotoTest');
        });
    }
}
