<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2111Test extends PBI21TestCase
{
    public function test_petugas_menghapus_draf_miliknya(): void
    {
        $id = $this->draft(['tahap_progres' => 'Survei']);
        $this->browse(function (Browser $browser) use ($id) {
            $this->signInAndOpen($browser);
            $this->selectRegion($browser);
            $browser->script('window.confirm=()=>true');
            $browser->click('[data-action="delete"][data-id="'.$id.'"]')->pause($this->stepPauseMs())
                ->waitForText('Draf progres dihapus.');
        });
        $this->assertSame(0, DB::table('progres_elektrifikasi')->where('id', $id)->count());
        $this->assertSame(1, DB::table('wilayah')->where('id', $this->regionA)->count());
    }
}
