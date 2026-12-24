<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_06_MengubahUrutanPrioritasTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_06(): void
    {
        $actor = $this->actingOfficer();
        $before = $this->candidatePositions();
        $first = $this->candidate('A');
        $second = $this->candidate('B');
        $third = $this->candidate('C');
        $ids = [$first, $second, $third];
        $ordered = DB::table('kandidat_prioritas')->orderBy('posisi')->pluck('posisi', 'id')
            ->map(fn ($position) => (int) $position)->all();
        $index = array_search($first, array_keys($ordered), true);
        $this->assertNotFalse($index);
        $this->assertSame($ids, array_slice(array_keys($ordered), $index, 3), 'Only adjacent test-owned candidates can be swapped.');
        $positions = array_intersect_key($ordered, array_flip($ids));
        $this->allowTiDbMutations([[
            'method' => 'PATCH', 'path' => self::URL.'/'.$second.'/urutan', 'candidate_ids' => $ids,
        ]]);

        $this->browse(function (Browser $browser) use ($actor, $first, $second, $third, $positions, $ordered) {
            $this->open($browser, $actor);
            $top = (int) array_key_first($ordered);
            $this->showCandidateRow($browser, $top);
            $browser->assertDisabled('[data-candidate-id="'.$top.'"] [data-direction="naik"]');

            $this->moveFixture($browser, $second, 'naik', $positions[$first]);
            $browser->assertEnabled('[data-candidate-id="'.$second.'"] [data-direction="naik"]');
            $this->moveFixture($browser, $second, 'turun', $positions[$second]);
            $this->moveFixture($browser, $second, 'turun', $positions[$third]);

            $bottom = (int) DB::table('kandidat_prioritas')->orderByDesc('posisi')->value('id');
            $this->showCandidateRow($browser, $bottom);
            $browser->assertDisabled('[data-candidate-id="'.$bottom.'"] [data-direction="turun"]');

            $this->open($browser, $actor);
            foreach ([$first => $positions[$first], $third => $positions[$second], $second => $positions[$third]] as $id => $position) {
                $this->showCandidateRow($browser, (int) $id);
                $this->assertSame((string) $position, $browser->text('[data-candidate-id="'.$id.'"] th'));
            }
        });

        $actual = DB::table('kandidat_prioritas')->whereIn('id', $ids)->orderBy('posisi')
            ->pluck('posisi', 'id')->map(fn ($position) => (int) $position)->all();
        $this->assertSame([$first => $positions[$first], $third => $positions[$second], $second => $positions[$third]], $actual);
        $this->assertSame($before, array_intersect_key($this->candidatePositions(), $before));
        $this->assertSame(6, DB::table('riwayat_kandidat_prioritas')->whereIn('kandidat_id', $ids)
            ->where('jenis_aktivitas', 'urutan_diubah')->where('user_id', $actor->id)->count());
    }

    private function moveFixture(Browser $browser, int $id, string $direction, int $position): void
    {
        $row = '[data-candidate-id="'.$id.'"]';
        $this->showCandidateRow($browser, $id);
        $browser->clickForChange($row.' [data-direction="'.$direction.'"]')
            ->waitUntil('!document.querySelector("[data-pbi20]")?.hasAttribute("aria-busy")', 90);
        $this->ready($browser);
        $this->showCandidateRow($browser, $id);
        $browser->assertSeeIn('[data-success]', 'Urutan kandidat diperbarui.');
        $this->assertSame((string) $position, $browser->text($row.' th'));
    }
}
