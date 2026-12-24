<?php

namespace Tests\Browser\PBI22;

use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Dusk\Browser;

class TC2207Test extends PBI22TestCase
{
    protected const SERVER_ROUTER = __DIR__.'/EmptyCoverageRouter.php';

    public function test_cakupan_tanpa_data_ditampilkan_dengan_nol(): void
    {
        $districts = app(LocationCatalog::class)->districts();
        $occupied = DB::table('wilayah')
            ->where('kode_referensi', 'like', '32.__.%')
            ->selectRaw("REPLACE(LEFT(kode_referensi, 5), '.', '') AS kode")
            ->distinct()->pluck('kode')->all();
        $empty = array_diff_key($districts, array_flip($occupied));
        $isolated = $empty === [];
        $code = $isolated ? '3276' : (string) array_rand($empty);
        $this->assertArrayHasKey($code, $districts);
        $name = $districts[$code];
        $filters = $this->validFilters([
            'kabupaten' => $code,
            'judul' => $this->title($isolated ? 'laporan isolasi' : 'laporan'),
        ]);
        Log::build(['driver' => 'single', 'path' => storage_path('logs/tc2207.log')])
            ->info($this->runMarker, [
                'mode' => $isolated ? 'isolasi' : 'kosong alami',
                'kode' => $code, 'kabupaten' => $name, 'jumlah_kosong' => count($empty),
            ]);

        $this->browse(function (Browser $browser) use ($filters, $name) {
            $this->signIn($browser);
            $pause = $this->stepPauseMs();
            $browser->clickLink('Buat laporan')
                ->waitFor('input[name="judul"]', 30)
                ->type('judul', $filters['judul'])->pause($pause)
                ->value('#periode_awal', $filters['periode_awal'])
                ->value('#periode_akhir', $filters['periode_akhir'])->pause($pause)
                ->select('kabupaten', $filters['kabupaten'])
                ->select('status_filter', '')->pause($pause)
                ->press('Tampilkan pratinjau')
                ->waitForText('Pratinjau rekap kabupaten', 30)
                ->assertSee($filters['judul'])
                ->assertSee($name)
                ->assertSee('Status pengajuan: Semua status')
                ->pause($pause);
            $this->assertSame('0', $browser->text('[data-report-count="wilayah"]'));
            $this->assertSame('0', $browser->text('[data-report-count="pengajuan"]'));
            $this->assertSame('0', $browser->text('[data-report-count="plts-selesai"]'));
        });
    }
}
