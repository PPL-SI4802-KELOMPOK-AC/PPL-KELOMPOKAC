<?php

namespace Tests\Browser\PBI15;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

final class TC1512Test extends PBI15TestCase
{
    public function test_tc_15_12_applied_draft_is_immutable_and_private(): void
    {
        $id = $this->submission(self::CONTINUE);
        $this->browse(function (Browser $browser) use ($id) {
            $browser->loginAs($this->fixture['staff'])->visit(self::PAGE.$id)->type('alasan', 'Catatan privat uji');
            $this->saveAndApply($browser)->waitForTextIn('@status-pengajuan', 'Diverifikasi')
                ->assertSeeIn('@riwayat-tindak-lanjut', 'Catatan privat uji')->assertMissing('@ringkasan-draf');
            $draft = DB::table('tindak_lanjut_pengajuan')->sole();
            $this->assertNotNull($draft->diterapkan_pada);
            $this->assertEquals($this->fixture['staff']->id, $draft->diterapkan_oleh_id);
            $this->assertEquals(DB::table('riwayat_status_pengajuan')->sole()->id, $draft->riwayat_status_id);
            $this->assertDatabaseHas('notifikasi', ['riwayat_status_id' => $draft->riwayat_status_id]);
            $url = '/draf/'.$draft->id;
            $this->postFromBrowser($browser, $id, [422], [
                '_method' => 'PUT', 'versi' => 1, 'tindakan' => 'diverifikasi', 'status_awal' => 'diajukan',
                'alasan' => 'Perubahan terlarang',
            ], $url);
            $this->postFromBrowser($browser, $id, [422], ['_method' => 'DELETE', 'versi' => 1], $url);
            $browser->loginAs($this->fixture['society'])->visit('/pengajuan/riwayat')
                ->assertSeeIn('[data-history-status="diverifikasi"]', 'Diverifikasi')->assertDontSee('Catatan privat uji')
                ->visit('/pengajuan/lokasi/terkirim/'.$id)
                ->assertSee('Diverifikasi')->assertDontSee('Catatan privat uji');
        });
        $this->assertDatabaseHas('tindak_lanjut_pengajuan', ['catatan' => 'Catatan privat uji']);
        $this->assertState($id, 'diverifikasi', 1);
    }
}
