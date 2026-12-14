<?php

namespace Tests\Browser\PBI07;

use App\Models\PengajuanPlts;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\Support\SubmissionFixture;

trait SignsInForSubmission
{
    private function signIn(Browser $browser, string $email, string $password): Browser
    {
        $browser->visit('http://127.0.0.1:8000/login');
        $browser->type('email', $email)->pause(500);
        $browser->type('password', $password)->pause(500);
        return $browser->press('Masuk')->pause(700);
    }

    private function openEvidence(Browser $browser, string $email, string $password): Browser
    {
        $this->signIn($browser, $email, $password);
        $browser->visit('http://127.0.0.1:8000/pengajuan/lokasi/bukti')->pause(900);
        return $browser->assertPathIs('/pengajuan/lokasi/bukti');
    }

    private function assertInvalidPhoto(Browser $browser, string $photoPath, string $errorMessage): void
    {
        $browser
            ->attach('#photos', $photoPath)
            ->pause(900);

        $browser->waitForText($errorMessage);
        $browser->assertSeeIn('[data-evidence-status]', $errorMessage)->assertDisabled('[data-evidence-submit]');
    }

    private function removeTestPhotos(array $photoPaths): void
    {
        foreach ($photoPaths as $photoPath) {
            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
    }

    private function writeTestPhotos(array $photoPaths, ?string $png = null): void
    {
        $png ??= SubmissionFixture::png();
        foreach ($photoPaths as $photoPath) {
            file_put_contents($photoPath, $png);
        }
    }

    private function photoPaths(array $names): array
    {
        return array_map(fn ($name) => __DIR__.DIRECTORY_SEPARATOR.$name, $names);
    }

    private function checkRejectedSelection(string $email, string $password, array $photoPaths): void
    {
        $this->browse(function (Browser $browser) use ($email, $password, $photoPaths) {
            $errorMessage = 'Pilih maksimal 5 foto lagi untuk draft ini.';

            $this->openEvidence($browser, $email, $password);
            $this->assertInvalidPhoto($browser, implode("\n", $photoPaths), $errorMessage);
        });
    }

    private function removeEvidenceCase(User $user, PengajuanPlts $draft, array $paths): void
    {
        SubmissionFixture::removeDraft($draft);
        $user->delete();
        $this->removeTestPhotos($paths);
    }

    private function removeStoredEvidence(User $user, PengajuanPlts $draft, array $paths): void
    {
        try {
            Storage::disk('r2')->deleteDirectory('bukti-pengajuan/'.$draft->id);
        } finally {
            $this->removeEvidenceCase($user, $draft, $paths);
        }
    }

    private function checkRejectedImage(string $email, string $password, string $photoPath): void
    {
        $this->browse(function (Browser $browser) use ($email, $password, $photoPath) {
            $message = basename($photoPath).': pilih JPG, PNG, atau WebP berukuran maksimal 5 MB.';
            $this->openEvidence($browser, $email, $password);
            $this->assertInvalidPhoto($browser, $photoPath, $message);
        });
    }
}
