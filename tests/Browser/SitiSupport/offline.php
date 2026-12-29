<?php

use Illuminate\Config\Repository;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Tests\Browser\SitiSupport\FixtureWrites;
use Tests\Browser\SitiSupport\TeamDatabase;

if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__, 3).'/vendor/autoload.php';

// Compile Laravel SQL only. Resolving a connection is a failure, even in a negative case.
$db = new MySqlConnection(static fn () => throw new LogicException('PDO tidak boleh diakses.'));
$grammar = $db->getQueryGrammar();
$run = '1234567890abcdef';
$records = ['users' => [1 => true], 'artikel' => [2 => true], 'kategori_edukasi' => [3 => true],
    'pengajuan_plts' => [4 => true], 'staff_access_profiles' => [5 => true]];
$count = 0;
$expect = static function (bool $expected, callable $action) use (&$count) {
    try {
        $action();
        $allowed = true;
    } catch (RuntimeException) {
        $allowed = false;
    }
    if ($allowed !== $expected) {
        throw new LogicException('Hasil simulasi salah pada kasus '.($count + 1));
    }
    $count++;
};
$check = static function (bool $ok, string $sql, array $values, bool $server = true) use ($expect, $records, $run) {
    $expect($ok, static fn () => FixtureWrites::check($sql, $values, $run, $records, $server));
};
// The team schema has no remember_token. Use the normal, non-persistent login path.
$check(false, 'insert into `users` (`email`, `remember_token`) values (?, ?)', ['demo-'.$run.'@example.test', null], false);
$provider = Mockery::mock(Illuminate\Contracts\Auth\UserProvider::class);
$provider->shouldNotReceive('updateRememberToken');
foreach (['masyarakat', 'pemerintah', 'admin'] as $role) {
    $session = new Illuminate\Session\Store('offline', new Illuminate\Session\ArraySessionHandler(1));
    $guard = new Illuminate\Auth\SessionGuard('web', $provider, $session, new Illuminate\Http\Request());
    $guard->setCookieJar(new Illuminate\Cookie\CookieJar());
    $user = (new App\Models\User())->setRawAttributes(['id' => 1, 'role' => $role, 'password' => 'sample']);
    $guard->login($user);
    if (! $guard->check() || ! $session->has($guard->getName())) {
        throw new LogicException('Sesi login tidak terbentuk.');
    }
    $guard->logout();
    if (! $guard->guest() || $session->has($guard->getName()) || $user->isDirty('remember_token')) {
        throw new LogicException('Logout tanpa remember_token gagal.');
    }
    $count++;
}
Mockery::close();

$article = $db->table('artikel')->where('artikel.id', 2)->where('status', 'draft');
$publish = $grammar->compileUpdate($article, [
    'status' => 'terbit', 'waktu_terbit' => $db->raw('CURRENT_TIMESTAMP'),
    'waktu_terbit_pertama' => $db->raw('COALESCE(waktu_terbit_pertama, CURRENT_TIMESTAMP)'),
    'artikel.updated_at' => '2026-12-28',
]);
$check(true, $publish, ['terbit', '2026-12-28', 2, 'draft']);
$check(false, $publish, ['terbit', 2, 99, 'draft']);
$check(false, $publish, [2, 'draft']);
$check(true, $grammar->compileDelete($article->whereNull('waktu_terbit_pertama')), [2, 'draft']);
$history = $grammar->compileInsert($db->table('riwayat_status_pengajuan'),
    array_fill(0, 2, ['pengajuan_id' => 4, 'diubah_oleh' => 1]));
$check(true, $history, [4, 1, 4, 1], false);
$check(false, $history, [4, 1, 4, 9], false);
$check(false, $history, [4, 1, 4, 1]);
$check(false, 'update `users` set `remember_token` = ? where `id` = ?', ['sample', 1]);
$check(true, 'update `users` set `password` = ?, `updated_at` = ? where `id` = ?', ['sample', 'date', 1]);
$check(false, 'update `users` set `password` = ? where `id` = ?', [1, 9]);
$check(false, 'update `users` set `role` = ? where `id` = ?', ['admin', 1]);
$check(false, 'delete from `users` where `id` = ?', [1]);
$check(true, 'delete from `users` where `id` = ? and `email` = ?', [1, 'sample'], false);
$check(false, 'delete from `users`', [], false);
$check(false, 'delete from `artikel` where `id` = ? or `id` = ?', [2, 4]);
$check(false, 'delete from `artikel` where `id` = ?; select 1', [2]);
$check(false, 'delete from `artikel` where `id` = 2', []);
$check(false, 'delete from `artikel` where `id` = ?', ['2x']);
$check(true, 'update `artikel` set `kategori_id` = ? where `id` = ?', ['3', 2]);
$check(false, 'update `artikel` set `kategori_id` = ? where `id` = ?', [99, 2]);
$check(true, 'insert into `kategori_edukasi` (`nama`) values (?)', ['A '.$run]);
$check(false, 'insert into `kategori_edukasi` (`nama`) values (?)', ['A']);
$check(false, 'insert into `admin_activity_logs` (`id`) values (?)', [1], false);
$check(true, 'insert into `users` (`email`) values (?)', ['demo-'.$run.'@example.test'], false);
$check(true, 'insert into `staff_profile_assignments` (`profile_id`, `user_id`) values (?, ?)', [5, 1], false);
$check(false, 'insert into `staff_profile_assignments` (`profile_id`, `user_id`) values (?, ?)', [6, 1], false);
$check(true, 'delete from `kategori_edukasi` where `id` = ?', [3]);
$check(false, 'delete from `kategori_edukasi` where `id` = ?', [2]);

