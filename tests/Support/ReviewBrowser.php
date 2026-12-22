<?php

namespace Tests\Support;

use Laravel\Dusk\Browser;

final class ReviewBrowser extends Browser
{
    private int $step = 0;

    public function __construct($driver, private int $stepDelay, private int $typingDelay)
    {
        parent::__construct($driver);
    }

    public function explain(string $message, ?int $delay = null): void
    {
        fwrite(STDERR, sprintf("\n  Langkah %d. %s\n", ++$this->step, $message));
        $this->pause($delay ?? $this->stepDelay);
    }

    public function visit($url)
    {
        $this->explain(str_contains($url, '/_dusk/login/')
            ? 'Masuk dengan akun uji untuk langkah ini.'
            : "Buka halaman {$url}.");

        return parent::visit($url);
    }

    public function refresh()
    {
        $this->explain('Muat ulang halaman untuk memeriksa hasil yang tersimpan.');

        return parent::refresh();
    }

    public function clickLink($link, $element = 'a')
    {
        $this->explain("Buka tautan «{$link}».");

        return parent::clickLink($link, $element);
    }

    public function click($selector = null)
    {
        $this->explain($selector === '[data-drawer-open]' ? 'Buka menu pada layar ponsel.' : 'Klik kontrol pada halaman.');

        return parent::click($selector);
    }

    public function select($field, $value = null)
    {
        $this->explain("Pilih «{$value}» pada formulir.");

        return parent::select($field, $value);
    }

    public function type($field, $value)
    {
        $this->explain($field === 'alasan' ? 'Isi catatan atau alasan tindak lanjut.' : 'Isi kolom pada formulir.');

        return $this->typingDelay > 0
            ? parent::typeSlowly($field, $value, $this->typingDelay)
            : parent::type($field, $value);
    }

    public function press($button)
    {
        $this->explain(match ($button) {
            'Simpan draf' => 'Klik «Simpan draf», lalu lihat ringkasan dan status pengajuan saat ini.',
            'Simpan perubahan' => 'Klik «Simpan perubahan» untuk menyimpan revisi draf.',
            'Terapkan perubahan' => 'Klik «Terapkan perubahan» untuk membuka konfirmasi perubahan status.',
            'Hapus draf' => 'Klik «Hapus draf» untuk membuka konfirmasi penghapusan.',
            'Finalkan hasil' => 'Klik «Finalkan hasil» untuk mengonfirmasi hasil verifikasi.',
            default => "Tekan tombol «{$button}».",
        });

        return parent::press($button);
    }

    public function acceptDialog()
    {
        $this->explain('Setujui dialog konfirmasi.');

        return parent::acceptDialog();
    }

    public function dismissDialog()
    {
        $this->explain('Batalkan dialog dan periksa bahwa data masih sama.');

        return parent::dismissDialog();
    }
}
