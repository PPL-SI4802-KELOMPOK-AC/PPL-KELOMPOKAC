<?php

namespace Tests\Browser\PBI15;

final class TC1505ATest extends PBI15TestCase
{
    public function test_tc_15_05a_assigned_staff_without_permission_is_denied(): void
    {
        $this->assertAccessDenied($this->submission(self::CONTINUE, access: ['hasPermission' => false]), 'Profil petugas tidak memberikan izin untuk tindakan ini. Hubungi Admin.');
    }
}
