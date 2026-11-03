<?php
declare(strict_types=1);

// Front controller. system/ and storage/ normally sit next to public_html (outside the
// web root); if they were uploaded inside it, .htaccess blocks direct access to them.
define('PUBLIC_ROOT', __DIR__);
$boot = is_file(__DIR__ . '/../system/bootstrap.php') ? __DIR__ . '/../system/bootstrap.php' : __DIR__ . '/system/bootstrap.php';
if (!is_file($boot)) { http_response_code(500); echo 'ไม่พบโฟลเดอร์ system — กรุณาอัปโหลดไฟล์ให้ครบตามคู่มือ'; exit; }
require $boot;
require APP_ROOT . '/lib/router.php';
require APP_ROOT . '/routes.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = base_path();
if ($base !== '' && str_starts_with($path, $base)) $path = substr($path, strlen($base)) ?: '/';
if (str_starts_with($path, '/index.php')) $path = substr($path, 10) ?: '/';
$path = rtrim($path, '/') ?: '/';
$isApi = str_starts_with($path, '/api/');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

try {
    if (!is_installed()) {
        if ($isApi) throw new AppError('ระบบยังไม่ได้ติดตั้ง', 503);
        redirect(url('/install.php'));
    }
    DB::init(config()['db']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path !== '/api/auth/login') check_csrf();
    app_router()->dispatch($_SERVER['REQUEST_METHOD'], $path);
} catch (AppError $e) {
    if ($isApi) json_out(['error' => $e->getMessage(), 'fields' => $e->fields ?: (object)[]], $e->status);
    if ($e->status === 401) redirect(url('/login', ['next' => $path]));
    http_response_code($e->status);
    echo render('error', ['message' => $e->getMessage(), 'status' => $e->status]);
} catch (Throwable $e) {
    error_log((string)$e);
    $msg = $e instanceof PDOException && str_contains($e->getMessage(), '[2002]') ? 'เชื่อมต่อฐานข้อมูลไม่ได้ กรุณาตรวจสอบการตั้งค่าฐานข้อมูล' : 'ระบบขัดข้อง กรุณาลองใหม่อีกครั้ง';
    if ($e instanceof PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
        $msg = 'ข้อมูลนี้ซ้ำกับที่มีอยู่แล้ว (เช่น รหัสหรือเลขที่เอกสาร)';
        if ($isApi) json_out(['error' => $msg], 409);
    }
    if ($isApi) json_out(['error' => $msg], 500);
    http_response_code(500);
    echo render('error', ['message' => $msg, 'status' => 500]);
}
