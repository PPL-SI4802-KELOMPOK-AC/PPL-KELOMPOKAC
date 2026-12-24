<?php

namespace Tests\Support;

final class DuskReviewCredentials
{
    public static function enabled(string|false $optIn, string|false $ci, string $environment): bool
    {
        return $optIn === '1'
            && ($ci === false || $ci === '')
            && in_array($environment, ['local', 'testing'], true);
    }
}
