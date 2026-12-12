<?php

namespace Tests\Browser\PBI23;

use App\Models\User;
use Laravel\Dusk\Browser;

/** Jalankan: php artisan dusk --filter=TC2313Test */
class TC2313Test extends PBI23TestCase
{
    public function test_tc_23_13_lindungi_admin_aktif_antar_sesi(): void
    {
        $first = $this->fixture['admin'];
        $second = new User(['name' => 'Admin Kedua', 'email' => 'kedua@pbi23.example.test', 'password' => 'password-demo-123']);
        $second->forceFill(['role' => 'admin', 'is_active' => true])->save();
        $this->browse(function (Browser $a, Browser $b) use ($first, $second) {
            $this->admin($a, '/admin/pengguna/'.$second->id.'/edit');
            $b->loginAs($second)->visit('/admin/pengguna/'.$first->id.'/edit')->pause($this->stepPause())->waitForText('Edit pengguna');
            $this->startAccountRequest($a, 'PUT', '/admin/pengguna/'.$second->id,
                $this->accountPayload(['name' => $second->name, 'email' => $second->email, 'role' => 'admin', 'is_active' => '0', 'password' => '', 'password_confirmation' => '']));
            $this->startAccountRequest($b, 'PUT', '/admin/pengguna/'.$first->id,
                $this->accountPayload(['name' => $first->name, 'email' => $first->email, 'role' => 'admin', 'is_active' => '0', 'password' => '', 'password_confirmation' => '']));
            $statuses = [$this->accountResponse($a)['status'], $this->accountResponse($b)['status']];
            $this->assertContains(200, $statuses);
            $this->assertContains(401, $statuses);
            $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());
            $loser = $statuses[0] === 401 ? $a : $b;
            $loser->visit('/admin/pengguna')->pause($this->stepPause())->waitForLocation('/login');
            $this->capture($loser, 'TC-23-13-admin-kehilangan-kewenangan');

            // Fresh targets have no runtime or audit references.
            $third = $this->unusedAccount('admin');
            $fourth = $third->replicate()->forceFill(['email' => 'admin-keempat@pbi23.example.test']);
            $fourth->save();
            User::whereKey([$first->id, $second->id])->update(['is_active' => false]);
            $a->driver->manage()->deleteAllCookies();
            $b->driver->manage()->deleteAllCookies();
            $a->loginAs($third)->visit('/admin/pengguna/'.$fourth->id.'/hapus')->waitForText('Konfirmasi hapus akun');
            $b->loginAs($fourth)->visit('/admin/pengguna/'.$third->id.'/hapus')->waitForText('Konfirmasi hapus akun');
            $this->startAccountRequest($a, 'DELETE', '/admin/pengguna/'.$fourth->id, ['confirmed' => true]);
            $this->startAccountRequest($b, 'DELETE', '/admin/pengguna/'.$third->id, ['confirmed' => true]);
            $statuses = [$this->accountResponse($a)['status'], $this->accountResponse($b)['status']];
            sort($statuses);
            $this->assertSame([200, 401], $statuses);
            $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());
            $this->assertSame(1, User::whereKey([$third->id, $fourth->id])->count());
        });
    }
}
