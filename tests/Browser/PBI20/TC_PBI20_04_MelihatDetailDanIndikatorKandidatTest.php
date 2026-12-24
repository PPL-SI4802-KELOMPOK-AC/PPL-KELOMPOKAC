<?php

namespace Tests\Browser\PBI20;

use App\Events\PengajuanStatusChanged;
use App\Models\User;
use App\Services\Pengajuan\FinalVerification;
use App\Services\GovernmentDashboard;
use App\Services\StaffPermissionCatalog;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_04(): void
    {
        $actor = $this->fixtureGovernmentActor();
            $candidate = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
                ->whereNotNull('w.kode_referensi')->orderBy('k.posisi')->first(['k.id', 'k.posisi', 'k.wilayah_id', 'w.nama_wilayah', 'w.kode_referensi', 'w.jumlah_kk_terdampak', 'w.sumber_data']);
            $this->assertNotNull($candidate);
            $statuses = ['diajukan', 'diperiksa', 'diverifikasi', 'diproses', 'selesai', 'ditolak'];
            $actual = DB::table('pengajuan_plts')->where('wilayah_id', $candidate->wilayah_id)->whereIn('status_terkini', $statuses)
                ->selectRaw('status_terkini, COUNT(*) AS jumlah')->groupBy('status_terkini')->pluck('jumlah', 'status_terkini');
            $counts = array_map(fn ($status) => (int) ($actual[$status] ?? 0), $statuses);
            $source = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $candidate->sumber_data)));
            $kk = $source === 'dataset wilayah 2024 bersih csv periode 2024 data acuan proyek' && $candidate->jumlah_kk_terdampak !== null
                ? number_format($candidate->jumlah_kk_terdampak, 0, ',', '.').' KK' : 'Belum tersedia';
            $this->browse(function (Browser $browser) use ($actor, $candidate, $counts, $kk) {
                $this->open($browser, $actor);
                $this->openDetail($browser, $candidate->id);
                $browser->assertSeeIn('[data-identity-values]', $candidate->nama_wilayah)
                    ->assertSeeIn('[data-identity-values]', $candidate->kode_referensi)
                    ->assertSeeIn('[data-needs-values] div:first-child dd', $kk)
                    ->assertSeeIn('[data-needs-values]', number_format(array_sum($counts), 0, ',', '.').' pengajuan')
                    ->assertScript('Array.from(document.querySelectorAll("[data-submission-values] dd"), value => Number(value.textContent.replace(/\\./g, "")))', $counts)
                    ->assertDontSeeIn('[data-detail-content]', 'Sumber data');
            });
            fwrite(STDOUT, PHP_EOL.'PBI20_TIDB_READ '.json_encode(['tc' => '04', 'database' => DB::connection()->getDatabaseName(), 'candidate_id' => $candidate->id, 'counts' => $counts]).PHP_EOL);
    }

    public function test_documentation_only_shows_photos_from_submitted_applications_in_the_candidate_region(): void
    {
        $actor = $this->actingOfficer();
        $candidate = $this->candidate('32.10.22.2005');
        $empty = $this->candidate('32.12.24.2001');
        $region = $this->regionId('32.10.22.2005');
        $other = $this->region('C');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1kAAAAASUVORK5CYII=');
        $first = $this->evidence($region, 'diajukan', 'PLTS-01', 'Foto pemukiman', $png);
        $second = $this->evidence($region, 'ditolak', 'PLTS-02', null, $png);
        $foreign = $this->evidence($other, 'diajukan', 'PLTS-03', 'Foto wilayah lain', $png);
        $draft = $this->evidence($region, 'draft', 'DRAFT-01', 'Foto draf', $png);
        $url = self::URL.'/'.$candidate.'/dokumentasi';

        $submission = DB::table('bukti_pengajuan')->where('id', $first)->value('pengajuan_id');
        $invalidPhotos = [];
        foreach ([
            'bukti-pengajuan/'.$submission.'0/foto.png',
            'bukti-pengajuan/'.$submission.'/folder/foto.png',
            'bukti-pengajuan/'.$submission.'/foto.pdf',
        ] as $path) {
            $invalid = ['pengajuan_id' => $submission, 'path_file' => $path, 'mime_type' => 'image/png'];
            $invalid += ['nama_file_asli' => 'invalid.png', 'ukuran_byte' => strlen($png)];
            $invalidPhotos[] = DB::table('bukti_pengajuan')->insertGetId($invalid);
        }
        $gallery = $this->getJson($url)->assertOk()->assertJsonPath('total', 2)->assertJsonCount(2, 'data');
        $expectedTicket = static function (int $evidenceId): string {
            $submissionId = DB::table('bukti_pengajuan')->where('id', $evidenceId)->value('pengajuan_id');
            $ticket = DB::table('pengajuan_plts')->where('id', $submissionId)->value('nomor_tiket');

            return $ticket ?: (string) $submissionId;
        };
        $this->assertSame($expectedTicket($second), $gallery->json('data.0.nomor_pengajuan'));
        $this->assertSame($expectedTicket($first), $gallery->json('data.1.nomor_pengajuan'));
        $gallery->assertJsonPath('data.1.diajukan_pada', '2026-12-01');
        $this->assertArrayNotHasKey('path_file', $gallery->json('data.0'));
        $this->get($url.'/'.$first)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($png);
        $this->get($url.'/'.$foreign)->assertNotFound();
        $this->get($url.'/'.$draft)->assertNotFound();
        foreach ($invalidPhotos as $invalidPhoto) {
            $this->get($url.'/'.$invalidPhoto)->assertNotFound();
        }
        $this->get(self::URL.'/'.$empty.'/dokumentasi/'.$second)->assertNotFound();
        $otherUser = $this->user('masyarakat');
        $inactiveUser = $this->user(active: false);
        foreach ([$url, $url.'/'.$first] as $endpoint) {
            $this->actingAs($otherUser)->getJson($endpoint)->assertForbidden();
            $this->actingAs($inactiveUser)->getJson($endpoint)->assertUnauthorized();
            $this->getJson($endpoint)->assertUnauthorized();
        }

        $candidateName = $this->fixtureRegionMetadata('32.10.22.2005')['name'];
        $this->browse(function (Browser $browser) use ($actor, $candidate, $empty, $candidateName) {
            $this->open($browser, $actor);
            $this->openDetail($browser, $candidate);
            $browser->waitForTextIn('[data-photo-count]', '2 foto', 45);
            $browser->scrollIntoView('[data-photo-grid]')
                ->waitUntil('Array.from(document.querySelectorAll("[data-photo-grid] img")).filter(img => img.naturalWidth > 0).length === 2', 45);
            $browser->assertSeeIn('[data-identity-values]', $candidateName);
            $browser->assertSeeIn('[data-photo-grid]', 'Foto pemukiman');
            $browser->assertSeeIn('[data-photo-grid]', 'PLTS-02');
            $browser->assertPresent('[data-photo-grid] time[datetime="2026-12-01"]');
            $browser->assertDontSeeIn('[data-photo-grid]', 'Foto wilayah lain');
            $browser->assertDontSeeIn('[data-photo-grid]', 'Foto draf');

            $browser->resize(540, 900)
                ->assertScript(
                'getComputedStyle(document.querySelector("[data-photo-grid]")).gridTemplateColumns.split(" ").length', 1,
            );
            $browser->click('[data-detail-dialog] [data-close]');
            $this->openDetail($browser, $empty);
            $browser->waitForTextIn('[data-photo-status]', 'Dokumentasi foto belum tersedia untuk wilayah ini.', 45)
                ->assertMissing('[data-photo-grid] img');
        });
    }

    public function test_identity_shows_only_the_candidates_own_village_coordinates(): void
    {
        $actor = $this->actingOfficer();
        $valid = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->whereNotNull('w.latitude')->whereNotNull('w.longitude')->orderBy('k.posisi')
            ->get(['k.id', 'w.kode_referensi', 'w.tingkat_wilayah', 'w.latitude', 'w.longitude'])
            ->map(function ($row) {
                $region = new \App\Models\Wilayah((array) $row);
                $point = $region->villageCoordinates();

                return $point === null ? null : (object) ['id' => $row->id, ...$point];
            })->filter()->take(2)->values();
        $this->assertCount(2, $valid, 'Two existing candidate regions with valid coordinates are required.');
        $invalid = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->whereNotNull('w.latitude')->whereNotNull('w.longitude')
            ->where(function ($query) {
                $query->where('w.latitude', '<', -90)->orWhere('w.latitude', '>', 90)
                    ->orWhere('w.longitude', '<', -180)->orWhere('w.longitude', '>', 180);
            })->orderBy('k.posisi')->first(['k.id']);
        $missing = DB::table('kandidat_prioritas as k')->join('wilayah as w', 'w.id', '=', 'k.wilayah_id')
            ->whereNull('w.latitude')->whereNull('w.longitude')->orderBy('k.posisi')->first(['k.id']);
        $this->assertNotNull($invalid, 'An existing invalid-coordinate candidate is required.');
        $this->assertNotNull($missing, 'An existing candidate without coordinates is required.');
        $bogor = (int) $valid[0]->id;
        $banjaran = (int) $valid[1]->id;
        $outside = (int) $invalid->id;
        $empty = (int) $missing->id;
        $bogorPoint = ['latitude' => (string) $valid[0]->latitude, 'longitude' => (string) $valid[0]->longitude];
        $banjaranPoint = ['latitude' => (string) $valid[1]->latitude, 'longitude' => (string) $valid[1]->longitude];

        $this->getJson(self::URL.'/'.$bogor)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', $bogorPoint);
        $this->getJson(self::URL.'/'.$banjaran)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', $banjaranPoint);
        $this->getJson(self::URL.'/'.$outside)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', null);
        $this->getJson(self::URL.'/'.$empty)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', null);

        $this->browse(function (Browser $browser) use ($actor, $bogor, $banjaran, $outside, $empty, $bogorPoint, $banjaranPoint) {
            $this->open($browser, $actor);
            foreach ([
                $bogor => implode(', ', $bogorPoint),
                $banjaran => implode(', ', $banjaranPoint),
                $outside => 'Belum tersedia',
                $empty => 'Belum tersedia',
            ] as $candidate => $coordinates) {
                $this->openDetail($browser, $candidate);
                $browser->assertSeeIn('[data-identity-values] div:nth-child(5) dt', 'Peringkat');
                $browser->assertSeeIn('[data-identity-values] div:nth-child(6) dt', 'Koordinat Wilayah');
                $browser->assertSeeIn('[data-identity-values] div:nth-child(6) dd', $coordinates);
                $browser->click('[data-detail-dialog] [data-close]');
            }

            (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
                'width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true,
            ]);
            $this->openDetail($browser, $banjaran);
            $browser->assertScript('window.innerWidth', 390)
                ->assertScript('getComputedStyle(document.querySelector("[data-identity-values]")).gridTemplateColumns.split(" ").length', 2);
            $browser->assertSeeIn('[data-identity-values] div:nth-child(6) dd', implode(', ', $banjaranPoint));
        });
    }

    public function test_gallery_keeps_the_page_after_a_failure_and_recovers_when_the_last_page_disappears(): void
    {
        $actor = $this->actingOfficer();
        $candidate = $this->candidate('32.10.22.2005');
        $region = $this->regionId('32.10.22.2005');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1kAAAAASUVORK5CYII=');
        $photos = [];
        for ($index = 1; $index <= 13; $index++) {
            $photo = sprintf('Foto %02d', $index);
            $photos[] = $this->evidence($region, 'diajukan', 'PLTS-'.$index, $photo, $png);
        }

        $this->browse(function (Browser $browser) use ($actor, $candidate, $photos) {
            $next = '[data-photo-pagination] [data-next]';
            $previous = '[data-photo-pagination] [data-prev]';
            $pagination = '[data-photo-pagination] [data-page-label]';
            $this->open($browser, $actor);
            $this->openDetail($browser, $candidate);
            $browser->waitForTextIn($pagination, 'Halaman 1 dari 2', 45);
            $browser->assertSeeIn('[data-photo-count]', '13 foto')->assertSeeIn('[data-photo-grid]', 'Foto 13');

            $browser->script(<<<'JS'
                const originalFetch = window.fetch;
                window.fetch = (input, options) => {
                    const url = new URL(input, location.href);
                    if (url.pathname.endsWith('/dokumentasi') && url.searchParams.get('page') === '2') {
                        window.fetch = originalFetch;
                        return Promise.reject(new Error('Koneksi uji terputus'));
                    }
                    return originalFetch(input, options);
                };
                JS);
            $browser->click($next)->waitFor('[data-photo-retry]', 45);
            $browser->assertSeeIn($pagination, 'Halaman 1 dari 2');
            $browser->assertSeeIn('[data-photo-count]', '13 foto');
            $browser->assertSeeIn('[data-photo-grid]', 'Foto 13');
            $browser->assertEnabled($next);
            $browser->click('[data-photo-retry]')->waitForTextIn($pagination, 'Halaman 2 dari 2', 90);
            $browser->assertSeeIn('[data-photo-grid]', 'Foto 01')
                ->assertScript('document.querySelectorAll("[data-photo-grid] figure").length', 1);

            $browser->click($previous)->waitForTextIn($pagination, 'Halaman 1 dari 2', 45);
            DB::table('bukti_pengajuan')->where('id', $photos[12])
                ->update(['path_file' => 'invalid/foto-'.$photos[12].'.png']);
            $this->getJson(self::URL.'/'.$candidate.'/dokumentasi?page=2')->assertOk()
                ->assertJsonPath('current_page', 1)->assertJsonPath('last_page', 1)
                ->assertJsonPath('total', 12)->assertJsonCount(12, 'data');
            $browser->click($next)->waitForTextIn('[data-photo-count]', '12 foto', 90);
            $browser->assertPresent('[data-photo-pagination][hidden]');
            $browser->assertScript('document.querySelectorAll("[data-photo-grid] figure").length', 12);
            $browser->assertDontSeeIn('[data-photo-grid]', 'Foto 13');
        });
    }

    public function test_detail_reconciles_current_submission_statuses_after_follow_up(): void
    {
        $actor = $this->actingOfficer();
        $actor = $this->user();
        $this->actingAs($actor);
        $this->allowTiDbMutations([], [$actor->id]);
        $profile = $this->prepareFollowUpAccess($actor);

        $bojonggede = $this->candidate('32.01.13.2009');
        $other = $this->candidate('32.12.24.2001');
        $empty = $this->candidate('32.10.22.2005');
        $region = $this->regionId('32.01.13.2009');
        $otherRegion = $this->regionId('32.12.24.2001');
        $emptyRegion = $this->regionId('32.10.22.2005');
        $regionMetadata = $this->fixtureRegionMetadata('32.01.13.2009');
        $regionData = DB::table('wilayah')->where('id', $region)->first(['jumlah_kk_terdampak', 'sumber_data']);
        $source = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $regionData->sumber_data)));
        $kkLabel = $source === 'dataset wilayah 2024 bersih csv periode 2024 data acuan proyek'
            && $regionData->jumlah_kk_terdampak !== null
            ? number_format($regionData->jumlah_kk_terdampak, 0, ',', '.').' KK' : 'Belum tersedia';
        $first = $this->submission($region, 'diajukan');
        $second = $this->submission($region, 'diajukan');
        $otherSubmission = $this->submission($otherRegion, 'selesai');
        foreach ([$first, $second] as $submission) {
            DB::table('inspection_assignments')->insert([
                'pengajuan_id' => $submission,
                'staff_id' => $actor->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ]);
        }
        // TiDB stores status_terkini as an enum; use only application-supported values.
        $this->submission($region, 'draft');
        $this->submission(null, 'diajukan');

        $this->assertVerificationAndFollowUpRules($first, $second, $actor, $profile);
        $detail = $this->getJson(self::URL.'/'.$bojonggede)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('indikator.jumlah_pengajuan', 2);
        $detail->assertJsonPath('indikator.jumlah_pengajuan_status_tidak_valid', 0);
        $this->browse(function (Browser $browser) use ($actor, $bojonggede, $other, $empty, $region, $otherRegion, $emptyRegion, $first, $second, $regionMetadata, $kkLabel) {
            $closeDetail = '[data-detail-dialog] [data-close]';
            $countCell = '[data-candidate-id="'.$bojonggede.'"] [data-submission-total]';
            $this->open($browser, $actor);
            $this->showCandidateRow($browser, $bojonggede);
            $browser->assertSeeIn($countCell, '2');
            $this->openDetail($browser, $other);
            $this->assertSubmissionCounts($browser, $otherRegion, [0, 0, 0, 0, 1, 0]);
            $browser->click($closeDetail);
            $this->openDetail($browser, $bojonggede);
            $browser->assertSeeIn('[data-identity-values]', $regionMetadata['name']);
            $browser->assertPresent('[data-submission-warning][hidden]');
            $this->assertSubmissionCounts($browser, $region, [2, 0, 0, 0, 0, 0]);

            $this->followUpSubmission($first, 'diajukan', 'diverifikasi');
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $first, 'status_terkini' => 'diverifikasi']);
            $this->postJson(route('pemerintah.tindak-lanjut.store', $first), [
                'status_awal' => 'diajukan', 'tindakan' => 'diverifikasi',
            ])->assertUnprocessable()->assertJsonValidationErrors('tindakan');
            $browser->click($closeDetail);
            $this->openDetail($browser, $bojonggede);
            $this->assertSubmissionCounts($browser, $region, [1, 0, 1, 0, 0, 0]);

            $this->followUpSubmission($second, 'diajukan', 'ditolak');
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $second, 'status_terkini' => 'ditolak']);
            $browser->click($closeDetail)->refresh();
            $this->openDetail($browser, $bojonggede);
            $this->assertSubmissionCounts($browser, $region, [0, 0, 1, 0, 0, 1]);
            $this->followUpSubmission($first, 'diverifikasi', 'diproses');
            $browser->click($closeDetail);
            $this->openDetail($browser, $bojonggede);
            $this->assertSubmissionCounts($browser, $region, [0, 0, 0, 1, 0, 1]);
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', $kkLabel);

            $browser->click($closeDetail);
            $this->openDetail($browser, $other);
            $this->assertSubmissionCounts($browser, $otherRegion, [0, 0, 0, 0, 1, 0]);
            $browser->assertPresent('[data-submission-warning][hidden]')->click($closeDetail);
            $this->openDetail($browser, $empty);
            $this->assertSubmissionCounts($browser, $emptyRegion, [0, 0, 0, 0, 0, 0]);

            $browser->click($closeDetail)->assertSeeIn($countCell, '2');
            $this->submission($region, 'diajukan');
            $this->openDetail($browser, $bojonggede);
            $this->assertSubmissionCounts($browser, $region, [1, 0, 0, 1, 0, 1]);
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', $kkLabel);
            $browser->click($closeDetail);
            foreach ([$bojonggede => '3', $other => '1', $empty => '0'] as $candidateId => $total) {
                $this->showCandidateRow($browser, (int) $candidateId);
                $browser->assertSeeIn('[data-candidate-id="'.$candidateId.'"] [data-submission-total]', $total);
            }

            $browser->visit(route('pemerintah.dashboard', ['year' => 2026], false));
            $this->assertDashboardMatchesCurrentDatabase($browser);
        });

        $this->assertDatabaseHas('pengajuan_plts', ['id' => $otherSubmission, 'status_terkini' => 'selesai']);
        $this->assertDatabaseMissing('riwayat_status_pengajuan', ['pengajuan_id' => $otherSubmission, 'jenis_tindakan' => 'tindak_lanjut']);
        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'pengajuan_id' => $second, 'jenis_tindakan' => 'tindak_lanjut', 'diubah_oleh' => $actor->id,
            'status_sebelumnya' => 'diajukan', 'status_baru' => 'ditolak', 'catatan' => 'Alasan verifikasi pengujian.',
        ]);
        $this->assertSame(3, DB::table('riwayat_status_pengajuan')->whereIn('pengajuan_id', [$first, $second])
            ->where('jenis_tindakan', 'tindak_lanjut')->count());
    }

    private function assertVerificationAndFollowUpRules(int $first, int $second, User $actor, int $profile): void
    {
        $store = route('pemerintah.tindak-lanjut.store', $first);
        $confirm = ['status_awal' => 'diajukan', 'tindakan' => 'diverifikasi'];
        $this->put(route('pemerintah.verifikasi.save', $first), ['outcome' => 'layak'])
            ->assertRedirect(route('pemerintah.verifikasi.show', $first))->assertSessionHasNoErrors();
        $verification = app(FinalVerification::class);
        $this->assertNull($verification->outcomeFor($first));
        $this->assertNull($verification->outcomeFor($second));
        $this->postJson($store, $confirm)->assertUnprocessable()->assertJsonValidationErrors('tindakan');

        $this->putJson(route('pemerintah.verifikasi.finalize', $second), ['outcome' => 'tidak_layak'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        foreach ([$first => 'layak', $second => 'tidak_layak'] as $submission => $result) {
            $this->put(route('pemerintah.verifikasi.finalize', $submission), [
                'outcome' => $result, 'reason' => $result === 'tidak_layak' ? 'Hasil pemeriksaan uji.' : null,
            ])->assertRedirect(route('pemerintah.verifikasi.show', $submission))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('verification_results', [
                'pengajuan_id' => $submission, 'outcome' => $result, 'is_final' => true, 'finalized_by' => $actor->id,
            ]);
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'status_terkini' => 'diajukan']);
            $this->assertDatabaseHas('riwayat_status_pengajuan', [
                'pengajuan_id' => $submission, 'jenis_tindakan' => 'hasil_verifikasi',
                'status_sebelumnya' => 'diajukan', 'status_baru' => 'diajukan',
            ]);
        }
        $this->assertSame(FinalVerification::SUPPORTS_CONTINUATION, $verification->outcomeFor($first));
        $this->assertSame(FinalVerification::SUPPORTS_REJECTION, $verification->outcomeFor($second));
        $this->get(route('pemerintah.tindak-lanjut.show', $first))->assertOk()->assertSee('Konfirmasi verifikasi');
        $this->get(route('pemerintah.tindak-lanjut.show', $second))->assertOk()->assertSee('Tolak pengajuan');

        $unassigned = $this->user();
        $this->actingAs($unassigned)->postJson($store, $confirm)->assertForbidden();
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $unassigned->id, 'profile_id' => $profile, 'assigned_at' => now(),
        ]);
        $this->postJson($store, $confirm)->assertForbidden();
        $this->putJson(route('pemerintah.verifikasi.finalize', $first), ['outcome' => 'layak'])->assertForbidden();
        $this->actingAs($actor);

        $this->postJson($store, ['status_awal' => 'diajukan', 'tindakan' => 'diproses'])
            ->assertUnprocessable()->assertJsonValidationErrors('tindakan');
        $this->postJson(route('pemerintah.tindak-lanjut.store', $second), ['status_awal' => 'diajukan', 'tindakan' => 'ditolak'])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->assertDatabaseMissing('riwayat_status_pengajuan', [
            'pengajuan_id' => $first, 'jenis_tindakan' => 'tindak_lanjut',
        ]);
        $this->assertDatabaseMissing('riwayat_status_pengajuan', [
            'pengajuan_id' => $second, 'jenis_tindakan' => 'tindak_lanjut',
        ]);
    }

    private function assertDashboardMatchesCurrentDatabase(Browser $browser): void
    {
        $firstSubmissions = DB::table('riwayat_status_pengajuan')->select('pengajuan_id')
            ->selectRaw('MIN(created_at) AS submitted_at')
            ->where('jenis_tindakan', 'pengajuan_baru')->where('status_baru', 'diajukan')
            ->groupBy('pengajuan_id');
        $actual = DB::table('pengajuan_plts as p')
            ->joinSub($firstSubmissions, 'first_submission', 'first_submission.pengajuan_id', '=', 'p.id')
            ->where('first_submission.submitted_at', '>=', '2026-01-01 00:00:00')
            ->where('first_submission.submitted_at', '<', '2027-01-01 00:00:00')
            ->whereIn('p.status_terkini', array_keys(GovernmentDashboard::STATUSES))
            ->selectRaw('p.status_terkini, COUNT(*) AS total')->groupBy('p.status_terkini')->pluck('total', 'p.status_terkini');
        $total = 0;
        $browser->waitUntil('document.querySelector("[data-government-dashboard]")?.dataset.state === "ready"', 90)
            ->waitFor('[data-gov-status-rows]', 45);
        foreach (GovernmentDashboard::STATUSES as $status => $label) {
            $count = (int) ($actual[$status] ?? 0);
            $total += $count;
            $browser->assertSeeIn(
                '[data-gov-status-rows] tr[data-status="'.$status.'"]',
                number_format($count, 0, ',', '.').' pengajuan',
            );
        }
        $browser->assertSeeIn('[data-gov-chart-total]', number_format($total, 0, ',', '.'));
    }

    private function followUpSubmission(int $submission, string $previous, string $next): void
    {
        $this->post(route('pemerintah.tindak-lanjut.store', $submission), [
            'status_awal' => $previous, 'tindakan' => $next,
            'alasan' => $next === 'ditolak' ? 'Alasan verifikasi pengujian.' : null,
        ])->assertRedirect(route('pemerintah.tindak-lanjut.show', $submission));
    }

    private function assertSubmissionCounts(Browser $browser, int $region, array $expected): void
    {
        $statuses = ['diajukan', 'diperiksa', 'diverifikasi', 'diproses', 'selesai', 'ditolak'];
        $counts = DB::table('pengajuan_plts')->where('wilayah_id', $region)->whereIn('status_terkini', $statuses)
            ->selectRaw('status_terkini, COUNT(*) AS jumlah')->groupBy('status_terkini')->pluck('jumlah', 'status_terkini');
        $this->assertSame($expected, array_map(fn ($status) => (int) ($counts[$status] ?? 0), $statuses));
        $browser->assertScript(
            'Array.from(document.querySelectorAll("[data-submission-values] dt"), label => label.textContent)',
            ['Diajukan', 'Diperiksa', 'Diverifikasi', 'Diproses', 'Selesai', 'Ditolak'],
        )
            ->assertScript(
            'Array.from(document.querySelectorAll("[data-submission-values] dd"), value => Number(value.textContent))',
            $expected,
        );
        $browser->assertSeeIn('[data-needs-values]', array_sum($expected).' pengajuan');
    }

    private function regionId(string $code): int
    {
        return $this->fixtureRegionId($code)
            ?? throw new \RuntimeException('The test-owned authentic master region fixture was not prepared.');
    }

    private function evidence(int $region, string $status, string $ticket, ?string $description, string $png): int
    {
        $submission = $this->submission($region, $status, $ticket);
        $path = 'bukti-pengajuan/'.$submission.'/foto.png';
        Storage::disk('r2')->put($path, $png);

        $evidence = [
            'pengajuan_id' => $submission, 'path_file' => $path,
            'mime_type' => 'image/png', 'keterangan' => $description,
        ];
        $evidence += ['nama_file_asli' => 'foto.png', 'ukuran_byte' => strlen($png)];

        return DB::table('bukti_pengajuan')->insertGetId($evidence);
    }

    private function prepareFollowUpAccess($actor): int
    {
        $name = $this->fixtureToken.'-Follow Up';
        $profile = DB::table('staff_access_profiles')->insertGetId([
            'name' => $name, 'name_key' => StaffPermissionCatalog::key($name),
            'description' => 'Profile fixture khusus TC04 PBI-20',
            'is_active' => 1, 'ever_assigned' => 1, 'version' => 1,
        ]);
        $this->ownedProfiles[] = (int) $profile;
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $actor->id, 'profile_id' => $profile, 'assigned_by' => null, 'assigned_at' => now(),
        ]);
        DB::table('staff_profile_permissions')->insert([
            ['profile_id' => $profile, 'permission_code' => StaffPermissionCatalog::FOLLOW_UP],
            ['profile_id' => $profile, 'permission_code' => 'dashboard.view'],
            ['profile_id' => $profile, 'permission_code' => 'verifikasi.view'],
            ['profile_id' => $profile, 'permission_code' => 'verifikasi.manage'],
        ]);
        Event::fake([PengajuanStatusChanged::class]);

        return $profile;
    }
}
