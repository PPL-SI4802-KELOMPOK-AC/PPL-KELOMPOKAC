<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_14_otorisasi_pemilik_draft_saat_uploadTest extends DuskTestCase
{
    use UploadsEvidence;

    /**
     * ID TC: TC-07-14
     * Skenario: Mengunggah foto ke draft pengguna lain.
     * Jenis: Exception.
     * Input: Pengguna mencoba upload menggunakan ID draft milik pengguna lain.
     * Hasil yang diharapkan: Akses ditolak dan foto tidak ditambahkan ke draft.
     */
    /**
     * ID: TC-07-14
     * Fokus pengujian: Otorisasi pemilik draft saat upload.
     * Prasyarat dan data uji: Pengguna masyarakat mengirim foto memakai ID draft milik pengguna lain.
     * Hasil yang diharapkan: Request ditolak; foto dan metadata tidak ditambahkan ke draft pemilik.
     * Jenis: Exception.    */
    public function test_tc_07_14_otorisasi_pemilik_draft_saat_upload(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        Storage::fake('r2');

        $password = 'password-uji-tc-07-14';
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.'tc-07-14-foto-valid.png';

        $pemilikDraft = SubmissionFixture::user('Pemilik Draft Uji PBI07 TC14', 'dusk-pbi07-'.Str::uuid().'@example.test', $password);

        $penggunaLain = SubmissionFixture::user('Pengguna Lain Uji PBI07 TC14', 'dusk-pbi07-'.Str::uuid().'@example.test', $password);

        $draft = SubmissionFixture::submission($pemilikDraft, 'Draft milik pengguna lain untuk TC-07-14', 'DUSK-'.Str::upper(Str::random(16)));

        $png = SubmissionFixture::png();

        try {
            file_put_contents($photoPath, $png);

            $response = $this->uploadPhoto($penggunaLain, $draft, $photoPath);

            $response->assertNotFound();
            $this->assertSame(0, $draft->bukti()->count());
            $this->assertSame([], Storage::disk('r2')->allFiles());
        } finally {
            $draft->bukti()->delete();
            $draft->delete();
            $pemilikDraft->delete();
            $penggunaLain->delete();

            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
    }
}