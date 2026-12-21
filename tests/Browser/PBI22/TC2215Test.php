<?php

namespace Tests\Browser\PBI22;

use Laravel\Dusk\Browser;

class TC2215Test extends PBI22TestCase
{
    public function test_kartu_ringkasan_dan_total_sesuai_baris_rekap(): void
    {
        $this->seedMultiHistorySubmissionFixture();
        $filters = $this->validFilters(['kabupaten' => '', 'status_filter' => 'diperiksa']);
        $this->browse(function (Browser $browser) use ($filters) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $browser->assertSee('Status pengajuan: Diperiksa');
            $rows = $browser->script(<<<'JS'
                return Array.from(document.querySelectorAll('.report-table tbody tr:not(.report-total)'),
                    row => Array.from(row.cells, cell => cell.innerText.trim()));
                JS)[0];
            $this->assertNotEmpty($rows);
            $this->assertCount(count($rows), array_unique(array_column($rows, 0)));
            $columns = ['wilayah' => 1, 'pengajuan' => 2, 'plts-selesai' => 3, 'kk-terlayani' => 5];
            $sums = array_fill_keys(array_keys($columns), 0);
            foreach ($rows as $row) {
                $this->assertSame('Belum tersedia', $row[4]);
                foreach ($columns as $metric => $index) {
                    $this->assertMatchesRegularExpression('/^[0-9.]+$/', $row[$index]);
                    $sums[$metric] += (int) str_replace('.', '', $row[$index]);
                }
            }
            $this->assertGreaterThan(0, $sums['pengajuan']);
            foreach ($sums as $metric => $expected) {
                $this->assertSame($expected, $this->reportNumber($browser, 'total', $metric));
                if ($metric !== 'kk-terlayani') {
                    $this->assertSame($expected, $this->reportNumber($browser, 'count', $metric));
                }
            }
        });
    }
}
