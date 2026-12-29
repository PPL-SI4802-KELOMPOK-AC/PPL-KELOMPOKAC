<?php

namespace Tests\Browser\SitiSupport;

use RuntimeException;

// Only accept the parameterized MySQL shapes produced by these four suites.
final class FixtureWrites
{
    private const COLUMNS = [
        'users' => ['password', 'deletion_eligible', 'updated_at'],
        'artikel' => ['judul', 'slug', 'ringkasan', 'isi', 'status', 'kategori_id', 'updated_at', 'waktu_terbit', 'waktu_terbit_pertama'],
        'kategori_edukasi' => ['nama', 'nama_kunci', 'updated_at'],
        'pengajuan_plts' => ['status_terkini', 'status_diperbarui_pada'],
    ];

    public static function check(string $sql, array $bindings, string $run, array $records, bool $server): void
    {
        if (! preg_match('/^[a-f0-9]{16}$/D', $run)
            || ! preg_match('/^(insert into|update|delete from) `([a-z_]+)` (.+)$/D', $sql, $match)
            || ! in_array($match[2], TeamDatabase::CLEANUP_ORDER, true)
            || ! array_is_list($bindings) || substr_count($sql, '?') !== count($bindings)) {
            throw new RuntimeException('Bentuk operasi fixture tidak dikenal.');
        }
        [, $action, $table, $tail] = $match;
        if ($server && ! in_array($table, ['artikel', 'kategori_edukasi'], true)
            && ! ($table === 'users' && $action === 'update')) {
            throw new RuntimeException('Operasi server di luar cakupan.');
        }

        if ($action === 'insert into') {
            self::insert($table, $tail, $bindings, $records, $run);
            return;
        }

        $offset = 0;
        if ($action === 'update') {
            if (! preg_match('/^set (.+) (where .+)$/D', $tail, $parts)) {
                throw new RuntimeException('Update tanpa kondisi.');
            }
            $tail = $parts[2];
            foreach (preg_split('/, (?=`)/', $parts[1]) as $field) {
                if ($table === 'artikel' && in_array($field, [
                    '`waktu_terbit_pertama` = COALESCE(waktu_terbit_pertama, CURRENT_TIMESTAMP)',
                    '`waktu_terbit` = CURRENT_TIMESTAMP',
                ], true)) {
                    continue;
                }
                if (! preg_match('/^(?:`'.$table.'`\.)?`([a-z_]+)` = \?$/D', $field, $column)
                    || ! in_array($column[1], self::COLUMNS[$table] ?? [], true)) {
                    throw new RuntimeException('Kolom update tidak diizinkan.');
                }
                $value = $bindings[$offset++];
                if (($column[1] === 'kategori_id' && $value !== null && ! self::owns($records, 'kategori_edukasi', $value))
                    || (in_array($column[1], ['nama', 'judul'], true) && ! str_ends_with($value, ' '.$run))) {
                    throw new RuntimeException('Relasi atau nama bukan milik fixture.');
                }
            }
        }
        if (! preg_match('/^where (?:`'.$table.'`\.)?`id` = \?(?: and `[a-z_]+` (?:= \?|is null))*$/D', $tail)
            || ! self::owns($records, $table, $bindings[$offset] ?? null)) {
            throw new RuntimeException('Kondisi atau ID bukan milik fixture aktif.');
        }
    }

    private static function owns(array $records, string $table, mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && isset($records[$table][$id]);
    }

    private static function insert(string $table, string $tail, array $bindings, array $records, string $run): void
    {
        if (! preg_match('/^\((`[a-z_]+`(?:, `[a-z_]+`)*)\) values (.+)$/D', $tail, $parts)) {
            throw new RuntimeException('Insert tanpa daftar kolom.');
        }
        $columns = explode(', ', str_replace('`', '', $parts[1]));
        $rows = array_chunk($bindings, count($columns));
        $pattern = '('.implode(', ', array_fill(0, count($columns), '?')).')';
        if (in_array('id', $columns, true) || count(array_unique($columns)) !== count($columns)
            || $parts[2] !== implode(', ', array_fill(0, count($rows), $pattern))) {
            throw new RuntimeException('Kolom atau jumlah nilai fixture tidak sesuai.');
        }
        foreach ($rows as $values) {
            $row = array_combine($columns, $values);
            $valid = match ($table) {
                'users' => ! array_key_exists('remember_token', $row)
                    && str_ends_with($row['email'] ?? '', '-'.$run.'@example.test'),
                'staff_access_profiles' => ($row['name'] ?? '') === 'Siti '.$run,
                'staff_profile_permissions' => self::owns($records, 'staff_access_profiles', $row['profile_id'] ?? null)
                    && ($row['permission_code'] ?? '') === 'wilayah.view',
                'staff_profile_assignments' => self::owns($records, 'staff_access_profiles', $row['profile_id'] ?? null)
                    && self::owns($records, 'users', $row['user_id'] ?? null),
                'pengajuan_plts' => self::owns($records, 'users', $row['user_id'] ?? null)
                    && in_array($row['nomor_tiket'] ?? '', ['P11-'.$run, 'P11-'.$run.'-2'], true)
                    && ! isset($row['wilayah_id']),
                'lokasi_pengajuan' => self::owns($records, 'pengajuan_plts', $row['pengajuan_id'] ?? null),
                'riwayat_status_pengajuan' => self::owns($records, 'pengajuan_plts', $row['pengajuan_id'] ?? null)
                    && self::owns($records, 'users', $row['diubah_oleh'] ?? null),
                'kategori_edukasi' => str_ends_with($row['nama'] ?? '', ' '.$run),
                'artikel' => self::owns($records, 'users', $row['penulis_id'] ?? null)
                    && (! isset($row['kategori_id']) || self::owns($records, 'kategori_edukasi', $row['kategori_id']))
                    && str_ends_with($row['judul'] ?? '', ' '.$run) && str_ends_with($row['slug'] ?? '', '-'.$run),
                default => false,
            };
            if (! $valid) {
                throw new RuntimeException('Identitas insert bukan milik fixture aktif.');
            }
        }
    }
}
