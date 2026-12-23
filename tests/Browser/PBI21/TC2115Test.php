<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2115Test extends PBI21TestCase
{
    public function test_koreksi_tanpa_alasan_ditolak(): void
    {
        $original = $this->finalRecord(['catatan_progres' => $this->testNote('Catatan final lama')]);
        $this->browse(function (Browser $browser) use ($original) {
            $this->signInAndOpen($browser);
            $result = $this->api($browser, 'POST', '/pemerintah/progres-elektrifikasi/'.$original.'/koreksi', $this->payload(['alasan_koreksi' => '']));
            $this->assertSame(422, $result['status']);
            $this->assertStringContainsString('alasan_koreksi', json_encode($result['body']));
        });
        $this->assertSame(1, DB::table('progres_elektrifikasi')->where('wilayah_id', $this->regionA)->count());
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $original, 'status' => 'final']);
    }
}
