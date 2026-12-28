<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_03_validasi_pilihan_foto_dan_previewTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-07-03
     * Skenario: Memilih foto valid dan melihat preview.
     * Jenis: Normal.
     * Kondisi awal: Pengguna masyarakat memiliki draft berstatus draft dan lokasi tersimpan.
     * Langkah: Pilih satu foto PNG valid berukuran di bawah 5 MB.
     * Hasil yang diharapkan: Preview foto tampil dan tombol Unggah foto aktif.
     */
    /**
     * ID: TC-07-03
     * Fokus pengujian: Validasi pilihan foto dan preview.
     * Prasyarat dan data uji: Draft belum mencapai batas lima foto; satu file PNG valid berukuran maksimal 5 MB.
     * Hasil yang diharapkan: Preview foto tampil dan tombol unggah aktif.
     * Jenis: Normal.    */
    public function test_tc_07_03_validasi_pilihan_foto_dan_preview(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $email = 'dusk-pbi07-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-07-03';
        $address = 'Desa Uji PBI07 TC03, Kecamatan Uji, Kabupaten Uji';
        $photoName = 'tc-07-03-valid.png';
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.$photoName;

        $user = SubmissionFixture::user('Pengguna Uji PBI07 TC03', $email, $password);

        $draft = SubmissionFixture::submission($user, 'Draft lokasi untuk pengujian TC-07-03', 'DUSK-'.Str::upper(Str::random(16)));

        SubmissionFixture::location($draft, $address, -6.914744, 107.609810);

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/u9sAAAAASUVORK5CYII=',
            true
        );

        try {
            file_put_contents($photoPath, $png);

            $this->browse(function (Browser $browser) use ($email, $password, $photoPath, $photoName) {
                $this->openEvidence($browser, $email, $password)
                    ->assertSee('Tunjukkan kondisi di lapangan')
                    ->waitFor('#photos')
                    ->attach('#photos', $photoPath)
                    ->pause(900)
                    ->waitFor('[data-evidence-preview] img')
                    ->assertVisible('[data-evidence-preview] img')
                    ->assertSeeIn('[data-evidence-preview]', $photoName)
                    ->assertEnabled('[data-evidence-submit]');
            });
        } finally {
            if (file_exists($photoPath)) {
                unlink($photoPath);
            }

            $draft->lokasi()->delete();
            $draft->delete();
            $user->delete();
        }
    }
}