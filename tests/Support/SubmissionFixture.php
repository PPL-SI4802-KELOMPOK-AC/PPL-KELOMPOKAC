<?php

namespace Tests\Support;

use App\Models\PengajuanPlts;
use App\Models\User;
use App\Services\Pengajuan\LocationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class SubmissionFixture
{
    public static function user(string $name, string $email, string $password, string $role = 'masyarakat'): User
    {
        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    public static function submission(User $owner, string $summary, string $ticket, string $status = 'draft'): PengajuanPlts
    {
        $draft = new PengajuanPlts;
        $draft->user_id = $owner->id;
        $draft->nomor_tiket = $ticket;
        $draft->ringkasan_pengajuan = $summary;
        $draft->status_terkini = $status;
        $draft->status_diperbarui_pada = now();
        $draft->save();

        return $draft;
    }

    public static function draftTicket(): string
    {
        return 'DRAFT-DUSK-'.Str::upper(Str::random(12));
    }

    public static function address(string $detail): string
    {
        return app(LocationCatalog::class)->address([
            'kabupaten' => '3205', 'kecamatan' => 'Cikelet', 'desa' => '32.05.30.2010',
            'alamat' => $detail,
        ]);
    }

    public static function location(PengajuanPlts $draft, string $address, ?float $latitude = null, ?float $longitude = null): void
    {
        $draft->lokasi()->create([
            'alamat_deskriptif' => $address,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
    }

    public static function photo(PengajuanPlts $draft, string $filename, int $bytes = 1024): void
    {
        $draft->bukti()->create([
            'nama_file_asli' => $filename,
            'path_file' => "bukti-pengajuan/{$draft->id}/{$filename}",
            'mime_type' => 'image/png',
            'ukuran_byte' => $bytes,
            'keterangan' => null,
        ]);
    }

    public static function evidenceDraft(string $case, string $email, string $password): array
    {
        $suffix = $case === '01' ? '' : ' TC'.$case;
        $user = self::user('Pengguna Uji PBI07'.$suffix, $email, $password);
        $draft = self::submission($user, 'Draft lokasi untuk pengujian TC-07-'.$case, 'DUSK-'.Str::upper(Str::random(16)));
        self::location($draft, 'Desa Uji PBI07'.$suffix.', Kecamatan Uji, Kabupaten Uji', -6.914744, 107.609810);

        return [$user, $draft];
    }

    public static function reviewDraft(string $case, string $summary): array
    {
        $email = 'dusk-pbi08-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-08-'.$case;
        $address = self::address('Kampung Uji TC'.$case.', RT 01');
        $user = self::user('Pengguna Uji PBI08 TC'.$case, $email, $password);
        $draft = self::submission($user, $summary, self::draftTicket());
        self::location($draft, $address);

        return [$user, $draft, $email, $password];
    }

    public static function removeDraft(PengajuanPlts $draft): void
    {
        $draft->bukti()->delete();
        $draft->lokasi()->delete();
        $draft->delete();
    }

    public static function removeWithHistory(PengajuanPlts $draft): void
    {
        DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $draft->id)->delete();
        self::removeDraft($draft);
    }

    public static function png(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6l1sAAAAASUVORK5CYII=',
            true
        );
    }

    public static function evidenceCase(string $case): array
    {
        $email = 'dusk-pbi07-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-07-'.$case;
        [$user, $draft] = self::evidenceDraft($case, $email, $password);

        return [$user, $draft, $email, $password];
    }
}
