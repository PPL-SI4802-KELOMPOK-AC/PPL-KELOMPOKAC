<?php

namespace Tests\Browser\PBI20;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Integration\TiDB\TiDbTestTarget;

trait TracksCandidateFixture
{
    private array $ownedCandidates = [];
    private array $ownedSubmissions = [];
    private array $ownedUsers = [];
    private array $ownedProfiles = [];
    private ?array $baselinePositions = null;
    private string $fixtureToken;

    private function fixtureDirectory(): string
    {
        return self::$database.'-artifacts';
    }

    private function beginFixtureEvidence(): void
    {
        $this->fixtureToken = 'AUTO-TC-PBI20-'.Str::upper(Str::random(12));
        $this->baselinePositions = $this->candidatePositions();
        file_put_contents($this->fixtureDirectory().'/created-candidates.jsonl', '');
    }

    private function candidatePositions(): array
    {
        return DB::table('kandidat_prioritas')->orderBy('id')->pluck('posisi', 'id')
            ->map(fn ($position) => (int) $position)->all();
    }

    private function finishFixtureEvidence(): void
    {
        if ($this->baselinePositions === null) {
            return;
        }
        TiDbTestTarget::verify(DB::connection()->getPdo());
        $receipt = $this->fixtureDirectory().'/created-candidates.jsonl';
        $created = file($receipt, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $ids = array_values(array_unique([...$this->ownedCandidates, ...array_map('intval', $created)]));
        $after = $this->candidatePositions();
        $evidence = [
            'database' => TiDbTestTarget::DATABASE, 'method' => $this->name(), 'marker' => $this->fixtureToken,
            'before_positions' => $this->baselinePositions, 'after_positions' => $after,
            'candidate_ids' => $ids,
            'candidates' => DB::table('kandidat_prioritas')->whereIn('id', $ids)->get()->all(),
            'candidate_history' => DB::table('riwayat_kandidat_prioritas')->whereIn('kandidat_id', $ids)->orderBy('id')->get()->all(),
            'submissions' => DB::table('pengajuan_plts')->whereIn('id', $this->ownedSubmissions)->get(['id', 'wilayah_id', 'nomor_tiket', 'status_terkini'])->all(),
            'submission_history' => DB::table('riwayat_status_pengajuan')->whereIn('pengajuan_id', $this->ownedSubmissions)->get()->all(),
            'user_ids' => $this->ownedUsers, 'profile_ids' => $this->ownedProfiles,
        ];
        $path = $this->fixtureDirectory().'/'.$this->name().'-evidence.json';
        file_put_contents($path, json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if ($ids !== [] || $this->ownedSubmissions !== [] || $this->ownedProfiles !== [] || $this->ownedUsers !== []) {
            $this->releaseFixtures($ids);
        }
        $evidence['restored_positions'] = $this->candidatePositions();
        file_put_contents($path, json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        fwrite(STDOUT, PHP_EOL.'PBI20_EVIDENCE '.json_encode([
            'method' => $this->name(), 'before' => count($this->baselinePositions), 'after' => count($after),
            'restored' => count($evidence['restored_positions']), 'candidate_ids' => $ids,
            'submission_ids' => $this->ownedSubmissions, 'path' => $path,
        ], JSON_THROW_ON_ERROR).PHP_EOL);
        $this->assertSame($this->baselinePositions, array_intersect_key($evidence['restored_positions'], $this->baselinePositions));
    }

    private function releaseFixtures(array $ids): void
    {
        // Delete only this method's exact IDs. Removing a non-tail fixture
        // would leave a gap in the shared priority list, so refuse it.
        DB::transaction(function () use ($ids) {
            $positions = DB::table('kandidat_prioritas')->orderBy('id')->lockForUpdate()->pluck('posisi', 'id')
                ->map(fn ($position) => (int) $position)->all();
            $owned = array_intersect_key($positions, array_flip($ids));
            $other = array_diff_key($positions, array_flip($ids));
            if (array_intersect_key($this->baselinePositions, array_flip($ids)) !== []
                || ($owned !== [] && $other !== [] && min($owned) <= max($other))) {
                throw new RuntimeException('Fixture release refused: a shared candidate could be affected. Evidence: '.$this->fixtureDirectory());
            }
            if ($ids !== []) {
                DB::table('riwayat_kandidat_prioritas')->whereIn('kandidat_id', $ids)->delete();
                DB::table('kandidat_prioritas')->whereIn('id', $ids)->delete();
            }
            if ($this->ownedSubmissions !== []) {
                $submissions = DB::table('pengajuan_plts')->whereIn('id', $this->ownedSubmissions)
                    ->where('ringkasan_pengajuan', 'like', $this->fixtureToken.' %')->lockForUpdate()->pluck('id')->all();
                if (count($submissions) !== count($this->ownedSubmissions)) {
                    throw new RuntimeException('Submission fixture ownership changed.');
                }
                foreach (['notifikasi', 'bukti_pengajuan', 'verification_results', 'inspection_assignments',
                    'tindak_lanjut_pengajuan', 'riwayat_status_pengajuan'] as $table) {
                    DB::table($table)->whereIn('pengajuan_id', $submissions)->delete();
                }
                DB::table('pengajuan_plts')->whereIn('id', $submissions)->delete();
            }
            if ($this->ownedProfiles !== []) {
                DB::table('staff_profile_assignments')->whereIn('profile_id', $this->ownedProfiles)->delete();
                DB::table('staff_profile_permissions')->whereIn('profile_id', $this->ownedProfiles)->delete();
                DB::table('staff_access_profiles')->whereIn('id', $this->ownedProfiles)->delete();
            }
            if ($this->ownedUsers !== []) {
                DB::table('users')->whereIn('id', $this->ownedUsers)->where('name', 'like', $this->fixtureToken.'%')->delete();
            }
        }, 3);
    }
}
