<?php

namespace Tests\Browser\PBI08;

use Tests\DuskTestCase;

class test_tc_08_06_mengirim_tanpa_menyetujui_pernyataanTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-06
     * Skenario: Mengirim tanpa menyetujui pernyataan.
     * Jenis: Exception.
     * Hasil yang diharapkan: Request ditolak; draft dan nomor DRAFT tetap,
     * nomor PLTS final belum diterbitkan, dan riwayat tidak dibuat.
     */
    public function test_tc_08_06_mengirim_tanpa_menyetujui_pernyataan(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $this->assertDraftSurvives('06', function ($user, $draft) {
            $response = $this->submitFromReview($user, $draft, confirmed: false);

            $response->assertRedirect('/pengajuan/lokasi/ringkasan')
                ->assertSessionHasErrors([
                    'pernyataan' => 'Setujui pernyataan kebenaran data sebelum mengirim.',
                ]);
        });
    }
}