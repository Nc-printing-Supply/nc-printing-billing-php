<?php
declare(strict_types=1);

function register_routes_admin(Router $r): void
{
    $r->get('/admin/backup', 'ctl_backup_download');
    $r->post('/api/admin/import', 'ctl_backup_import');
}

function ctl_backup_download(): never
{
    require_user('admin');
    $gz = export_backup();
    $stamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('YmdHi');
    header('Content-Type: application/gzip');
    header("Content-Disposition: attachment; filename=\"nc-billing-backup-$stamp.json.gz\"");
    header('Content-Length: ' . strlen($gz));
    header('Cache-Control: no-store');
    echo $gz;
    exit;
}

function ctl_backup_import(): never
{
    require_user('admin');
    $raw = (string)file_get_contents('php://input');
    if ($raw === '') throw new AppError('ไม่ได้รับไฟล์ — ไฟล์อาจใหญ่เกินขีดจำกัดของโฮสติ้ง (post_max_size = ' . ini_get('post_max_size') . ') ให้เพิ่มค่านี้ใน DirectAdmin → PHP Settings หรือนำเข้าตอนติดตั้งผ่าน install.php แทน', 413);
    $counts = import_backup($raw);
    logout(); // user ids may have changed: sign in again with the imported accounts
    json_out(['ok' => true, 'counts' => $counts]);
}
