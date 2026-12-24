<?php

namespace Tests\Browser\PBI18;

use App\Services\Pengajuan\LocationCatalog;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\ReviewBrowser;
use Tests\Support\SubmissionFixture;

final class TC1813Test extends PBI18TestCase
{
    /** TC-18-13 · Satu akun membuat dua pengajuan melalui formulir asli. */
    public function test_tc_18_13_one_citizen_submits_two_applications(): void
    {
        $owner = $this->fixture['society'];
        $catalog = app(LocationCatalog::class);
        $locations = $this->eligibleLocations($catalog);
        $photo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tc1813-'.Str::uuid().'.png';

        try {
            $this->assertNotFalse(file_put_contents($photo, SubmissionFixture::png()));

            $this->browse(function (Browser $browser) use ($owner, $catalog, $locations, $photo) {
                $browser->loginAs($owner)->visit('/pengajuan/lokasi');
                $tickets = [];
                $ids = [];

                foreach ($locations as $index => $location) {
                    $sequence = $index + 1;
                    $location['alamat'] = 'Lokasi sintetis TC-18-13, pengajuan '.$sequence;
                    $address = $catalog->address($location);

                    if ($browser instanceof ReviewBrowser) {
                        $browser->explain("Lengkapi pengajuan {$sequence} memakai akun warga yang sama.");
                    }
                    $browser->waitUntil('document.querySelector("#kabupaten").disabled === false', 30)
                        ->select('kabupaten', $location['kabupaten'])
                        ->waitUntil('document.querySelector("#kecamatan").disabled === false', 30)
                        ->select('kecamatan', $location['kecamatan'])
                        ->waitUntil('document.querySelector("#desa").disabled === false', 30)
                        ->select('desa', $location['desa'])
                        ->type('alamat', $location['alamat'])
                        ->waitUntil('document.querySelector("[data-location-next]").disabled === false', 30)
                        ->press('Lanjut ke bukti foto')
                        ->waitForLocation('/pengajuan/lokasi/bukti', 30)
                        ->assertSee('Tunjukkan kondisi di lapangan');

                    $draft = DB::table('pengajuan_plts')->where('user_id', $owner->id)
                        ->where('status_terkini', 'draft')->sole();
                    $id = (int) $draft->id;
                    $this->assertDatabaseHas('lokasi_pengajuan', [
                        'pengajuan_id' => $id, 'alamat_deskriptif' => $address,
                    ]);

                    if ($browser instanceof ReviewBrowser) {
                        $browser->explain('Pilih berkas PNG sintetis sebagai bukti uji, lalu unggah melalui formulir asli.');
                    }
                    $browser->attach('#photos', $photo)
                        ->waitUntil('document.querySelector("[data-evidence-submit]").disabled === false', 30)
                        ->press('Unggah foto')
                        ->waitForText('1 foto bukti berhasil disimpan.', 60)
                        ->clickLink('Lanjut ke ringkasan')
                        ->waitForLocation('/pengajuan/lokasi/ringkasan', 30)
                        ->assertSee($location['alamat'])
                        ->assertSee(basename($photo))
                        ->check('#pernyataan')
                        ->press('Kirim pengajuan')
                        ->waitForLocation('/pengajuan/lokasi/terkirim/'.$id, 30)
                        ->assertSee('Pengajuan berhasil dikirim');

                    $this->trackSubmission($id);
                    $row = DB::table('pengajuan_plts')->where('id', $id)->sole();
                    $this->assertSame((int) $owner->id, (int) $row->user_id);
                    $this->assertSame('diajukan', $row->status_terkini);
                    $this->assertStringStartsWith('PLTS-', $row->nomor_tiket);
                    $browser->assertSeeIn('.submission-ticket', $row->nomor_tiket);
                    $this->assertDatabaseHas('bukti_pengajuan', [
                        'pengajuan_id' => $id, 'nama_file_asli' => basename($photo), 'mime_type' => 'image/png',
                    ]);
                    $this->assertSame(1, DB::table('bukti_pengajuan')->where('pengajuan_id', $id)->count());
                    $this->assertDatabaseHas('riwayat_status_pengajuan', [
                        'pengajuan_id' => $id, 'diubah_oleh' => $owner->id,
                        'status_sebelumnya' => null, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru',
                    ]);
                    $this->assertState($id, 'diajukan', 1);
                    $ids[] = $id;
                    $tickets[] = $row->nomor_tiket;

                    $browser->clickLink('Kembali ke riwayat pengajuan')
                        ->waitForLocation('/pengajuan/riwayat', 30)
                        ->assertSee($row->nomor_tiket);

                    if ($sequence === 1) {
                        $browser->clickLink('Pengajuan Baru')->waitForLocation('/pengajuan/lokasi', 30);
                    }
                }

                $this->assertCount(2, array_unique($ids));
                $this->assertCount(2, array_unique($tickets));
                $this->assertSame(2, DB::table('pengajuan_plts')->where('user_id', $owner->id)->count());
                $browser->assertSee($tickets[0])->assertSee($tickets[1])
                    ->screenshot('TC1813-dua-pengajuan');

                // Initial submission is not a follow-up status change (PBI-18).
                $this->assertSame(0, DB::table('notifikasi')->where('user_id', $owner->id)->count());
                $browser->visit('/notifikasi')->waitForText('Kotak masuk kosong', 30)
                    ->assertSeeIn('@jumlah-belum-dibaca', '0 belum dibaca');

                // Only prepare supporting review fixtures; both actual submissions stay Diajukan.
                $this->prepareStaffReview($ids);
            });
        } finally {
            if (is_file($photo)) {
                unlink($photo);
            }
        }
    }

