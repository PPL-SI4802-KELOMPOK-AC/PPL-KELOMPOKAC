<?php

namespace Tests\Integration\TiDB;

use App\Models\AdminActivityLog;
use App\Services\ProfileChange;
use App\Services\StaffPermissionCatalog;
use Illuminate\Hashing\BcryptHasher;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class TiDbFixtureProvisioner
{
    private const PBI19_NAME = 'AUTO-TC-PBI19-REVIEW';

    private const PBI20_NAME = 'AUTO-TC-PBI20-REVIEW';

    private const PBI19_EMAIL = 'auto-tc-pbi19-review@example.test';

    private const PBI20_EMAIL = 'auto-tc-pbi20-review@example.test';

    private const PROFILE_DESCRIPTION = 'Profil khusus integration test PBI-19';

    private const PERMISSION = 'dashboard.view';

    public function __construct(private PDO $pdo) {}

    public function provision(string $adminId): array
    {
        if (getenv('TIDB_FIXTURE_WRITE') !== '1' || ! preg_match('/\A[1-9][0-9]*\z/', $adminId)) {
            throw new RuntimeException('Explicit fixture write approval and Admin ID are required.');
        }
        TiDbTestTarget::verify($this->pdo);
        $this->verifyProvisioningSchema();
        $this->checkCollisions();
        $this->activeAdmin($adminId);

        $hasher = new BcryptHasher;
        $hashes = [$hasher->make(bin2hex(random_bytes(24))), $hasher->make(bin2hex(random_bytes(24)))];
        $committing = false;
        if (! $this->pdo->beginTransaction() || ! $this->pdo->inTransaction()) {
            throw new RuntimeException('Fixture transaction could not be started.');
        }
        try {
            TiDbTestTarget::verify($this->pdo);
            $admin = $this->activeAdmin($adminId, lock: true);
            $this->checkCollisions();

            $pbi19 = $this->createUser(self::PBI19_NAME, self::PBI19_EMAIL, $hashes[0]);
            $pbi20 = $this->createUser(self::PBI20_NAME, self::PBI20_EMAIL, $hashes[1]);
            unset($hashes);

            $logs = [];
            foreach ([$pbi19, $pbi20] as $user) {
                $changes = [];
                foreach (array_keys(AdminActivityLog::FIELDS) as $field) {
                    $changes[$field] = ['before' => null, 'after' => $user[$field]];
                }
                $changes['password_changed'] = true;
                $logs[] = $this->recordActivity($admin, 'user.created', $user['id'], $user['name'], null, null, $changes);
            }

            $nameKey = StaffPermissionCatalog::key(self::PBI19_NAME);
            // Insert the final state of save (version 1) followed by initial assignment (version 2).
            $profileId = $this->insert(
                'INSERT INTO terangdesa_uji_tim.staff_access_profiles (name, name_key, description, is_active, ever_assigned, version, created_at, updated_at) VALUES (?, ?, ?, 1, 1, 2, NOW(), NOW())',
                [StaffPermissionCatalog::name(self::PBI19_NAME), $nameKey, self::PROFILE_DESCRIPTION],
            );
            $this->insert('INSERT INTO terangdesa_uji_tim.staff_profile_permissions (profile_id, permission_code) VALUES (?, ?)', [$profileId, self::PERMISSION]);

            $created = new ProfileChange('access.profile.created', [], [
                'profile_name' => self::PBI19_NAME, 'description' => self::PROFILE_DESCRIPTION,
                'is_active' => true, 'permission_codes' => [self::PERMISSION],
            ]);
            $logs[] = $this->recordActivity($admin, $created->action, null, self::PBI19_NAME, 'profile', $profileId, $created->differences());

            $this->insert('INSERT INTO terangdesa_uji_tim.staff_profile_assignments (user_id, profile_id, assigned_by, assigned_at) VALUES (?, ?, ?, NOW())', [$pbi19['id'], $profileId, $admin['id']]);
            $assigned = new ProfileChange('access.profile.assigned', ['profile_name' => null], ['profile_name' => self::PBI19_NAME]);
            $logs[] = $this->recordActivity($admin, $assigned->action, $pbi19['id'], $pbi19['name'], 'profile', $profileId, $assigned->differences());

            $regionId = $this->insert(
                'INSERT INTO terangdesa_uji_tim.wilayah (kode_referensi, nama_wilayah, tingkat_wilayah, alamat_deskriptif, sumber_data, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [self::PBI20_NAME, self::PBI20_NAME, 'desa_kelurahan', 'Wilayah fixture khusus integration test', 'Fixture integration test TiDB', $pbi20['id']],
            );

            $this->verifyFixtures($admin, $pbi19, $pbi20, $profileId, $nameKey, $regionId, $logs);
            $committing = true;
            if (! $this->pdo->commit()) {
                throw new RuntimeException('Commit was not confirmed.');
            }

            return [
                'database' => TiDbTestTarget::DATABASE, 'admin_id' => $admin['id'],
                'pbi19_actor_id' => $pbi19['id'], 'pbi20_actor_id' => $pbi20['id'],
                'pbi19_profile_id' => $profileId, 'pbi20_region_id' => $regionId,
                'audit_log_ids' => array_column($logs, 'id'),
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                try {
                    if (! $this->pdo->rollBack()) {
                        throw new RuntimeException('Rollback was not confirmed.');
                    }
                } catch (Throwable) {
                    throw new RuntimeException('Rollback not confirmed; inspect the testing database before any retry.');
                }
            }
            if ($committing) {
                throw new RuntimeException('Commit not confirmed; inspect the testing database before any retry.');
            }

            throw $exception;
        }
    }

    public function provisionSecondPbi19Actor(string $adminId): array
    {
        if (getenv('TIDB_FIXTURE_WRITE') !== '1' || ! preg_match('/\A[1-9][0-9]*\z/', $adminId)) {
            throw new RuntimeException('Explicit fixture write approval and Admin ID are required.');
        }
        $name = 'AUTO-TC-PBI19-OWNER-SECOND';
        $email = 'auto-tc-pbi19-owner-second@example.test';
        $description = 'Profil khusus regresi kepemilikan PBI-19';
        $key = StaffPermissionCatalog::key($name);
        TiDbTestTarget::verify($this->pdo);
        $this->verifyProvisioningSchema();
        $this->activeAdmin($adminId);
        $check = function () use ($name, $email, $key): void {
            if ((int) $this->query('SELECT COUNT(*) FROM terangdesa_uji_tim.users WHERE name=? OR email=?', [$name, $email])->fetchColumn() !== 0
                || (int) $this->query('SELECT COUNT(*) FROM terangdesa_uji_tim.staff_access_profiles WHERE name=? OR name_key=?', [$name, $key])->fetchColumn() !== 0) {
                throw new RuntimeException('The second PBI19 fixture identity already exists.');
            }
        };
        $check();
        $hash = (new BcryptHasher)->make(bin2hex(random_bytes(24)));
        $committing = false;
        if (! $this->pdo->beginTransaction() || ! $this->pdo->inTransaction()) {
            throw new RuntimeException('Fixture transaction could not be started.');
        }
        try {
            TiDbTestTarget::verify($this->pdo);
            $admin = $this->activeAdmin($adminId, lock: true);
            $check();
            $user = $this->createUser($name, $email, $hash);
            unset($hash);
            $changes = [];
            foreach (array_keys(AdminActivityLog::FIELDS) as $field) {
                $changes[$field] = ['before' => null, 'after' => $user[$field]];
            }
            $changes['password_changed'] = true;
            $logs = [$this->recordActivity($admin, 'user.created', $user['id'], $name, null, null, $changes)];
            $profileId = $this->insert('INSERT INTO terangdesa_uji_tim.staff_access_profiles (name, name_key, description, is_active, ever_assigned, version, created_at, updated_at) VALUES (?, ?, ?, 1, 1, 2, NOW(), NOW())', [$name, $key, $description]);
            $this->insert('INSERT INTO terangdesa_uji_tim.staff_profile_permissions (profile_id, permission_code) VALUES (?, ?)', [$profileId, self::PERMISSION]);
            $created = new ProfileChange('access.profile.created', [], ['profile_name' => $name, 'description' => $description, 'is_active' => true, 'permission_codes' => [self::PERMISSION]]);
            $logs[] = $this->recordActivity($admin, $created->action, null, $name, 'profile', $profileId, $created->differences());
            $this->insert('INSERT INTO terangdesa_uji_tim.staff_profile_assignments (user_id, profile_id, assigned_by, assigned_at) VALUES (?, ?, ?, NOW())', [$user['id'], $profileId, $admin['id']]);
            $assigned = new ProfileChange('access.profile.assigned', ['profile_name' => null], ['profile_name' => $name]);
            $logs[] = $this->recordActivity($admin, $assigned->action, $user['id'], $name, 'profile', $profileId, $assigned->differences());

            $this->assertRow('SELECT id, name, email, role, is_active, deletion_eligible FROM terangdesa_uji_tim.users WHERE id=?', [$user['id']], $user + ['deletion_eligible' => 1]);
            $this->assertRow('SELECT id, name, name_key, description, is_active, ever_assigned, version FROM terangdesa_uji_tim.staff_access_profiles WHERE id=?', [$profileId], ['id' => $profileId, 'name' => $name, 'name_key' => $key, 'description' => $description, 'is_active' => 1, 'ever_assigned' => 1, 'version' => 2]);
            $this->assertRow('SELECT user_id, profile_id, assigned_by FROM terangdesa_uji_tim.staff_profile_assignments WHERE user_id=?', [$user['id']], ['user_id' => $user['id'], 'profile_id' => $profileId, 'assigned_by' => $admin['id']]);
            $this->assertRow('SELECT profile_id, permission_code FROM terangdesa_uji_tim.staff_profile_permissions WHERE profile_id=?', [$profileId], ['profile_id' => $profileId, 'permission_code' => self::PERMISSION]);
            $this->verifyAuditLogs($logs);
            $committing = true;
            if (! $this->pdo->commit()) {
                throw new RuntimeException('Commit was not confirmed.');
            }

            return ['database' => TiDbTestTarget::DATABASE, 'admin_id' => $admin['id'], 'second_pbi19_actor_id' => $user['id'], 'profile_id' => $profileId, 'audit_log_ids' => array_column($logs, 'id')];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                try {
                    if (! $this->pdo->rollBack()) {
                        throw new RuntimeException('Rollback was not confirmed.');
                    }
                } catch (Throwable) {
                    throw new RuntimeException('Rollback not confirmed; inspect the testing database before any retry.');
                }
            }
            if ($committing) {
                throw new RuntimeException('Commit not confirmed; inspect the testing database before any retry.');
            }
            throw $exception;
        }
    }

    private function verifyProvisioningSchema(): void
    {
        TiDbTestTarget::verifySchema($this->pdo);
        $writableTables = ['users', 'staff_access_profiles', 'staff_profile_permissions', 'staff_profile_assignments', 'admin_activity_logs', 'wilayah'];
        $engines = $this->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?, ?, ?, ?, ?, ?)', $writableTables)->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($writableTables as $table) {
            if (($engines[$table] ?? null) !== 'InnoDB') {
                throw new RuntimeException('A fixture table is missing or does not support the required transaction.');
            }
        }
        $required = [
            'users' => ['password', 'deletion_eligible', 'created_at', 'updated_at'],
            'staff_access_profiles' => ['name', 'name_key', 'description', 'ever_assigned', 'version', 'created_at', 'updated_at'],
            'staff_profile_assignments' => ['assigned_by', 'assigned_at'],
            'staff_permissions' => ['code'],
            'admin_activity_logs' => ['id', 'actor_id', 'actor_name', 'subject_id', 'subject_name', 'target_type', 'target_id', 'action', 'result', 'changes', 'created_at'],
        ];
        foreach ($required as $table => $columns) {
            $actual = $this->query('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($columns, $actual)) {
                throw new RuntimeException('Provisioning schema is incomplete.');
            }
        }
        $unique = [
            'users' => ['email'], 'staff_access_profiles' => ['name_key'],
            'staff_profile_assignments' => ['user_id'], 'staff_profile_permissions' => ['profile_id', 'permission_code'],
            'wilayah' => ['kode_referensi'],
        ];
        foreach ($unique as $table => $columns) {
            $indexes = [];
            $rows = $this->query('SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0 ORDER BY INDEX_NAME, SEQ_IN_INDEX', [$table])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $indexes[$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
            if (! in_array($columns, $indexes, true)) {
                throw new RuntimeException('A required fixture unique index is missing.');
            }
        }
        if ((int) $this->query('SELECT COUNT(*) FROM terangdesa_uji_tim.staff_permissions WHERE code=?', [self::PERMISSION])->fetchColumn() !== 1
            || StaffPermissionCatalog::ITEMS[self::PERMISSION]['requires'] !== []) {
            throw new RuntimeException('The expected dashboard permission is unavailable.');
        }
    }

    private function checkCollisions(): void
    {
        $checks = [
            ['SELECT COUNT(*) FROM terangdesa_uji_tim.users WHERE name IN (?, ?) OR email IN (?, ?)', [self::PBI19_NAME, self::PBI20_NAME, self::PBI19_EMAIL, self::PBI20_EMAIL]],
            ['SELECT COUNT(*) FROM terangdesa_uji_tim.staff_access_profiles WHERE name=? OR name_key=?', [self::PBI19_NAME, StaffPermissionCatalog::key(self::PBI19_NAME)]],
            ['SELECT COUNT(*) FROM terangdesa_uji_tim.wilayah WHERE kode_referensi=? OR nama_wilayah=?', [self::PBI20_NAME, self::PBI20_NAME]],
            ['SELECT COUNT(*) FROM terangdesa_uji_tim.kandidat_prioritas WHERE kode_referensi_snapshot=? OR nama_wilayah_snapshot=?', [self::PBI20_NAME, self::PBI20_NAME]],
        ];
        foreach ($checks as [$sql, $parameters]) {
            if ((int) $this->query($sql, $parameters)->fetchColumn() !== 0) {
                throw new RuntimeException('Fixture identity already exists. No existing data may be reused or overwritten.');
            }
        }
    }

    private function activeAdmin(string $id, bool $lock = false): array
    {
        $sql = 'SELECT id, name FROM terangdesa_uji_tim.users WHERE id=? AND role=? AND is_active=1';
        $admin = $this->query($sql.($lock ? ' FOR UPDATE' : ''), [$id, 'admin'])->fetch(PDO::FETCH_ASSOC);
        if (! $admin) {
            throw new RuntimeException('The explicitly selected Admin is not active.');
        }
        $admin['id'] = (string) $admin['id'];

        return $admin;
    }

    private function createUser(string $name, string $email, #[\SensitiveParameter] string $hash): array
    {
        $id = $this->insert(
            'INSERT INTO terangdesa_uji_tim.users (name, email, password, role, is_active, deletion_eligible, created_at, updated_at) VALUES (?, ?, ?, ?, 1, 1, NOW(), NOW())',
            [$name, $email, $hash, 'pemerintah'],
        );

        return ['id' => $id, 'name' => $name, 'email' => $email, 'role' => 'pemerintah', 'is_active' => true];
    }

    private function recordActivity(array $admin, string $action, ?string $subjectId, string $subjectName, ?string $targetType, ?string $targetId, array $changes): array
    {
        $row = ['actor_id' => $admin['id'], 'actor_name' => $admin['name'], 'subject_id' => $subjectId,
            'subject_name' => $subjectName, 'target_type' => $targetType, 'target_id' => $targetId,
            'action' => $action, 'result' => 'success'];
        $id = $this->insert(
            'INSERT INTO terangdesa_uji_tim.admin_activity_logs (actor_id, actor_name, subject_id, subject_name, target_type, target_id, action, result, changes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [...array_values($row), json_encode($changes, JSON_THROW_ON_ERROR)],
        );

        return ['id' => $id] + $row + ['changes' => $changes];
    }

    private function verifyFixtures(array $admin, array $pbi19, array $pbi20, string $profileId, string $nameKey, string $regionId, array $logs): void
    {
        foreach ([$pbi19, $pbi20] as $user) {
            $this->assertRow('SELECT id, name, email, role, is_active, deletion_eligible FROM terangdesa_uji_tim.users WHERE id=?', [$user['id']], $user + ['deletion_eligible' => 1]);
        }
        $this->assertRow('SELECT id, name, name_key, description, is_active, ever_assigned, version FROM terangdesa_uji_tim.staff_access_profiles WHERE id=?', [$profileId], [
            'id' => $profileId, 'name' => self::PBI19_NAME, 'name_key' => $nameKey, 'description' => self::PROFILE_DESCRIPTION, 'is_active' => 1, 'ever_assigned' => 1, 'version' => 2,
        ]);
        $this->assertRow('SELECT user_id, profile_id, assigned_by FROM terangdesa_uji_tim.staff_profile_assignments WHERE user_id=?', [$pbi19['id']], ['user_id' => $pbi19['id'], 'profile_id' => $profileId, 'assigned_by' => $admin['id']]);
        $permissions = $this->query('SELECT g.permission_code FROM terangdesa_uji_tim.staff_profile_assignments a JOIN terangdesa_uji_tim.staff_access_profiles p ON p.id=a.profile_id JOIN terangdesa_uji_tim.staff_profile_permissions g ON g.profile_id=p.id JOIN terangdesa_uji_tim.users u ON u.id=a.user_id WHERE u.id=? AND u.role=? AND u.is_active=1 AND p.is_active=1', [$pbi19['id'], 'pemerintah'])->fetchAll(PDO::FETCH_COLUMN);
        if ($permissions !== [self::PERMISSION]) {
            throw new RuntimeException('Dashboard permission verification failed.');
        }
        if ((int) $this->query('SELECT COUNT(*) FROM terangdesa_uji_tim.staff_profile_assignments WHERE user_id=?', [$pbi20['id']])->fetchColumn() !== 0) {
            throw new RuntimeException('The PBI20 actor must not receive an unrelated staff profile.');
        }
        $this->assertRow('SELECT id, kode_referensi, nama_wilayah, created_by, latitude, longitude, jumlah_kk_terdampak FROM terangdesa_uji_tim.wilayah WHERE id=?', [$regionId], [
            'id' => $regionId, 'kode_referensi' => self::PBI20_NAME, 'nama_wilayah' => self::PBI20_NAME, 'created_by' => $pbi20['id'], 'latitude' => null, 'longitude' => null, 'jumlah_kk_terdampak' => null,
        ]);
        if ((int) $this->query('SELECT COUNT(*) FROM terangdesa_uji_tim.kandidat_prioritas WHERE wilayah_id=?', [$regionId])->fetchColumn() !== 0) {
            throw new RuntimeException('The fixture region must not be a candidate.');
        }
        $this->verifyAuditLogs($logs);
    }

    private function verifyAuditLogs(array $logs): void
    {
        foreach ($logs as $log) {
            $actual = $this->query('SELECT * FROM terangdesa_uji_tim.admin_activity_logs WHERE id=?', [$log['id']])->fetch(PDO::FETCH_ASSOC);
            $changes = $log['changes'];
            unset($log['changes']);
            $this->assertValues($actual, $log);
            if (json_decode($actual['changes'], true, flags: JSON_THROW_ON_ERROR) != $changes) {
                throw new RuntimeException('Administrative activity verification failed.');
            }
        }
    }

    private function assertRow(string $sql, array $parameters, array $expected): void
    {
        $this->assertValues($this->query($sql, $parameters)->fetch(PDO::FETCH_ASSOC), $expected);
    }

    private function assertValues(array|false $actual, array $expected): void
    {
        foreach ($expected as $column => $value) {
            if ($actual === false || ! array_key_exists($column, $actual)
                || ($value === null ? $actual[$column] !== null : ($actual[$column] === null || (string) $actual[$column] !== (string) $value))) {
                throw new RuntimeException('Fixture verification failed.');
            }
        }
    }

    private function query(string $sql, #[\SensitiveParameter] array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    private function insert(string $sql, #[\SensitiveParameter] array $parameters): string
    {
        if (! $this->pdo->inTransaction()) {
            throw new RuntimeException('Fixture write outside an active transaction rejected.');
        }
        $statement = $this->query($sql, $parameters);
        $id = $this->pdo->lastInsertId();
        if ($statement->rowCount() !== 1 || ! is_string($id) || ! preg_match('/\A[1-9][0-9]*\z/', $id)) {
            throw new RuntimeException('Fixture insert was not confirmed.');
        }

        return $id;
    }
}
