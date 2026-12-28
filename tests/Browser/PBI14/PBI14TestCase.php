<?php

namespace Tests\Browser\PBI14;

use App\Models\PengajuanPlts;
use Facebook\WebDriver\Exception\TimeoutException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI13\PBI13TestCase;

abstract class PBI14TestCase extends PBI13TestCase
{
    protected const VERIFICATION = '/pemerintah/verifikasi';

    protected const ELIGIBLE = 'layak';

    protected const INELIGIBLE = 'tidak_layak';

    protected function buildAccessFixture(): array
    {
        $fixture = parent::buildAccessFixture();
        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->unsignedBigInteger('diubah_oleh')->nullable();
            $table->string('status_sebelumnya')->nullable();
            $table->string('hasil_verifikasi')->nullable();
            $table->text('catatan')->nullable();
        });

        return $fixture;
    }

    protected function job(bool $withProof = false): PengajuanPlts
    {
        return $this->submission('PLTS-UJI-014', staff: $this->fixture['first'], withProof: $withProof);
    }

    protected function detailPath(PengajuanPlts $submission): string
    {
        return self::VERIFICATION.'/'.$submission->id;
    }

    protected function verificationResult(PengajuanPlts $submission): Builder
    {
        return DB::table('verification_results')->where('verification_results.pengajuan_id', $submission->id);
    }

    protected function seedResult(PengajuanPlts $submission, bool $final = false): int
    {
        $staffId = DB::table('inspection_assignments')->where('pengajuan_id', $submission->id)->value('staff_id');

        return DB::table('verification_results')->insertGetId([
            'pengajuan_id' => $submission->id,
            'outcome' => self::ELIGIBLE,
            'reason' => 'Alasan draf awal.',
            'notes' => 'Catatan pemeriksaan awal.',
            'is_final' => $final,
            'saved_by' => $staffId,
            'saved_at' => now(),
            'finalized_by' => $final ? $staffId : null,
            'finalized_at' => $final ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function loginAsVerifier(Browser $browser, PengajuanPlts $submission): Browser
    {
        return $browser->loginAs($this->fixture['first'])->visit($this->detailPath($submission));
    }

    protected function confirmAction(Browser $browser, string $button, bool $accept = true): void
    {
        $browser->assertSee($button)->press($button);
        try {
            $browser->waitForDialog(3);
        } catch (TimeoutException) {
            $this->fail('Tombol '.$button.' harus meminta konfirmasi.');
        }

        if ($accept) {
            $browser->acceptDialog();
        } else {
            $browser->dismissDialog();
        }
    }

    protected function verificationRequest(Browser $browser, string $path, string $method = 'GET', array $payload = []): array
    {
        $this->startRequest($browser, $path, $method, $payload);

        return $this->readResponse($browser);
    }

    protected function finalize(Browser $browser, PengajuanPlts $submission, string $outcome, ?string $reason = null): void
    {
        $payload = ['outcome' => $outcome];
        if ($reason !== null) {
            $payload['reason'] = $reason;
        }
        $response = $this->verificationRequest($browser, $this->detailPath($submission).'/finalisasi', 'PUT', $payload);
        $this->assertGreaterThanOrEqual(200, $response['status']);
        $this->assertLessThan(300, $response['status'], 'Finalisasi fixture harus berhasil.');
    }

    protected function assertFinalResult(PengajuanPlts $submission, string $outcome, ?string $reason = null): void
    {
        $result = $this->verificationResult($submission)->first();
        $this->assertNotNull($result);
        $this->assertTrue((bool) $result->is_final);
        $this->assertSame($outcome, $result->outcome);
        $this->assertSame($reason, $result->reason);
        $this->assertSame((int) $this->fixture['first']->id, (int) $result->finalized_by);
        $this->assertNotEmpty($result->finalized_at);
    }
}
