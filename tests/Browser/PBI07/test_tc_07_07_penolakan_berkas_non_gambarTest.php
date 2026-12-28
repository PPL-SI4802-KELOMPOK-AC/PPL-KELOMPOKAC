<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_07_penolakan_berkas_non_gambarTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-07
     * Fokus pengujian: Penolakan berkas non-gambar.
     * Prasyarat dan data uji: Berkas `.txt` dikirim sebagai foto.
     * Hasil yang diharapkan: Validasi server menolak berkas dan metadata foto tidak tersimpan.
     * Jenis: Exception.    */
    public function test_tc_07_07_penolakan_berkas_non_gambar(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $fileName = 'tc-07-07-bukan-gambar.txt';
        $filePath = __DIR__.DIRECTORY_SEPARATOR.$fileName;
        $errorMessage = 'The foto bukti field must be a file of type: jpg, jpeg, png, webp.';

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('07');

        try {
            file_put_contents($filePath, 'File uji ini bukan gambar.');

            $this->browse(function (Browser $browser) use ($email, $password, $filePath, $errorMessage) {
                $this->openEvidence($browser, $email, $password)
                    ->attach('#photos', $filePath);
                    $browser->pause(900);

                // Kirim form untuk memastikan validasi server menolak file .txt.
                $browser->script("
                    document.querySelector('[data-evidence-upload]').submit();
                ");

                $browser->waitForText($errorMessage)
                    ->assertPathIs('/pengajuan/lokasi/bukti')
                    ->assertSee($errorMessage);
            });

            $this->assertSame(0, $draft->bukti()->count());
        } finally {
            $this->removeEvidenceCase($user, $draft, [$filePath]);
        }
    }
}