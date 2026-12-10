<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2112Test extends PBI21TestCase
{
    public function test_catatan_final_tidak_dapat_diubah_atau_dihapus(): void
    {
        $id = $this->finalRecord(['catatan_progres' => 'Catatan final asli']);
        $this->browse(function (Browser $browser) use ($id) {
            $this->signInAndOpen($browser);
            $update = $this->api($browser, 'PUT', '/pemerintah/progres-elektrifikasi/'.$id, $this->payload(['keterangan' => 'Perubahan ilegal']));
            $delete = $this->api($browser, 'DELETE', '/pemerintah/progres-elektrifikasi/'.$id);
            $this->assertSame(403, $update['status']);
            $this->assertSame(403, $delete['status']);
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $id, 'status' => 'final', 'catatan_progres' => 'Catatan final asli']);
    }
}
