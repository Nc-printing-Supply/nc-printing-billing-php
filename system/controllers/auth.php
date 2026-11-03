<?php
declare(strict_types=1);

function ctl_login_page(): never
{
    if (current_user()) redirect(url('/app'));
    $next = get_str('next');
    echo render('login', ['settings' => settings(), 'next' => str_starts_with($next, '/') && !str_starts_with($next, '//') ? $next : '/app']);
    exit;
}

function ctl_api_login(): never
{
    $in = json_body();
    $email = trim((string)($in['email'] ?? ''));
    $pass = (string)($in['password'] ?? '');
    if ($email === '' || $pass === '') throw new AppError('กรุณากรอกอีเมลและรหัสผ่าน', 422);
    login($email, $pass);
    json_out(['ok' => true]);
}

function ctl_logout(): never { logout(); redirect(url('/login')); }

function ctl_api_password(): never
{
    $u = require_user();
    $in = json_body();
    change_password((int)$u['id'], (string)($in['current'] ?? ''), (string)($in['next'] ?? ''));
    json_out(['ok' => true]);
}

/** Flash message shown as a toast on the next page. */
function flash(string $kind, string $text): void { start_session(); $_SESSION['flash'] = [$kind, $text]; }
