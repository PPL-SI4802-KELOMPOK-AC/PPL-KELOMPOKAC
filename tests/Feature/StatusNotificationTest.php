<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\PBI24Fixture;
use Tests\Support\StatusNotificationFixture;
use Tests\TestCase;

class StatusNotificationTest extends TestCase
{
    use PBI24Fixture, StatusNotificationFixture;

    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(str_repeat('n', 32)),
        ]);
        DB::purge('sqlite');
        $this->withoutVite();
        $this->accounts = $this->buildAccessFixture();
        Schema::table('pengajuan_plts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->string('nomor_tiket');
        });
        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->string('status_sebelumnya');
            $table->text('catatan')->nullable();
        });
    }

    public function test_tc_18_feature_read_action_keeps_first_read_time(): void
    {
        $this->migrateNotifications();

        $submissionId = $this->submission('PLTS-A');
        event($this->transitionEvent($submissionId));
        event($this->transitionEvent($submissionId, 'diverifikasi', 'diproses'));
        $id = DB::table('notifikasi')->min('id');

        $this->actingAs($this->accounts['society'])
            ->patch(route('notifikasi.read', $id))->assertRedirect(route('notifikasi.show', $id));
        $readAt = DB::table('notifikasi')->where('id', $id)->value('dibaca_pada');
        $this->assertNotNull($readAt);
        $this->travel(1)->minutes();
        $this->patch(route('notifikasi.read', $id))->assertRedirect(route('notifikasi.show', $id));
        $this->assertSame($readAt, DB::table('notifikasi')->where('id', $id)->value('dibaca_pada'));
        $this->assertSame(1, DB::table('notifikasi')->whereNull('dibaca_pada')->count());
    }

    public function test_tc_18_feature_other_resident_cannot_view_read_or_delete(): void
    {
        $this->migrateNotifications();

        $other = $this->accounts['society']->replicate();
        $other->email = 'other@pbi18.example.test';
        $other->save();
        $submissionId = $this->submission('PLTS-A');
        $this->submission('PLTS-B', $other->id);
        event($this->transitionEvent($submissionId));
        $id = DB::table('notifikasi')->value('id');

        $this->actingAs($other)->get(route('notifikasi.index'))->assertDontSee('PLTS-A');
        $this->getJson(route('notifikasi.show', $id))->assertNotFound();
        $this->patchJson(route('notifikasi.read', $id))->assertNotFound();
        $this->deleteJson(route('notifikasi.destroy', $id))->assertNotFound();
        $this->assertDatabaseHas('notifikasi', ['id' => $id, 'dibaca_pada' => null, 'dihapus_pada' => null]);
    }

    public function test_tc_18_feature_rollback_never_dispatches_notification(): void
    {
        $this->migrateNotifications();

        $submissionId = $this->submission('PLTS-A');
        try {
            DB::transaction(function () use ($submissionId) {
                // Buat riwayat lalu jadwalkan event seperti PBI-15, sebelum transaksi luar gagal.
                event($this->transitionEvent($submissionId));
                $this->assertDatabaseCount('notifikasi', 0);
                throw new RuntimeException('uji rollback');
            });
            $this->fail('Transaksi harus gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('uji rollback', $exception->getMessage());
        }

        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertDatabaseCount('riwayat_status_pengajuan', 0);
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submissionId, 'status_terkini' => 'diajukan']);
    }

    public function test_tc_18_feature_database_rejects_duplicate_history_even_for_another_recipient(): void
    {
        $this->migrateNotifications();

        $submissionId = $this->submission('PLTS-A');
        $event = $this->transitionEvent($submissionId);
        event($event);

        // Percobaan kedua melewati listener agar batas unik database diuji langsung.
        try {
            DB::table('notifikasi')->insert([
                'user_id' => $this->accounts['staff']->id,
                'pengajuan_id' => $submissionId,
                'riwayat_status_id' => $event->historyId,
                'jenis' => 'perubahan_status',
                'pesan' => 'Percobaan duplikat.',
            ]);
            $this->fail('Database seharusnya menolak ID riwayat yang sudah dipakai.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertStringContainsString('notifikasi.riwayat_status_id', $exception->getMessage());
        }

        $this->assertDatabaseCount('notifikasi', 1);
        $this->assertDatabaseHas('notifikasi', [
            'riwayat_status_id' => $event->historyId,
            'user_id' => $this->accounts['society']->id,
        ]);
    }

    public function test_tc_18_feature_processing_failure_is_logged_and_retry_is_idempotent(): void
    {
        $this->migrateNotifications();

        Log::spy();
        $submissionId = $this->submission('PLTS-A');
        DB::transaction(function () use ($submissionId, &$historyId) {
            DB::unprepared("CREATE TRIGGER fail_notification BEFORE INSERT ON notifikasi BEGIN SELECT RAISE(ABORT, 'uji retry'); END");
            $event = $this->transitionEvent($submissionId);
            $historyId = $event->historyId;
            event($event);
            $this->assertDatabaseCount('notifikasi', 0);
        });

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $context['riwayat_status_id'] === $historyId);
        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertDatabaseHas('pengajuan_plts', ['id' => $submissionId, 'status_terkini' => 'diverifikasi']);
        $this->assertDatabaseHas('riwayat_status_pengajuan', ['id' => $historyId, 'pengajuan_id' => $submissionId]);
        DB::unprepared('DROP TRIGGER fail_notification');
        $this->artisan('notifikasi-status:retry', ['riwayat' => $historyId])->assertSuccessful();
        $this->artisan('notifikasi-status:retry', ['riwayat' => $historyId])->assertSuccessful();
        $this->assertDatabaseCount('notifikasi', 1);
        $this->assertDatabaseHas('notifikasi', ['riwayat_status_id' => $historyId, 'user_id' => $this->accounts['society']->id]);
    }

    public function test_legacy_notifications_remain_accessible_after_migration(): void
    {
        $owner = $this->accounts['society'];
        $submission = $this->submission('PLTS-LAMA');
        $other = $owner->replicate();
        $other->email = 'legacy-other@pbi18.example.test';
        $other->save();

        $legacyId = null;
        $this->migrateNotifications(function () use ($owner, $submission, &$legacyId) {
            $legacy = [
                'user_id' => $owner->id,
                'pengajuan_id' => $submission,
                'jenis' => 'pemberitahuan',
                'pesan' => 'Pesan lama untuk pengusul.',
            ];
            $legacyId = DB::table('notifikasi')->insertGetId($legacy);
            DB::table('notifikasi')->insert(array_replace($legacy, [
                'pesan' => 'Pesan lama kedua.',
                'dibaca_pada' => '2026-12-01 08:00:00',
            ]));
        });

        $this->assertSame(2, DB::table('notifikasi')->whereNull('riwayat_status_id')->count());
        $detail = route('notifikasi.show', $legacyId);
        $this->actingAs($other)->get($detail)->assertNotFound()->assertDontSee('Pesan lama untuk pengusul.');
        $this->actingAs($owner)->get(route('notifikasi.index'))->assertOk()
            ->assertSee('PLTS-LAMA')->assertSee('1 belum dibaca');
        $this->get($detail)->assertOk()->assertSee('Pesan lama untuk pengusul.');
        $this->patch(route('notifikasi.read', $legacyId))->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('Sudah dibaca')->assertSee('0 belum dibaca');
    }

    private function submission(string $ticket, ?int $owner = null): int
    {
        return DB::table('pengajuan_plts')->insertGetId([
            'user_id' => $owner ?? $this->accounts['society']->id,
            'nomor_tiket' => $ticket,
            'status_terkini' => 'diajukan',
            'status_diperbarui_pada' => now(),
        ]);
    }
}
