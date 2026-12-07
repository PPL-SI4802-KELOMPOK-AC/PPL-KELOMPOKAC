<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI15\PBI15TestCase;
use Tests\Support\StatusNotificationFixture;

abstract class PBI18TestCase extends PBI15TestCase
{
    use StatusNotificationFixture;

    protected function buildAccessFixture(): array
    {
        Schema::dropIfExists('notifikasi');
        $fixture = parent::buildAccessFixture();
        $this->migrateNotifications(fn () => $this->beforeNotificationMigration($fixture));

        return $fixture;
    }

    protected function beforeNotificationMigration(array $fixture): void {}

    protected function inbox(Browser $browser, string $account = 'society'): Browser
    {
        return $browser->loginAs($this->fixture[$account])->visit('/notifikasi');
    }

    protected function notificationId(int $historyId): int
    {
        return DB::table('notifikasi')->where('riwayat_status_id', $historyId)->value('id');
    }
}
