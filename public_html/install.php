<?php
declare(strict_types=1);
/*
 * One-time web installer: checks the server, creates the tables, writes system/config.php
 * and the first admin account (or imports a backup from the old system).
 * Once installed it refuses to run again; delete this file afterwards if you like.
 */
define('PUBLIC_ROOT', __DIR__);
$boot = is_file(__DIR__ . '/../system/bootstrap.php') ? __DIR__ . '/../system/bootstrap.php' : __DIR__ . '/system/bootstrap.php';
if (!is_file($boot)) { http_response_code(500); exit('ไม่พบโฟลเดอร์ system — กรุณาอัปโหลดไฟล์ให้ครบตามคู่มือ'); }
require $boot;

$installed = is_installed();
// empty folders are often lost when uploading a zip or over FTP: recreate them
foreach (['images', 'sessions'] as $d) if (!is_dir(STORAGE_ROOT . "/$d")) @mkdir(STORAGE_ROOT . "/$d", 0755, true);
$checks = [
    ['PHP 8.1 ขึ้นไป (ตอนนี้ ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>=')],
    ['ส่วนขยาย pdo_mysql', extension_loaded('pdo_mysql')],
    ['ส่วนขยาย mbstring', extension_loaded('mbstring')],
    ['ส่วนขยาย json', extension_loaded('json')],
    ['ส่วนขยาย zlib (สำหรับนำเข้าข้อมูลเดิม)', extension_loaded('zlib')],
    ['เขียนไฟล์ในโฟลเดอร์ system/ ได้ (สร้าง config.php)', is_writable(APP_ROOT)],
    ['เขียนไฟล์ในโฟลเดอร์ storage/ ได้ (รูปภาพ, session)', is_writable(STORAGE_ROOT) && is_writable(STORAGE_ROOT . '/images') && is_writable(STORAGE_ROOT . '/sessions')],
];
$ok = !in_array(false, array_column($checks, 1), true);
$error = null;
$done = null;
$v = ['db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'admin_name' => 'ผู้ดูแลระบบ', 'admin_email' => '',
    'company_name' => 'ห้างหุ้นส่วนจำกัด เอ็นซี ปริ้นติ้ง ซัพพลาย', 'brand_name' => 'NC Printing Supply', 'phone' => '081-662-0436'];

