<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_08_mengirim_ulang_request_pengajuan_yang_sudah_berhasilTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-08
     * Skenario: Mengirim ulang request pengajuan yang sudah berhasil.
     * Jenis: Normal.
     * Hasil yang diharapkan: Pengguna diarahkan ke tanda terima dengan
     * nomor yang sama dan tidak ada riwayat pengajuan baru yang duplikat.
     */
    public function test_tc_08_08_mengirim_ulang_request_pengajuan_yang_sudah_berhasil(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-08-08';

        $address = SubmissionFixture::address('Kampung Uji TC08, RT 01');

        $user = SubmissionFixture::user('Pengguna Uji PBI08 TC08', $email, $password);

        $draft = SubmissionFixture::submission($user, 'Pengajuan terkirim untuk pengujian TC-08-08', 'PLTS-'.now()->format('Ymd').'-'.Str::ulid(), 'diajukan');

        $nomorFinal = $draft->nomor_tiket;

        SubmissionFixture::location($draft, $address);

        try {
            SubmissionFixture::photo($draft, 'tc-08-08-foto.png');

            // Riwayat awal yang sudah tercatat saat pengajuan pertama dikirim.
            DB::table('riwayat_status_pengajuan')->insert([
                'pengajuan_id' => $draft->id,
                'diubah_oleh' => $user->id,
                'status_sebelumnya' => null,
                'status_baru' => 'diajukan',
                'jenis_tindakan' => 'pengajuan_baru',
                'catatan' => 'Riwayat awal pengujian TC-08-08.',
                'created_at' => now(),
            ]);

            // Kirim ulang request dengan draft_id dan persetujuan yang sama.
            $response = $this->postSubmission($user, $draft);

            $response->assertRedirect('/pengajuan/lokasi/terkirim/'.$draft->id);

            $this->assertSame('diajukan', $draft->fresh()->status_terkini);
            $this->assertSame($nomorFinal, $draft->fresh()->nomor_tiket);
            $this->assertStringStartsWith('PLTS-', $draft->fresh()->nomor_tiket);

            $this->assertSingleSubmission($user, $draft);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $user->delete();
        }
    }
}