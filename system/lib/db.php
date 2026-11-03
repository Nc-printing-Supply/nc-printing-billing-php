<?php
declare(strict_types=1);

final class DB
{
    private static ?PDO $pdo = null;

    public static function connect(array $cfg): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], (int)($cfg['port'] ?? 3306), $cfg['name']);
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        // strict mode so bad values fail loudly; Bangkok time for NOW()/CURRENT_TIMESTAMP
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO', time_zone = '+07:00'");
        return $pdo;
    }

    public static function init(array $cfg): void { self::$pdo = self::connect($cfg); }

    public static function pdo(): PDO
    {
        if (!self::$pdo) throw new RuntimeException('database not initialised');
        return self::$pdo;
    }
}

/** Run a statement with bound params and return it. Arrays in params are not expanded; use in_list(). */
function q(string $sql, array $params = []): PDOStatement
{
    $st = DB::pdo()->prepare($sql);
    foreach (array_values($params) as $i => $v) {
        $type = is_int($v) ? PDO::PARAM_INT : (is_bool($v) ? PDO::PARAM_BOOL : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        $st->bindValue($i + 1, is_bool($v) ? (int)$v : $v, $type === PDO::PARAM_BOOL ? PDO::PARAM_INT : $type);
    }
    $st->execute();
    return $st;
}

function all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function scalar(string $sql, array $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
function last_id(): int { return (int)DB::pdo()->lastInsertId(); }

/** "?,?,?" for an IN (...) list. */
function in_list(array $values): string { return $values ? implode(',', array_fill(0, count($values), '?')) : 'NULL'; }

/** Run $fn in a transaction (nested calls join the outer one). */
function tx(callable $fn)
{
    $pdo = DB::pdo();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Integer columns come back as int with native prepares; cast the given keys anyway for safety. */
function ints(array $row, array $keys): array
{
    foreach ($keys as $k) if (array_key_exists($k, $row) && $row[$k] !== null) $row[$k] = (int)$row[$k];
    return $row;
}
