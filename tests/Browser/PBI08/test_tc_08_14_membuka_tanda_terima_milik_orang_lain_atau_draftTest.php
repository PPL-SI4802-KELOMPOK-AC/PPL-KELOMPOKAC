<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_08_14_membuka_tanda_terima_milik_orang_lain_atau_draftTest extends DuskTestCase
{
    /**
     * ID TC: TC-08-14
     * Skenario: Membuka tanda terima milik orang lain atau draft yang belum terkirim.
     * Jenis: Exception.
     * Hasil yang diharapkan: Akses ditolak dan informasi pengajuan tidak ditampilkan.
     */
    public function test_tc_08_14_membuka_tanda_terima_milik_orang_lain_atau_draft(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $pemilik = SubmissionFixture::user('Pemilik Pengajuan Uji PBI08 TC14', 'dusk-pbi08-'.Str::uuid().'@example.test', 'password-uji-tc-08-14');

        $penggunaLain = SubmissionFixture::user('Pengguna Lain Uji PBI08 TC14', 'dusk-pbi08-'.Str::uuid().'@example.test', 'password-uji-tc-08-14');

        $terkirim = SubmissionFixture::submission($pemilik, 'Informasi privat pengajuan terkirim TC-08-14', 'PLTS-'.now()->format('Ymd').'-'.Str::ulid(), 'diajukan');

        $draft = SubmissionFixture::submission($pemilik, 'Informasi privat draft belum terkirim TC-08-14', SubmissionFixture::draftTicket());

        try {
            // Pengguna lain tidak boleh membuka tanda terima milik pemilik.
            $responsePenggunaLain = $this->actingAs($penggunaLain)
                ->get('/pengajuan/lokasi/terkirim/'.$terkirim->id);

            $responsePenggunaLain->assertNotFound()
                ->assertDontSee($terkirim->nomor_tiket)
                ->assertDontSee($terkirim->ringkasan_pengajuan);

            // Pemilik juga tidak boleh membuka tanda terima untuk draft.
            $responseDraft = $this->actingAs($pemilik)
                ->get('/pengajuan/lokasi/terkirim/'.$draft->id);

            $responseDraft->assertNotFound()
                ->assertDontSee($draft->nomor_tiket)
                ->assertDontSee($draft->ringkasan_pengajuan);

            $this->assertSame('diajukan', $terkirim->fresh()->status_terkini);
            $this->assertSame('draft', $draft->fresh()->status_terkini);
        } finally {
            $terkirim->bukti()->delete();
            $terkirim->lokasi()->delete();
            $terkirim->delete();

            SubmissionFixture::removeDraft($draft);

            $pemilik->delete();
            $penggunaLain->delete();
        }
    }
}