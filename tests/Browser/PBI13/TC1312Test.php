<?php

namespace Tests\Browser\PBI13;

use Laravel\Dusk\Browser;

final class TC1312Test extends PBI13TestCase
{
    public function test_tc_13_12_masyarakat_mendapat_403_saat_membuka_antrean(): void
    {
        $submission = $this->submission('PLTS-UJI-001');

        $this->browse(function (Browser $browser) use ($submission) {
            $browser->loginAs($this->fixture['society'])->visit(self::QUEUE)
                ->assertMissing($this->row($submission));
            $this->startRequest($browser, self::QUEUE);
            $response = $this->readResponse($browser);
            $this->assertSame(403, $response['status']);
            $this->assertStringNotContainsString($submission->nomor_tiket, $response['body']);
        });
    }
}
