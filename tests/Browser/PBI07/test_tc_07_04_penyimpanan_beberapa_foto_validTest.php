<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_04_penyimpanan_beberapa_foto_validTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-07-04
     * Skenario: Mengunggah beberapa foto valid.
     * Jenis: Normal.
     * Kondisi awal: Draft masyarakat memiliki lokasi tersimpan dan belum memiliki foto.
     * Langkah: Pilih dan unggah dua foto PNG yang valid.
     * Hasil yang diharapkan: Status unggah tampil, tombol nonaktif saat proses,
     * foto tersimpan di R2, dan metadata tercatat untuk draft.
     */
    /**
     * ID: TC-07-04
     * Fokus pengujian: Penyimpanan beberapa foto valid.
     * Prasyarat dan data uji: Draft berstatus `draft` dengan lokasi; dua foto PNG valid; total foto tidak lebih dari lima.
     * Hasil yang diharapkan: Kedua foto tersimpan; metadata tercatat pada draft; status proses dan keberhasilan unggah tampil.
     * Jenis: Normal.    */
    public function test_tc_07_04_penyimpanan_beberapa_foto_valid(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoNames = ['tc-07-04-a.png', 'tc-07-04-b.png'];
        $photoPaths = $this->photoPaths($photoNames);

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('04');

        try {
            $this->writeTestPhotos($photoPaths);

            $this->browse(function (Browser $browser) use ($email, $password, $photoNames, $photoPaths) {
                $this->openEvidence($browser, $email, $password)
                    ->assertSee('Tunjukkan kondisi di lapangan')
                    ->attach('#photos', implode("\n", $photoPaths))
                    ->pause(900)
                    ->waitFor('[data-evidence-preview] img[alt="Preview '.$photoNames[0].'"]')
                    ->waitFor('[data-evidence-preview] img[alt="Preview '.$photoNames[1].'"]')
                    ->assertSeeIn('[data-evidence-preview]', $photoNames[0])
                    ->assertSeeIn('[data-evidence-preview]', $photoNames[1])
                    ->assertEnabled('[data-evidence-submit]');

                $this->checkLoadingAndSubmit($browser);
            });

            $photos = $draft->bukti()->orderBy('nama_file_asli')->get();

            $this->assertCount(2, $photos);
            $this->assertSame($photoNames, $photos->pluck('nama_file_asli')->all());

            foreach ($photos as $photo) {
                $this->assertSame('image/png', $photo->mime_type);
                $this->assertGreaterThan(0, $photo->ukuran_byte);
                $this->assertTrue(Storage::disk('r2')->exists($photo->path_file));
            }
        } finally {
            $this->removeStoredEvidence($user, $draft, $photoPaths);
        }
    }

    private function checkLoadingAndSubmit(Browser $browser): void
    {
        // Cegah submit pertama agar keadaan loading bisa diperiksa.
        $browser->script("
            const form = document.querySelector('[data-evidence-upload]');

            form.addEventListener('submit', event => {
                event.preventDefault();
            }, { once: true });

            document.querySelector('[data-evidence-submit]').click();
        ");

        $browser->assertDisabled('[data-evidence-submit]')
            ->assertSeeIn('[data-evidence-submit]', 'Mengunggah foto…')
            ->assertSeeIn(
                '[data-evidence-status]',
                'Foto sedang diunggah. Jangan tutup halaman ini.'
            );

        // Kirim unggahan sungguhan setelah status loading diperiksa.
        $browser->script("
            document.querySelector('[data-evidence-upload]').submit();
        ");

        $browser->waitForText('2 foto bukti berhasil disimpan.')
            ->assertSee('2 foto bukti berhasil disimpan.');
    }
}
