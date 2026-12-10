<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_08_MemvalidasiHakAksesDanMasterWilayahTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_08(): void
    {
        $actor = $this->user();
        $other = $this->user('masyarakat');
        $inactive = $this->user(active: false);
        $this->actingAs($actor);
        $id = $this->candidate('A');
        DB::table('wilayah')->where('kode_referensi', 'A')->delete();

        $this->browse(function (Browser $browser) use ($actor, $other, $inactive, $id) {
            $browser->logout()->visit(self::URL.'/kelola')->waitForLocation('/login');
            $browser->loginAs($other)->visit(self::URL.'/kelola')->assertSee('403')->assertMissing('[data-pbi20]');
            $browser->loginAs($inactive)->visit(self::URL.'/kelola')->waitForLocation('/login');

            $this->open($browser, $actor);
            $browser->assertSeeIn('[data-rows]', 'Master tidak tersedia');
            $this->openDetail($browser, $id);
            $browser->assertSeeIn('[data-missing]', 'Data master wilayah tidak tersedia.')
                ->assertSeeIn('[data-identity-values]', 'Desa A')
                ->assertSeeIn('[data-indicator-values] div:first-child dd', 'Belum tersedia')
                ->assertPresent('[data-submissions][hidden]')->click('[data-switch-edit]')
                ->type('#pbi20-edit-note', 'Tindak lanjuti master')->pressForChange('Simpan catatan')
                ->waitForTextIn('[data-note-text]', 'Tindak lanjuti master');
        });

        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $id, 'wilayah_id' => null, 'catatan_pertimbangan' => 'Tindak lanjuti master']);
    }
}
