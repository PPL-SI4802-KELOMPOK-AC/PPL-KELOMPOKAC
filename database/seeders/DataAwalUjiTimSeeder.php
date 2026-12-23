<?php

namespace Database\Seeders;

use App\Events\PengajuanStatusChanged;
use App\Models\StaffAccessProfile;
use App\Services\StaffPermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class DataAwalUjiTimSeeder extends Seeder
{
    private const DATABASE = 'terangdesa_uji_tim';

    public function run(): void
    {
        $connection = DB::connection();
        $server = $connection->selectOne('SELECT DATABASE() AS nama, VERSION() AS versi');
        if ($server->nama !== self::DATABASE || ! str_contains($server->versi, 'TiDB')) {
            throw new RuntimeException('Seeder ini hanya boleh dijalankan pada terangdesa_uji_tim di TiDB.');
        }

        $credentialsFile = 'akun-uji-tim-'.Str::lower(Str::random(8)).'.json';
        $credentialsPath = storage_path('app/'.$credentialsFile);
        if (DB::table('users')->where('email', 'admin@tim-uji.example.test')->exists()) {
            throw new RuntimeException('Data awal tim sudah pernah dibuat.');
        }

        $credentials = [];
        $accounts = DB::transaction(function () use (&$credentials) {
            foreach ([
                'admin' => ['Admin Uji Tim', 'admin'],
                'petugas' => ['Petugas Uji Tim', 'pemerintah'],
                'terbatas' => ['Petugas Uji Akses Terbatas', 'pemerintah'],
                'warga-a' => ['Warga Uji A', 'masyarakat'],
                'warga-b' => ['Warga Uji B', 'masyarakat'],
                'nonaktif' => ['Warga Uji Nonaktif', 'masyarakat'],
            ] as $key => [$name, $role]) {
                $email = $key.'@tim-uji.example.test';
                $password = Str::random(24);
                $accounts[$key] = DB::table('users')->insertGetId([
                    'name' => $name, 'email' => $email, 'password' => Hash::make($password),
                    'role' => $role, 'is_active' => $key !== 'nonaktif', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $credentials[$key] = ['email' => $email, 'password' => $password, 'role' => $role];
            }

            $this->assignProfile($accounts['petugas'], $accounts['admin'], 'Petugas Uji Tim', DB::table('staff_permissions')->pluck('code')->all());
            $this->assignProfile($accounts['terbatas'], $accounts['admin'], 'Petugas Uji Terbatas', ['dashboard.view', 'wilayah.view']);
            $regions = $this->createRegions($accounts['petugas']);
            $this->createSubmissions($accounts, $regions);
            $this->createEducation($accounts['admin']);
            $this->createPlanning($accounts['petugas'], $regions);

            return $accounts;
        });

        File::put($credentialsPath, json_encode($credentials, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->command?->info(count($accounts).' akun uji dibuat. Kredensial tersimpan di storage/app/'.$credentialsFile.'.');
    }

    private function assignProfile(int $staff, int $admin, string $name, array $permissions): void
    {
        $profile = new StaffAccessProfile;
        $profile->forceFill([
            'name' => $name, 'name_key' => StaffPermissionCatalog::key($name),
            'description' => 'Profil sintetis untuk pengujian tim.', 'is_active' => true, 'ever_assigned' => true,
        ])->save();
        DB::table('staff_profile_permissions')->insert(array_map(fn ($code) => [
            'profile_id' => $profile->id, 'permission_code' => $code,
        ], $permissions));
        DB::table('staff_profile_assignments')->insert([
            'user_id' => $staff, 'profile_id' => $profile->id, 'assigned_by' => $admin, 'assigned_at' => now(),
        ]);
    }

    private function createRegions(int $staff): array
    {
        $regions = [];
        foreach ([
            ['32.10.22.2005', 'Banjaran', 'Kabupaten Majalengka', '-7.0100000', '108.3300000', 'belum_berlistrik', 8],
            ['32.12.24.2001', 'Bogor', 'Kabupaten Indramayu', '-6.4600000', '108.1300000', 'akses_terbatas', 3],
        ] as [$code, $name, $district, $latitude, $longitude, $condition, $households]) {
            $address = "Desa {$name}, {$district}, Jawa Barat";
            $id = DB::table('wilayah')->insertGetId([
                'kode_referensi' => $code, 'nama_wilayah' => $name, 'tingkat_wilayah' => 'desa_kelurahan',
                'alamat_deskriptif' => $address, 'latitude' => $latitude, 'longitude' => $longitude,
                'kondisi_listrik' => $condition, 'jumlah_kk_terdampak' => $households,
                'jumlah_warga_terdampak' => $households * 4, 'sumber_data' => 'Data sintetis uji tim',
                'data_per_tanggal' => today(), 'created_by' => $staff,
            ]);
            $regions[] = compact('id', 'code', 'name', 'address', 'latitude', 'longitude', 'households');
        }

        return $regions;
    }

    private function createSubmissions(array $accounts, array $regions): void
    {
        $staff = $accounts['petugas'];
        foreach ([
            ['DRAF', 'draft', null, false, false],
            ['ANTREAN', 'diajukan', null, false, false],
            ['VERIFIKASI', 'diperiksa', 'layak', true, false],
            ['LAYAK', 'diperiksa', 'layak', true, true],
            ['TOLAK', 'diperiksa', 'tidak_layak', true, true],
            ['DIPROSES', 'diproses', 'layak', true, true],
            ['SELESAI', 'selesai', 'layak', true, true],
        ] as $index => [$label, $status, $result, $assigned, $final]) {
            $region = $regions[$index % count($regions)];
            $owner = $accounts[$index === 6 ? 'warga-b' : 'warga-a'];
            $id = DB::table('pengajuan_plts')->insertGetId([
                'nomor_tiket' => 'PLTS-UJI-TIM-'.$label, 'user_id' => $owner, 'wilayah_id' => $region['id'],
                'ringkasan_pengajuan' => 'Pengajuan sintetis uji tim '.$label,
                'status_terkini' => $status, 'status_diperbarui_pada' => now(),
            ]);
            DB::table('lokasi_pengajuan')->insert([
                'pengajuan_id' => $id, 'alamat_deskriptif' => $region['address'],
                'latitude' => $region['latitude'], 'longitude' => $region['longitude'],
            ]);
            DB::table('penginputan_plts')->insert([
                'pengajuan_id' => $id, 'kondisi_wilayah' => 'Skenario kebutuhan listrik sintetis.',
                'jumlah_kk_terdampak' => $region['households'], 'jumlah_warga_terdampak' => $region['households'] * 4,
                'estimasi_kebutuhan_daya_watt' => $region['households'] * 450,
            ]);
            if ($status !== 'draft') {
                DB::table('riwayat_status_pengajuan')->insert([
                    'pengajuan_id' => $id, 'diubah_oleh' => $owner, 'status_baru' => 'diajukan',
                    'jenis_tindakan' => 'pengajuan_baru', 'created_at' => now()->subDay(),
                ]);
            }
            if ($assigned) {
                DB::table('inspection_assignments')->insert([
                    'pengajuan_id' => $id, 'staff_id' => $staff, 'assigned_by' => $staff, 'assigned_at' => now(),
                ]);
            }
            if ($result !== null) {
                DB::table('verification_results')->insert([
                    'pengajuan_id' => $id, 'outcome' => $result, 'is_final' => $final,
                    'reason' => $result === 'tidak_layak' ? 'Contoh alasan verifikasi untuk uji tim.' : null,
                    'saved_by' => $staff, 'saved_at' => now(),
                    'finalized_by' => $final ? $staff : null, 'finalized_at' => $final ? now() : null,
                ]);
            }
            $previous = 'diajukan';
            $steps = match ($status) {
                'diproses' => ['diperiksa', 'diverifikasi', 'diproses'],
                'selesai' => ['diperiksa', 'diverifikasi', 'diproses', 'selesai'],
                'diperiksa' => ['diperiksa'],
                default => [],
            };
            foreach ($steps as $step) {
                $history = DB::table('riwayat_status_pengajuan')->insertGetId([
                    'pengajuan_id' => $id, 'diubah_oleh' => $staff,
                    'status_sebelumnya' => $previous, 'status_baru' => $step,
                    'jenis_tindakan' => $step === 'diperiksa' ? 'pemeriksaan' : 'tindak_lanjut',
                    'created_at' => now(),
                ]);
                if ($step === $status && in_array($status, ['diproses', 'selesai'], true)) {
                    event(new PengajuanStatusChanged($id, $history, $previous, $step));
                }
                $previous = $step;
            }
        }
    }

    private function createEducation(int $admin): void
    {
        $category = DB::table('kategori_edukasi')->insertGetId([
            'nama' => 'Edukasi Uji Tim', 'nama_kunci' => 'edukasi uji tim', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['draft' => 'draf', 'terbit' => 'terbit'] as $status => $label) {
            DB::table('artikel')->insert([
                'judul' => 'Artikel edukasi uji tim '.$label, 'slug' => 'artikel-edukasi-uji-tim-'.$label,
                'ringkasan' => 'Konten sintetis untuk pengujian.', 'isi' => '<p>Contoh edukasi PLTS untuk pengujian tim.</p>',
                'penulis_id' => $admin, 'status' => $status, 'kategori_id' => $category,
                'waktu_terbit' => $status === 'terbit' ? now() : null,
                'waktu_terbit_pertama' => $status === 'terbit' ? now() : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createPlanning(int $staff, array $regions): void
    {
        foreach ($regions as $index => $region) {
            DB::table('kandidat_prioritas')->insert([
                'wilayah_id' => $region['id'], 'posisi' => $index + 1, 'catatan_pertimbangan' => 'Kandidat sintetis uji tim.',
                'nama_wilayah_snapshot' => $region['name'], 'kode_referensi_snapshot' => $region['code'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('progres_elektrifikasi')->insert([
            'wilayah_id' => $regions[0]['id'], 'dicatat_oleh' => $staff, 'tahap_progres' => 'Survei',
            'tanggal_progres' => today(), 'status' => 'draft', 'capaian_kk' => 0, 'catatan_progres' => 'Draf progres uji tim.',
        ]);
        DB::table('laporan_elektrifikasi')->insert([
            'user_id' => $staff, 'judul' => 'Laporan Uji Tim', 'kabupaten' => '3210',
            'periode_awal' => today()->startOfMonth(), 'periode_akhir' => today(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('government_dashboard_views')->insert([
            'user_id' => $staff, 'name' => 'Tampilan Uji Tim', 'normalized_name' => 'tampilan uji tim',
            'kabupaten' => '3210', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
