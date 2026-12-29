<?php

namespace Tests\Browser\PBI12;

class TC05EmailTidakTerdaftarTest extends PBI12TestCase
{
    /** TC-PBI12-05: Email tidak terdaftar ditolak. */
    public function test_tc_pbi12_05_email_tidak_terdaftar(): void
    {
        $this->assertRejectedLogin('absent-'.$this->runId.'@example.test', '1234567890');
    }
}
