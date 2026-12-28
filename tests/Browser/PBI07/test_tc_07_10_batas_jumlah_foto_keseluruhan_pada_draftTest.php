<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_10_batas_jumlah_foto_keseluruhan_pada_draftTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-07-10
     * Skenario: Melebihi batas lima foto pada satu draft.
     * Jenis: Exception.
     * Kondisi awal: Draft sudah memiliki empat foto.
     * Langkah: Pengguna memilih dua foto baru.
     * Hasil yang diharapkan: Upload ditolak karena jumlah keseluruhan
     * akan melebihi lima foto.
     */
    /**
     * ID: TC-07-10
     * Fokus pengujian: Batas jumlah foto keseluruhan pada draft.
     * Prasyarat dan data uji: Draft memiliki empat foto; dua foto valid baru dipilih.
     * Hasil yang diharapkan: Pilihan ditolak karena total menjadi enam; metadata tetap empat foto.
     * Jenis: Exception.    */
    public function test_tc_07_10_batas_jumlah_foto_keseluruhan_pada_draft(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.

        $photoPaths = [
            __DIR__.DIRECTORY_SEPARATOR.'tc-07-10-foto-baru-1.png',
            __DIR__.DIRECTORY_SEPARATOR.'tc-07-10-foto-baru-2.png',
        ];

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('10');

        $png = SubmissionFixture::png();

        try {
            // Siapkan empat foto yang sudah tercatat pada draft.
            for ($number = 1; $number <= 4; $number++) {
                SubmissionFixture::photo($draft, "foto-lama-{$number}.png", strlen($png));
            }

            // Siapkan dua foto valid yang akan dipilih pengguna.
            $this->writeTestPhotos($photoPaths, $png);

            $this->browse(function (Browser $browser) use ($email, $password, $photoPaths) {
                $errorMessage = 'Pilih maksimal 1 foto lagi untuk draft ini.';

                $this->openEvidence($browser, $email, $password)
                    ->assertSeeIn('[data-evidence-status]', '4 foto tersimpan. 1 slot tersisa.')
                    ->assertSeeIn('[data-evidence-count]', '4');
                $this->assertInvalidPhoto($browser, implode("\n", $photoPaths), $errorMessage);
            });

            // Memastikan pemilihan dua foto baru tidak menambah metadata.
            $this->assertSame(4, $draft->bukti()->count());
        } finally {
            $this->removeEvidenceCase($user, $draft, $photoPaths);
        }
    }
}