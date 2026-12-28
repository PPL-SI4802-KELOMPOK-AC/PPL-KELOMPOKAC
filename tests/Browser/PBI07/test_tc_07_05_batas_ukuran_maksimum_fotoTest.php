<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_05_batas_ukuran_maksimum_fotoTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-05
     * Fokus pengujian: Batas ukuran maksimum foto.
     * Prasyarat dan data uji: Draft belum mencapai batas lima foto; satu foto PNG valid berukuran tepat 5.000.000 byte.
     * Hasil yang diharapkan: Foto diterima dan berhasil tersimpan.
     * Jenis: Normal.    */
    public function test_tc_07_05_batas_ukuran_maksimum_foto(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoName = 'tc-07-05-exact-5mb.png';
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.$photoName;
        $maxBytes = 5_000_000;

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('05');

        $png = SubmissionFixture::png();

        try {
            $photoContent = str_pad($png, $maxBytes, "\0");
            file_put_contents($photoPath, $photoContent);

            $this->assertSame($maxBytes, filesize($photoPath));
            $this->assertNotFalse(getimagesize($photoPath));

            $this->browse(function (Browser $browser) use ($email, $password, $photoPath, $photoName) {
                $this->openEvidence($browser, $email, $password)
                    ->assertSee('Tunjukkan kondisi di lapangan')
                    ->attach('#photos', $photoPath)
                    ->pause(900)
                    ->waitFor('[data-evidence-preview] img[alt="Preview '.$photoName.'"]')
                    ->assertVisible('[data-evidence-preview] img')
                    ->assertSeeIn('[data-evidence-preview]', $photoName)
                    ->assertSeeIn('[data-evidence-preview]', '4.8 MB')
                    ->assertEnabled('[data-evidence-submit]')
                    ->press('Unggah foto')
                    ->waitForText('1 foto bukti berhasil disimpan.', 60)
                    ->assertSee('1 foto bukti berhasil disimpan.');
            });

            $photo = $draft->bukti()->firstOrFail();

            $this->assertSame($photoName, $photo->nama_file_asli);
            $this->assertSame('image/png', $photo->mime_type);
            $this->assertSame($maxBytes, (int) $photo->ukuran_byte);
            $this->assertTrue(Storage::disk('r2')->exists($photo->path_file));
        } finally {
            $this->removeStoredEvidence($user, $draft, [$photoPath]);
        }
    }
}