<?php
declare(strict_types=1);

function app_router(): Router
{
    $r = new Router();
    $r->get('/', fn() => redirect(url('/app')));
    $r->get('/login', 'ctl_login_page');
    $r->post('/api/auth/login', 'ctl_api_login');
    $r->post('/logout', 'ctl_logout');
    $r->post('/api/auth/password', 'ctl_api_password');
    if (function_exists('register_routes_sales')) register_routes_sales($r);
    if (function_exists('register_routes_stock')) register_routes_stock($r);
    if (function_exists('register_routes_tax')) register_routes_tax($r);
    if (function_exists('register_routes_admin')) register_routes_admin($r);
    return $r;
}
