<?php

namespace Tests\Browser\PBI20;

use App\Events\PengajuanStatusChanged;
use App\Models\User;
use App\Services\Pengajuan\FinalVerification;
use App\Services\StaffPermissionCatalog;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class TC_PBI20_04_MelihatDetailDanIndikatorKandidatTest extends DuskTestCase
{
    use PBI20DuskSupport;

    public function test_tc_pbi20_04(): void
    {
        $actor = $this->actingOfficer();
        $reported = $this->candidate('32.05.30.2010');
        $missing = $this->candidate('B');
        $wilayah = DB::table('wilayah')->where('kode_referensi', '32.05.30.2010');
        $wilayah->update([
            'kondisi_listrik' => 'akses_terbatas',
            'jumlah_kk_terdampak' => 0,
            'sumber_data' => 'Dataset_Wilayah_2024_Bersih.csv; periode 2024; data acuan proyek',
        ]);
        DB::table('pengajuan_plts')->insert(['wilayah_id' => $wilayah->value('id'), 'status_terkini' => 'diajukan']);

        $this->browse(function (Browser $browser) use ($actor, $reported, $missing) {
            $this->open($browser, $actor);
            $browser->assertSeeIn('.pbi20-source', 'dataset acuan 2024');
            $this->openDetail($browser, $reported);
            $browser->assertSeeIn('[data-identity-values]', '32.05.30.2010');
            $browser->assertSeeIn('[data-identity-values]', 'Kabupaten Garut');
            $browser->assertSeeIn('[data-identity-values]', 'Kecamatan');
            $browser->assertSeeIn('#pbi20-needs-title', 'Data Prioritas');
            $browser->assertSeeIn('[data-needs-values]', '1 pengajuan');
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', '0 KK');
            $browser->assertSeeIn('[data-submission-values] div:first-child dt', 'Diajukan');
            $browser->assertSeeIn('[data-submission-values] div:first-child dd', '1');
            $browser->assertDontSeeIn('[data-detail-content]', 'Sumber data');

            foreach (['Jarak Jaringan', 'Akses Jalan', 'Potensi Surya'] as $label) {
                $browser->assertDontSeeIn('[data-detail-content]', $label);
            }
            $browser->click('[data-detail-dialog] [data-close]');
            $this->openDetail($browser, $missing);
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', 'Belum tersedia')
                ->assertSeeIn('[data-needs-values]', '0 pengajuan');
        });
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
            $invalidPhotos[] = DB::table('bukti_pengajuan')->insertGetId([
                'pengajuan_id' => $submission, 'path_file' => $path, 'mime_type' => 'image/png',
            ]);
        }
        $gallery = $this->getJson($url)->assertOk()->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nomor_pengajuan', 'PLTS-02')->assertJsonPath('data.1.nomor_pengajuan', 'PLTS-01')
            ->assertJsonPath('data.1.diajukan_pada', '2026-12-01');
        $this->assertArrayNotHasKey('path_file', $gallery->json('data.0'));
        $this->get($url.'/'.$first)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($png);
        $this->get($url.'/'.$foreign)->assertNotFound();
        $this->get($url.'/'.$draft)->assertNotFound();
        foreach ($invalidPhotos as $invalidPhoto) {
            $this->get($url.'/'.$invalidPhoto)->assertNotFound();
        }
        $this->get(self::URL.'/'.$empty.'/dokumentasi/'.$second)->assertNotFound();
        foreach ([$url, $url.'/'.$first] as $endpoint) {
            $this->actingAs($this->user('masyarakat'))->getJson($endpoint)->assertForbidden();
            $this->actingAs($this->user(active: false))->getJson($endpoint)->assertUnauthorized();
            $this->getJson($endpoint)->assertUnauthorized();
        }

        $this->browse(function (Browser $browser) use ($actor, $candidate, $empty) {
            $this->open($browser, $actor);
            $this->openDetail($browser, $candidate);
            $browser->waitForTextIn('[data-photo-count]', '2 foto');
            $browser->scrollIntoView('[data-photo-grid]')
                ->waitUntil('Array.from(document.querySelectorAll("[data-photo-grid] img")).filter(img => img.naturalWidth > 0).length === 2');
            $browser->assertSeeIn('[data-identity-values]', 'Banjaran');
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
            $browser->waitForTextIn('[data-photo-status]', 'Dokumentasi foto belum tersedia untuk wilayah ini.')
                ->assertMissing('[data-photo-grid] img');
        });
    }

    public function test_identity_shows_only_the_candidates_own_village_coordinates(): void
    {
        $actor = $this->actingOfficer();
        $bogor = $this->candidate('32.12.24.2001');
        $banjaran = $this->candidate('32.10.22.2005');
        $outside = $this->candidate('32.01.13.2009');
        $empty = $this->candidate('32.05.30.2010');
        DB::table('wilayah')->where('kode_referensi', '32.12.24.2001')->update([
            'latitude' => '-6.3361334', 'longitude' => '107.9252391',
        ]);
        DB::table('wilayah')->where('kode_referensi', '32.10.22.2005')->update([
            'latitude' => '-6.9640597', 'longitude' => '108.3126996',
        ]);
        DB::table('wilayah')->where('kode_referensi', '32.01.13.2009')->update([
            'latitude' => '-6.3361334', 'longitude' => '107.9252391',
        ]);

        $this->getJson(self::URL.'/'.$bogor)->assertOk()
            ->assertJsonPath('indikator.koordinat_wilayah', ['latitude' => '-6.3361334', 'longitude' => '107.9252391']);
        $this->getJson(self::URL.'/'.$outside)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', null);
        $this->getJson(self::URL.'/'.$empty)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', null);
        $emptyRegion = DB::table('wilayah')->where('kode_referensi', '32.05.30.2010');
        foreach ([
            ['latitude' => '-6.3', 'longitude' => null],
            ['latitude' => '-91', 'longitude' => '107.9'],
            ['latitude' => 'invalid', 'longitude' => '107.9'],
        ] as $point) {
            $emptyRegion->update($point);
            $this->getJson(self::URL.'/'.$empty)->assertOk()->assertJsonPath('indikator.koordinat_wilayah', null);
        }

        $this->browse(function (Browser $browser) use ($actor, $bogor, $banjaran, $outside, $empty) {
            $this->open($browser, $actor);
            foreach ([
                $bogor => '-6.3361334, 107.9252391',
                $banjaran => '-6.9640597, 108.3126996',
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
            $browser->assertSeeIn('[data-identity-values] div:nth-child(6) dd', '-6.9640597, 108.3126996');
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
            $browser->waitForTextIn($pagination, 'Halaman 1 dari 2');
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
            $browser->click($next)->waitFor('[data-photo-retry]');
            $browser->assertSeeIn($pagination, 'Halaman 1 dari 2');
            $browser->assertSeeIn('[data-photo-count]', '13 foto');
            $browser->assertSeeIn('[data-photo-grid]', 'Foto 13');
            $browser->assertEnabled($next);
            $browser->click('[data-photo-retry]')->waitForTextIn($pagination, 'Halaman 2 dari 2');
            $browser->assertSeeIn('[data-photo-grid]', 'Foto 01')
                ->assertScript('document.querySelectorAll("[data-photo-grid] figure").length', 1);

            $browser->click($previous)->waitForTextIn($pagination, 'Halaman 1 dari 2');
            DB::table('bukti_pengajuan')->where('id', $photos[12])->update(['path_file' => 'invalid/foto.png']);
            $this->getJson(self::URL.'/'.$candidate.'/dokumentasi?page=2')->assertOk()
                ->assertJsonPath('current_page', 1)->assertJsonPath('last_page', 1)
                ->assertJsonPath('total', 12)->assertJsonCount(12, 'data');
            $browser->click($next)->waitForTextIn('[data-photo-count]', '12 foto');
            $browser->assertPresent('[data-photo-pagination][hidden]');
            $browser->assertScript('document.querySelectorAll("[data-photo-grid] figure").length', 12);
            $browser->assertDontSeeIn('[data-photo-grid]', 'Foto 13');
        });
    }

    public function test_detail_reconciles_current_submission_statuses_after_follow_up(): void
    {
        $actor = $this->actingOfficer();
        $profile = $this->prepareFollowUpAccess($actor);

        $bojonggede = $this->candidate('32.01.13.2009');
        $other = $this->candidate('32.12.24.2001');
        $empty = $this->candidate('32.10.22.2005');
        $region = $this->regionId('32.01.13.2009');
        DB::table('wilayah')->where('id', $region)->update([
            'nama_wilayah' => 'BOJONGGEDE',
            'alamat_deskriptif' => 'Bojonggede, Kabupaten Bogor, Jawa Barat',
            'jumlah_kk_terdampak' => 6,
            'sumber_data' => 'Dataset_Wilayah_2024_Bersih.csv | periode 2024 | data acuan proyek',
        ]);
        $first = DB::table('pengajuan_plts')->insertGetId(['wilayah_id' => $region, 'status_terkini' => 'diajukan']);
        $second = DB::table('pengajuan_plts')->insertGetId(['wilayah_id' => $region, 'status_terkini' => 'diajukan']);
        $otherSubmission = DB::table('pengajuan_plts')->insertGetId([
            'wilayah_id' => $this->regionId('32.12.24.2001'), 'status_terkini' => 'selesai',
        ]);
        foreach ([$first, $second] as $submission) {
            DB::table('inspection_assignments')->insert([
                'pengajuan_id' => $submission,
                'staff_id' => $actor->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ]);
        }
        foreach ([$first, $second, $otherSubmission] as $submission) {
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $submission, 'jenis_tindakan' => 'pengajuan_baru',
                'status_baru' => 'diajukan', 'created_at' => '2026-12-01 10:00:00',
            ]);
        }
        DB::table('pengajuan_plts')->insert([
            ['wilayah_id' => $region, 'status_terkini' => 'draft'],
            ['wilayah_id' => $region, 'status_terkini' => null],
            ['wilayah_id' => $region, 'status_terkini' => ''],
            ['wilayah_id' => $region, 'status_terkini' => 'status_lama'],
            ['wilayah_id' => null, 'status_terkini' => 'diajukan'],
        ]);

        $this->assertVerificationAndFollowUpRules($first, $second, $actor, $profile);
        $this->getJson(self::URL.'/'.$bojonggede)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('indikator.jumlah_pengajuan', 2)
            ->assertJsonPath('indikator.jumlah_pengajuan_status_tidak_valid', 3);
        $this->browse(function (Browser $browser) use ($actor, $bojonggede, $other, $empty, $region, $first, $second) {
            $closeDetail = '[data-detail-dialog] [data-close]';
            $countCell = '[data-candidate-id="'.$bojonggede.'"] [data-submission-total]';
            $this->open($browser, $actor);
            $browser->assertSeeIn($countCell, '2');
            $this->openDetail($browser, $other);
            $this->assertSubmissionCounts($browser, $this->regionId('32.12.24.2001'), [0, 0, 0, 0, 1, 0]);
            $browser->click($closeDetail);
            $this->openDetail($browser, $bojonggede);
            $browser->assertSeeIn('[data-identity-values]', 'BOJONGGEDE')
                ->assertSeeIn('[data-submission-warning]', '3 pengajuan berstatus kosong atau tidak dikenal dikecualikan dari total.');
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
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', '6 KK');

            $browser->click($closeDetail);
            $this->openDetail($browser, $other);
            $this->assertSubmissionCounts($browser, $this->regionId('32.12.24.2001'), [0, 0, 0, 0, 1, 0]);
            $browser->assertPresent('[data-submission-warning][hidden]')->click($closeDetail);
            $this->openDetail($browser, $empty);
            $this->assertSubmissionCounts($browser, $this->regionId('32.10.22.2005'), [0, 0, 0, 0, 0, 0]);

            $browser->click($closeDetail)->assertSeeIn($countCell, '2');
            DB::table('pengajuan_plts')->insert(['wilayah_id' => $region, 'status_terkini' => 'diajukan']);
            $this->openDetail($browser, $bojonggede);
            $this->assertSubmissionCounts($browser, $region, [1, 0, 0, 1, 0, 1]);
            $browser->assertSeeIn('[data-needs-values] div:first-child dd', '6 KK');
            $browser->click($closeDetail);
            $browser->assertSeeIn($countCell, '3')
                ->assertScript(
                'Array.from(document.querySelectorAll("[data-rows] tr"), row => [Number(row.dataset.candidateId), Number(row.querySelector("[data-submission-total]").textContent)])',
                [[$bojonggede, 3], [$other, 1], [$empty, 0]],
            );

            $browser->visit(route('pemerintah.dashboard', ['year' => 2026], false))
                ->waitForTextIn('[data-gov-status-rows] tr[data-status="diproses"]', '1 pengajuan', 10);
            $browser->assertSeeIn('[data-gov-status-rows] tr[data-status="ditolak"]', '1 pengajuan');
            $browser->assertSeeIn('[data-gov-status-rows] tr[data-status="selesai"]', '1 pengajuan');
            $browser->assertSeeIn('[data-gov-status-rows] tr[data-status="diajukan"]', '0 pengajuan');
            $browser->assertSeeIn('[data-gov-chart-total]', '3');
        });

        $this->assertDatabaseHas('pengajuan_plts', ['id' => $otherSubmission, 'status_terkini' => 'selesai']);
        $this->assertDatabaseMissing('riwayat_status_pengajuan', ['pengajuan_id' => $otherSubmission, 'jenis_tindakan' => 'tindak_lanjut']);
        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'pengajuan_id' => $second, 'jenis_tindakan' => 'tindak_lanjut', 'diubah_oleh' => $actor->id,
            'status_sebelumnya' => 'diajukan', 'status_baru' => 'ditolak', 'catatan' => 'Alasan verifikasi pengujian.',
        ]);
        $this->assertSame(3, DB::table('riwayat_status_pengajuan')->where('jenis_tindakan', 'tindak_lanjut')->count());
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
            ->assertRedirect();
        $draft = DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $second)->sole();
        $this->postJson(route('pemerintah.tindak-lanjut.apply', [$second, $draft->id]), ['versi' => $draft->versi])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->delete(route('pemerintah.tindak-lanjut.destroy', [$second, $draft->id]), ['versi' => $draft->versi])
            ->assertRedirect();
        $this->assertDatabaseMissing('riwayat_status_pengajuan', ['jenis_tindakan' => 'tindak_lanjut']);
    }

    private function followUpSubmission(int $submission, string $previous, string $next): void
    {
        $this->post(route('pemerintah.tindak-lanjut.store', $submission), [
            'status_awal' => $previous, 'tindakan' => $next,
            'alasan' => $next === 'ditolak' ? 'Alasan verifikasi pengujian.' : null,
        ])->assertRedirect(route('pemerintah.tindak-lanjut.show', $submission));
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'status_terkini' => $previous]);
        $draft = DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $submission)->where('aktif', true)->sole();
        $this->post(route('pemerintah.tindak-lanjut.apply', [$submission, $draft->id]), ['versi' => $draft->versi])
            ->assertRedirect(route('pemerintah.tindak-lanjut.show', $submission))->assertSessionHasNoErrors();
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
        return DB::table('wilayah')->where('kode_referensi', $code)->value('id');
    }

    private function evidence(int $region, string $status, string $ticket, ?string $description, string $png): int
    {
        $submission = DB::table('pengajuan_plts')->insertGetId([
            'wilayah_id' => $region, 'status_terkini' => $status, 'nomor_tiket' => $ticket,
        ]);
        if ($status === 'diajukan') {
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $submission, 'jenis_tindakan' => 'pengajuan_baru',
                'status_baru' => 'diajukan', 'created_at' => '2026-12-01 10:00:00',
            ]);
        }
        $path = 'bukti-pengajuan/'.$submission.'/foto.png';
        Storage::disk('r2')->put($path, $png);

        return DB::table('bukti_pengajuan')->insertGetId([
            'pengajuan_id' => $submission, 'path_file' => $path, 'mime_type' => 'image/png', 'keterangan' => $description,
        ]);
    }

    private function prepareFollowUpAccess($actor): int
    {
        $profile = DB::table('staff_access_profiles')->insertGetId([
            'name' => 'Petugas Pemerintah', 'name_key' => StaffPermissionCatalog::key('Petugas Pemerintah'),
        ]);
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $actor->id, 'profile_id' => $profile, 'assigned_at' => now(),
        ]);
        foreach ([
            '2026_12_01_000001_create_inspection_assignments.php',
            '2026_12_01_000002_create_verification_results.php',
            '2026_12_01_000002_register_follow_up_permission.php',
            '2026_12_22_000001_create_tindak_lanjut_pengajuan.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('staff_profile_permissions')->insert([
            ['profile_id' => $profile, 'permission_code' => StaffPermissionCatalog::FOLLOW_UP],
            ['profile_id' => $profile, 'permission_code' => 'dashboard.view'],
        ]);
        Schema::create('progres_elektrifikasi', function (Blueprint $table) {
            $table->unsignedBigInteger('wilayah_id');
            $table->string('status');
            $table->date('tanggal_progres');
        });
        Event::fake([PengajuanStatusChanged::class]);

        return $profile;
    }
}
