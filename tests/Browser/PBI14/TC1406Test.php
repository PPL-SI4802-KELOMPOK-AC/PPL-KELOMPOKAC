<?php

namespace Tests\Browser\PBI14;

use Laravel\Dusk\Browser;

final class TC1406Test extends PBI14TestCase
{
    public function test_tc_14_06_hasil_tidak_layak_tanpa_alasan_tidak_bisa_final(): void
    {
        $submission = $this->job();

        $this->browse(function (Browser $browser) use ($submission) {
            $this->loginAsVerifier($browser, $submission);
            $response = $this->verificationRequest($browser, $this->detailPath($submission).'/finalisasi', 'PUT', [
                'outcome' => self::INELIGIBLE,
            ]);

            $this->assertSame(422, $response['status']);
            $this->assertStringContainsString('Alasan wajib diisi untuk hasil tidak layak.', $response['body']);
        });

        $this->assertFalse($this->verificationResult($submission)->where('is_final', true)->exists());
    }

    public function test_tc_14_06_draf_boleh_kosong_tapi_finalisasi_memerlukan_hasil(): void
    {
        $submission = $this->job();

        $this->browse(function (Browser $browser) use ($submission) {
            $this->loginAsVerifier($browser, $submission)
                ->press('Simpan draf')
                ->waitForText('Draf hasil verifikasi berhasil disimpan.');

            $response = $this->verificationRequest($browser, $this->detailPath($submission).'/finalisasi', 'PUT');
            $this->assertSame(422, $response['status']);
            $this->assertArrayHasKey('outcome', json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['errors']);
        });

        $result = $this->verificationResult($submission)->sole();
        $this->assertNull($result->outcome);
        $this->assertFalse((bool) $result->is_final);
        $this->assertNull($result->finalized_at);
    }
}
