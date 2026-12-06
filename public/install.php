<?php

declare(strict_types=1);

$root = defined('GAMESTORE_ROOT') ? GAMESTORE_ROOT : dirname(__DIR__);
if (is_file($root.'/storage/app/installed') || is_file($root.'/.env')) {
    http_response_code(404);
    exit;
}
$tokenFile = $root.'/storage/app/install-token.txt';
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off' || !is_readable($tokenFile)) {
    http_response_code(404);
    exit;
}
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$requirements = ['PHP 8.5' => PHP_VERSION_ID >= 80500, 'Composer paketi' => is_readable($root.'/vendor/autoload.php'),
    'OpenSSL' => extension_loaded('openssl'), 'cURL' => extension_loaded('curl'),
    'mbstring' => extension_loaded('mbstring'), 'DOM' => extension_loaded('dom'), 'Fileinfo' => extension_loaded('fileinfo'),
    'Dozvole' => is_writable($root) && is_writable($root.'/storage/app') && is_writable($root.'/bootstrap/cache')];
$error = '';
$installed = false;
$snapshotPath = $root.'/storage/app/deploy-snapshot.sqlite';
$snapshotKey = $root.'/storage/app/deploy-snapshot-key.txt';
$restore = is_file($snapshotPath);
$drivers = array_filter(['sqlite' => extension_loaded('pdo_sqlite'), 'mysql' => !$restore && extension_loaded('pdo_mysql')]);
$driver = is_string($_POST['driver'] ?? null) ? $_POST['driver'] : (isset($drivers['sqlite']) ? 'sqlite' : 'mysql');
$requirements['SQLite ili MySQL PDO'] = $drivers !== [];
$hostHeader = (string) ($_SERVER['HTTP_HOST'] ?? '');
if ($restore) {
    $requirements['Prenos SQLite baze'] = is_readable($snapshotPath) && isset($drivers['sqlite']);
}
$suggestedUrl = preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]+)?$/D', $hostHeader) ? 'https://'.$hostHeader : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array(false, $requirements, true)) {
    $expected = trim((string) file_get_contents($tokenFile));
    if (strlen($expected) < 32 || !hash_equals($expected, (string) ($_POST['token'] ?? ''))) {
        http_response_code(403);
        exit('Proverite instalacioni token.');
    }
    $get = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $database = $get('database');
    $username = $get('db_user');
    $host = $get('db_host');
    $url = rtrim($get('url'), '/');
    $email = $get('email');
    $password = $get('password');
    if (!isset($drivers[$driver]) || ($driver === 'mysql' && (
        !preg_match('/^[a-zA-Z0-9_.-]+$/D', $host) || !preg_match('/^[a-zA-Z0-9_]+$/D', $database)
        || !preg_match('/^[a-zA-Z0-9_]+$/D', $username))) || !filter_var($url, FILTER_VALIDATE_URL)
        || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) !== null
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 14 || strlen($password) > 72) {
        $error = 'Proverite URL, podatke baze, email i lozinku administratora (14–72 bajta).';
    } else {
        $lock = fopen($root.'/storage/app/install.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            http_response_code(409);
            exit('Instalacija je već pokrenuta.');
        }
        if (is_file($root.'/.env') || is_file($root.'/storage/app/installed')) {
            http_response_code(404);
            exit;
        }
        $createdEnv = false;
        $createdDatabase = false;
        $sqlitePath = $root.'/storage/app/gamestore.sqlite';
        try {
            $dbPassword = (string) ($_POST['db_password'] ?? '');
            if ($driver === 'sqlite') {
                $permissions = umask(0077);
                try {
                    $file = @fopen($sqlitePath, 'x');
                    if (!$file) {
                        throw new RuntimeException('SQLite file already exists or cannot be created.');
                    }
                    $createdDatabase = true;
                    fclose($file);
                    if ($restore && !copy($snapshotPath, $sqlitePath)) {
                        throw new RuntimeException('Kopija baze nije obnovljena.');
                    }
                } finally {
                    umask($permissions);
                }
            } else {
                $connection = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $dbPassword);
                if ($connection->query('SHOW TABLES')->fetchColumn() !== false) {
                    throw new RuntimeException('The MySQL database must be empty.');
                }
            }
            $appKey = $restore && is_file($snapshotKey) ? trim((string) file_get_contents($snapshotKey))
                : 'base64:'.base64_encode(random_bytes(32));
            if (!preg_match('/^base64:[A-Za-z0-9+\/]{43}=$/D', $appKey)) {
                throw new RuntimeException('Neispravan ključ aplikacije.');
            }
            $env = [
                'APP_NAME' => 'GameStore', 'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $url,
                'APP_KEY' => $appKey, 'APP_LOCALE' => 'sr',
                'DB_CONNECTION' => $driver, 'SESSION_DRIVER' => 'database',
                'SESSION_SECURE_COOKIE' => 'true', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database',
                'MAIL_MAILER' => 'array', 'SHOP_ACCEPT_ORDERS' => 'false',
            ];
            $env += $driver === 'sqlite'
                ? ['DB_DATABASE' => $sqlitePath]
                : ['DB_HOST' => $host, 'DB_PORT' => '3306', 'DB_DATABASE' => $database,
                    'DB_USERNAME' => $username, 'DB_PASSWORD' => $dbPassword];
            $contents = '';
            foreach ($env as $key => $value) {
                if (preg_match('/[\r\n\x00"\\\\$]/', $value)) {
                    throw new RuntimeException('Unsupported environment value.');
                }
                $contents .= $key.'="'.$value."\"\n";
            }
            $permissions = umask(0077);
            $createdEnv = file_put_contents($root.'/.env', $contents, LOCK_EX) !== false;
            umask($permissions);
            if (!$createdEnv) {
                throw new RuntimeException('Environment could not be written.');
            }
            require $root.'/vendor/autoload.php';
            $app = require $root.'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $status = Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            if ($status !== 0) {
                throw new RuntimeException('Migration failed.');
            }
            Illuminate\Support\Facades\DB::transaction(function () use ($email, $password, $root, $get, $restore) {
                $users = Illuminate\Support\Facades\DB::table('users');
                if (!$restore && $users->exists()) {
                    throw new RuntimeException('Database is already in use.');
                }
                $credentials = ['password' => Illuminate\Support\Facades\Hash::make($password),
                    'remember_token' => null, 'role' => 'admin', 'updated_at' => now()];
                if ($restore) {
                    $users->where('role', 'admin')->update(['role' => 'customer', 'remember_token' => null]);
                }
                $existing = Illuminate\Support\Facades\DB::table('users')->where('email', $email);
                if ($existing->exists()) {
                    $existing->update($credentials);
                } else {
                    Illuminate\Support\Facades\DB::table('users')->insert([...$credentials,
                        'name' => 'GameStore administrator', 'email' => $email, 'created_at' => now()]);
                }
                $businessName = $get('business_name');
                if (!$restore || $businessName !== '') {
                    Illuminate\Support\Facades\DB::table('shop_settings')->updateOrInsert(['key' => 'business_name'],
                        ['value' => mb_substr($businessName, 0, 180)]);
                }
                if (file_put_contents($root.'/storage/app/installed', 'installed', LOCK_EX) === false) {
                    throw new RuntimeException('Could not lock installer.');
                }
            });
            $installed = true;
            unlink($tokenFile);
            if ($restore) {
                unlink($snapshotPath);
                if (is_file($snapshotKey)) {
                    unlink($snapshotKey);
                }
            }
        } catch (Throwable) {
            if ($createdEnv) {
                unlink($root.'/.env');
            }
            if (is_file($root.'/storage/app/installed')) {
                unlink($root.'/storage/app/installed');
            }
            if ($createdDatabase) {
                foreach ([$sqlitePath, $sqlitePath.'-wal', $sqlitePath.'-shm', $sqlitePath.'-journal'] as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }
            $error = $driver === 'sqlite'
                ? 'Instalacija nije završena. Proverite PHP ekstenziju PDO SQLite i dozvole privatnog direktorijuma storage/app.'
                : 'Instalacija nije završena. Proverite da li je MySQL baza prazna, da li su pristupni podaci ispravni i da li PHP ima potrebne dozvole.';
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
?>
<!doctype html><html lang="sr-Latn"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>GameStore instalacija</title>
<style>body{background:#131418;color:#eee;font:16px system-ui;max-width:660px;padding:24px;margin:auto}label{display:grid;gap:6px;margin:10px 0}input,select,button{font:inherit;padding:9px;border-radius:5px}button{background:#c92438;color:white;border:0}a{color:#ff8791}code{overflow-wrap:anywhere}</style>
<h1>GameStore instalacija</h1>
<?php if ($installed): ?>
<p>Instalacija je završena. <a href="<?= $escape($url) ?>/admin">Otvorite administraciju</a>.</p>
<p>Podesite Cron Jobs. Zamenite <code>/putanja/do/php</code> putanjom do PHP 8.5 CLI verzije na hostingu.</p>
<code>*/5 * * * * /putanja/do/php <?= $escape(escapeshellarg($root.'/artisan')) ?> schedule:run</code>
<?php else: ?>
<ul><?php foreach ($requirements as $name => $ok): ?><li><?= $escape($name) ?> — <?= $ok ? 'Spremno' : 'Potrebno podešavanje' ?></li><?php endforeach ?></ul>
<?php if ($error): ?><p role="alert"><?= $escape($error) ?></p><?php endif ?>
<form method="post">
<label>Instalacioni token <input name="token" type="password" autocomplete="off" required></label>
<label>HTTPS adresa prodavnice <input name="url" type="url" value="<?= $escape($suggestedUrl) ?>" required></label>
<?php if ($restore): ?>
<input type="hidden" name="driver" value="sqlite">
<p>Prenos postojeće GameStore baze i kataloga. Unesite novu lozinku administratora.</p>
<?php else: ?>
<label>Baza podataka <select name="driver">
<?php if (isset($drivers['sqlite'])): ?><option value="sqlite" <?= $driver === 'sqlite' ? 'selected' : '' ?>>Automatska SQLite baza</option><?php endif ?>
<?php if (isset($drivers['mysql'])): ?><option value="mysql" <?= $driver === 'mysql' ? 'selected' : '' ?>>Postojeća prazna MySQL baza</option><?php endif ?>
</select></label>
<?php if (isset($drivers['mysql'])): ?>
<details <?= $driver === 'mysql' ? 'open' : '' ?>><summary>Podaci za MySQL</summary>
<label>MySQL host <input name="db_host" value="localhost" required></label>
<label>Naziv baze <input name="database"></label>
<label>MySQL korisnik <input name="db_user"></label>
<label>MySQL lozinka <input name="db_password" type="password"></label>
</details>
<?php endif ?>
<?php endif ?>
<label>Naziv pravnog lica <input name="business_name" placeholder="<?= $restore ? 'Ostavite prazno da zadržite postojeći naziv' : '' ?>"></label>
<label>Email administratora <input name="email" type="email" required></label>
<label>Lozinka administratora <input name="password" type="password" minlength="14" required></label>
<button <?= in_array(false, $requirements, true) ? 'disabled' : '' ?>>Instaliraj GameStore</button>
</form>
<?php endif ?>
</html>
