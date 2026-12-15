<?php

namespace Tests\Browser\PBI08;

use App\Models\PengajuanPlts;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SubmissionFixture;

trait ChecksSubmission
{
    private function assertDraftUnchanged(PengajuanPlts $draft, string $ticket): void
    {
        $this->assertSame('draft', $draft->fresh()->status_terkini);
        $this->assertSame($ticket, $draft->fresh()->nomor_tiket);
    }

    private function assertNoHistory(PengajuanPlts $draft): void
    {
        $this->assertSame(0, DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $draft->id)->count());
    }

    private function submitFromReview(User $user, PengajuanPlts $draft, bool $confirmed = true)
    {
        $this->from('/pengajuan/lokasi/ringkasan');

        return $this->postSubmission($user, $draft, $confirmed);
    }

    private function postSubmission(User $user, PengajuanPlts $draft, bool $confirmed = true)
    {
        $token = Str::random(40);
        $payload = ['_token' => $token, 'draft_id' => $draft->id];
        if ($confirmed) {
            $payload['pernyataan'] = '1';
        }

        return $this->actingAs($user)
            ->withSession(['_token' => $token])
            ->post('/pengajuan/lokasi/kirim', $payload);
    }

    private function assertUnsubmitted(PengajuanPlts $draft, string $ticket): void
    {
        $this->assertDraftUnchanged($draft, $ticket);
        $this->assertStringStartsWith('DRAFT-', $draft->fresh()->nomor_tiket);
        $this->assertNoHistory($draft);
    }

    private function assertPhotoRejection(User $user, PengajuanPlts $draft, int $expectedPhotos): void
    {
        $nomorDraft = $draft->nomor_tiket;
        $response = $this->submitFromReview($user, $draft);

        $response->assertRedirect('/pengajuan/lokasi/ringkasan')
            ->assertSessionHasErrors([
                'photos' => 'Bukti wajib belum lengkap atau format/ukuran foto tidak sesuai. Unggah 1-5 foto JPG, PNG, atau WebP, maksimal 5 MB per foto.',
            ]);

        $this->assertDraftUnchanged($draft, $nomorDraft);
        $this->assertSame($expectedPhotos, $draft->bukti()->count());
        $this->assertNoHistory($draft);
    }

    private function assertSingleSubmission(User $user, PengajuanPlts $draft): void
    {
        $riwayat = DB::table('riwayat_status_pengajuan')
            ->where('pengajuan_id', $draft->id)
            ->where('jenis_tindakan', 'pengajuan_baru')
            ->get();

        $this->assertCount(1, $riwayat);
        $this->assertSame('diajukan', $riwayat->first()->status_baru);
        $this->assertNull($riwayat->first()->status_sebelumnya);
        $this->assertSame($user->id, (int) $riwayat->first()->diubah_oleh);
    }

    private function assertDraftSurvives(string $case, callable $attempt): void
    {
        [$user, $draft] = SubmissionFixture::reviewDraft($case, 'Draft lengkap untuk pengujian TC-08-'.$case);
        $ticket = $draft->nomor_tiket;

        try {
            SubmissionFixture::photo($draft, 'tc-08-'.$case.'-foto.png');
            $attempt($user, $draft);
            $this->assertUnsubmitted($draft, $ticket);
        } finally {
            SubmissionFixture::removeWithHistory($draft);
            $user->delete();
        }
    }
}
