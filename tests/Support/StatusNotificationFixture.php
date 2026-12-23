<?php

namespace Tests\Support;

use App\Events\PengajuanStatusChanged;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait StatusNotificationFixture
{
    protected function migrateNotifications(?callable $beforeMigration = null): void
    {
        // Struktur lama TiDB sebelum migration SCRUM-23.
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts');
            $table->string('jenis', 50);
            $table->text('pesan');
            $table->timestamp('dibaca_pada')->nullable();
        });
        if ($beforeMigration !== null) {
            $beforeMigration();
        }
        (require database_path('migrations/2026_12_01_000003_link_status_history_to_notifications.php'))->up();
    }

    protected function transitionEvent(
        int $submissionId,
        string $previous = 'diajukan',
        string $next = 'diverifikasi',
        string $at = '2026-12-01 09:00:00',
        ?string $note = null,
        ?int $actor = null,
    ): PengajuanStatusChanged {
        return DB::transaction(function () use ($submissionId, $previous, $next, $at, $note, $actor) {
            DB::table('pengajuan_plts')->where('id', $submissionId)->update([
                'status_terkini' => $next, 'status_diperbarui_pada' => $at,
            ]);
            $id = DB::table('riwayat_status_pengajuan')->insertGetId([
                'pengajuan_id' => $submissionId,
                ...($actor === null ? [] : ['diubah_oleh' => $actor]),
                'status_sebelumnya' => $previous,
                'status_baru' => $next,
                'jenis_tindakan' => 'tindak_lanjut',
                'created_at' => $at,
                'catatan' => $note,
            ]);

            return new PengajuanStatusChanged($submissionId, $id, $previous, $next);
        });
    }
}
