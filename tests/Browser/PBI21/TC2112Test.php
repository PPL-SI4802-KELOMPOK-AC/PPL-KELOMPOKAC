<?php

namespace Tests\Browser\PBI21;

use Laravel\Dusk\Browser;

class TC2112Test extends PBI21TestCase
{
    public function test_catatan_final_tidak_dapat_diubah_atau_dihapus(): void
    {
        $id = $this->finalRecord(['catatan_progres' => $this->testNote('Catatan final asli')]);
        $this->browse(function (Browser $browser) use ($id) {
            $this->signInAndOpen($browser);
            $this->assertChangesForbidden($browser, $id, $this->payload(['keterangan' => 'Perubahan ilegal']));
        });
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $id, 'status' => 'final', 'catatan_progres' => $this->testNote('Catatan final asli')]);
    }
}