if (!$installed && $ok && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $pass = (string)($_POST['db_pass'] ?? '');
    $adminPass = (string)($_POST['admin_password'] ?? '');
    $hasBackup = !empty($_FILES['backup']['tmp_name']) && is_uploaded_file($_FILES['backup']['tmp_name']);
    try {
        if ($v['db_name'] === '' || $v['db_user'] === '') throw new AppError('กรุณากรอกชื่อฐานข้อมูลและผู้ใช้ฐานข้อมูล');
        if (!$hasBackup) {
            if (!filter_var($v['admin_email'], FILTER_VALIDATE_EMAIL)) throw new AppError('กรุณากรอกอีเมลผู้ดูแลให้ถูกต้อง');
            if (mb_strlen($adminPass) < 8) throw new AppError('รหัสผ่านผู้ดูแลต้องมีอย่างน้อย 8 ตัวอักษร');
        }
        $db = ['host' => $v['db_host'], 'port' => (int)$v['db_port'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => $pass];
        try { DB::init($db); } catch (PDOException $e) {
            throw new AppError('เชื่อมต่อฐานข้อมูลไม่ได้: ตรวจสอบชื่อฐานข้อมูล ผู้ใช้ และรหัสผ่านที่สร้างใน DirectAdmin → Databases (' . $e->getCode() . ')');
        }
        if ((int)scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'documents'") > 0)
            throw new AppError('ฐานข้อมูลนี้มีตารางของระบบอยู่แล้ว — ใช้ฐานข้อมูลใหม่ที่ว่างเปล่า หรือลบตารางเดิมก่อน');
        run_migrations();
        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $cfg = ['db' => $db, 'base_path' => $basePath === '/' ? '' : $basePath, 'installed' => date('c')];
        if ($hasBackup) {
            $raw = file_get_contents($_FILES['backup']['tmp_name']);
            $stats = import_backup($raw);
            $done = 'นำเข้าข้อมูลจากระบบเดิมเรียบร้อย: ' . implode(', ', array_map(fn($k, $n) => "$k $n", array_keys($stats), $stats)) . ' — เข้าสู่ระบบด้วยอีเมลและรหัสผ่านเดิม';
        } else {
            seed_defaults($v);
            q('INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, ?)', [mb_strtolower($v['admin_email']), $v['admin_name'] ?: 'ผู้ดูแลระบบ', password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);
            $done = 'ติดตั้งเรียบร้อย — เข้าสู่ระบบด้วย ' . $v['admin_email'];
        }
        $php = "<?php\n// Written by install.php — keep this file private.\nreturn " . var_export($cfg, true) . ";\n";
        if (file_put_contents(APP_ROOT . '/config.php', $php) === false) throw new AppError('เขียนไฟล์ system/config.php ไม่ได้ กรุณาตรวจสอบสิทธิ์โฟลเดอร์');
        @chmod(APP_ROOT . '/config.php', 0640);
        $installed = true;
    } catch (AppError $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log((string)$e);
        $error = 'ติดตั้งไม่สำเร็จ: ' . $e->getMessage();
    }
}
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
?><!doctype html>
<html lang="th"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>ติดตั้งระบบ NC Printing Supply</title><link rel="stylesheet" href="<?= e($base) ?>/assets/app.css"></head>
<body><div class="mx-auto max-w-2xl px-4 py-8">
<h1 class="text-xl font-bold">ติดตั้งระบบออกเอกสาร NC Printing Supply</h1>
<p class="mb-4 text-[13px] text-muted">ทำครั้งเดียว — สร้างฐานข้อมูล MySQL ใน DirectAdmin → Databases ก่อน แล้วกรอกข้อมูลด้านล่าง</p>
<?php if ($done): ?>
  <div class="card space-y-3 border-emerald-200 p-5"><p class="font-semibold text-emerald-700"><?= e($done) ?></p>
  <p class="text-[13px] text-muted">เพื่อความปลอดภัย แนะนำให้ลบไฟล์ install.php ออกจาก public_html (ระบบจะไม่ให้ติดตั้งซ้ำอยู่แล้ว)</p>
  <a class="btn btn-primary" href="<?= e($base) ?>/login">ไปหน้าเข้าสู่ระบบ</a></div>
<?php elseif ($installed): ?>
  <div class="card p-5"><p class="font-semibold">ระบบติดตั้งแล้ว</p><p class="text-[13px] text-muted">ถ้าต้องการติดตั้งใหม่ ให้ลบไฟล์ system/config.php ก่อน (ข้อมูลในฐานข้อมูลจะไม่ถูกลบ)</p><a class="btn btn-primary mt-3" href="<?= e($base) ?>/login">ไปหน้าเข้าสู่ระบบ</a></div>
<?php else: ?>
  <div class="card mb-4 p-4"><h2 class="mb-2 font-semibold">ตรวจสอบเซิร์ฟเวอร์</h2>
    <ul class="space-y-1 text-[14px]"><?php foreach ($checks as [$label, $pass]): ?><li class="<?= $pass ? 'text-emerald-700' : 'font-semibold text-red-600' ?>"><?= $pass ? '✓' : '✗' ?> <?= e($label) ?></li><?php endforeach; ?></ul>
    <?php if (!$ok): ?><p class="mt-2 text-[13px] text-red-700">แก้ไขรายการที่ไม่ผ่านก่อน: เลือกเวอร์ชัน PHP ใน DirectAdmin → Select PHP Version / PHP Settings และตั้งสิทธิ์โฟลเดอร์ system, storage เป็น 755 (หรือ 775)</p><?php endif; ?>
  </div>
  <?php if ($error): ?><div class="mb-4 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[14px] text-red-700"><?= e($error) ?></div><?php endif; ?>
  <?php if ($ok): ?>
  <form method="post" enctype="multipart/form-data" class="space-y-4">
    <div class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
      <h2 class="font-semibold sm:col-span-2">1. ฐานข้อมูล MySQL</h2>
      <div><label class="label" for="db_host">โฮสต์</label><input class="input" id="db_host" name="db_host" value="<?= e($v['db_host']) ?>"></div>
      <div><label class="label" for="db_port">พอร์ต</label><input class="input" id="db_port" name="db_port" value="<?= e($v['db_port']) ?>"></div>
      <div><label class="label" for="db_name">ชื่อฐานข้อมูล</label><input class="input" id="db_name" name="db_name" value="<?= e($v['db_name']) ?>" placeholder="เช่น ncprinti_billing" required></div>
      <div><label class="label" for="db_user">ผู้ใช้ฐานข้อมูล</label><input class="input" id="db_user" name="db_user" value="<?= e($v['db_user']) ?>" required></div>
      <div class="sm:col-span-2"><label class="label" for="db_pass">รหัสผ่านฐานข้อมูล</label><input class="input" id="db_pass" type="password" name="db_pass" autocomplete="off"></div>
    </div>
    <div class="card space-y-2 p-4">
      <h2 class="font-semibold">2. ย้ายข้อมูลจากระบบเดิม (ถ้ามี)</h2>
      <p class="text-[13px] text-muted">เลือกไฟล์สำรองข้อมูล (.json.gz) ที่ดาวน์โหลดจากระบบเดิม: ตั้งค่า → บัญชีผู้ใช้ → ส่งออกข้อมูลทั้งหมด — ถ้าเลือกไฟล์ ข้อมูลทั้งหมดรวมบัญชีผู้ใช้จะถูกนำเข้า และไม่ต้องกรอกข้อ 3</p>
      <input type="file" name="backup" accept=".gz,.json,application/gzip,application/json" class="text-[14px]">
    </div>
    <div class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
      <h2 class="font-semibold sm:col-span-2">3. ติดตั้งใหม่: ข้อมูลกิจการและผู้ดูแลระบบ</h2>
      <div class="sm:col-span-2"><label class="label" for="company_name">ชื่อกิจการ</label><input class="input" id="company_name" name="company_name" value="<?= e($v['company_name']) ?>"></div>
      <div><label class="label" for="brand_name">ชื่อแบรนด์</label><input class="input" id="brand_name" name="brand_name" value="<?= e($v['brand_name']) ?>"></div>
      <div><label class="label" for="phone">เบอร์โทร</label><input class="input" id="phone" name="phone" value="<?= e($v['phone']) ?>"></div>
      <div><label class="label" for="admin_name">ชื่อผู้ดูแล</label><input class="input" id="admin_name" name="admin_name" value="<?= e($v['admin_name']) ?>"></div>
      <div><label class="label" for="admin_email">อีเมลผู้ดูแล</label><input class="input" id="admin_email" type="email" name="admin_email" value="<?= e($v['admin_email']) ?>"></div>
      <div class="sm:col-span-2"><label class="label" for="admin_password">รหัสผ่านผู้ดูแล (อย่างน้อย 8 ตัวอักษร)</label><input class="input" id="admin_password" type="password" name="admin_password" autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary" type="submit">ติดตั้งระบบ</button>
  </form>
  <?php endif; ?>
<?php endif; ?>
</div></body></html>
