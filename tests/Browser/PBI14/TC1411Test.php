<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1411Test extends PBI14TestCase
{
    public function test_tc_14_11_hasil_final_terkunci_di_halaman_dan_request_langsung(): void
    {
        $submission = $this->job();
        $this->seedResult($submission, final: true);
        $finalBefore = (array) $this->verificationResult($submission)->sole();
        $draftPath = $this->detailPath($submission).'/draf';

        $this->browse(function (Browser $browser) use ($submission, $draftPath) {
            $this->loginAsVerifier($browser, $submission)
                ->assertSee('Hasil telah difinalkan')
                ->assertDontSee('Simpan draf')
                ->assertDontSee('Hapus draf')
                ->assertDontSee('Finalkan hasil');

            $update = $this->verificationRequest($browser, $draftPath, 'PUT', [
                'outcome' => self::INELIGIBLE,
                'reason' => 'Percobaan mengubah hasil final.',
            ]);
            $delete = $this->verificationRequest($browser, $draftPath, 'DELETE');

            $this->assertContains($update['status'], [403, 409, 422]);
            $this->assertSame(422, $delete['status']);
            $this->assertStringContainsString('Hasil sudah final dan tidak dapat dihapus.', $delete['body']);
        });

        $this->assertSame($finalBefore, (array) $this->verificationResult($submission)->sole());
    }
}
