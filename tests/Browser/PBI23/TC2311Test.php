<?php

namespace Tests\Browser\PBI23;

use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2311Test */
class TC2311Test extends PBI23TestCase
{
    public function test_tc_23_11_tolak_hapus_akun_berelasi(): void
    {
        $user = $this->unusedAccount();
        $submission = $this->addSubmissionReference($user);
        $this->browse(function (Browser $b) use ($user, $submission) {
            $this->admin($b, '/admin/pengguna/'.$user->id.'/hapus');
            $b->assertSee('Akun memiliki riwayat atau referensi operasional')->assertMissing('button.access-danger');
            $this->capture($b, 'TC-23-11-hapus-ditolak');
            $b->clickLink('Atur penonaktifan')->pause($this->stepPause())->waitForText('Edit pengguna')
                ->select('is_active', '0')->pause($this->stepPause())->press('Simpan perubahan')
                ->waitForText('Perubahan pengguna berhasil disimpan.');
            $this->assertFalse($user->fresh()->is_active);
            $this->assertDatabaseHas('pengajuan_plts', ['id' => $submission, 'user_id' => $user->id]);
            $this->capture($b, 'TC-23-11-nonaktif-riwayat-utuh');
        });
    }
}
