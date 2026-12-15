<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_08_penolakan_format_gambar_yang_tidak_didukungTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-08
     * Fokus pengujian: Penolakan format gambar yang tidak didukung.
     * Prasyarat dan data uji: Berkas gambar GIF dipilih.
     * Hasil yang diharapkan: Format ditolak dan foto tidak dapat diunggah.
     * Jenis: Exception.    */
    public function test_tc_07_08_penolakan_format_gambar_yang_tidak_didukung(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoName = 'tc-07-08-format-tidak-didukung.gif';
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.$photoName;

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('08');

        $gif = base64_decode(
            'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==',
            true
        );

        try {
            file_put_contents($photoPath, $gif);

            $this->assertNotFalse(getimagesize($photoPath));

            $this->checkRejectedImage($email, $password, $photoPath);

            $this->assertSame(0, $draft->bukti()->count());
        } finally {
            $this->removeEvidenceCase($user, $draft, [$photoPath]);
        }
    }
}