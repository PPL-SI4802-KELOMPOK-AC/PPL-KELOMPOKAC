<?php

namespace Tests\Browser\PBI08;

use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_13_mengirim_tanpa_foto_bukti_tersimpanTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-13
     * Skenario: Mengirim tanpa foto bukti tersimpan.
     * Jenis: Exception.
     * Hasil yang diharapkan: Request ditolak; status dan nomor draft tetap,
     * serta riwayat tidak dibuat.
     */
    public function test_tc_08_13_mengirim_tanpa_foto_bukti_tersimpan(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        [$user, $draft] = SubmissionFixture::reviewDraft('13', 'Draft tanpa foto untuk pengujian TC-08-13');

        try {
            $this->assertPhotoRejection($user, $draft, 0);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $user->delete();
        }
    }
}