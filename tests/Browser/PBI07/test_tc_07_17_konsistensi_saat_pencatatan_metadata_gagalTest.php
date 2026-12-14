<?php

namespace Tests\Browser\PBI07;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_17_konsistensi_saat_pencatatan_metadata_gagalTest extends DuskTestCase
{
    use UploadsEvidence;

    /**
     * ID TC: TC-07-17
     * Skenario: Gagal mencatat metadata setelah foto diunggah ke R2.
     * Jenis: Exception.
     * Hasil yang diharapkan: Foto baru dibersihkan, metadata baru tidak tercatat,
     * dan objek foto lama tetap aman.
     */
    /**
     * ID: TC-07-17
     * Fokus pengujian: Konsistensi saat pencatatan metadata gagal.
     * Prasyarat dan data uji: Foto baru berhasil disimpan ke R2; insert metadata gagal; terdapat foto lama.
     * Hasil yang diharapkan: Transaksi dibatalkan; objek baru dibersihkan; foto lama aman; metadata baru tidak tercatat.
     * Jenis: Exception.    */
    public function test_tc_07_17_konsistensi_saat_pencatatan_metadata_gagal(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $photoPath = __DIR__.DIRECTORY_SEPARATOR.'tc-07-17-foto-valid.png';

        [$user, $draft] = SubmissionFixture::evidenceCase('17');
        $png = SubmissionFixture::png();

        $oldObjectPath = "bukti-pengajuan/{$draft->id}/foto-lama.png";
        $newObjectPath = "bukti-pengajuan/{$draft->id}/foto-baru.png";

        // Mewakili satu metadata dan satu objek R2 lama yang harus tetap aman.
        $draft->bukti()->create([
            'nama_file_asli' => 'foto-lama.png',
            'path_file' => $oldObjectPath,
            'mime_type' => 'image/png',
            'ukuran_byte' => strlen($png),
            'keterangan' => null,
        ]);

        $objectsOnR2Tiruan = [$oldObjectPath => true];

        try {
            file_put_contents($photoPath, $png);

            $this->mockPhotoStorage($objectsOnR2Tiruan, $newObjectPath);

            $this->failMetadataInsert();

            $response = $this->uploadPhoto($user, $draft, $photoPath);

            $response->assertRedirect('/pengajuan/lokasi/bukti')
                ->assertSessionHasErrors([
                    'photos' => 'Foto gagal disimpan. Periksa koneksi dan coba lagi.',
                ]);

            // Metadata lama tetap ada; metadata untuk foto baru tidak tercatat.
            $this->assertSame(1, $draft->bukti()->count());
            $this->assertSame(
                ['foto-lama.png'],
                $draft->bukti()->pluck('nama_file_asli')->all()
            );

            // Foto baru sudah dibersihkan dan objek lama tetap ada.
            $this->assertSame(
                [$oldObjectPath => true],
                $objectsOnR2Tiruan
            );
        } finally {
            SubmissionFixture::removeDraft($draft);
            $user->delete();

            if (file_exists($photoPath)) {
                unlink($photoPath);
            }
        }
    }

    private function mockPhotoStorage(array &$objectsOnR2Tiruan, string $newObjectPath): void
    {
        // Simulasikan upload ke R2 berhasil, lalu pastikan objek baru dihapus
        // ketika pencatatan metadata gagal.
        $diskR2Palsu = Mockery::mock(FilesystemAdapter::class);

        $diskR2Palsu->shouldReceive('putFileAs')
            ->once()
            ->andReturnUsing(function (...$arguments) use (&$objectsOnR2Tiruan, $newObjectPath) {
                $objectsOnR2Tiruan[$newObjectPath] = true;

                return $newObjectPath;
            });

        $diskR2Palsu->shouldReceive('delete')
            ->once()
            ->with($newObjectPath)
            ->andReturnUsing(function ($path) use (&$objectsOnR2Tiruan) {
                unset($objectsOnR2Tiruan[$path]);

                return true;
            });

        Storage::shouldReceive('disk')
            ->once()
            ->with('r2')
            ->andReturn($diskR2Palsu);
    }

    private function failMetadataInsert(): void
    {
        // Biarkan callback transaksi berjalan, tetapi gagalkan insert metadata.
        $metadataTable = Mockery::mock();
        $metadataTable->shouldReceive('insert')
            ->once()
            ->andThrow(new RuntimeException('Simulasi kegagalan insert metadata'));

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(function ($callback) {
                return $callback();
            });

        DB::shouldReceive('table')
            ->once()
            ->with('bukti_pengajuan')
            ->andReturn($metadataTable);
    }
}
