<?php
declare(strict_types=1);

/** An error whose message is safe to show to the user (Thai). */
final class AppError extends RuntimeException
{
    public function __construct(string $message, public int $status = 400, public array $fields = []) { parent::__construct($message); }
}

function not_found(string $what = 'ข้อมูล'): AppError { return new AppError("ไม่พบ$what", 404); }

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** JSON for embedding in an HTML attribute or <script> safely. */
function js($v): string { return htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); }

function base_path(): string { return rtrim((string)(config()['base_path'] ?? ''), '/'); }
function url(string $path = '/', array $query = []): string
{
    $q = array_filter($query, fn($v) => $v !== null && $v !== '');
    return base_path() . $path . ($q ? '?' . http_build_query($q) : '');
}
function asset(string $file): string
{
    $p = PUBLIC_ROOT . '/assets/' . $file;
    return base_path() . '/assets/' . $file . (is_file($p) ? '?v=' . filemtime($p) : '');
}

function redirect(string $to, int $code = 302): never { header('Location: ' . $to, true, $code); exit; }

function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data ?? ['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Decoded JSON request body (object) or AppError. */
function json_body(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $d = json_decode($raw, true);
    if (!is_array($d)) throw new AppError('รูปแบบข้อมูลที่ส่งมาไม่ถูกต้อง');
    return $d;
}

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function get_str(string $k, string $default = ''): string { $v = $_GET[$k] ?? $default; return is_string($v) ? trim($v) : $default; }
function get_int(string $k): ?int { $v = $_GET[$k] ?? null; return is_string($v) && ctype_digit($v) ? (int)$v : null; }
