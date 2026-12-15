<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_12_mengirim_dengan_lokasi_tidak_lengkap_atau_foto_melebihi_batasTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-12
     * Skenario: Mengirim dengan lokasi tidak lengkap atau jumlah foto melebihi batas.
     * Jenis: Exception.
     * Hasil yang diharapkan: Request ditolak; status dan nomor draft tetap,
     * serta riwayat tidak dibuat.
     */
    public function test_tc_08_12_mengirim_dengan_lokasi_tidak_lengkap_atau_foto_melebihi_batas(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';

        $user = SubmissionFixture::user('Pengguna Uji PBI08 TC12', $email, 'password-uji-tc-08-12');

        $draft = SubmissionFixture::submission($user, 'Draft pengujian TC-08-12', SubmissionFixture::draftTicket());

        $nomorDraft = $draft->nomor_tiket;

        try {
            // Siapkan satu foto valid, tetapi lokasi belum tersimpan.
            SubmissionFixture::photo($draft, 'tc-08-12-foto-1.png');

            $responseLokasi = $this->submitFromReview($user, $draft);

            $responseLokasi->assertRedirect('/pengajuan/lokasi/ringkasan')
                ->assertSessionHasErrors([
                    'lokasi' => 'Data lokasi belum lengkap. Lengkapi wilayah, alamat, dan pasangan koordinat jika diisi.',
                ]);

            $this->assertDraftUnchanged($draft, $nomorDraft);

            // Lengkapi lokasi, lalu siapkan total enam foto pada draft yang sama.
            $address = SubmissionFixture::address('Kampung Uji TC12, RT 01');

            SubmissionFixture::location($draft, $address);

            for ($number = 2; $number <= 6; $number++) {
                SubmissionFixture::photo($draft, "tc-08-12-foto-{$number}.png");
            }

            $this->assertPhotoRejection($user, $draft, 6);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $user->delete();
        }
    }
}