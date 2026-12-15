<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI15\PBI15TestCase;

abstract class PBI18TestCase extends PBI15TestCase
{
    protected function inbox(Browser $browser, string $account = 'society'): Browser
    {
        return $browser->loginAs($this->fixture[$account])->visit('/notifikasi');
    }

    protected function notificationId(int $historyId): int
    {
        return DB::table('notifikasi')->where('riwayat_status_id', $historyId)->value('id');
    }
}
