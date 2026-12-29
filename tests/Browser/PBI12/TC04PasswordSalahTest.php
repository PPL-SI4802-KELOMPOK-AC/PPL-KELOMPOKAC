<?php

namespace Tests\Browser\PBI12;

class TC04PasswordSalahTest extends PBI12TestCase
{
    /** TC-PBI12-04: Password salah ditolak. */
    public function test_tc_pbi12_04_password_salah(): void
    {
        $this->assertRejectedLogin($this->fixture['masyarakat']->email, 'password-salah');
    }
}
