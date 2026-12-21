<?php

namespace Tests\Browser\PBI22;

use App\Models\LaporanElektrifikasi;
use App\Models\StaffAccessProfile;
use App\Models\User;
use App\Services\StaffPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

class TC2216Test extends PBI22TestCase
{
    public function test_petugas_dengan_izin_lihat_hanya_dapat_membaca(): void
    {
        [$reader, $profile, $draft] = DB::transaction(function () {
            $profile = new StaffAccessProfile();
            $profile->forceFill([
                'name' => $this->runMarker, 'name_key' => StaffPermissionCatalog::key($this->runMarker),
                'description' => 'Uji baca laporan PBI-22', 'is_active' => true,
                'ever_assigned' => true, 'version' => 1,
            ])->save();
            $reader = new User([
                'name' => $this->runMarker, 'email' => strtolower($this->runMarker).'@example.test',
                'password' => bin2hex(random_bytes(24)),
            ]);
            $reader->role = 'pemerintah';
            $reader->is_active = true;
            $reader->save();
            DB::table('staff_profile_permissions')->insert([
                'profile_id' => $profile->id, 'permission_code' => 'laporan.view',
            ]);
            DB::table('staff_profile_assignments')->insert([
                'user_id' => $reader->id, 'profile_id' => $profile->id,
                'assigned_by' => null, 'assigned_at' => now(),
            ]);
            $draft = new LaporanElektrifikasi($this->validFilters());
            $draft->user_id = $reader->id;
            $draft->save();

            return [$reader, $profile, $draft];
        });

        try {
            $before = $draft->fresh()->getRawOriginal();
            $this->browse(function (Browser $browser) use ($reader, $draft) {
                $this->signIn($browser, $reader);
                $browser->assertSee($draft->judul)->assertSeeLink('Lihat')
                    ->assertDontSeeLink('Buat laporan')->assertDontSeeLink('Edit')
                    ->assertMissing('.report-delete')->clickLink('Lihat')
                    ->waitForText('Draf tersimpan', 30)->assertDontSeeLink('Edit draf')
                    ->assertMissing('.report-delete');
                $path = '/pemerintah/laporan';
                $detail = $path.'/'.$draft->id;
                $filters = $this->validFilters(['judul' => $this->title('ditolak')]);
                foreach ([
                    ['GET', $path.'/buat'], ['GET', $detail.'/edit'],
                    ['POST', $path], ['PUT', $detail], ['DELETE', $detail],
                ] as [$method, $url]) {
                    $result = $this->request($browser, $method, $url, $filters);
                    $this->assertSame(403, (int) $result['status'], "$method $url");
                }
                $this->openPreview($browser, $filters, $draft->id);
                $browser->assertMissing('.report-preview-actions')->assertDontSeeLink('Kembali ke formulir');
            });
            $this->assertSame($before, $draft->fresh()->getRawOriginal());
            $this->assertSame(1, LaporanElektrifikasi::where('user_id', $reader->id)->count());
        } finally {
            DB::transaction(function () use ($reader, $profile) {
                User::whereKey($reader->id)->where('email', $reader->email)->lockForUpdate()->firstOrFail();
                StaffAccessProfile::whereKey($profile->id)->where('name', $this->runMarker)->lockForUpdate()->firstOrFail();
                LaporanElektrifikasi::where('user_id', $reader->id)->where('judul', 'like', $this->runMarker.'%')->delete();
                DB::table('staff_profile_assignments')->where('user_id', $reader->id)->where('profile_id', $profile->id)->delete();
                DB::table('staff_profile_permissions')->where('profile_id', $profile->id)->where('permission_code', 'laporan.view')->delete();
                $profile->delete();
                $reader->delete();
            });
        }
    }
}
