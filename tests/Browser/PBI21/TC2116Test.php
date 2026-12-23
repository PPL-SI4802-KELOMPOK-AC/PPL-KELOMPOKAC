<?php

namespace Tests\Browser\PBI21;

use App\Models\StaffAccessProfile;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2116Test extends PBI21TestCase
{
    public function test_pengguna_tanpa_izin_tidak_dapat_mengelola_progres(): void
    {
        $progressId = $this->draft(['tahap_progres' => 'Survei']);
        $before = DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])->count();
        $noPermission = $this->createTemporaryGovernmentUser('Petugas Uji Kedua', $this->pbi21Profile);
        $profile = new StaffAccessProfile;
        $limitedProfileName = 'Profil tanpa izin progres '.strtolower(substr($this->runMarker, -8));
        $profile->forceFill(['name' => $limitedProfileName, 'name_key' => StaffPermissionCatalog::key($limitedProfileName),
            'description' => 'Uji akses tanpa izin progres', 'is_active' => true, 'ever_assigned' => false, 'version' => 1])->save();
        $this->trackTemporaryProfile((int) $profile->id);
        DB::table('staff_profile_permissions')->insert(['profile_id' => $profile->id, 'permission_code' => 'wilayah.view']);
        DB::table('staff_profile_assignments')->where('user_id', $noPermission->id)->update(['profile_id' => $profile->id]);

        $this->browse(function (Browser $browser) use ($noPermission, $progressId) {
            $browser->visit('/pemerintah/progres-elektrifikasi')->assertPathIs('/login');

            $browser->loginAs($this->fixture['society']);
            $societyResponse = $this->api($browser, 'GET', '/pemerintah/progres-elektrifikasi');
            $this->assertSame(403, $societyResponse['status']);

            $browser->loginAs($this->fixture['admin']);
            $adminResponse = $this->api($browser, 'GET', '/pemerintah/progres-elektrifikasi');
            $this->assertSame(403, $adminResponse['status']);

            $browser->loginAs($noPermission)->visit('/pemerintah/wilayah')
                ->pause($this->stepPauseMs())->waitFor('h1');
            foreach ([
                ['GET', '/pemerintah/progres-elektrifikasi'],
                ['POST', '/pemerintah/progres-elektrifikasi'],
                ['PUT', '/pemerintah/progres-elektrifikasi/'.$progressId],
                ['POST', '/pemerintah/progres-elektrifikasi/'.$progressId.'/finalisasi'],
                ['POST', '/pemerintah/progres-elektrifikasi/'.$progressId.'/koreksi'],
                ['DELETE', '/pemerintah/progres-elektrifikasi/'.$progressId],
            ] as [$method, $path]) {
                $response = $this->api($browser, $method, $path, $this->payload());
                $this->assertSame(403, $response['status'], "$method $path harus ditolak");
            }
        });
        $this->assertSame($before, DB::table('progres_elektrifikasi')->whereIn('wilayah_id', [$this->regionA, $this->regionB])->count());
        $this->assertDatabaseHas('progres_elektrifikasi', ['id' => $progressId, 'status' => 'draft', 'tahap_progres' => 'Survei']);
    }
}
