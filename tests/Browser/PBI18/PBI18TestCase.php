<?php

namespace Tests\Browser\PBI18;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\PBI15\PBI15TestCase;
use Tests\Support\ReviewBrowser;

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

    protected function requestNotification(Browser $browser, string $route, int $id, string $method, int $status): void
    {
        $path = json_encode(route($route, $id, absolute: false), JSON_THROW_ON_ERROR);
        $action = json_encode($method, JSON_THROW_ON_ERROR);
        if ($browser instanceof ReviewBrowser) {
            $browser->explain('Periksa respons aplikasi untuk '.$method.' pada notifikasi '.$id.'.');
        }
        $browser->script(<<<JS
            window.notificationResponse = null;
            fetch($path, {
                method: 'POST',
                body: new URLSearchParams({_method: $action}),
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                },
            }).then(response => window.notificationResponse = response.status);
            JS);
        $browser->waitUntil('window.notificationResponse !== null')
            ->assertScript('window.notificationResponse', $status);
    }
}
