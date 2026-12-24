<?php

namespace App\Console\Commands;

use App\Services\DuskReviewDatabase;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

final class DuskReviewAccount extends Command
{
    protected $signature = 'dusk:review-account
        {pengajuan? : ID pengajuan Dusk dari terminal}
        {--role= : petugas atau warga (default warga)}
        {--user= : ID akun Dusk jika tidak ada pengajuan}';

    protected $description = 'Buat password baru hanya untuk akun sintetis PBI-15/18 di TiDB uji tim';

    public function handle(): int
    {
        try {
            $ticketArg = $this->argument('pengajuan');
            $userArg = $this->option('user');
            if (($ticketArg === null) === ($userArg === null)) {
                throw new LogicException('Masukkan ID pengajuan atau --user=ID akun, salah satu saja.');
            }
            $id = filter_var($ticketArg ?? $userArg, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new LogicException('ID harus berupa bilangan positif.');
            }
            $role = $this->option('role') ?? ($ticketArg !== null ? 'warga' : null);
            if ($role !== null && ! in_array($role, ['petugas', 'warga'], true)) {
                throw new LogicException('Gunakan --role=petugas atau --role=warga.');
            }

            $db = DuskReviewDatabase::connect();
            $run = null;
            $ticket = null;
            if ($ticketArg !== null) {
                $ticket = $db->table('pengajuan_plts')->where('id', $id)->first(['id', 'nomor_tiket', 'user_id']);
                $run = $ticket ? DuskReviewDatabase::runFromTicket($ticket->nomor_tiket) : null;
                if ($run === null) {
                    throw new LogicException('Pengajuan bukan fixture Dusk PBI-15/18 di database uji tim.');
                }
                if ($role === 'petugas') {
                    $staff = $db->table('inspection_assignments')->where('pengajuan_id', $id)
                        ->distinct()->pluck('staff_id');
                    if ($staff->count() !== 1) {
                        throw new LogicException('Tidak ada satu petugas yang pasti ditugaskan. Gunakan --user=ID petugas dari terminal Dusk.');
                    }
                    $userId = $staff->first();
                } else {
                    $userId = $ticket->user_id;
                }
            } else {
                $userId = $id;
            }

            $expectedRole = match ($role) {
                'petugas' => 'pemerintah',
                'warga' => 'masyarakat',
                default => null,
            };

            $user = $db->table('users')->where('id', $userId)->first();
            if (! $user || ! DuskReviewDatabase::isFixture($user, $run)
                || ($expectedRole !== null && $user->role !== $expectedRole)) {
                throw new LogicException('Akun bukan fixture aktif PBI-15/18 yang sesuai. Tidak ada perubahan.');
            }

            $this->info('Database: '.DuskReviewDatabase::NAME.' | ID akun: '.$user->id.' | '.$user->role);
            $this->line('Email: '.$user->email);
            if (! $this->confirm('Ganti password akun sintetis ini untuk review? Password lama tidak berlaku lagi.')) {
                $this->warn('Dibatalkan. Tidak ada perubahan.');
                return self::FAILURE;
            }

            $password = Str::random(24);
            $db->transaction(function () use ($db, $user, $run, $expectedRole, $password) {
                $current = $db->table('users')->where('id', $user->id)->lockForUpdate()->first();
                if (! $current || $current->email !== $user->email || ! DuskReviewDatabase::isFixture($current, $run)
                    || ($expectedRole !== null && $current->role !== $expectedRole)) {
                    throw new LogicException('Akun berubah saat operasi. Tidak ada perubahan.');
                }
                $db->table('users')->where('id', $current->id)->update(
                    DuskReviewDatabase::passwordColumns($current, Hash::make($password))
                );
            });

            $this->info('Password baru (khusus akun uji): '.$password);
            $this->line('Login: http://127.0.0.1:8001/login (jalankan dusk:review-serve di terminal lain).');
            if ($user->role === 'masyarakat') {
                $this->line('Kotak Masuk: http://127.0.0.1:8001/notifikasi');
                if ($ticket) {
                    $this->line('Riwayat: http://127.0.0.1:8001/pengajuan/riwayat/'.$ticket->id);
                }
            } elseif ($ticket) {
                $this->line('Tindak lanjut: http://127.0.0.1:8001/pemerintah/tindak-lanjut/'.$ticket->id);
            } else {
                $this->line('Tindak lanjut: http://127.0.0.1:8001/pemerintah/tindak-lanjut');
            }
            $this->warn('Jangan tampilkan password saat berbagi layar. Hak akses dan data pengajuan tidak diubah.');
            return self::SUCCESS;
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        } catch (QueryException $exception) {
            $state = $exception->errorInfo[0] ?? 'unknown';
            $code = $exception->errorInfo[1] ?? 'unknown';
            $this->error('Operasi database akun uji gagal (SQLSTATE '.$state.', kode '.$code.').');
            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error('Operasi akun uji tidak berhasil ('.class_basename($exception).'). Periksa konfigurasi lokal.');
            return self::FAILURE;
        }
    }
}
