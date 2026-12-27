<?php
// Database steps for the Railway entrypoint, run as www-data.
//   check    -> 0 connected (prints "installed", "partial", "empty", "newer" or "foreign"),
//               2 credentials or database refused, 3 unreachable
//   redis    -> 0 answers, 2 password refused, 3 unreachable
//   settings -> 4 when a first-start variable isn't one Hi.Events knows
//   migrate  -> runs the migrations this image has and the database doesn't
//   admin    -> the first administrator, when nobody has an account yet
//   password -> gives that administrator ADMIN_PASSWORD when the variable has changed
$env = fn (string $k): string => (string) getenv($k);
$fail = function (string $m, int $code = 1): never { echo $m, "\n"; exit($code); };
$step = $argv[1] ?? '';
$root = '/app/backend';

if ($step === 'check') {
    try {
        $url = parse_url($env('DATABASE_URL'));
        $db = new PDO('pgsql:host='.$url['host'].';port='.($url['port'] ?? 5432).';dbname='.ltrim($url['path'], '/').';connect_timeout=5',
            $url['user'], $url['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $tables = $db->query("select tablename from pg_tables where schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
        if (! $tables) $fail('empty', 0);
        if (! in_array('migrations', $tables, true)) $fail('foreign', 0);
        $done = $db->query('select migration from migrations')->fetchAll(PDO::FETCH_COLUMN);
        $mine = array_map(fn ($f) => basename($f, '.php'), glob("$root/database/migrations/*.php"));
        if (! $done) $fail(array_diff($tables, ['migrations']) ? 'foreign' : 'partial', 0);
        if (! array_intersect($done, $mine)) $fail('foreign', 0);
        // Tables this image knows nothing about: the database was used by a later version.
        if (count($done) > 20 && array_diff($done, $mine)) $fail('newer', 0);
        $people = in_array('account_users', $tables, true) ? (int) $db->query('select count(*) from account_users')->fetchColumn() : 0;
        $fail(($people ? 'installed' : 'partial').(array_diff($mine, $done) ? ' pending' : ''), 0);
    } catch (PDOException $e) {
        $m = trim(preg_replace('/^SQLSTATE\[\w+\] (\[\d+\] )?/', '', $e->getMessage()));
        // Only the server itself says these; anything else can pass by itself.
        $fail($m, preg_match('/password authentication failed|role ".*" does not exist|database ".*" does not exist|no pg_hba\.conf entry|permission denied/', $m) ? 2 : 3);
    }
}

if ($step === 'redis') {
    try {
        $r = new Redis();
        $r->connect($env('REDIS_HOST'), (int) $env('REDIS_PORT'), 5);
        $r->auth($env('REDIS_PASSWORD'));
        $r->ping();
        exit(0);
    } catch (RedisException $e) {
        $fail($e->getMessage(), preg_match('/WRONGPASS|NOAUTH|AUTH/', $e->getMessage()) ? 2 : 3);
    }
}

require "$root/vendor/autoload.php";
$laravel = require "$root/bootstrap/app.php";
$laravel->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use HiEvents\DomainObjects\Enums\Role;
use HiEvents\Locale;
use HiEvents\Services\Application\Handlers\Account\CreateAccountHandler;
use HiEvents\Services\Application\Handlers\Account\DTO\CreateAccountDTO;
use HiEvents\Services\Domain\Auth\TwoFactor\TrustedDeviceService;
use HiEvents\Services\Domain\Auth\UserSessionRevocationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$applied = "$root/storage/app/.railway-admin.json";
$remember = function (int $id) use ($applied, $env): void {
    file_put_contents("$applied.new", json_encode(['user' => $id, 'password' => password_hash($env('ADMIN_PASSWORD'), PASSWORD_DEFAULT)]));
    chmod("$applied.new", 0600);
    rename("$applied.new", $applied);
};

try {
    switch ($step) {
    case 'settings':
        $currencies = array_values(include "$root/data/currencies.php");
        if (! in_array($env('DEFAULT_CURRENCY'), $currencies, true)) {
            $fail("DEFAULT_CURRENCY|Use a three-letter code that Hi.Events knows, such as EUR, GBP or PLN", 4);
        }
        if (! in_array($env('DEFAULT_TIMEZONE'), DateTimeZone::listIdentifiers(), true)) {
            $fail('DEFAULT_TIMEZONE|Use a name such as Europe/Paris', 4);
        }
        if (! in_array($env('DEFAULT_LANGUAGE'), Locale::getSupportedLocales(), true)) {
            $fail('DEFAULT_LANGUAGE|Hi.Events has these languages: '.implode(', ', Locale::getSupportedLocales()), 4);
        }
        exit(0);

    case 'migrate':
        if (Artisan::call('migrate', ['--force' => true]) !== 0) $fail(trim(Artisan::output()) ?: 'migrate failed');
        // Values cached by the version before this one may not fit it any more.
        Artisan::call('cache:clear');
        exit(0);

    case 'admin':
        if (DB::table('account_users')->exists()) exit(0);
        // What upstream's sign-up does, with sign-up open for this one account, then the role
        // upstream's user:make-superadmin command gives.
        config(['app.disable_registration' => false, 'app.saas_mode_enabled' => false]);
        DB::transaction(function () use ($env, $remember): void {
            $name = preg_split('/\s+/', trim($env('ADMIN_NAME')), 2);
            $account = app(CreateAccountHandler::class)->handle(new CreateAccountDTO(
                email: strtolower($env('ADMIN_EMAIL')),
                password: $env('ADMIN_PASSWORD'),
                first_name: $name[0],
                locale: $env('DEFAULT_LANGUAGE'),
                last_name: $name[1] ?? null,
                timezone: $env('DEFAULT_TIMEZONE'),
                currency_code: $env('DEFAULT_CURRENCY'),
                email_verified: true,
            ));
            $user = DB::table('account_users')->where('account_id', $account->getId())->value('user_id');
            DB::table('account_users')->where('user_id', $user)->update(['role' => Role::SUPERADMIN->name]);
            $remember($user);
        });
        exit(0);

    case 'password':
        $known = is_file($applied) ? json_decode(file_get_contents($applied), true) : null;
        if (! $known) {
            // A new volume or a restored database: only a later change of the variable counts.
            $first = DB::table('account_users')->where('role', Role::SUPERADMIN->name)->orderBy('id')->value('user_id');
            if ($first) $remember($first);
            exit(0);
        }
        if (password_verify($env('ADMIN_PASSWORD'), $known['password'])) exit(0);
        $user = DB::table('users')->where('id', $known['user'])->whereNull('deleted_at')->first();
        if (! $user) $fail('ADMIN_PASSWORD changed, but the first administrator no longer exists: nothing was reset', 0);
        DB::transaction(function () use ($env, $user): void {
            DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($env('ADMIN_PASSWORD'))]);
            app(TrustedDeviceService::class)->revokeAll($user->id);
            app(UserSessionRevocationService::class)->revokeAll($user->id);
        });
        $remember($user->id);
        $fail("ADMIN_PASSWORD changed: $user->email has the new password and is signed out everywhere", 0);
    }
} catch (Throwable $e) {
    $fail(get_class($e).': '.$e->getMessage());
}
$fail('unknown step');
