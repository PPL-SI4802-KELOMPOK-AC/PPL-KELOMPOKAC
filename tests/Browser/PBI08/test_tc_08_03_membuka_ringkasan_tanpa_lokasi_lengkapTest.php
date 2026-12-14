<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_03_membuka_ringkasan_tanpa_lokasi_lengkapTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-08-03
     * Skenario: Membuka ringkasan tanpa lokasi lengkap.
     * Jenis: Exception.
     * Hasil yang diharapkan: Pengguna diarahkan ke halaman lokasi
     * dan diminta melengkapi data.
     */
    public function test_tc_08_03_membuka_ringkasan_tanpa_lokasi_lengkap(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-08-03';

        $user = SubmissionFixture::user('Pengguna Uji PBI08 TC03', $email, $password);

        $draft = SubmissionFixture::submission($user, 'Draft tanpa lokasi untuk TC-08-03', SubmissionFixture::draftTicket());

        try {
            $this->assertIncompleteReview($email, $password, function (Browser $browser) {
                $browser->assertPathIs('/pengajuan/lokasi')
                    ->assertSee('Tentukan lokasi pengajuan')
                    ->assertSee('Data lokasi belum lengkap.');
            });

            $this->assertSame('draft', $draft->fresh()->status_terkini);
            $this->assertNull($draft->lokasi()->first());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }
}