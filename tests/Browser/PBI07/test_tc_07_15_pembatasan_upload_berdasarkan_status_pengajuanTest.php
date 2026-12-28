<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_15_pembatasan_upload_berdasarkan_status_pengajuanTest extends DuskTestCase
{
    use UploadsEvidence;

    /**
     * ID TC: TC-07-15
     * Skenario: Mengunggah foto ke pengajuan yang bukan draft.
     * Jenis: Exception.
     * Input: Pemilik mencoba upload ke pengajuan berstatus diajukan.
     * Hasil yang diharapkan: Upload ditolak; foto dan metadata tidak ditambahkan.
     */
    /**
     * ID: TC-07-15
     * Fokus pengujian: Pembatasan upload berdasarkan status pengajuan.
     * Prasyarat dan data uji: Pemilik mengirim foto ke pengajuan berstatus `diajukan`.
     * Hasil yang diharapkan: Request ditolak; status, nomor pengajuan, dan metadata tidak berubah.
     * Jenis: Exception.    */
    public function test_tc_07_15_pembatasan_upload_berdasarkan_status_pengajuan(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        Storage::fake('r2');

        $photoPath = __DIR__.DIRECTORY_SEPARATOR.'tc-07-15-foto-valid.png';

        $user = SubmissionFixture::user('Pengguna Uji PBI07 TC15', 'dusk-pbi07-'.Str::uuid().'@example.test', 'password-uji-tc-07-15');

        $pengajuan = SubmissionFixture::submission($user, 'Pengajuan non-draft untuk TC-07-15', 'DUSK-'.Str::upper(Str::random(16)), 'diajukan');

        SubmissionFixture::location($pengajuan, 'Desa Uji PBI07 TC15, Kecamatan Uji, Kabupaten Uji', -6.914744, 107.609810);

        $png = SubmissionFixture::png();

        try {
            file_put_contents($photoPath, $png);

            $response = $this->uploadPhoto($user, $pengajuan, $photoPath);

            $response->assertStatus(409);
            $this->assertSame('diajukan', $pengajuan->fresh()->status_terkini);
            $this->assertSame(0, $pengajuan->bukti()->count());
            $this->assertSame([], Storage::disk('r2')->allFiles());
        } finally {
            $pengajuan->bukti()->delete();
            $pengajuan->lokasi()->delete();
            $pengajuan->delete();
            $user->delete();

            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
    }
}