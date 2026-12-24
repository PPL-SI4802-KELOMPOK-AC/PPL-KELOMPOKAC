<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\DuskReviewCredentials;

final class DuskReviewCredentialsTest extends TestCase
{
    public function test_opt_in_only_for_local_or_testing_and_never_in_ci(): void
    {
        self::assertTrue(DuskReviewCredentials::enabled('1', false, 'local'));
        self::assertTrue(DuskReviewCredentials::enabled('1', '', 'testing'));
        self::assertFalse(DuskReviewCredentials::enabled(false, false, 'local'));
        self::assertFalse(DuskReviewCredentials::enabled('0', false, 'local'));
        self::assertFalse(DuskReviewCredentials::enabled('1', 'true', 'testing'));
        self::assertFalse(DuskReviewCredentials::enabled('1', false, 'production'));
    }
}
