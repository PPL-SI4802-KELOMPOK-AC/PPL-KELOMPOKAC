<?php

namespace Tests\Browser\PBI18;

use Laravel\Dusk\Browser;

final class TC1805Test extends PBI18TestCase
{
    /** TC-18-05 · Cegah akses ke notifikasi pengguna lain */
    public function test_tc_18_05_other_resident_cannot_view_notification(): void
    {
        $event = $this->transitionEvent($this->submission());
        event($event);
        $id = $this->notificationId($event->historyId);
        $this->browse(function (Browser $browser) use ($id) {
            $this->inbox($browser, 'other')->assertSee('Kotak masuk kosong.')
                ->visit('/notifikasi/'.$id)->assertSee('404')->assertDontSee('PLTS-UJI-1');
            $this->inbox($browser)->clickLink('PLTS-UJI-1 · Diverifikasi')->assertSeeIn('@status-baca', 'Belum dibaca');
        });
    }
}
