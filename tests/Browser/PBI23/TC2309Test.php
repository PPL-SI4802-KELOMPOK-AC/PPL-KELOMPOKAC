<?php

namespace Tests\Browser\PBI23;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2309Test */
class TC2309Test extends PBI23TestCase
{
    public function test_tc_23_09_batal_konfirmasi_hapus(): void
    {
        $user = $this->unusedAccount();
        $auditCount = DB::table('admin_activity_logs')->count();
        $this->browse(function (Browser $b) use ($user, $auditCount) {
            $this->admin($b);
            $b->click('@delete-user-'.$user->id)->pause($this->stepPause())->waitForText('Konfirmasi hapus akun');
            $this->assertSame(422, $this->request($b, 'DELETE', '/admin/pengguna/'.$user->id, ['confirmed' => false])['status']);
            $b->clickLink('Batal')->pause($this->stepPause())->waitForText('Pengguna & akses')->assertSee($user->email);
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->assertDatabaseCount('admin_activity_logs', $auditCount);
            $this->capture($b, 'TC-23-09-batal-hapus');
        });
    }
}
