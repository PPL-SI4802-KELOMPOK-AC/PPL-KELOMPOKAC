<?php

namespace Tests\Browser\PBI18;

use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\ReviewBrowser;
use Tests\Support\SubmissionFixture;
use Tests\Support\TidbTeamDuskTestCase;

final class TC1813Test extends TidbTeamDuskTestCase
{
    private const EMAIL = 'warga-tc1813@tim-uji.example.test';
    private const NAME = 'Warga Uji Tetap TC-18-13';

    // This preparation case is intentionally fast; other PBI cases retain demo delays.
    protected function newBrowser($driver): ReviewBrowser
    {
        return new ReviewBrowser($driver, 0, 0);
    }

    /** TC-18-13 · Satu akun tetap membuat satu pengajuan melalui formulir asli. */
    public function test_tc_18_13_fixed_citizen_submits_one_application(): void
    {
        $this->assertTeamDatabase();
        $password = env('DUSK_TC1813_PASSWORD');
        $this->assertTrue(is_string($password) && strlen($password) >= 12,
            'Isi DUSK_TC1813_PASSWORD (minimal 12 karakter) di .env lokal sebelum menjalankan TC-18-13.');
        $owner = $this->fixedAccount($password);
        $owned = DB::table('pengajuan_plts')->where('user_id', $owner->id);
        $this->assertFalse((clone $owned)->where('status_terkini', 'draft')->exists(),
            'Akun tetap masih punya draf. Selesaikan draf lama lewat web uji sebelum menjalankan TC-18-13 lagi.');
        $before = (clone $owned)->count();
        $catalog = app(LocationCatalog::class);
        $location = $this->eligibleLocation($catalog);
        $location['alamat'] = 'Lokasi sintetis TC-18-13 '.Str::upper(Str::random(8));
        $address = $catalog->address($location);
        $photo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tc1813-'.Str::uuid().'.png';

        fwrite(STDERR, "\nTiDB terangdesa_uji_tim · Akun tetap ".self::EMAIL." · ID warga {$owner->id}\n");

        try {
            $this->assertNotFalse(file_put_contents($photo, SubmissionFixture::png()));

            $this->browse(function (Browser $browser) use ($owner, $password, $location, $address, $photo, $before) {
                $browser->visit('/login')->waitFor('#email')
                    ->type('email', self::EMAIL)->type('password', $password)->press('Masuk')
                    ->waitUntilMissing('#password', 30)
                    ->visit('/pengajuan/lokasi')
                    ->waitUntil('document.querySelector("#kabupaten").disabled === false', 30)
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
                    $browser->explain('Unggah satu PNG sintetis sebagai bukti pengajuan uji.');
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

                $row = DB::table('pengajuan_plts')->where('id', $id)->sole();
                fwrite(STDERR, "\nTiDB · ID pengajuan {$id} · tiket {$row->nomor_tiket} · user_id {$owner->id} · status {$row->status_terkini}\n");
                $this->assertSame((int) $owner->id, (int) $row->user_id);
                $this->assertSame('diajukan', $row->status_terkini);
                $this->assertStringStartsWith('PLTS-', $row->nomor_tiket);
                $this->assertSame($before + 1, DB::table('pengajuan_plts')->where('user_id', $owner->id)->count());
                $browser->assertSeeIn('.submission-ticket', $row->nomor_tiket);
                $this->assertDatabaseHas('bukti_pengajuan', [
                    'pengajuan_id' => $id, 'nama_file_asli' => basename($photo), 'mime_type' => 'image/png',
                ]);
                $this->assertSame(1, DB::table('bukti_pengajuan')->where('pengajuan_id', $id)->count());
                $this->assertDatabaseHas('riwayat_status_pengajuan', [
                    'pengajuan_id' => $id, 'diubah_oleh' => $owner->id,
                    'status_sebelumnya' => null, 'status_baru' => 'diajukan', 'jenis_tindakan' => 'pengajuan_baru',
                ]);
                $this->assertSame(1, DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->count());
                $this->assertSame(0, DB::table('notifikasi')->where('pengajuan_id', $id)->count());
                $browser->clickLink('Kembali ke riwayat pengajuan')
                    ->waitForLocation('/pengajuan/riwayat', 30)
                    ->assertSee($row->nomor_tiket)
                    ->screenshot('TC1813-satu-pengajuan');

                fwrite(STDERR, "Review warga: http://127.0.0.1:8001/pengajuan/riwayat/{$id}\n");
                fwrite(STDERR, "Email: ".self::EMAIL." · gunakan password DUSK_TC1813_PASSWORD milikmu.\n");
                if ($browser instanceof ReviewBrowser) {
                    $browser->explain('Cek satu pengajuan baru di TiDB menggunakan ID di terminal.', 0);
                }
            });
        } finally {
            if (is_file($photo)) {
                unlink($photo);
            }
        }
    }

    private function fixedAccount(string $password): User
    {
        $owner = User::where('email', self::EMAIL)->first();
        if ($owner === null) {
            $owner = new User;
            $owner->forceFill([
                'name' => self::NAME, 'email' => self::EMAIL,
                'password' => Hash::make($password), 'role' => 'masyarakat', 'is_active' => true,
            ])->save();
            return $owner;
        }
        $this->assertTrue($owner->name === self::NAME && $owner->role === 'masyarakat'
            && (bool) $owner->is_active && ! (bool) ($owner->deletion_eligible ?? false),
            'Email akun tetap sudah dipakai akun lain atau akun tidak aktif. Tidak ada perubahan akun.');
        $this->assertTrue(Hash::check($password, $owner->password),
            'Password akun tetap tidak cocok. Gunakan password awal di .env; tes tidak mereset password.');
        return $owner;
    }

    private function eligibleLocation(LocationCatalog $catalog): array
    {
        $blocked = DB::table('wilayah')->where('kondisi_listrik', 'sudah_berlistrik')
            ->pluck('kode_referensi')->map(fn ($code) => (string) $code)->all();
        $known = DB::table('wilayah')->whereNotNull('kode_referensi')->pluck('kode_referensi')
            ->map(fn ($code) => (string) $code)->countBy()->all();
        $districts = array_unique(array_merge(['3205'], array_map('strval', array_keys($catalog->districts()))));
        $fallback = null;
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
                if (($known[$village['code']] ?? 0) === 1) {
                    return $candidate;
                }
                $fallback ??= $candidate;
            }
        }
        if ($fallback !== null) {
            return $fallback;
        }
        $this->fail('Tidak tersedia desa yang memenuhi aturan pengajuan di database uji tim.');
    }
}
