<?php

namespace Tests\Browser\PBI23;

use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2315Test */
class TC2315Test extends PBI23TestCase
{
    public function test_tc_23_15_kelayakan_hapus_tidak_diketahui(): void
    {
        $user = $this->unusedAccount();
        $this->browse(function (Browser $b) use ($user) {
            $this->admin($b, '/admin/pengguna/'.$user->id.'/hapus');
            $b->assertVisible('button.access-danger');
            Schema::table('wilayah', fn ($table) => $table->dropColumn('created_by'));
            $this->confirmAccountDeletion($b);
            $b->waitForText('Kelayakan hapus akun tidak dapat dipastikan')->assertMissing('button.access-danger');
            $this->assertDatabaseHas('users', ['id' => $user->id]);
            $this->capture($b, 'TC-23-15-kelayakan-tidak-pasti');
            $b->clickLink('Atur penonaktifan')->pause($this->stepPause())->waitForText('Edit pengguna');
        });
    }
}
