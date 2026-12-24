<?php

namespace Tests\Feature;

use Tests\TestCase;

final class DuskReviewGuardTest extends TestCase
{
    public function test_review_commands_refuse_non_local_environment_before_connecting(): void
    {
        $this->app['env'] = 'testing';

        $this->artisan('dusk:review-account', ['pengajuan' => '1'])
            ->expectsOutputToContain('Khusus APP_ENV=local')
            ->assertFailed();

        $this->artisan('dusk:review-serve')
            ->expectsOutputToContain('Khusus APP_ENV=local')
            ->assertFailed();
    }
}
