<?php

namespace Tests\Browser\PBI08;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_05_membuka_ringkasan_tanpa_koordinatTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-08-05
     * Skenario: Membuka ringkasan tanpa koordinat.
     * Jenis: Normal.
     * Hasil yang diharapkan: Ringkasan dapat dibuka dan koordinat
     * dinyatakan opsional.
     */
    public function test_tc_08_05_membuka_ringkasan_tanpa_koordinat(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        [$user, $draft, $email, $password] = SubmissionFixture::reviewDraft('05', 'Draft lengkap tanpa koordinat untuk TC-08-05');

        try {
            SubmissionFixture::photo($draft, 'tc-08-05-foto.png');

            $this->browse(function (Browser $browser) use ($email, $password) {
                $this->openCompleteReview($browser, $email, $password)
                    ->assertSee('Kampung Uji TC05, RT 01')
                    ->assertSee('Tidak diisi (opsional)')
                    ->assertSeeIn('.review-evidence', 'tc-08-05-foto.png');
            });

            $this->assertSame('draft', $draft->fresh()->status_terkini);
            $this->assertNull($draft->lokasi()->first()->latitude);
            $this->assertNull($draft->lokasi()->first()->longitude);
            $this->assertSame(1, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }
}