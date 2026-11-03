<?php
declare(strict_types=1);

/** Product columns plus stock balance (milli) from posted stock movements. */
function product_select_sql(): string
{
    return "SELECT p.*, CAST(ROUND(p.min_stock * 1000) AS SIGNED) AS min_stock_milli, CAST(COALESCE(b.bal, 0) AS SIGNED) AS balance_milli
            FROM products p
            LEFT JOIN (SELECT l.product_id, ROUND(SUM(l.qty) * 1000) AS bal FROM stock_lines l
                       JOIN stock_txns t ON t.id = l.txn_id AND t.status = 'posted' GROUP BY l.product_id) b ON b.product_id = p.id";
}

/** Attach recipe components to product rows. */
function with_components(array $rows): array
{
    if (!$rows) return $rows;
    $ids = array_column($rows, 'id');
    $by = [];
    foreach (all('SELECT pc.product_id, pc.component_id, pc.qty, cp.name, cp.unit, cp.track_stock FROM product_components pc
                  JOIN products cp ON cp.id = pc.component_id WHERE pc.product_id IN (' . in_list($ids) . ') ORDER BY cp.name', $ids) as $c)
        $by[$c['product_id']][] = ['component_id' => (int)$c['component_id'], 'name' => $c['name'], 'unit' => $c['unit'], 'qty_milli' => dec_to_milli($c['qty']), 'track_stock' => (bool)$c['track_stock']];
    foreach ($rows as &$r) {
        $r['components'] = $by[$r['id']] ?? [];
        $r['track_stock'] = (bool)$r['track_stock'];
        $r['active'] = (bool)$r['active'];
    }
    return $rows;
}

function list_products(string $q = '', bool $activeOnly = false): array
{
    $like = '%' . $q . '%';
    return with_components(all('SELECT * FROM (' . product_select_sql() . ') x
        WHERE (? = "" OR x.name LIKE ? OR x.code LIKE ? OR x.category LIKE ?) AND (? = 0 OR x.active = 1) ORDER BY x.category, x.name',
        [$q, $like, $like, $like, (int)$activeOnly]));
}

function get_product(int $id): array
{
    $r = one('SELECT * FROM (' . product_select_sql() . ') x WHERE x.id = ?', [$id]);
    if (!$r) throw not_found('สินค้า');
    return with_components([$r])[0];
}

function product_next_code(): string
{
    $n = (int)scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 2) AS UNSIGNED)), 0) + 1 FROM products WHERE code REGEXP '^P[0-9]+$'");
    return 'P' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

