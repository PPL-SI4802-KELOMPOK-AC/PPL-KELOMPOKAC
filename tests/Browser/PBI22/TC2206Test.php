<?php

namespace Tests\Browser\PBI22;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2206Test extends PBI22TestCase
{
    public function test_relasi_satu_ke_banyak_tidak_menggandakan_pengajuan(): void
    {
        $fixtureSubmissionId = $this->seedMultiHistorySubmissionFixture();
        $first = DB::table('riwayat_status_pengajuan')->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')->where('jenis_tindakan', 'pengajuan_baru')
            ->where('status_baru', 'diajukan')->groupBy('pengajuan_id');
        $multipleHistories = DB::table('riwayat_status_pengajuan')->select('pengajuan_id')->groupBy('pengajuan_id')->havingRaw('COUNT(*) > 1');
        $candidate = DB::table('pengajuan_plts as p')->joinSub($first, 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->joinSub($multipleHistories, 'history_count', 'history_count.pengajuan_id', '=', 'p.id')
            ->whereBetween('first_submission.submitted_at', ['2026-01-01 00:00:00', '2026-12-31 23:59:59'])
            ->where(fn ($query) => $query->whereNull('p.status_terkini')->orWhere('p.status_terkini', '!=', 'draft'))
            ->where('p.id', $fixtureSubmissionId)->exists();
        $this->assertTrue($candidate, 'Fixture PBI-22 harus tercatat sebagai satu pengajuan dengan beberapa riwayat.');

        $filters = $this->validFilters(['kabupaten' => '', 'status_filter' => '']);
        $expected = DB::table('pengajuan_plts as p')->joinSub($first, 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->join('wilayah as w', 'w.id', '=', 'p.wilayah_id')
            ->whereIn(DB::raw("REPLACE(SUBSTRING(w.kode_referensi, 1, 5), '.', '')"),
                array_map('strval', array_keys(app(\App\Services\Pengajuan\LocationCatalog::class)->districts())))
            ->where('first_submission.submitted_at', '>=', $filters['periode_awal'].' 00:00:00')
            ->where('first_submission.submitted_at', '<', '2027-01-01 00:00:00')
            ->where(fn ($query) => $query->whereNull('p.status_terkini')->orWhere('p.status_terkini', '!=', 'draft'))
            ->distinct()->count('p.id');

        $this->browse(function (Browser $browser) use ($filters, $expected) {
            $this->signIn($browser);
            $this->openPreview($browser, $filters);
            $this->assertSame((int) $expected, (int) str_replace('.', '', $browser->text('[data-report-count="pengajuan"]')));
        });
    }
}
