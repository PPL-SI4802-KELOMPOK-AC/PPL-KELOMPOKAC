<?php

namespace Tests\Browser\PBI15;

final class TC1505BTest extends PBI15TestCase
{
    public function test_tc_15_05b_permitted_staff_without_assignment_is_denied(): void
    {
        $this->assertAccessDenied($this->submission(self::CONTINUE, access: ['assigned' => false]), 'Pengajuan ini tidak ditugaskan kepada Anda.');
    }
}
