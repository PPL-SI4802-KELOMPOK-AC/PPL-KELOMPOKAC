<?php

namespace Tests\Browser\PBI23;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2314Test */
class TC2314Test extends PBI23TestCase
{
    public function test_tc_23_14_referensi_baru_saat_hapus(): void
    {
        $user = $this->unusedAccount();
        $this->browse(function (Browser $b) use ($user) {
            $this->admin($b, '/admin/pengguna/'.$user->id.'/hapus');
            $b->assertVisible('button.access-danger');
            // The fixture connection commits a reference after preview and before deletion.
            $submission = $this->addSubmissionReference($user);
            $this->confirmAccountDeletion($b);
            $b->waitForText('Akun memiliki riwayat atau referensi operasional')->assertMissing('button.access-danger');
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'user_id' => $user->id]);
            $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'user.deleted', 'target_id' => $user->id]);
            $this->capture($b, 'TC-23-14-referensi-dipertahankan');
        });
    }
}
