<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2113Test extends PBI21TestCase
{
    public function test_draf_hanya_dapat_dilihat_dan_dikelola_pembuatnya(): void
    {
        $id = $this->draft(['tahap_progres' => 'Survei']);
        $other = $this->createTemporaryGovernmentUser('Petugas Uji Kedua', $this->pbi21Profile);
        $this->browse(function (Browser $browser) use ($id, $other) {
            $this->signInAndOpen($browser, $other);
            $this->selectRegion($browser);
            $browser->assertDontSee('Survei');
            $this->assertChangesForbidden($browser, $id, $this->payload());
        });
        $this->assertSame('draft', DB::table('progres_elektrifikasi')->where('id', $id)->value('status'));
    }
}
