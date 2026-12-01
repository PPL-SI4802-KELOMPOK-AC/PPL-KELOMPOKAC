<?php

namespace Tests\Browser\PBI15;

final class TC1503Test extends PBI15TestCase
{
    public function test_tc_15_03_draft_verification_blocks_follow_up(): void
    {
        $this->assertVerificationBlocks($this->submission(self::CONTINUE, final: false));
    }
}
