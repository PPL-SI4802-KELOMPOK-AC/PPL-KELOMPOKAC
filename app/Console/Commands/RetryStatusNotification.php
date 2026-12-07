<?php

namespace App\Console\Commands;

use App\Services\Pengajuan\StatusNotificationRecorder;
use Illuminate\Console\Command;

class RetryStatusNotification extends Command
{
    protected $signature = 'notifikasi-status:retry {riwayat : ID riwayat perubahan status PBI-15}';

    protected $description = 'Coba ulang pencatatan notifikasi dari satu riwayat status yang tersimpan';

    public function handle(StatusNotificationRecorder $recorder): int
    {
        $id = filter_var($this->argument('riwayat'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $recorder->record($id) === null) {
            $this->error('Riwayat tindak lanjut atau pemilik pengajuan tidak ditemukan.');

            return self::FAILURE;
        }

        $this->info('Notifikasi untuk riwayat tersebut sudah tercatat.');

        return self::SUCCESS;
    }
}