    private function eligibleLocations(LocationCatalog $catalog): array
    {
        $blocked = DB::table('wilayah')->where('kondisi_listrik', 'sudah_berlistrik')
            ->pluck('kode_referensi')->map(fn ($code) => (string) $code)->all();
        $districts = array_unique(array_merge(['3205'], array_map('strval', array_keys($catalog->districts()))));
        $locations = [];

        foreach ($districts as $district) {
            foreach ($catalog->villages($district) as $village) {
                if (in_array($village['code'], $blocked, true)) {
                    continue;
                }
                $candidate = [
                    'kabupaten' => $district, 'kecamatan' => $village['subdistrict'],
                    'desa' => $village['code'], 'alamat' => 'Lokasi sintetis TC-18-13',
                ];
                if ($catalog->addressFields($catalog->address($candidate))['desa'] !== $candidate['desa']) {
                    continue;
                }
                $locations[$candidate['desa']] = $candidate;
                if (count($locations) === 2) {
                    return array_values($locations);
                }
            }
        }

        $this->fail('Tidak tersedia dua desa yang memenuhi aturan pengajuan di database uji tim.');
    }

    private function prepareStaffReview(array $ids): void
    {
        $staff = $this->fixture['staff']->id;
        DB::transaction(function () use ($ids, $staff) {
            DB::table('staff_profile_permissions')->insertOrIgnore([
                'profile_id' => $this->fixture['profile'], 'permission_code' => StaffPermissionCatalog::FOLLOW_UP,
            ]);
            foreach ($ids as $id) {
                DB::table('inspection_assignments')->insert([
                    'pengajuan_id' => $id, 'staff_id' => $staff, 'assigned_by' => $staff, 'assigned_at' => now(),
                ]);
                DB::table('verification_results')->insert([
                    'pengajuan_id' => $id, 'outcome' => self::CONTINUE, 'is_final' => true,
                    'saved_by' => $staff, 'saved_at' => now(),
                    'finalized_by' => $staff, 'finalized_at' => now(),
                ]);
            }
        });
    }
}
