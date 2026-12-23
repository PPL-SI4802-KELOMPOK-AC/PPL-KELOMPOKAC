<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use Laravel\Dusk\Browser;

class TC2216Test extends PBI22TestCase
{
    protected const PERMISSIONS = ['laporan.view'];

    public function test_petugas_dengan_izin_lihat_hanya_dapat_membaca(): void
    {
        $reader = $this->owner;
        $draft = $this->seedDraft();
        $before = $draft->fresh()->getRawOriginal();
        $this->browse(function (Browser $browser) use ($reader, $draft) {
            $this->signIn($browser, $reader);
            $browser->assertSee($draft->judul)->assertSeeLink('Lihat')
                ->assertDontSeeLink('Buat laporan')->assertDontSeeLink('Edit')
                ->assertMissing('.report-delete')->clickLink('Lihat')
                ->waitForText('Draf tersimpan', 30)->assertDontSeeLink('Edit draf')
                ->assertMissing('.report-delete');
            $path = '/pemerintah/laporan';
            $detail = $path.'/'.$draft->id;
            $filters = $this->validFilters(['judul' => $this->title('ditolak')]);
            foreach ([
                ['GET', $path.'/buat'], ['GET', $detail.'/edit'],
                ['POST', $path], ['PUT', $detail], ['DELETE', $detail],
            ] as [$method, $url]) {
                $result = $this->request($browser, $method, $url, $filters);
                $this->assertSame(403, (int) $result['status'], "$method $url");
            }
            $this->openPreview($browser, $filters, $draft->id);
            $browser->assertMissing('.report-preview-actions')->assertDontSeeLink('Kembali ke formulir');
        });
        $this->assertSame($before, $draft->fresh()->getRawOriginal());
        $this->assertSame(1, LaporanElektrifikasi::where('user_id', $reader->id)->count());
    }
}
