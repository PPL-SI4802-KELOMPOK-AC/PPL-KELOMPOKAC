<?php

namespace Tests\Browser\PBI07;

use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;
use Tests\Support\SubmissionFixture;

class test_tc_07_01_kepemilikan_draft_dan_ketersediaan_halaman_buktiTest extends DuskTestCase
{
    use SignsInForSubmission;

    /**
     * ID: TC-07-01
     * Fokus pengujian: Kepemilikan draft dan ketersediaan halaman bukti.
     * Prasyarat dan data uji: Pengguna masyarakat login; memiliki draft berstatus `draft` dengan lokasi tersimpan.
     * Hasil yang diharapkan: Halaman bukti terbuka dan menampilkan data draft milik pengguna tersebut.
     * Jenis: Normal.
     */
    public function test_tc_07_01_kepemilikan_draft_dan_ketersediaan_halaman_bukti(): void
    {
        sleep(3); // Jeda demo agar durasi test mudah diamati.
        $email = 'dusk-pbi07-'.Str::uuid().'@example.test';
        $password = 'password-uji-tc-07-01';
        $address = 'Desa Uji PBI07, Kecamatan Uji, Kabupaten Uji';

        $user = SubmissionFixture::user('Pengguna Uji PBI07', $email, $password);

        $draft = SubmissionFixture::submission($user, 'Draft lokasi untuk pengujian TC-07-01', 'DUSK-'.Str::upper(Str::random(16)));

        SubmissionFixture::location($draft, $address, -6.914744, 107.609810);

        try {
            $this->browse(function (Browser $browser) use ($email, $password, $address) {
                $this->signIn($browser, $email, $password)
                    ->waitForLocation('/peta-wilayah')
                    ->visit('http://127.0.0.1:8000/pengajuan/lokasi/bukti')
                    ->pause(900)
                    ->assertPathIs('/pengajuan/lokasi/bukti')
                    ->assertSee('Tunjukkan kondisi di lapangan')
                    ->assertSee('Draft tersimpan')
                    ->assertSee('Draft lokasi tersimpan')
                    ->assertSee($address);
            });
        } finally {
            $draft->lokasi()->delete();
            $draft->delete();
            $user->delete();
        }
    }
}
