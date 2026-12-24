<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_07_MengeluarkanKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_07(): void
    {
        $actor = $this->actingOfficer();
        $before = $this->candidatePositions();
        $baselineTotal = count($before);
        $sorted = array_values($before);
        sort($sorted);
        $this->assertSame($baselineTotal === 0 ? [] : range(1, $baselineTotal), $sorted,
            'Shared positions must be contiguous before testing removal.');
        $removed = $this->candidate('A');
        $remaining = $this->candidate('B');
        $removedName = $this->fixtureRegionMetadata('A')['name'];
        $region = $this->fixtureRegionId('A');
        $submission = $this->submission($region);
        $start = (int) DB::table('kandidat_prioritas')->where('id', $removed)->value('posisi');
        $tail = DB::table('kandidat_prioritas')->orderByDesc('posisi')->limit(2)->pluck('id')
            ->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$remaining, $removed], $tail, 'Only the test-owned tail can be compacted safely.');
        $this->allowTiDbMutations([[
            'method' => 'DELETE', 'path' => '/pemerintah/kandidat-prioritas/'.$removed,
            'removal_fixture_ids' => [$removed, $remaining],
        ]]);
        $row = '[data-candidate-id="'.$removed.'"]';
        $dialog = '[data-remove-dialog]';

        $this->browse(function (Browser $browser) use ($actor, $row, $dialog, $remaining, $removed, $removedName, $start, $baselineTotal) {
            $this->open($browser, $actor);
            $this->showCandidateRow($browser, $removed);
            $browser->waitFor($row)->click($row.' summary')->press('Keluarkan')
                ->waitFor($dialog.'[open]')->assertSeeIn($dialog, $removedName)
                ->within($dialog, fn (Browser $dialog) => $dialog->press('Batal'))
                ->waitUntilMissing($dialog.'[open]')->assertSeeIn($row, $removedName);
            $this->assertSame(2, DB::table('kandidat_prioritas')->whereIn('id', [$removed, $remaining])->count());
            $this->assertDatabaseMissing('riwayat_kandidat_prioritas', ['kandidat_id' => $removed, 'jenis_aktivitas' => 'dikeluarkan']);

            $browser->press('Keluarkan')->waitFor($dialog.'[open]')
                ->within($dialog, fn (Browser $dialog) => $dialog->pressForChange('Keluarkan kandidat'))
                ->waitUntilMissing($dialog.'[open]', 90);
            $this->ready($browser);
            $browser->assertMissing($row);
            $this->showCandidateRow($browser, $remaining);
            $browser->waitForTextIn('[data-total]', number_format($baselineTotal + 1, 0, ',', '.'), 120)
                ->assertSeeIn('[data-total]', number_format($baselineTotal + 1, 0, ',', '.'))
                ->assertSeeIn('[data-candidate-id="'.$remaining.'"] th', (string) $start);
            $browser->click('[data-open-history]')->waitForTextIn('[data-history-rows]', 'Kandidat dikeluarkan', 45)
                ->assertSeeIn('[data-history-rows]', $removedName);
        });

        $this->assertDatabaseMissing('kandidat_prioritas', ['id' => $removed]);
        $this->assertDatabaseHas('kandidat_prioritas', ['id' => $remaining, 'posisi' => $start]);
        $this->assertDatabaseHas('wilayah', ['id' => $region]);
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'wilayah_id' => $region]);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', ['kandidat_id' => $removed, 'jenis_aktivitas' => 'dikeluarkan']);
        $history = DB::table('riwayat_kandidat_prioritas')->where('kandidat_id', $removed)
            ->where('jenis_aktivitas', 'dikeluarkan')->first();
        $this->assertSame($start, (int) json_decode($history->data_sebelum, true, flags: JSON_THROW_ON_ERROR)['posisi']);
        $this->assertNull($history->data_sesudah);
        $this->assertDatabaseHas('riwayat_kandidat_prioritas', [
            'kandidat_id' => $remaining, 'jenis_aktivitas' => 'urutan_diubah', 'user_id' => $actor->id,
        ]);
        $this->assertSame($before, array_intersect_key($this->candidatePositions(), $before));
        fwrite(STDOUT, PHP_EOL.'PBI20_TIDB_REMOVED '.json_encode([
            'database' => DB::connection()->getDatabaseName(), 'removed_candidate_id' => $removed,
            'remaining_candidate_id' => $remaining, 'fixture_position' => $start,
        ], JSON_THROW_ON_ERROR).PHP_EOL);
    }
}
