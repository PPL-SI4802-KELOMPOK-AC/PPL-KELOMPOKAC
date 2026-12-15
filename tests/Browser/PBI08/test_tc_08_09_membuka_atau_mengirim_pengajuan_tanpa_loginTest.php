<?php

namespace Tests\Browser\PBI08;

use Illuminate\Support\Str;
use Tests\DuskTestCase;

class test_tc_08_09_membuka_atau_mengirim_pengajuan_tanpa_loginTest extends DuskTestCase
{
    use ChecksSubmission;

    /**
     * ID TC: TC-08-09
     * Skenario: Membuka atau mengirim pengajuan tanpa login.
     * Jenis: Exception.
     * Hasil yang diharapkan: Akses diarahkan ke login dan data pengajuan
     * tidak berubah.
     */
    public function test_tc_08_09_membuka_atau_mengirim_pengajuan_tanpa_login(): void
    {
        sleep(3); // Jeda demo agar durasi test lebih mudah diamati.
        $this->assertDraftSurvives('09', function ($user, $draft) {
            // Membuka ringkasan tanpa sesi login.
            $this->get('/pengajuan/lokasi/ringkasan')
                ->assertRedirect('/login');

            // Mengirim request tanpa sesi login. Token CSRF disertakan supaya
            // request mencapai middleware autentikasi.
            $csrfToken = Str::random(40);

            $this->withSession(['_token' => $csrfToken])
                ->post('/pengajuan/lokasi/kirim', [
                    '_token' => $csrfToken,
                    'draft_id' => $draft->id,
                    'pernyataan' => '1',
                ])
                ->assertRedirect('/login');
        });
    }
}