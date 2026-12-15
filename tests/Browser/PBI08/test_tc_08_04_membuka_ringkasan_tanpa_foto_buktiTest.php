<?php

namespace Tests\Browser\PBI08;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_04_membuka_ringkasan_tanpa_foto_buktiTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID TC: TC-08-04
     * Skenario: Membuka ringkasan tanpa foto bukti.
     * Jenis: Exception.
     * Hasil yang diharapkan: Pengguna diarahkan ke halaman bukti
     * dan diminta mengunggah minimal satu foto.
     */
    public function test_tc_08_04_membuka_ringkasan_tanpa_foto_bukti(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        [$user, $draft, $email, $password] = SubmissionFixture::reviewDraft('04', 'Draft lokasi lengkap tanpa foto untuk TC-08-04');

        try {
            $this->assertIncompleteReview($email, $password, function (Browser $browser) {
                $browser->assertPathIs('/pengajuan/lokasi/bukti')
                    ->assertSee('Tunjukkan kondisi di lapangan')
                    ->assertSee('Bukti wajib belum lengkap')
                    ->assertSee('Unggah 1-5 foto JPG, PNG, atau WebP')
                    ->assertSee('0 foto tersimpan. 5 slot tersisa.');
            });

            $this->assertSame('draft', $draft->fresh()->status_terkini);
            $this->assertSame(0, $draft->bukti()->count());
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();
        }
    }
}