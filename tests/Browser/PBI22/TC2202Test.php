<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2202Test extends PBI22TestCase
{
    public function test_petugas_membuat_dan_menyimpan_draf_valid(): void
    {
        $title = $this->title('create');
        $filters = $this->validFilters(['judul' => $title]);
        $this->browse(function (Browser $browser) use ($filters, $title) {
            $this->signIn($browser, path: '/pemerintah/laporan/buat');
            $this->fillReportForm($browser, $filters);
            $browser->press('Tampilkan pratinjau')->pause($this->stepPauseMs())->waitForText('Pratinjau rekap kabupaten', 30)
                ->assertSee($title)->assertSee('Simpan sebagai draf');
            $browser->press('Simpan sebagai draf')->pause($this->stepPauseMs())->waitForText('Draf laporan berhasil disimpan.', 30)
                ->assertSee($title)->assertSee('Daftar draf')->assertSee('Edit draf');
        });
        $draft = DB::table('laporan_elektrifikasi')->where('user_id', $this->owner->id)->where('judul', $title)->first();
        $this->assertNotNull($draft);
        $this->assertSame((int) $this->owner->id, (int) $draft->user_id);
        $this->assertNotNull($draft->created_at);
        $this->assertNotNull($draft->updated_at);
    }

    private function fillReportForm(Browser $browser, array $filters): void
    {
        $browser->type('judul', $filters['judul'])->select('kabupaten', (string) $filters['kabupaten']);
        $browser->script('for (const [name,value] of Object.entries('.json_encode(['periode_awal' => $filters['periode_awal'], 'periode_akhir' => $filters['periode_akhir']]).')) { const e=document.querySelector(`[name="${name}"]`); e.value=value; e.dispatchEvent(new Event("input",{bubbles:true})); e.dispatchEvent(new Event("change",{bubbles:true})); }');
    }
}
