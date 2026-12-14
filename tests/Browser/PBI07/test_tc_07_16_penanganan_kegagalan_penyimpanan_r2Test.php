<?php

namespace Tests\Browser\PBI07;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_16_penanganan_kegagalan_penyimpanan_r2Test extends DuskTestCase
{
    use UploadsEvidence;

    /**
     * ID TC: TC-07-16
     * Skenario: Gagal menyimpan foto ke Cloudflare R2.
     * Jenis: Exception.
     * Hasil yang diharapkan: Pesan gagal tampil dan metadata tidak tercatat.
     */
    /**
     * ID: TC-07-16
     * Fokus pengujian: Penanganan kegagalan penyimpanan R2.
     * Prasyarat dan data uji: Foto valid dikirim; operasi simpan R2 disimulasikan gagal.
     * Hasil yang diharapkan: Pesan kegagalan tampil dan metadata tidak tercatat.
     * Jenis: Exception.    */
    public function test_tc_07_16_penanganan_kegagalan_penyimpanan_r2(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.'tc-07-16-foto-valid.png';

        [$user, $draft] = SubmissionFixture::evidenceCase('16');
        $png = SubmissionFixture::png();

        try {
            file_put_contents($photoPath, $png);

            $diskR2Palsu = Mockery::mock(FilesystemAdapter::class);
            $diskR2Palsu->shouldReceive('putFileAs')
                ->once()
                ->andThrow(new RuntimeException('Simulasi kegagalan penyimpanan R2'));

            Storage::shouldReceive('disk')
                ->once()
                ->with('r2')
                ->andReturn($diskR2Palsu);

            $response = $this->uploadPhoto($user, $draft, $photoPath);

            $response->assertRedirect('/pengajuan/lokasi/bukti')
                ->assertSessionHasErrors([
                    'photos' => 'Foto gagal disimpan. Periksa koneksi dan coba lagi.',
                ]);

            $this->assertSame(0, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();

            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
    }
}