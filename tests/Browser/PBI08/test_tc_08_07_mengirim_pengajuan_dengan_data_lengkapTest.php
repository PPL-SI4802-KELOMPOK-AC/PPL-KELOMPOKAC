<?php

namespace Tests\Browser\PBI08;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_07_mengirim_pengajuan_dengan_data_lengkapTest extends DuskTestCase
{
    use ChecksSubmission;

    use SignsInForSubmission;

    /**
     * ID TC: TC-08-07
     * Skenario: Mengirim pengajuan dengan data lengkap.
     * Jenis: Normal.
     * Hasil yang diharapkan: Draft berubah menjadi diajukan,
     * nomor PLTS diterbitkan, riwayat awal tercatat, dan tanda terima tampil.
     */
    public function test_tc_08_07_mengirim_pengajuan_dengan_data_lengkap(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        [$user, $draft, $email, $password] = SubmissionFixture::reviewDraft('07', 'Draft lengkap untuk pengujian TC-08-07');
        $nomorDraft = $draft->nomor_tiket;

        try {
            SubmissionFixture::photo($draft, 'tc-08-07-foto.png');

            $this->browse(function (Browser $browser) use (
                $email,
                $password,
                $draft
            ) {
                $this->openReview($browser, $email, $password)
                    ->assertPathIs('/pengajuan/lokasi/ringkasan')
                    ->assertSee('Draft tersimpan')
                    ->check('#pernyataan')
                    ->press('Kirim pengajuan')
                    ->waitForText('Pengajuan berhasil dikirim')
                    ->assertPathIs('/pengajuan/lokasi/terkirim/'.$draft->id)
                    ->assertSee('Status pengajuan:')
                    ->assertSee('Diajukan');

                $nomorFinal = $draft->fresh()->nomor_tiket;

                $browser->assertSeeIn('.submission-ticket', $nomorFinal);
            });

            $pengajuanTerkirim = $draft->fresh();

            $this->assertSame('diajukan', $pengajuanTerkirim->status_terkini);
            $this->assertStringStartsWith('PLTS-', $pengajuanTerkirim->nomor_tiket);
            $this->assertNotSame($nomorDraft, $pengajuanTerkirim->nomor_tiket);

            $this->assertSingleSubmission($user, $draft);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $user->delete();
        }
    }
}