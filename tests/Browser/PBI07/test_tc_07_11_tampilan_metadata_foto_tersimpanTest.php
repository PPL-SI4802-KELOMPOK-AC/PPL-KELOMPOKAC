<?php

namespace Tests\Browser\PBI07;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_11_tampilan_metadata_foto_tersimpanTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-07-11
     * Skenario: Menampilkan kembali foto yang sudah tersimpan.
     * Jenis: Normal.
     * Kondisi awal: Draft pengguna memiliki foto yang sudah tersimpan.
     * Hasil yang diharapkan: Foto tampil kembali beserta nama, tipe, dan ukuran.
     */
    /**
     * ID: TC-07-11
     * Fokus pengujian: Tampilan metadata foto tersimpan.
     * Prasyarat dan data uji: Draft memiliki satu foto tersimpan; pemilik membuka kembali halaman bukti.
     * Hasil yang diharapkan: Nama, tipe, ukuran, dan entri foto tampil pada draft yang sama.
     * Jenis: Normal.    */
    public function test_tc_07_11_tampilan_metadata_foto_tersimpan(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.

        [$user, $draft, $email, $password] = SubmissionFixture::evidenceCase('11');

        $photoName = 'foto-tc-07-11.png';
        $photoSize = 1024;

        try {
            $draft->bukti()->create([
                'nama_file_asli' => $photoName,
                'path_file' => "bukti-pengajuan/{$draft->id}/{$photoName}",
                'mime_type' => 'image/png',
                'ukuran_byte' => $photoSize,
                'keterangan' => null,
            ]);

            $this->browse(function (Browser $browser) use ($email, $password, $photoName) {
                $this->openEvidence($browser, $email, $password)
                    ->assertSeeIn('[data-evidence-count]', '1')
                    ->assertSeeIn('[data-evidence-count-label]', 'Foto tersimpan')
                    ->assertSeeIn('.evidence-grid', $photoName)
                    ->assertSeeIn('.evidence-grid', 'PNG')
                    ->assertSeeIn('.evidence-grid', '0,0 MB');
            });

            $this->assertSame(1, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }
}