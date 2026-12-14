<?php

namespace Tests\Browser\PBI08;

use App\Models\PengajuanPlts;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_02_memperbaiki_data_sebelum_mengirimTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-08-02
     * Skenario: Memperbaiki data sebelum mengirim.
     * Jenis: Normal.
     * Langkah: Dari ringkasan, kembali ke lokasi, ubah alamat,
     * simpan, lalu buka ringkasan lagi.
     * Hasil yang diharapkan: Ringkasan menampilkan data terbaru
     * dari draft yang sama dan status tetap draft.
     */
    public function test_tc_08_02_memperbaiki_data_sebelum_mengirim(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-08-02';
        $userName = 'Pengguna Uji PBI08 TC02';

        $alamatAwal = 'Kampung Lama, RT 01';
        $alamatBaru = 'Kampung Baru, RT 02';

        $alamatTersimpanAwal = SubmissionFixture::address($alamatAwal);
        $alamatTersimpanBaru = SubmissionFixture::address($alamatBaru);

        $user = SubmissionFixture::user($userName, $email, $password);

        $draft = SubmissionFixture::submission($user, 'Ringkasan draft PBI08 TC02', SubmissionFixture::draftTicket());

        SubmissionFixture::location($draft, $alamatTersimpanAwal);

        try {
            SubmissionFixture::photo($draft, 'tc-08-02-foto.png');

            $this->browse(function (Browser $browser) use (
                $email,
                $password,
                $alamatAwal,
                $alamatBaru,
                $draft
            ) {
                $this->openReview($browser, $email, $password)
                    ->assertPathIs('/pengajuan/lokasi/ringkasan')
                    ->assertSee($alamatAwal)
                    ->assertSee('Draft tersimpan')
                    ->clickLink('Ubah data lokasi')
                    ->assertPathIs('/pengajuan/lokasi')
                    ->assertInputValue('input[name="draft_id"]', (string) $draft->id)
                    ->assertInputValue('#alamat', $alamatAwal);
                $this->saveAddress($browser, $alamatBaru);
                $browser
                    ->visit('http://127.0.0.1:8000/pengajuan/lokasi/ringkasan')
                    ->assertPathIs('/pengajuan/lokasi/ringkasan')
                    ->assertSee($alamatBaru)
                    ->assertDontSee($alamatAwal)
                    ->assertSeeIn('.review-evidence', 'tc-08-02-foto.png')
                    ->assertSee('Draft tersimpan');
            });

            $draft->refresh();

            $this->assertSame('draft', $draft->status_terkini);
            $this->assertStringStartsWith('DRAFT-', $draft->nomor_tiket);
            $this->assertSame($alamatTersimpanBaru, $draft->lokasi()->first()->alamat_deskriptif);
            $this->assertSame(
                1,
                PengajuanPlts::where('user_id', $user->id)
                    ->where('status_terkini', 'draft')
                    ->count()
            );
            $this->assertSame(1, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }

    private function saveAddress(Browser $browser, string $alamatBaru): void
    {
        $browser->clear('#alamat')
            ->type('#alamat', $alamatBaru)
            ->click('button[name="action"][value="save"]')
            ->waitForText('Draft lokasi berhasil disimpan.')
            ->assertPathIs('/pengajuan/lokasi')
            ->assertInputValue('#alamat', $alamatBaru);
    }
}
