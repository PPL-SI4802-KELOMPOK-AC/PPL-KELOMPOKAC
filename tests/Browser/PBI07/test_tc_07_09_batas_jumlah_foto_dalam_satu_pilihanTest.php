<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_09_batas_jumlah_foto_dalam_satu_pilihanTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-09
     * Fokus pengujian: Batas jumlah foto dalam satu pilihan.
     * Prasyarat dan data uji: Enam foto JPG/PNG/WebP valid dipilih sekaligus pada draft tanpa foto.
     * Hasil yang diharapkan: Pilihan ditolak dengan pesan batas maksimal; tombol unggah nonaktif.
     * Jenis: Exception.    */
    public function test_tc_07_09_batas_jumlah_foto_dalam_satu_pilihan(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.

        $photoNames = array_map(
            fn ($number) => "tc-07-09-photo-{$number}.png",
            range(1, 6)
        );

        $photoPaths = $this->photoPaths($photoNames);

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('09');

        try {
            $this->writeTestPhotos($photoPaths);

            $this->checkRejectedSelection($email, $password, $photoPaths);

            $this->assertSame(0, $draft->bukti()->count());
        } finally {
            $this->removeEvidenceCase($user, $draft, $photoPaths);
        }
    }
}