<?php

namespace Tests\Browser\PBI13;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1308Test extends PBI13TestCase
{
    public function test_tc_13_08_dua_sesi_penugasan_hanya_satu_yang_berhasil(): void
    {
        $submission = $this->submission('PLTS-UJI-001');
        $secondCoordinator = $this->fixture['second'];
        $primaryPort = (int) parse_url($this->baseUrl(), PHP_URL_PORT);
        $secondPort = self::testPort();
        $secondOrigin = 'http://127.0.0.1:'.$secondPort;
        $database = DB::connection()->getDatabaseName();
        $race = $database.'.pbi13-race';
        $firstMarker = $database.'.pbi13-'.$primaryPort;
        $secondMarker = $database.'.pbi13-'.$secondPort;

        try {
            self::startTestServer($secondPort, public_path());
            $this->browse(function (Browser $first, Browser $second) use ($submission, $secondCoordinator, $secondOrigin, $race, $firstMarker, $secondMarker) {
                $detail = self::QUEUE.'/'.$submission->id;
                $first->loginAs($this->fixture['coordinator'])->visit($detail)->assertSee('Belum ditugaskan');
                $login = route('dusk.login', ['userId' => $secondCoordinator->id], absolute: false);
                $second->visit($secondOrigin.$login)->visit($secondOrigin.$detail)->assertSee('Belum ditugaskan');

                touch($race);
                $path = $this->assignmentPath($submission);
                $this->startRequest($first, $path, 'PUT', ['staff_id' => $this->fixture['first']->id]);
                $this->startRequest($second, $path, 'PUT', ['staff_id' => $this->fixture['second']->id]);
                $first->waitUsing(8, 50, fn () => is_file($firstMarker.'.ready') && is_file($secondMarker.'.ready'),
                    'Kedua sesi harus mengirim request sebelum penugasan disimpan.');
                $this->assertDatabaseMissing('inspection_assignments', ['pengajuan_id' => $submission->id]);

                touch($firstMarker.'.release');
                $winner = $this->readResponse($first);
                touch($secondMarker.'.release');
                $conflict = $this->readResponse($second);

                $this->assertDatabaseCount('inspection_assignments', 1);
                $this->assertSame(200, $winner['status']);
                $this->assertTrue($winner['redirected']);
                $this->assertContains($conflict['status'], [409, 422], 'Permintaan kedua harus ditolak.');
                $this->assertStringContainsString('Penugasan sudah berubah.', $conflict['body']);
                $this->assertDatabaseHas('inspection_assignments', [
                    'pengajuan_id' => $submission->id, 'staff_id' => $this->fixture['first']->id,
                ]);
            });
        } finally {
            foreach ([$race, $firstMarker.'.ready', $secondMarker.'.ready', $firstMarker.'.release', $secondMarker.'.release'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
