<?php

namespace Tests\Browser\PBI15;

use App\Models\User;
use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI24\PBI24TestCase;
use Tests\Support\ReviewBrowser;
use Tests\Support\StatusNotificationFixture;

abstract class PBI15TestCase extends PBI24TestCase
{
    use StatusNotificationFixture;

    protected const SERVER_ROUTER = __DIR__.'/../../Support/pbi15-browser-router.php';

    protected const CHROME_ARGUMENTS = ['--remote-debugging-pipe'];

    private ?ReviewBrowser $reviewBrowser = null;

    protected function driver(): \Facebook\WebDriver\Remote\RemoteWebDriver
    {
        if (getenv('PPL_DUSK_HEADLESS') !== '1') {
            return parent::driver();
        }

        return $this->chromeDriver(['--headless=new', '--disable-gpu']);
    }

    protected function newBrowser($driver)
    {
        if (getenv('PPL_DUSK_HEADLESS') === '1') {
            return parent::newBrowser($driver);
        }

        return $this->reviewBrowser = new ReviewBrowser($driver, $this->stepPause(), $this->typingPause());
    }

    protected function tearDown(): void
    {
        try {
            $this->reviewBrowser?->explain('Perhatikan tampilan terakhir sebelum Chrome ditutup.', $this->resultPause());
        } finally {
            parent::tearDown();
        }
    }

    protected const PAGE = '/pemerintah/tindak-lanjut/';

    protected const CONTINUE = 'layak';

    protected const REJECT = 'tidak_layak';

    protected function buildAccessFixture(): array
    {
        foreach (['tindak_lanjut_pengajuan', 'notifikasi', 'inspection_assignments', 'verification_results', 'lokasi_pengajuan', 'bukti_pengajuan'] as $table) {
            Schema::dropIfExists($table);
        }
        $fixture = parent::buildAccessFixture();
        Schema::table('pengajuan_plts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nomor_tiket')->nullable();
        });
        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->unsignedBigInteger('diubah_oleh')->nullable();
            $table->string('status_sebelumnya')->nullable();
            $table->string('hasil_verifikasi')->nullable();
            $table->text('catatan')->nullable();
        });
        foreach (['lokasi_pengajuan', 'bukti_pengajuan'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pengajuan_id');
            });
        }
        (require database_path('migrations/2026_12_01_000001_create_inspection_assignments.php'))->up();
        (require database_path('migrations/2026_12_01_000002_create_verification_results.php'))->up();
        (require database_path('migrations/2026_12_01_000002_register_follow_up_permission.php'))->up();
        $this->migrateNotifications(fn () => $this->beforeNotificationMigration($fixture));
        (require database_path('migrations/2026_12_22_000001_create_tindak_lanjut_pengajuan.php'))->up();

        $other = new User(['name' => 'Warga Lain', 'email' => 'other@pbi15.example.test', 'password' => 'password-khusus-uji']);
        $other->role = 'masyarakat';
        $other->is_active = true;
        $other->save();

        return $fixture + ['other' => $other];
    }

    protected function beforeNotificationMigration(array $fixture): void {}

    protected function submission(
        ?string $outcome = null,
        bool $final = true,
        array $access = [],
        string $status = 'diajukan',
    ): int {
        $staffId = $this->fixture['staff']->id;
        $this->configureFollowUpPermission($staffId, $access);
        $id = DB::table('pengajuan_plts')->insertGetId([
            'user_id' => $this->fixture['society']->id,
            'nomor_tiket' => 'PLTS-UJI-'.(DB::table('pengajuan_plts')->count() + 1),
            'status_terkini' => $status,
            'status_diperbarui_pada' => now(),
        ]);
        if ($access['assigned'] ?? true) {
            DB::table('inspection_assignments')->insert([
                'pengajuan_id' => $id, 'staff_id' => $staffId, 'assigned_by' => $staffId, 'assigned_at' => now(),
            ]);
        }
        if ($outcome !== null) {
            DB::table('verification_results')->insert([
                'pengajuan_id' => $id, 'outcome' => $outcome, 'is_final' => $final,
                'finalized_by' => $final ? $staffId : null, 'finalized_at' => $final ? now() : null,
            ]);
        }

        return $id;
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

    private function configureFollowUpPermission(int|string $staffId, array $access): void
    {
        $profileId = DB::table('staff_profile_assignments')->where('user_id', $staffId)->value('profile_id');
        if ($access['hasPermission'] ?? true) {
            DB::table('staff_profile_permissions')->insertOrIgnore([
                'profile_id' => $profileId,
                'permission_code' => StaffPermissionCatalog::FOLLOW_UP,
            ]);
        }
    }
}
