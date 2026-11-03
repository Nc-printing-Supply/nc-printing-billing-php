<?php
declare(strict_types=1);

/**
 * Whole-database backup in one gzip JSON file, shared with the Node version:
 * {"format":"nc-billing-backup","version":1,"source":"node"|"php","tables":{...}}
 * Ids are kept, so numbering, links and logins carry over unchanged.
 */
const BACKUP_TABLES = ['users', 'settings', 'customers', 'vendors', 'images', 'products', 'product_components', 'doc_sequences', 'documents',
    'document_items', 'payments', 'purchases', 'purchase_orders', 'po_lines', 'stock_txns', 'stock_lines', 'stock_txn_images'];

/** column => type ("datetime", "date", "int", "decimal", "text") for a table */
function table_columns(string $table): array
{
    $out = [];
    foreach (all("SHOW COLUMNS FROM `$table`") as $c) {
        $t = strtolower($c['Type']);
        $out[$c['Field']] = ['type' => str_starts_with($t, 'datetime') || str_starts_with($t, 'timestamp') ? 'datetime' : ($t === 'date' ? 'date'
            : (preg_match('/^(tiny|small|medium|big)?int/', $t) ? 'int' : (str_starts_with($t, 'decimal') ? 'decimal' : 'text'))),
            'null' => $c['Null'] === 'YES'];
    }
    return $out;
}

/** ISO timestamp from Node ("2026-11-03T03:15:00.000Z") or a MySQL DATETIME → Bangkok DATETIME. */
function to_local_datetime(string $v): string
{
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v)) return $v;
    return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d H:i:s');
}

function export_backup(): string
{
    $tables = [];
    tx(function () use (&$tables) {
        foreach (BACKUP_TABLES as $t) {
            $rows = all("SELECT * FROM `$t`");
            if ($t === 'images') foreach ($rows as &$r) {
                $p = image_path((int)$r['id'], false);
                $tp = image_path((int)$r['id'], true);
                $r['data'] = $p && is_file($p['path']) ? base64_encode((string)file_get_contents($p['path'])) : '';
                $r['thumb'] = $tp && is_file($tp['path']) ? base64_encode((string)file_get_contents($tp['path'])) : $r['data'];
                unset($r['file']);
            }
            unset($r);
            $tables[$t] = $rows;
        }
    });
    return gzencode(json_encode(['format' => 'nc-billing-backup', 'version' => 1, 'source' => 'php', 'exported_at' => date('c'), 'tables' => $tables],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 6);
}

/** Replace all data with a backup (from the Node version or this one). Returns row counts per table. */
function import_backup(string $raw): array
{
    @ini_set('memory_limit', '512M');
    @set_time_limit(300);
    if (str_starts_with($raw, "\x1f\x8b")) $raw = @gzdecode($raw);
    if (!is_string($raw) || $raw === '') throw new AppError('อ่านไฟล์ไม่ได้ — ไฟล์เสียหรือไม่ใช่ไฟล์ .json.gz ที่ส่งออกจากระบบ', 422);
    $data = json_decode($raw, true, 64, JSON_BIGINT_AS_STRING);
    unset($raw);
    if (!is_array($data) || ($data['format'] ?? '') !== 'nc-billing-backup' || !is_array($data['tables'] ?? null))
        throw new AppError('ไฟล์นี้ไม่ใช่ไฟล์ข้อมูลของระบบ NC Printing Supply (ต้องเป็นไฟล์จาก "ส่งออกข้อมูลทั้งหมด")', 422);
    if ((int)($data['version'] ?? 0) !== 1) throw new AppError('เวอร์ชันของไฟล์ข้อมูลไม่รองรับ', 422);
    $in = $data['tables'];
    if (empty($in['users']) || empty($in['settings'])) throw new AppError('ไฟล์ข้อมูลไม่สมบูรณ์ (ไม่มีบัญชีผู้ใช้หรือการตั้งค่า)', 422);
    if (!array_filter($in['users'], fn($u) => ($u['role'] ?? '') === 'admin')) throw new AppError('ไฟล์ข้อมูลไม่มีบัญชีผู้ดูแลระบบ', 422);

    $dir = image_dir();
    $oldFiles = glob("$dir/*") ?: [];
    $newFiles = [];
    $counts = [];
    $pdo = DB::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        tx(function () use ($in, $dir, &$newFiles, &$counts) {
            foreach (array_reverse(BACKUP_TABLES) as $t) q("DELETE FROM `$t`");
            q('DELETE FROM login_attempts');
            foreach (BACKUP_TABLES as $t) {
                $rows = is_array($in[$t] ?? null) ? $in[$t] : [];
                $cols = table_columns($t);
                $counts[$t] = 0;
                foreach ($rows as $i => $r) {
                    if (!is_array($r)) continue;
                    if ($t === 'images') { // bytes → files under storage/images
                        $full = base64_decode((string)($r['data'] ?? ''), true);
                        $thumb = base64_decode((string)($r['thumb'] ?? ''), true);
                        if (!$full) continue;
                        $mime = in_array($r['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) ? $r['mime'] : 'image/jpeg';
                        $name = bin2hex(random_bytes(12)) . '.' . ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
                        if (file_put_contents("$dir/$name", $full) === false || file_put_contents("$dir/" . preg_replace('/\.\w+$/', '_t.jpg', $name), $thumb ?: $full) === false)
                            throw new AppError('เขียนไฟล์รูปไม่ได้ กรุณาตรวจสอบพื้นที่และสิทธิ์โฟลเดอร์ storage', 500);
                        $newFiles[] = "$dir/$name";
                        $newFiles[] = "$dir/" . preg_replace('/\.\w+$/', '_t.jpg', $name);
                        $r['file'] = $name;
                        $r['mime'] = $mime;
                    }
                    $vals = [];
                    foreach ($cols as $c => $meta) {
                        if (!array_key_exists($c, $r)) continue; // column not in the backup: use the default
                        $v = $r[$c];
                        if (is_bool($v)) $v = (int)$v;
                        elseif (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
                        elseif ($v !== null && $meta['type'] === 'datetime') $v = to_local_datetime((string)$v);
                        elseif ($v !== null && $meta['type'] === 'date') $v = substr((string)$v, 0, 10);
                        if ($v === null && !$meta['null']) $v = $meta['type'] === 'int' || $meta['type'] === 'decimal' ? 0 : ($meta['type'] === 'datetime' ? date('Y-m-d H:i:s') : '');
                        $vals[$c] = $v;
                    }
                    if (!$vals) continue;
                    try {
                        q("INSERT INTO `$t` (`" . implode('`,`', array_keys($vals)) . '`) VALUES (' . implode(',', array_fill(0, count($vals), '?')) . ')', array_values($vals));
                    } catch (PDOException $e) {
                        throw new AppError("นำเข้าข้อมูลตาราง $t แถวที่ " . ($i + 1) . ' ไม่สำเร็จ: ' . $e->errorInfo[2], 422);
                    }
                    $counts[$t]++;
                }
            }
            if (!scalar('SELECT 1 FROM settings WHERE id = 1')) seed_defaults([]);
        });
    } catch (Throwable $e) {
        foreach ($newFiles as $f) @unlink($f);
        throw $e;
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    foreach ($oldFiles as $f) if (is_file($f) && basename($f) !== '.htaccess') @unlink($f);
    settings(true);
    return $counts;
}
