<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_01_MelihatDaftarKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_01_melihat_daftar_di_halaman(): void
    {
        $actor = $this->fixtureGovernmentActor();
            $rows = DB::table('kandidat_prioritas as k')->leftJoin('wilayah as w', 'w.id', '=', 'k.wilayah_id')
                ->orderBy('k.posisi')->get(['k.id', 'k.posisi', 'w.nama_wilayah', 'k.nama_wilayah_snapshot']);
            $this->assertNotEmpty($rows, 'Daftar TiDB memerlukan kandidat yang sudah tersedia.');
            $first = $rows->first();
            $name = $first->nama_wilayah ?? $first->nama_wilayah_snapshot;
            $this->browse(function (Browser $browser) use ($actor, $rows, $first, $name) {
                $this->open($browser, $actor);
                $browser->waitFor('[data-candidate-id="'.$first->id.'"]', 45)
                    ->assertSeeIn('[data-candidate-id="'.$first->id.'"]', $name)
                    ->assertSeeIn('[data-total]', number_format($rows->count(), 0, ',', '.'))
                    ->assertSeeIn('[data-first]', $name);
            });
            fwrite(STDOUT, PHP_EOL.'PBI20_TIDB_READ '.json_encode(['tc' => '01', 'database' => DB::connection()->getDatabaseName(), 'total' => $rows->count(), 'first_id' => $first->id]).PHP_EOL);
    }

    public function test_ringkasan_kk_memakai_sumber_acuan_yang_sama_dengan_tabel(): void
    {
        $actor = $this->fixtureGovernmentActor();
        $firstFive = DB::table('kandidat_prioritas as k')->leftJoin('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->orderBy('k.posisi')->limit(5)->get(['k.id', 'w.jumlah_kk_terdampak', 'w.sumber_data']);
        $this->assertNotEmpty($firstFive, 'The shared TiDB candidate list must be available for read-only KPI verification.');
        $isKnown = static fn ($row) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $row->sumber_data)))
            === 'dataset wilayah 2024 bersih csv periode 2024 data acuan proyek'
            && $row->jumlah_kk_terdampak !== null && (int) $row->jumlah_kk_terdampak >= 0;
        $known = $firstFive->filter($isKnown);
        $topKk = $known->sum('jumlah_kk_terdampak');
        $display = $firstFive->mapWithKeys(fn ($row) => [$row->id => $isKnown($row)
            ? number_format($row->jumlah_kk_terdampak, 0, ',', '.').' KK' : '—']);

        $this->browse(function (Browser $browser) use ($actor, $known, $topKk, $firstFive, $display) {
            $this->open($browser, $actor);
            $browser->assertSeeIn('[data-top-kk]', $known->count() ? number_format($topKk, 0, ',', '.').' KK' : 'Belum tersedia')
                ->assertSeeIn('[data-top-kk-caption]', $known->count().' dari '.$firstFive->count().' wilayah memiliki data KK')
                ->assertSeeIn('[data-total]', number_format(DB::table('kandidat_prioritas')->count(), 0, ',', '.'));
            foreach ($display as $id => $value) {
                $this->showCandidateRow($browser, (int) $id);
                $browser->assertSeeIn('[data-candidate-id="'.$id.'"] td:nth-child(4)', $value);
            }
        });
    }
}