// No PDO constructor, network, SQL execution, or application boot.
$stub = new class extends PDO {
    public string $database = 'terangdesa_uji_tim';
    public string $version = 'TiDB';
    public string $cipher = 'simulated';

    public function __construct() {}

    public function getAttribute(int $attribute): mixed
    {
        return 'mysql';
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return new class($this) extends PDOStatement {
            public function __construct(private PDO $stub) {}

            public function fetch(int $mode = 0, int $orientation = 0, int $offset = 0): mixed
            {
                return [$this->stub->database, $this->stub->version];
            }

            public function fetchColumn(int $column = 0): mixed
            {
                return $this->stub->cipher;
            }
        };
    }
};
$expect(true, fn () => TeamDatabase::verify($stub));
$stub->database = 'terangdesa';
$expect(false, fn () => TeamDatabase::verify($stub));
$stub->database = 'terangdesa_uji_tim';
$stub->cipher = '';
$expect(false, fn () => TeamDatabase::verify($stub));
$stub->cipher = 'simulated';
$stub->version = 'MySQL';
$expect(false, fn () => TeamDatabase::verify($stub));

// Dispatch configuration and connection events manually. No DB manager or service boot.
$stub->version = 'TiDB';
$target = 'terangdesa_uji_tim';
$config = [
    'driver' => 'mysql', 'database' => $target, 'prefix' => '', 'url' => '',
    'host' => 'simulation.tidbcloud.com', 'port' => '4000', 'username' => 'sample', 'password' => 'sample',
    'options' => [PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true, PDO::MYSQL_ATTR_SSL_CA => 'simulation'],
];
foreach ([
    'APP_ENV' => 'testing', 'SITI_TIDB_WRITE_APPROVED' => '1', 'DB_DUSK_DATABASE' => $target,
    'DB_DATABASE' => $target, 'DB_URL' => '', 'DATABASE_URL' => '', 'DB_SOCKET' => '',
    'DB_USERNAME' => 'sample', 'DB_PASSWORD' => 'sample', 'DB_HOST' => $config['host'],
    'MYSQL_ATTR_SSL_CA' => 'simulation',
] as $key => $value) {
    putenv($key.'='.$value);
}
$configure = static function (array $mysql) {
    $app = new Application(dirname(__DIR__, 3));
    $app->instance('config', new Repository(['database' => [
        'default' => 'mysql', 'connections' => ['mysql' => $mysql],
    ]]));
    TeamDatabase::protect($app);
    $app['events']->dispatch('bootstrapped: '.LoadConfiguration::class, [$app]);

    return $app;
};
foreach (['database' => 'terangdesa', 'read' => ['host' => 'other'], 'write' => ['host' => 'other'],
    'unix_socket' => 'other', 'url' => 'other', 'prefix' => 'other_'] as $key => $value) {
    $expect(false, fn () => $configure([$key => $value] + $config));
}
putenv('DATABASE_URL=other');
$expect(false, fn () => $configure($config));
putenv('DATABASE_URL=');
$app = $configure($config);
$checked = $app['config']->get('database.connections.mysql');
$make = static function (string $name) use ($app, $stub, $checked) {
    $connection = new MySqlConnection($stub, $stub->database, '', ['name' => $name] + $checked);
    $app['events']->dispatch(new ConnectionEstablished($connection));

    return $connection;
};
$expect(false, fn () => $make('other'));
$connection = $make('mysql');
$before = (new ReflectionProperty($connection, 'beforeExecutingCallbacks'))->getValue($connection)[0];
$transaction = (new ReflectionProperty($connection, 'beforeStartingTransaction'))->getValue($connection)[0];
$expect(true, fn () => $before('select 1', []));
$summary = $db->table('users')->selectRaw('count(*)')
    ->unionAll($db->table('pengajuan_plts')->selectRaw('count(*)'))->toSql();
$expect(true, fn () => $before($summary, []));
$expect(false, fn () => $before($summary.'; delete from `users`', []));
$expect(true, $transaction);
$expect(false, fn () => $before('delete from `artikel` where `id` = ?', [2]));
$expect(false, fn () => $connection->reconnect());
$stub->database = 'terangdesa';
$expect(false, $transaction);
$stub->database = $target;
$connection->setReadPdo(new $stub());
$expect(false, fn () => $before('select 1', []));
$connection->setReadPdo(null);
$connection->setPdo(new $stub());
$expect(false, $transaction);

$file = tmpfile();
$path = stream_get_meta_data($file)['uri'];
TeamDatabase::record($path, 'users', 1, ['email' => 'demo-'.$run.'@example.test']);
TeamDatabase::record($path, 'artikel', 2, ['penulis_id' => 1]);
$expect(true, static function () use ($path) {
    if ((TeamDatabase::records($path)['artikel'][2]['penulis_id'] ?? null) !== 1) {
        throw new LogicException('Jurnal tidak sinkron.');
    }
});
TeamDatabase::record($path, 'artikel', 2, ['penulis_id' => 1]);
$expect(false, fn () => TeamDatabase::records($path));
fclose($file);
echo "Simulasi offline berhasil: $count".PHP_EOL;
