<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_06_penolakan_foto_yang_melampaui_batas_ukuranTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-06
     * Fokus pengujian: Penolakan foto yang melampaui batas ukuran.
     * Prasyarat dan data uji: Satu foto valid berukuran lebih dari 5 MB.
     * Hasil yang diharapkan: Foto ditolak; metadata dan objek foto baru tidak tersimpan.
     * Jenis: Exception.    */
    public function test_tc_07_06_penolakan_foto_yang_melampaui_batas_ukuran(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoName = 'tc-07-06-over-5mb.png';
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.$photoName;
        $fileBytes = (5 * 1024 * 1024) + 1;

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('06');

        $png = SubmissionFixture::png();

        try {
            file_put_contents($photoPath, str_pad($png, $fileBytes, "\0"));

            $this->assertSame($fileBytes, filesize($photoPath));
            $this->assertNotFalse(getimagesize($photoPath));

            $this->checkRejectedImage($email, $password, $photoPath);
        } finally {
            $this->removeEvidenceCase($user, $draft, [$photoPath]);
        }
    }
}