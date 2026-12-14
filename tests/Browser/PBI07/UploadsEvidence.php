<?php

namespace Tests\Browser\PBI07;

use App\Models\PengajuanPlts;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

trait UploadsEvidence
{
    private function uploadPhoto(User $actor, PengajuanPlts $submission, string $photoPath)
    {
        $csrfToken = Str::random(40);

        return $this->actingAs($actor)
            ->withSession(['_token' => $csrfToken])
            ->post('/pengajuan/lokasi/bukti', [
                '_token' => $csrfToken,
                'draft_id' => $submission->id,
                'photos' => [
                    new UploadedFile(
                        $photoPath,
                        basename($photoPath),
                        'image/png',
                        null,
                        true
                    ),
                ],
            ]);
    }
}
