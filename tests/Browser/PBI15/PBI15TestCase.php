<?php

namespace Tests\Browser\PBI15;

use App\Events\PengajuanStatusChanged;
use App\Models\User;
use App\Services\DuskReviewDatabase;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\Support\DuskReviewCredentials;
use Tests\Support\ReviewBrowser;
use Tests\Support\StatusNotificationFixture;
use Tests\Support\TidbTeamDuskTestCase;

abstract class PBI15TestCase extends TidbTeamDuskTestCase
{
    use StatusNotificationFixture {
        transitionEvent as private prepareTransition;
    }

    protected const PAGE = '/pemerintah/tindak-lanjut/';

    protected const CONTINUE = 'layak';

    protected const REJECT = 'tidak_layak';

    protected array $fixture;

    private string $run;

    private array $submissions = [];

    /** Plaintext only for accounts generated during this opted-in local run. */
    private array $reviewPasswords = [];

    private ?ReviewBrowser $reviewBrowser = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTeamDatabase();
        $this->run = Str::before(class_basename(static::class), 'Test').'-'.Str::upper(Str::random(10));
        $this->fixture = DB::transaction(function () {
            $staff = $this->createAccount('Petugas', 'pemerintah');
            $owner = $this->createAccount('Warga', 'masyarakat');
            $other = $this->createAccount('Warga Lain', 'masyarakat');
            $profileId = DB::table('staff_access_profiles')->insertGetId([
                'name' => $this->run, 'name_key' => StaffPermissionCatalog::key($this->run),
                'description' => 'Profil khusus satu percobaan Dusk', 'is_active' => true, 'ever_assigned' => true,
            ]);
            DB::table('staff_profile_assignments')->insert([
                'profile_id' => $profileId, 'user_id' => $staff->id, 'assigned_by' => $staff->id, 'assigned_at' => now(),
            ]);

            return ['staff' => $staff, 'society' => $owner, 'other' => $other, 'profile' => $profileId];
        });
        fwrite(STDERR, "\nTiDB terangdesa_uji_tim · {$this->run} · ID warga {$this->fixture['society']->id} · ID petugas {$this->fixture['staff']->id}\n");
    }

    protected function createAccount(string $name, string $role): User
    {
        $password = Str::random(32);
        $user = new User;
        $user->forceFill([
            'name' => $name.' Dusk '.$this->run,
            'email' => 'dusk-'.Str::lower($this->run).'-'.Str::lower(Str::random(8)).'@tim-uji.example.test',
            'password' => Hash::make($password),
            'role' => $role, 'is_active' => true,
        ])->save();

        if (DuskReviewCredentials::enabled(getenv('DUSK_REVIEW_CREDENTIALS'), getenv('CI'), app()->environment())) {
            $this->reviewPasswords[$user->id] = $password;
        }

        return $user;
    }

    protected function newBrowser($driver): ReviewBrowser
    {
        return $this->reviewBrowser = parent::newBrowser($driver);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->reviewBrowser !== null) {
                foreach ($this->submissions as $id) {
                    $status = DB::table('pengajuan_plts')->where('id', $id)->value('status_terkini');
                    $history = DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->orderBy('id')->pluck('id');
                    $notifications = DB::table('notifikasi')->where('pengajuan_id', $id)->orderBy('id')->pluck('id');
                    $drafts = DB::table('tindak_lanjut_pengajuan')->where('pengajuan_id', $id)->orderBy('id')->pluck('id');
                    fwrite(STDERR, "\nTiDB · pengajuan {$id} · status {$status} · draf ".($drafts->implode(', ') ?: 'kosong')
                        .' · riwayat '.($history->implode(', ') ?: 'kosong').' · notifikasi '.($notifications->implode(', ') ?: 'kosong')."\n");
                }
                $delay = getenv('DUSK_RESULT_PAUSE');
                $this->reviewBrowser->explain('Cek hasil percobaan di TiDB dengan ID di terminal.', $delay === false ? 5000 : max(0, (int) $delay));
            }
            if ($this->status()->isSuccess() && $this->reviewPasswords !== []) {
                $this->printReviewAccounts();
            }
        } finally {
            $this->reviewPasswords = [];
            parent::tearDown();
        }
    }

    private function printReviewAccounts(): void
    {
        // Never print credentials if this process has switched away from the test schema.
        $server = DB::selectOne('SELECT DATABASE() AS nama, VERSION() AS versi');
        if ($server->nama !== DuskReviewDatabase::NAME || ! str_contains($server->versi, 'TiDB')
            || ! DuskReviewCredentials::enabled(getenv('DUSK_REVIEW_CREDENTIALS'), getenv('CI'), app()->environment())) {
            return;
        }

        fwrite(STDERR, "\n=== AKUN REVIEW {$this->run} · TiDB terangdesa_uji_tim ===\n");
        fwrite(STDERR, "Login: http://127.0.0.1:8001/login (dusk:review-serve)\n");
        foreach ($this->reviewPasswords as $id => $password) {
            $account = DB::table('users')->where('id', $id)->first();
            if (! $account || ! DuskReviewDatabase::isFixture($account, $this->run)
                || ! Hash::check($password, $account->password)) {
                fwrite(STDERR, "Akun {$id} tidak lagi cocok dengan fixture; gunakan dusk:review-account jika diperlukan.\n");
                continue;
            }
            fwrite(STDERR, "\n{$account->name} ({$account->role}, ID {$id})\nEmail: {$account->email}\nPassword: {$password}\n");
        }
        fwrite(STDERR, "\nKotak Masuk warga: http://127.0.0.1:8001/notifikasi\n");
        fwrite(STDERR, "Daftar tindak lanjut petugas: http://127.0.0.1:8001/pemerintah/tindak-lanjut\n");
        foreach ($this->submissions as $id) {
            fwrite(STDERR, "Pengajuan {$id}: http://127.0.0.1:8001/pemerintah/tindak-lanjut/{$id}\n");
            fwrite(STDERR, "Riwayat {$id}: http://127.0.0.1:8001/pengajuan/riwayat/{$id}\n");
        }
        fwrite(STDERR, "Hak akses tetap mengikuti skenario. Jangan bagikan password atau rekaman terminal ini.\n");
    }

    protected function submission(
        ?string $outcome = null,
        bool $final = true,
        array $access = [],
        string $status = 'diajukan',
        ?User $owner = null,
    ): int {
        $staff = $this->fixture['staff']->id;
        $ownerId = $owner?->id ?? $this->fixture['society']->id;
        if ($access['hasPermission'] ?? true) {
            DB::table('staff_profile_permissions')->insertOrIgnore([
                'profile_id' => $this->fixture['profile'], 'permission_code' => StaffPermissionCatalog::FOLLOW_UP,
            ]);
        }
        $ticket = $this->ticketNumber(count($this->submissions) + 1);
        $id = DB::transaction(function () use ($outcome, $final, $access, $status, $staff, $ticket, $ownerId) {
            $id = DB::table('pengajuan_plts')->insertGetId([
                'user_id' => $ownerId,
                'nomor_tiket' => $ticket,
                'ringkasan_pengajuan' => 'Pengajuan Dusk '.$this->run,
                'status_terkini' => $status,
                'status_diperbarui_pada' => now(),
            ]);

            if ($access['assigned'] ?? true) {
                DB::table('inspection_assignments')->insert([
                    'pengajuan_id' => $id, 'staff_id' => $staff, 'assigned_by' => $staff, 'assigned_at' => now(),
                ]);
            }
            if ($outcome !== null) {
                DB::table('verification_results')->insert([
                    'pengajuan_id' => $id, 'outcome' => $outcome, 'is_final' => $final,
                    'finalized_by' => $final ? $staff : null, 'finalized_at' => $final ? now() : null,
                ]);
            }

            return $id;
        });

        $this->trackSubmission($id, $ticket);

        return $id;
    }

    // Also track pengajuan created by the actual web form, not just fixtures.
    protected function trackSubmission(int $id, ?string $ticket = null): void
    {
        $ticket ??= DB::table('pengajuan_plts')->where('id', $id)->value('nomor_tiket');
        $this->submissions[] = $id;
        fwrite(STDERR, "\nTiDB · {$ticket} · ID pengajuan {$id}\n");
    }

    protected function ticketNumber(int $sequence = 1): string
    {
        return 'PLTS-DUSK-'.$this->run.'-'.$sequence;
    }

    protected function runRows(string $table): \Illuminate\Database\Query\Builder
    {
        return DB::table($table)->whereIn('pengajuan_id', $this->submissions);
    }

    protected function transitionEvent(
        int $submissionId,
        string $previous = 'diajukan',
        string $next = 'diverifikasi',
        string $at = '2026-12-01 09:00:00',
        ?string $note = null,
        ?int $actor = null,
    ): PengajuanStatusChanged {
        return $this->prepareTransition($submissionId, $previous, $next, $at, $note, $actor ?? $this->fixture['staff']->id);
    }

    protected function saveAndApply(Browser $browser): Browser
    {
        return $browser->waitFor('@form-tindak-lanjut')->press('Simpan draf')
            ->waitFor('@ringkasan-draf')->press('Terapkan perubahan')
            ->waitForDialog()->acceptDialog();
    }

    protected function postFromBrowser(
        Browser $browser,
        int $id,
        array $expected = [200],
        array $transition = ['tindakan' => 'diverifikasi', 'status_awal' => 'diajukan'],
        string $suffix = '',
        ?string $error = null,
    ): void {
        $url = json_encode(self::PAGE.$id.$suffix, JSON_THROW_ON_ERROR);
        $input = json_encode($transition, JSON_THROW_ON_ERROR);
        $requests = count($expected);
        if ($browser instanceof ReviewBrowser) {
            $browser->explain($requests > 1
                ? 'Kirim tindakan yang sama dua kali untuk memeriksa pencegahan duplikat.'
                : 'Kirim permintaan langsung untuk memeriksa aturan di server.');
        }
        $browser->script(<<<JS
            window.pbi15Responses = null;
            const token = document.querySelector('input[name="_token"]').value;
            const send = () => fetch($url, {
                method: 'POST',
                headers: {'Accept': 'application/json'},
                body: new URLSearchParams({_token: token, ...$input})
            });
            Promise.all(Array.from({length: $requests}, send)).then(async responses => {
                const errors = await Promise.all(responses.map(async response => {
                    if (response.status !== 422) return [];
                    const body = await response.json();
                    return Object.values(body.errors ?? {}).flat();
                }));
                window.pbi15Errors = errors.flat();
                window.pbi15Responses = responses.map(response => response.status).sort();
            });
            JS);
        $browser->waitUntil('window.pbi15Responses !== null')->assertScript(
            'window.pbi15Responses',
            $expected,
        );
        if ($error !== null) {
            $browser->assertScript('window.pbi15Errors.includes('.json_encode($error, JSON_THROW_ON_ERROR).')', true);
        }
        if ($browser instanceof ReviewBrowser) {
            $browser->explain('Respons server sesuai harapan, HTTP '.implode(', ', $expected).'.');
        }
    }

    protected function assertState(int $id, string $status, int $historyCount): void
    {
        $this->assertSame($status, DB::table('pengajuan_plts')->where('id', $id)->value('status_terkini'));
        $this->assertSame($historyCount, DB::table('riwayat_status_pengajuan')->where('pengajuan_id', $id)->count());
    }
}
