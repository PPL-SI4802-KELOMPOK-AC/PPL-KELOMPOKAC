<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_11_mengirim_draft_milik_pengguna_lainTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-11
     * Skenario: Mengirim draft milik pengguna lain.
     * Jenis: Exception.
     * Hasil yang diharapkan: Request ditolak dan draft milik pengguna lain
     * tidak berubah.
     */
    public function test_tc_08_11_mengirim_draft_milik_pengguna_lain(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $address = SubmissionFixture::address('Kampung Uji TC11, RT 01');

        $pemilik = SubmissionFixture::user('Pemilik Draft Uji PBI08 TC11', 'dusk-pbi08-'.Str::uuid().'@example.test', 'password-uji-tc-08-11');

        $penggunaLain = SubmissionFixture::user('Pengguna Lain Uji PBI08 TC11', 'dusk-pbi08-'.Str::uuid().'@example.test', 'password-uji-tc-08-11');

        $draft = SubmissionFixture::submission($pemilik, 'Draft lengkap milik pengguna lain untuk TC-08-11', SubmissionFixture::draftTicket());

        $nomorDraft = $draft->nomor_tiket;

        SubmissionFixture::location($draft, $address);

        try {
            SubmissionFixture::photo($draft, 'tc-08-11-foto.png');

            $response = $this->postSubmission($penggunaLain, $draft);

            $response->assertNotFound();

            $this->assertDraftUnchanged($draft, $nomorDraft);
            $this->assertStringStartsWith('DRAFT-', $draft->fresh()->nomor_tiket);
            $this->assertSame(1, $draft->bukti()->count());
            $this->assertNoHistory($draft);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $pemilik->delete();
            $penggunaLain->delete();
        }
    }
}