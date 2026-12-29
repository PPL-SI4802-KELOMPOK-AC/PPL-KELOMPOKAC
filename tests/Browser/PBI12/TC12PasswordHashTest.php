<?php

namespace Tests\Browser\PBI12;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TC12PasswordHashTest extends PBI12TestCase
{
    /** TC-PBI12-12: Password akun tersimpan dalam bentuk hash. */
    public function test_tc_pbi12_12_password_tersimpan_dalam_bentuk_hash(): void
    {
        foreach (['masyarakat', 'pemerintah', 'admin'] as $role) {
            $password = $this->fixturePasswords[$this->fixture[$role]->email];
            $user = DB::table('users')->where('id', $this->fixture[$role]->id)->first();

            $this->assertNotSame($password, $user->password);
            $this->assertTrue(Hash::check($password, $user->password));
        }
    }
}
