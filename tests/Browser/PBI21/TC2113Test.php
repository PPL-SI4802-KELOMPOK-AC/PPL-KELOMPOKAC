<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2113Test extends PBI21TestCase
{
    public function test_draf_hanya_dapat_dilihat_dan_dikelola_pembuatnya(): void
    {
        $id = $this->draft(['tahap_progres' => 'Survei']);
        $other = $this->createGovernmentUser('petugas-kedua@pbi21.example.test');
        $this->browse(function (Browser $browser) use ($id, $other) {
            $this->signInAndOpen($browser, $other);
            $this->selectRegion($browser);
            $browser->assertDontSee('Survei');
            $update = $this->api($browser, 'PUT', '/pemerintah/progres-elektrifikasi/'.$id, $this->payload());
            $delete = $this->api($browser, 'DELETE', '/pemerintah/progres-elektrifikasi/'.$id);
            $this->assertSame(403, $update['status']);
            $this->assertSame(403, $delete['status']);
        });
        $this->assertSame('draft', DB::table('progres_elektrifikasi')->where('id', $id)->value('status'));
    }
}
