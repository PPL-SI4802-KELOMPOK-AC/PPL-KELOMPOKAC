<?php

namespace Tests\Browser\PBI15;

final class TC1502Test extends PBI15TestCase
{
    public function test_tc_15_02_missing_verification_blocks_follow_up(): void
    {
        $this->assertVerificationBlocks($this->submission());
    }
}
