<?php
declare(strict_types=1);

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $re, $handler];
    }
    public function get(string $p, callable $h): void { $this->add('GET', $p, $h); }
    public function post(string $p, callable $h): void { $this->add('POST', $p, $h); }

    public function dispatch(string $method, string $path): void
    {
        $allowed = false;
        foreach ($this->routes as [$m, $re, $h]) {
            if (!preg_match($re, $path, $mm)) continue;
            if ($m !== $method) { $allowed = true; continue; }
            $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
            $h(...$params);
            return;
        }
        throw new AppError($allowed ? 'ไม่รองรับคำขอนี้' : 'ไม่พบหน้าที่ต้องการ', $allowed ? 405 : 404);
    }
}

/** Numeric route parameter or 400. */
function id_param(string $v): int
{
    if (!ctype_digit($v) || (int)$v <= 0) throw new AppError('รหัสอ้างอิงไม่ถูกต้อง', 400);
    return (int)$v;
}

/** JSON API action for a signed-in user: $fn receives the user and returns the response data. */
function api_json(callable $fn, ?string $role = null): never { $u = require_user($role); json_out($fn($u)); }

/** JSON API action that returns {"ok": true}. */
function api_ok(callable $fn, ?string $role = null): never { $u = require_user($role); $fn($u); json_out(['ok' => true]); }