function save_product(?int $id, array $in): array
{
    $v = new V($in);
    $d = [
        'code' => $v->str('code', 'รหัสสินค้า', 30),
        'name' => $v->str('name', 'ชื่อสินค้า/บริการ', 200, true),
        'category' => $v->str('category', 'หมวดหมู่', 100),
        'description' => $v->str('description', 'รายละเอียด', 1000),
        'unit' => $v->str('unit', 'หน่วย', 30, true),
        'price' => $v->int('price', 'ราคา', 0, 1_000_000_000),
        'active' => $v->bool('active', true),
        'track_stock' => $v->bool('track_stock'),
        'min_stock_milli' => $v->int('min_stock_milli', 'จุดสั่งซื้อ', 0, 999_999_999, 0),
        'cost' => $v->int('cost', 'ต้นทุน', 0, 1_000_000_000, 0),
        'image_id' => $v->intOrNull('image_id'),
    ];
    $comps = [];
    $seen = [];
    foreach ($v->arr('components') as $c) {
        $cid = (int)($c['component_id'] ?? 0);
        $qm = (int)($c['qty_milli'] ?? 0);
        if ($cid <= 0) { $v->fail('components', 'กรุณาเลือกวัตถุดิบในสูตรให้ครบ'); continue; }
        if ($qm <= 0) $v->fail('components', 'ปริมาณวัตถุดิบในสูตรต้องมากกว่า 0');
        if ($id && $cid === $id) $v->fail('components', 'สินค้าใช้ตัวเองเป็นวัตถุดิบในสูตรไม่ได้');
        if (isset($seen[$cid])) $v->fail('components', 'มีวัตถุดิบซ้ำในสูตร');
        $seen[$cid] = true;
        $comps[] = ['component_id' => $cid, 'qty_milli' => $qm];
    }
    if (count($comps) > 30) $v->fail('components', 'วัตถุดิบในสูตรเกิน 30 รายการ');
    $v->done();
    if ($comps) {
        $rows = all('SELECT id, name, track_stock FROM products WHERE id IN (' . in_list(array_keys($seen)) . ')', array_keys($seen));
        if (count($rows) !== count($seen)) throw new AppError('ไม่พบวัตถุดิบบางรายการในสูตร', 422, ['components' => 'ไม่พบวัตถุดิบ']);
        $untracked = array_column(array_filter($rows, fn($r) => !$r['track_stock']), 'name');
        if ($untracked) throw new AppError('วัตถุดิบในสูตรต้องเปิดติดตามสต็อก: ' . implode(', ', $untracked), 422, ['components' => 'ต้องเป็นสินค้าที่ติดตามสต็อก']);
    }
    if ($d['code'] === '') $d['code'] = product_next_code();
    if (scalar('SELECT 1 FROM products WHERE LOWER(code) = LOWER(?) AND id <> ?', [$d['code'], $id ?? 0]))
        throw new AppError('รหัสสินค้า ' . $d['code'] . ' ถูกใช้แล้ว', 409, ['code' => 'รหัสนี้ถูกใช้แล้ว']);
    if ($d['image_id'] && !scalar('SELECT 1 FROM images WHERE id = ?', [$d['image_id']])) throw new AppError('ไม่พบรูปภาพที่อัปโหลด กรุณาอัปโหลดใหม่', 422);

    return tx(function () use ($id, $d, $comps) {
        $vals = [$d['code'], $d['name'], $d['category'], $d['description'], $d['unit'], $d['price'], (int)$d['active'], (int)$d['track_stock'],
            milli_to_dec($d['min_stock_milli']), $d['cost'], $d['image_id']];
        if ($id) {
            $before = one('SELECT image_id FROM products WHERE id = ? FOR UPDATE', [$id]);
            if (!$before) throw not_found('สินค้า');
            if (!$d['track_stock']) {
                if (get_product($id)['balance_milli'] !== 0) throw new AppError('สินค้านี้ยังมีสต็อกคงเหลือ กรุณาปรับยอดเป็น 0 ก่อนปิดการติดตามสต็อก', 409, ['track_stock' => 'ยังมีสต็อกคงเหลือ']);
                $used = all('SELECT p.name FROM product_components pc JOIN products p ON p.id = pc.product_id WHERE pc.component_id = ? LIMIT 3', [$id]);
                if ($used) throw new AppError('สินค้านี้เป็นวัตถุดิบในสูตรของ ' . implode(', ', array_column($used, 'name')) . ' ต้องติดตามสต็อกไว้', 409, ['track_stock' => 'ใช้ในสูตรอยู่']);
            }
            q('UPDATE products SET code=?, name=?, category=?, description=?, unit=?, price=?, active=?, track_stock=?, min_stock=?, cost=?, image_id=?, updated_at=NOW() WHERE id=?', [...$vals, $id]);
            if ($before['image_id'] && (int)$before['image_id'] !== $d['image_id']) delete_image_if_unused((int)$before['image_id']);
        } else {
            q('INSERT INTO products (code, name, category, description, unit, price, active, track_stock, min_stock, cost, image_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $vals);
            $id = last_id();
        }
        q('DELETE FROM product_components WHERE product_id = ?', [$id]);
        foreach ($comps as $c) q('INSERT INTO product_components (product_id, component_id, qty) VALUES (?,?,?)', [$id, $c['component_id'], milli_to_dec($c['qty_milli'])]);
        return get_product($id);
    });
}

function delete_product(int $id): void
{
    $n = (int)scalar('SELECT (SELECT COUNT(*) FROM document_items WHERE product_id = ?) + (SELECT COUNT(*) FROM stock_lines WHERE product_id = ?)
                       + (SELECT COUNT(*) FROM po_lines WHERE product_id = ?) + (SELECT COUNT(*) FROM product_components WHERE component_id = ?)', [$id, $id, $id, $id]);
    if ($n > 0) throw new AppError('ลบไม่ได้ เพราะสินค้านี้ถูกใช้ในเอกสารหรือมีประวัติสต็อกแล้ว — ให้ปิดการใช้งานแทน', 409);
    $img = scalar('SELECT image_id FROM products WHERE id = ?', [$id]);
    if (!q('DELETE FROM products WHERE id = ?', [$id])->rowCount()) throw not_found('สินค้า');
    if ($img) delete_image_if_unused((int)$img);
}
