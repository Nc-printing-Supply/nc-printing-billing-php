<?php
declare(strict_types=1);

define('APP_ROOT', __DIR__);
defined('PUBLIC_ROOT') || define('PUBLIC_ROOT', dirname(__DIR__) . '/public_html');
// storage/ sits next to system/ (outside public_html); can be overridden in config.php
define('APP_VERSION', '1.0.0');

date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

foreach (['money', 'calc', 'bahttext', 'domain', 'tax', 'db', 'http', 'auth', 'validate', 'view'] as $lib) require APP_ROOT . "/lib/$lib.php";

function config(): array
{
    static $cfg = null;
    if ($cfg === null) $cfg = is_file(APP_ROOT . '/config.php') ? (require APP_ROOT . '/config.php') : [];
    return $cfg;
}

define('STORAGE_ROOT', rtrim((string)(config()['storage_path'] ?? dirname(__DIR__) . '/storage'), '/'));

ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (is_dir(STORAGE_ROOT . '/logs') && is_writable(STORAGE_ROOT . '/logs')) ini_set('error_log', STORAGE_ROOT . '/logs/php-error.log');

function is_installed(): bool { return !empty(config()['db']) && !empty(config()['installed']); }

foreach (glob(APP_ROOT . '/repo/*.php') as $f) require $f;
foreach (glob(APP_ROOT . '/controllers/*.php') as $f) require $f;

/** Apply pending SQL files from system/migrations (statements split on ";" at line end). */
function run_migrations(): array
{
    $pdo = DB::pdo();
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = array_column(all('SELECT name FROM schema_migrations'), 'name');
    $applied = [];
    foreach (glob(APP_ROOT . '/migrations/*.sql') as $file) {
        $name = basename($file);
        if (in_array($name, $done, true)) continue;
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
        foreach (preg_split('/;\s*$/m', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || stripos($stmt, 'CREATE TABLE schema_migrations') === 0) continue;
            $pdo->exec($stmt); // MySQL DDL auto-commits, so files must be safe to re-run partially
        }
        q('INSERT INTO schema_migrations (name) VALUES (?)', [$name]);
        $applied[] = $name;
    }
    return $applied;
}
