<?php

namespace Tests\Browser\PBI21;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2108Test extends PBI21TestCase
{
    public function test_finalisasi_ditolak_jika_data_wajib_kosong(): void
    {
        $id = $this->draft();
        $this->browse(function (Browser $browser) use ($id) {
            $this->signInAndOpen($browser);
            $result = $this->api($browser, 'POST', "/pemerintah/progres-elektrifikasi/$id/finalisasi");
            $this->assertSame(422, $result['status']);
            $this->assertStringContainsString('Lengkapi data ini', json_encode($result['body']));
        });
        $this->assertSame('draft', DB::table('progres_elektrifikasi')->where('id', $id)->value('status'));
    }
}
