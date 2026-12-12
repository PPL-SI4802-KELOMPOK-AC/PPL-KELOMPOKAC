<?php

namespace Tests\Browser\PBI23;

use App\Services\AdminActivityRecorder;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2308Test */
class TC2308Test extends PBI23TestCase
{
    public function test_tc_23_08_hapus_akun_memenuhi_syarat(): void
    {
        $user = $this->unusedAccount();
        app(AdminActivityRecorder::class)->record($this->fixture['admin'], $user, created: true);
        $this->browse(function (Browser $b) use ($user) {
            $this->admin($b);
            $b->click('@delete-user-'.$user->id)->pause($this->stepPause())->waitForText('Konfirmasi hapus akun');
            $this->confirmAccountDeletion($b);
            $b->waitForText('Akun pengguna berhasil dihapus.')->assertDontSee($user->email);
            $this->assertDatabaseMissing('users', ['id' => $user->id]);
            $this->assertDatabaseHas('wilayah', ['id' => $this->fixture['region']]);
            foreach (['user.created', 'user.deleted'] as $action) {
                $this->assertDatabaseHas('admin_activity_logs', [
                    'action' => $action, 'target_id' => $user->id, 'subject_id' => null, 'subject_name' => $user->name,
                ]);
            }
            $this->capture($b, 'TC-23-08-akun-dihapus');
        });
    }
}
