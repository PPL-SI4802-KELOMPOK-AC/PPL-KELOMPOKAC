<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_01_membuka_ringkasan_dengan_data_lengkapTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-08-01
     * Skenario: Membuka ringkasan dengan data lengkap.
     * Jenis: Normal.
     * Hasil yang diharapkan: Ringkasan menampilkan lokasi, foto bukti,
     * dan identitas akun; status pengajuan tetap draft.
     */
    public function test_tc_08_01_membuka_ringkasan_dengan_data_lengkap(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-08-01';
        $userName = 'Pengguna Uji PBI08 TC01';

        $address = SubmissionFixture::address('Kampung Uji, RT 01');

        $user = SubmissionFixture::user($userName, $email, $password);

        $draft = SubmissionFixture::submission($user, 'Ringkasan draft PBI08 TC01', SubmissionFixture::draftTicket());

        SubmissionFixture::location($draft, $address, -7.6522, 107.6834);

        try {
            foreach ([1, 2] as $number) {
                SubmissionFixture::photo($draft, "tc-08-01-foto-{$number}.png", 1024 * $number);
            }

            $this->browse(function (Browser $browser) use (
                $email,
                $password,
                $userName
            ) {
                $this->openCompleteReview($browser, $email, $password)
                    ->assertSee('Kampung Uji, RT 01')
                    ->assertSeeIn('.review-evidence', 'tc-08-01-foto-1.png')
                    ->assertSeeIn('.review-evidence', 'tc-08-01-foto-2.png')
                    ->assertSee($userName)
                    ->assertSee($email);
            });

            $this->assertSame('draft', $draft->fresh()->status_terkini);
            $this->assertStringStartsWith('DRAFT-', $draft->fresh()->nomor_tiket);
            $this->assertSame(2, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }
}