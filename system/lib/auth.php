<?php
declare(strict_types=1);

const SESSION_DAYS = 14;
const LOGIN_MAX_FAILS = 8;       // per email or IP …
const LOGIN_WINDOW_MIN = 15;     // … within this many minutes

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = STORAGE_ROOT . '/sessions';
    if (is_dir($dir) && is_writable($dir)) session_save_path($dir);
    ini_set('session.gc_maxlifetime', (string)(SESSION_DAYS * 86400));
    ini_set('session.use_strict_mode', '1');
    session_name('ncps_session');
    session_set_cookie_params(['lifetime' => SESSION_DAYS * 86400, 'path' => base_path() ?: '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    start_session();
    $id = $_SESSION['uid'] ?? null;
    $user = $id ? one('SELECT id, email, name, role FROM users WHERE id = ?', [(int)$id]) : null;
    if (!$user && $id) unset($_SESSION['uid']);
    return $user;
}

function require_user(?string $role = null): array
{
    $u = current_user();
    if (!$u) throw new AppError('กรุณาเข้าสู่ระบบใหม่', 401);
    if ($role === 'admin' && $u['role'] !== 'admin') throw new AppError('คุณไม่มีสิทธิ์ทำรายการนี้ (เฉพาะผู้ดูแลระบบ)', 403);
    return $u;
}

/** Login with rate limiting per email and per IP. */
function login(string $email, string $password): array
{
    $email = mb_strtolower(trim($email));
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_MIN * 60);
    $fails = (int)scalar('SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip = ?) AND attempted_at > ?', [$email, client_ip(), $since]);
    if ($fails >= LOGIN_MAX_FAILS) throw new AppError('ลองเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารอ ' . LOGIN_WINDOW_MIN . ' นาทีแล้วลองใหม่', 429);
    $u = one('SELECT id, email, name, role, password_hash FROM users WHERE LOWER(email) = ?', [$email]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        q('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$email, client_ip()]);
        throw new AppError('อีเมลหรือรหัสผ่านไม่ถูกต้อง', 401);
    }
    // bcrypt hashes from the old system ($2a/$2b) keep working; move them to PHP's current default
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT))
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    q('DELETE FROM login_attempts WHERE email = ? OR attempted_at < ?', [$email, $since]);
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $u;
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

/** Every state-changing request must carry the session's token (header for fetch, field for forms). */
function check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) throw new AppError('หน้านี้หมดอายุแล้ว กรุณารีเฟรชหน้าแล้วลองใหม่', 419);
}

function change_password(int $userId, string $current, string $next): void
{
    $h = scalar('SELECT password_hash FROM users WHERE id = ?', [$userId]);
    if (!$h || !password_verify($current, (string)$h)) throw new AppError('รหัสผ่านปัจจุบันไม่ถูกต้อง', 422, ['current' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง']);
    if (mb_strlen($next) < 8) throw new AppError('รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร', 422, ['next' => 'อย่างน้อย 8 ตัวอักษร']);
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($next, PASSWORD_DEFAULT), $userId]);
}
