<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2203Test extends PBI22TestCase
{
    public function test_pengajuan_dihitung_berdasarkan_periode_dan_status_terkini(): void
    {
        $filters = $this->validFilters(['kabupaten' => '', 'status_filter' => 'diajukan']);
        $expected = $this->expectedSubmissionCount($filters);
        $this->browse(function (Browser $browser) use ($filters, $expected) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $this->assertSame($expected, $this->countText($browser->text('[data-report-count="pengajuan"]')));
        });
    }

    private function expectedSubmissionCount(array $filters): int
    {
        $first = DB::table('riwayat_status_pengajuan')->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')->where('jenis_tindakan', 'pengajuan_baru')
            ->where('status_baru', 'diajukan')->groupBy('pengajuan_id');

        return (int) DB::table('pengajuan_plts as p')->joinSub($first, 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->join('wilayah as w', 'w.id', '=', 'p.wilayah_id')
            ->whereIn(DB::raw("REPLACE(SUBSTRING(w.kode_referensi, 1, 5), '.', '')"),
                array_map('strval', array_keys(app(\App\Services\Pengajuan\LocationCatalog::class)->districts())))
            ->where('first_submission.submitted_at', '>=', $filters['periode_awal'].' 00:00:00')
            ->where('first_submission.submitted_at', '<', date('Y-m-d 00:00:00', strtotime($filters['periode_akhir'].' +1 day')))
            ->where(fn ($query) => $query->whereNull('p.status_terkini')->orWhere('p.status_terkini', '!=', 'draft'))
            ->where('p.status_terkini', $filters['status_filter'])->distinct()->count('p.id');
    }

    private function countText(string $value): int
    {
        return (int) str_replace('.', '', $value);
    }
}
