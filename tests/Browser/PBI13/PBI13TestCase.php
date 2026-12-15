<?php

namespace Tests\Browser\PBI13;

use App\Models\PengajuanPlts;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\PBI24Fixture;

abstract class PBI13TestCase extends DuskTestCase
{
    use PBI13Runtime, PBI24Fixture {
        buildAccessFixture as private buildBaseFixture;
    }

    protected const SERVER_ROUTER = __DIR__.'/../../Support/pbi13-browser-router.php';

    protected const QUEUE = '/pemerintah/antrean-pemeriksaan';

    protected const PROOF_NAME = 'foto-lokasi-uji.png';

    protected array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(self::$database, DB::connection()->getDatabaseName());
        $this->fixture = $this->buildAccessFixture();
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            parent::tearDown();
        }
    }

    protected function buildAccessFixture(): array
    {
        foreach (['verification_results', 'inspection_assignments', 'bukti_pengajuan', 'lokasi_pengajuan'] as $table) {
            Schema::dropIfExists($table);
        }
        $fixture = $this->buildBaseFixture();

        Schema::table('pengajuan_plts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->string('nomor_tiket')->unique();
            $table->text('ringkasan_pengajuan')->nullable();
        });
        $this->createEvidenceTables();
        (require database_path('migrations/2026_12_01_000001_create_inspection_assignments.php'))->up();
        (require database_path('migrations/2026_12_01_000002_create_verification_results.php'))->up();

        $staff = $this->governmentUser('Petugas A', 'petugas-a');
        $otherStaff = $this->governmentUser('Petugas B', 'petugas-b');
        $unpermitted = $this->governmentUser('Petugas Tanpa Izin', 'tanpa-izin');
        $profileId = DB::table('staff_profile_assignments')->where('user_id', $fixture['staff']->id)->value('profile_id');
        foreach ([$staff, $otherStaff, $fixture['inactive']] as $member) {
            DB::table('staff_profile_assignments')->insert([
                'user_id' => $member->id, 'profile_id' => $profileId, 'assigned_at' => now(),
            ]);
        }

        return $fixture + ['coordinator' => $fixture['staff'], 'first' => $staff, 'second' => $otherStaff, 'unpermitted' => $unpermitted];
    }

    private function governmentUser(string $name, string $account): User
    {
        $user = new User(['name' => $name, 'email' => $account.'@pbi13.example.test', 'password' => 'kata-sandi-fixture']);
        $user->forceFill(['role' => 'pemerintah', 'is_active' => true])->save();

        return $user;
    }

    protected function submission(string $ticket, string $status = 'diajukan', ?User $staff = null, bool $withProof = false): PengajuanPlts
    {
        $submission = new PengajuanPlts;
        $submission->forceFill([
            'user_id' => $this->fixture['society']->id,
            'wilayah_id' => $this->fixture['region'],
            'nomor_tiket' => $ticket,
            'status_terkini' => $status,
            'status_diperbarui_pada' => now(),
        ])->save();
        $submission->lokasi()->create([
            'alamat_deskriptif' => 'Kampung Uji, Mekarjaya, Kabupaten Bandung, Jawa Barat',
            'latitude' => -6.9175,
            'longitude' => 107.6191,
        ]);

        if ($withProof) {
            $this->attachProof($submission);
        }
        if ($staff !== null) {
            $this->assignInspector($submission, $staff);
        }

        return $submission;
    }

    protected function row(PengajuanPlts $submission): string
    {
        return '[data-inspection-select="'.$submission->id.'"]';
    }

    protected function assignmentPath(PengajuanPlts $submission): string
    {
        return self::QUEUE.'/'.$submission->id.'/penugasan';
    }

    protected function startRequest(Browser $browser, string $path, string $method = 'GET', array $payload = []): void
    {
        $path = json_encode($path, JSON_THROW_ON_ERROR);
        $method = json_encode($method, JSON_THROW_ON_ERROR);
        $payload = json_encode($payload, JSON_THROW_ON_ERROR);
        $browser->script(<<<JS
            window.pbi13Response = null;
            const headers = {'Accept': 'application/json'};
            const method = $method;
            const request = {method: 'GET', headers};
            if (method !== 'GET') {
                request.method = 'POST';
                headers['X-CSRF-TOKEN'] = document.querySelector('input[name="_token"]').value;
                request.body = new URLSearchParams({_method: method, ...$payload});
            }
            fetch($path, request).then(async response => {
                window.pbi13Response = {status: response.status, redirected: response.redirected, body: await response.text()};
            }).catch(error => {
                window.pbi13Response = {status: 0, redirected: false, body: error.message};
            });
            JS);
    }

    protected function readResponse(Browser $browser): array
    {
        return $browser->waitUntil('window.pbi13Response !== null', 15)->script('return window.pbi13Response')[0];
    }

    protected function proofPath(PengajuanPlts $submission): string
    {
        return '/pemerintah/verifikasi/'.$submission->id.'/bukti/'.$submission->bukti()->firstOrFail()->id;
    }

    private function createEvidenceTables(): void
    {
        Schema::create('lokasi_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan_plts')->cascadeOnDelete();
            $table->text('alamat_deskriptif');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
        });
        Schema::create('bukti_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_plts')->cascadeOnDelete();
            $table->string('nama_file_asli');
            $table->string('path_file')->unique();
            $table->string('mime_type');
            $table->unsignedInteger('ukuran_byte');
            $table->text('keterangan')->nullable();
        });
    }

    private function assignInspector(PengajuanPlts $submission, User $staff): void
    {
        DB::table('inspection_assignments')->insert([
            'pengajuan_id' => $submission->id, 'staff_id' => $staff->id,
            'assigned_by' => $this->fixture['coordinator']->id,
            'initial_note' => 'Catatan awal sebelumnya', 'assigned_at' => now(),
        ]);
    }

    private function attachProof(PengajuanPlts $submission): void
    {
        $submission->bukti()->create([
            'nama_file_asli' => self::PROOF_NAME,
            'path_file' => 'private/fixture/'.$submission->id.'/foto.png',
            'mime_type' => 'image/png',
            'ukuran_byte' => 68,
        ]);
    }
}
