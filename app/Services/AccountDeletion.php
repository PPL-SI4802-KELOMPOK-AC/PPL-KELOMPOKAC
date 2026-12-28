<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccountDeletion
{
    private const UNKNOWN = 'Kelayakan hapus akun tidak dapat dipastikan. Gunakan penonaktifan jika diperlukan.';

    private const REFERENCES = [
        'pengajuan_plts' => ['user_id'],
        'wilayah' => ['created_by'],
        'riwayat_status_pengajuan' => ['diubah_oleh'],
        'staff_profile_assignments' => ['user_id', 'assigned_by'],
        'admin_activity_logs' => ['actor_id', 'subject_id', 'action', 'target_id', 'target_type'],
    ];

    private const OPTIONAL_REFERENCES = [
        'progres_elektrifikasi' => 'dicatat_oleh',
        'notifikasi' => 'user_id',
        'artikel_edukasi' => 'author_id',
        'sessions' => 'user_id',
    ];

    public function reason(User $actor, User $target): ?string
    {
        if ($actor->is($target)) {
            return 'Anda tidak dapat menghapus akun Admin yang sedang digunakan.';
        }
        if ($target->deletion_eligible === null) {
            return self::UNKNOWN;
        }
        if ($target->deletion_eligible === false) {
            return 'Akun sudah pernah digunakan dan tidak dapat dihapus. Gunakan penonaktifan.';
        }

        try {
            foreach (self::REFERENCES as $table => $columns) {
                if (! Schema::hasColumns($table, $columns)) {
                    return self::UNKNOWN;
                }
            }
            foreach ($this->references() as $table => $columns) {
                if (isset(self::OPTIONAL_REFERENCES[$table]) && ! Schema::hasColumns($table, $columns)) {
                    return self::UNKNOWN;
                }
                foreach ($columns as $column) {
                    if (DB::table($table)->where($column, $target->id)->lockForUpdate()->first([$column])) {
                        return 'Akun memiliki riwayat atau referensi operasional dan tidak dapat dihapus. Gunakan penonaktifan.';
                    }
                }
            }
            if (DB::table('admin_activity_logs')->where('subject_id', $target->id)
                ->whereNotIn('action', ['user.created', 'user.updated'])->lockForUpdate()->first(['id'])) {
                return 'Akun memiliki riwayat operasional dan tidak dapat dihapus. Gunakan penonaktifan.';
            }
        } catch (QueryException $exception) {
            report($exception);

            return self::UNKNOWN;
        }

        return null;
    }

    private function references(): array
    {
        $references = self::REFERENCES;
        $references['admin_activity_logs'] = ['actor_id'];
        if (DB::connection()->getDriverName() === 'mysql') {
            $schema = DB::connection()->getDatabaseName();
            $keys = DB::table('information_schema.key_column_usage')
                ->where('referenced_table_schema', $schema)->where('referenced_table_name', 'users')
                ->where('referenced_column_name', 'id')
                ->get(['table_schema as ref_schema', 'table_name as ref_table', 'column_name as ref_column']);
            foreach ($keys as $key) {
                $table = $key->ref_schema === $schema ? $key->ref_table : $key->ref_schema.'.'.$key->ref_table;
                $references[$table][] = $key->ref_column;
            }
        } else {
            foreach (Schema::getTables() as $table) {
                foreach (Schema::getForeignKeys($table['name']) as $key) {
                    if ($key['foreign_table'] === 'users' && ($index = array_search('id', $key['foreign_columns'], true)) !== false) {
                        $references[$table['name']][] = $key['columns'][$index];
                    }
                }
            }
        }
        foreach (self::OPTIONAL_REFERENCES as $table => $column) {
            if (Schema::hasTable($table)) {
                $references[$table][] = $column;
            }
        }

        // Account administration events retain their snapshots when detached.
        $references['admin_activity_logs'] = array_diff($references['admin_activity_logs'], ['subject_id']);

        return array_map('array_unique', $references);
    }
}
