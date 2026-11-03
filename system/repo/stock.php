<?php
declare(strict_types=1);

const POSTED_JOIN = "JOIN stock_txns t ON t.id = l.txn_id AND t.status = 'posted'";

/** product_id => balance (milli) */
function stock_balances(array $ids): array
{
    if (!$ids) return [];
    $out = [];
    foreach (all('SELECT l.product_id, SUM(l.qty) AS q FROM stock_lines l ' . POSTED_JOIN . ' WHERE l.product_id IN (' . in_list($ids) . ') GROUP BY l.product_id', $ids) as $r)
        $out[(int)$r['product_id']] = dec_to_milli($r['q']);
    return $out;
}

/** product_id => weighted average receive cost (satang), falling back to the product's cost. */
function avg_costs(array $ids): array
{
    if (!$ids) return [];
    $out = [];
    foreach (all('SELECT id, cost FROM products WHERE id IN (' . in_list($ids) . ')', $ids) as $p) $out[(int)$p['id']] = (int)$p['cost'];
    foreach (all("SELECT l.product_id, SUM(l.qty * l.unit_cost) AS v, SUM(l.qty) AS q FROM stock_lines l " . POSTED_JOIN . "
                  WHERE t.kind = 'receive' AND l.product_id IN (" . in_list($ids) . ') GROUP BY l.product_id', $ids) as $r) {
        $q = dec_to_milli($r['q']);
        if ($q > 0) $out[(int)$r['product_id']] = div_round_half_up(dec_to_milli($r['v']), $q); // (Σ qty×cost ×1000) / (Σ qty ×1000)
    }
    return $out;
}

function list_stock(string $q = '', string $level = ''): array
{
    $like = '%' . $q . '%';
    $rows = all('SELECT x.*, (SELECT MAX(t.txn_date) FROM stock_lines l ' . POSTED_JOIN . ' WHERE l.product_id = x.id) AS last_move
                 FROM (' . product_select_sql() . ') x WHERE x.track_stock = 1 AND (? = "" OR x.name LIKE ? OR x.code LIKE ? OR x.category LIKE ?)
                 ORDER BY x.category, x.name', [$q, $like, $like, $like]);
    $costs = avg_costs(array_map(fn($r) => (int)$r['id'], $rows));
    $items = [];
    foreach ($rows as $r) {
        $r['avg_cost'] = $costs[(int)$r['id']] ?? (int)$r['cost'];
        $r['level'] = stock_level((int)$r['balance_milli'], (int)$r['min_stock_milli']);
        $r['value'] = div_round_half_up(max((int)$r['balance_milli'], 0) * $r['avg_cost'], 1000);
        $items[] = $r;
    }
    $filtered = array_values(array_filter($items, fn($i) => $level === '' || ($level === 'alert' ? $i['level'] !== 'ok' : $i['level'] === $level)));
    return ['rows' => $filtered, 'total_value' => array_sum(array_column($items, 'value')), 'count' => count($items),
        'low' => count(array_filter($items, fn($i) => $i['level'] === 'low')), 'out' => count(array_filter($items, fn($i) => $i['level'] === 'out'))];
}

function stock_card(int $productId): array
{
    $p = get_product($productId);
    $p['avg_cost'] = avg_costs([$productId])[$productId] ?? (int)$p['cost'];
    $p['level'] = stock_level((int)$p['balance_milli'], (int)$p['min_stock_milli']);
    $moves = all('SELECT t.id AS txn_id, t.txn_no, t.kind, t.txn_date, t.reference, t.note AS txn_note, t.vendor_name, l.qty, l.unit_cost, l.note,
                    po.po_no, po.id AS po_id, d.doc_no, d.id AS document_id
                  FROM stock_lines l ' . POSTED_JOIN . ' LEFT JOIN purchase_orders po ON po.id = t.po_id LEFT JOIN documents d ON d.id = t.document_id
                  WHERE l.product_id = ? ORDER BY t.txn_date, t.id, l.id', [$productId]);
    $bal = 0;
    foreach ($moves as &$m) { $m['qty_milli'] = dec_to_milli($m['qty']); $bal += $m['qty_milli']; $m['balance_milli'] = $bal; }
    return ['product' => $p, 'moves' => array_reverse($moves)];
}

function list_txns(array $f): array
{
    $like = '%' . ($f['q'] ?? '') . '%';
    $q = $f['q'] ?? '';
    return all("SELECT t.*, po.po_no, d.doc_no, d.doc_type,
          (SELECT COUNT(*) FROM stock_txn_images si WHERE si.txn_id = t.id) AS image_count,
          (SELECT GROUP_CONCAT(p.name ORDER BY l.id SEPARATOR ', ') FROM stock_lines l JOIN products p ON p.id = l.product_id WHERE l.txn_id = t.id) AS items,
          (SELECT CAST(COALESCE(ROUND(SUM(ABS(l.qty) * l.unit_cost)), 0) AS SIGNED) FROM stock_lines l WHERE l.txn_id = t.id) AS value
        FROM stock_txns t LEFT JOIN purchase_orders po ON po.id = t.po_id LEFT JOIN documents d ON d.id = t.document_id
        WHERE (? = '' OR t.kind = ?)
          AND (? = '' OR t.txn_no LIKE ? OR t.vendor_name LIKE ? OR t.reference LIKE ? OR po.po_no LIKE ? OR d.doc_no LIKE ?
               OR EXISTS (SELECT 1 FROM stock_lines l JOIN products p ON p.id = l.product_id WHERE l.txn_id = t.id AND p.name LIKE ?))
          AND (? = '' OR t.txn_date >= ?) AND (? = '' OR t.txn_date <= ?)
        ORDER BY t.txn_date DESC, t.id DESC LIMIT 500",
        [$f['kind'] ?? '', $f['kind'] ?? '', $q, $like, $like, $like, $like, $like, $like, $f['from'] ?? '', $f['from'] ?? '', $f['to'] ?? '', $f['to'] ?? '']);
}

function get_txn(int $id): array
{
    $t = one('SELECT t.*, po.po_no, d.doc_no, d.doc_type FROM stock_txns t LEFT JOIN purchase_orders po ON po.id = t.po_id LEFT JOIN documents d ON d.id = t.document_id WHERE t.id = ?', [$id]);
    if (!$t) throw not_found('รายการสต็อก');
    $t['lines'] = array_map(fn($l) => $l + ['qty_milli' => dec_to_milli($l['qty'])], all('SELECT l.id, l.product_id, l.po_line_id, l.qty, l.unit_cost, l.note, p.code, p.name, p.unit, p.image_id
        FROM stock_lines l JOIN products p ON p.id = l.product_id WHERE l.txn_id = ? ORDER BY l.id', [$id]));
    $t['images'] = all('SELECT image_id, caption FROM stock_txn_images WHERE txn_id = ? ORDER BY position, image_id', [$id]);
    return $t;
}

function create_txn(array $in, int $userId): array
{
    $v = new V($in);
    $kind = $v->enum('kind', ['receive', 'issue', 'adjust'], 'ประเภทรายการไม่ถูกต้อง');
    $h = ['txn_date' => $v->date('txn_date', 'วันที่'), 'vendor_id' => $v->intOrNull('vendor_id'), 'vendor_name' => $v->str('vendor_name', 'ผู้จำหน่าย', 200),
        'po_id' => $v->intOrNull('po_id'), 'document_id' => $v->intOrNull('document_id'), 'reference' => $v->str('reference', 'เลขอ้างอิง', 100), 'note' => $v->str('note', 'หมายเหตุ', 1000)];
    $lines = [];
    foreach ($v->arr('lines') as $i => $l) {
        $lv = new V(is_array($l) ? $l : []);
        $row = ['product_id' => $lv->intOrNull('product_id'), 'po_line_id' => $lv->intOrNull('po_line_id'), 'qty_milli' => $lv->int('qty_milli', 'จำนวน', 0, 999_999_999),
            'unit_cost' => $lv->int('unit_cost', 'ต้นทุนต่อหน่วย', 0, 1_000_000_000, 0), 'note' => $lv->str('note', 'หมายเหตุ', 200)];
        if (!$row['product_id']) $lv->fail('product_id', 'กรุณาเลือกสินค้า');
        foreach ($lv->errors as $k => $m) $v->fail("lines.$i.$k", $m);
        $lines[] = $row;
    }
    if (!$lines) $v->fail('lines', 'กรุณาเพิ่มสินค้าอย่างน้อย 1 รายการ');
    if (count($lines) > 200) $v->fail('lines', 'รายการเกิน 200 รายการ');
    $images = array_slice($v->arr('images'), 0, 100);
    if (count($images) > MAX_TXN_IMAGES) $v->fail('images', 'แนบรูปได้ไม่เกิน ' . MAX_TXN_IMAGES . ' รูป');
    $v->done();

    return tx(function () use ($kind, $h, $lines, $images, $userId) {
        $ids = array_values(array_unique(array_column($lines, 'product_id')));
        sort($ids);
        // lock the products so concurrent movements cannot both pass the balance check
        $prods = [];
        foreach (all('SELECT id, name, unit, track_stock FROM products WHERE id IN (' . in_list($ids) . ') ORDER BY id FOR UPDATE', $ids) as $p) $prods[(int)$p['id']] = $p;
        foreach ($ids as $id) if (!isset($prods[$id])) throw new AppError('ไม่พบสินค้าที่เลือก กรุณาเลือกใหม่', 422);
        $bal = stock_balances($ids);
        $balance = fn(int $id) => $bal[$id] ?? 0;
        $vendorId = $h['vendor_id'];
        $vendorName = $h['vendor_name'];
        $out = [];
        if ($kind === 'receive') {
            foreach ($lines as $i => $l) if ($l['qty_milli'] <= 0) throw new AppError('รายการที่ ' . ($i + 1) . ': จำนวนรับเข้าต้องมากกว่า 0', 422, ["lines.$i.qty_milli" => 'ต้องมากกว่า 0']);
            if ($h['po_id']) {
                $po = one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$h['po_id']]);
                if (!$po) throw new AppError('ไม่พบใบสั่งซื้อ', 422);
                if ($po['status'] !== 'ordered') throw new AppError("ใบสั่งซื้อ {$po['po_no']} อยู่ในสถานะที่รับของไม่ได้ (ต้องเป็น \"สั่งซื้อแล้ว\")", 422);
                $vendorId ??= $po['vendor_id'] !== null ? (int)$po['vendor_id'] : null;
                $vendorName = $vendorName ?: $po['vendor_name'];
                $pl = [];
                foreach (all('SELECT pl.id, pl.product_id, pl.qty, (SELECT COALESCE(SUM(l.qty), 0) FROM stock_lines l ' . POSTED_JOIN . ' WHERE l.po_line_id = pl.id) AS received
                              FROM po_lines pl WHERE pl.po_id = ?', [$po['id']]) as $r) $pl[(int)$r['id']] = $r;
                $adding = [];
                foreach ($lines as $l) {
                    if (!$l['po_line_id']) continue;
                    $r = $pl[$l['po_line_id']] ?? null;
                    if (!$r || (int)$r['product_id'] !== $l['product_id']) throw new AppError('รายการรับของไม่ตรงกับใบสั่งซื้อ กรุณาเปิดหน้ารับของใหม่', 422);
                    $adding[$l['po_line_id']] = ($adding[$l['po_line_id']] ?? 0) + $l['qty_milli'];
                }
                foreach ($adding as $lineId => $qm) {
                    $r = $pl[$lineId];
                    $ordered = dec_to_milli($r['qty']);
                    $received = dec_to_milli($r['received']);
                    $p = $prods[(int)$r['product_id']];
                    if ($received + $qm > $ordered) throw new AppError("{$p['name']}: รับเกินจำนวนที่สั่ง (สั่ง " . qty($ordered) . ' รับแล้ว ' . qty($received) . ' ครั้งนี้ ' . qty($qm) . " {$p['unit']})", 422);
                }
            } else foreach ($lines as $l) if ($l['po_line_id']) throw new AppError('รายการอ้างอิงใบสั่งซื้อแต่ไม่ได้ระบุใบสั่งซื้อ', 422);
            foreach ($lines as $l) $out[] = [$l['product_id'], $l['po_line_id'], $l['qty_milli'], $l['unit_cost'], $l['note']];
        } elseif ($kind === 'issue') {
            $need = [];
            foreach ($lines as $i => $l) {
                if ($l['qty_milli'] <= 0) throw new AppError('รายการที่ ' . ($i + 1) . ': จำนวนจ่ายออกต้องมากกว่า 0', 422, ["lines.$i.qty_milli" => 'ต้องมากกว่า 0']);
                if (!(int)$prods[$l['product_id']]['track_stock']) throw new AppError($prods[$l['product_id']]['name'] . ' ไม่ได้เปิดติดตามสต็อก', 422);
                $need[$l['product_id']] = ($need[$l['product_id']] ?? 0) + $l['qty_milli'];
            }
            foreach ($need as $id => $qm) if ($balance($id) - $qm < 0) {
                $p = $prods[$id];
                throw new AppError("สต็อก {$p['name']} ไม่พอ (คงเหลือ " . qty($balance($id)) . " {$p['unit']} แต่ต้องการจ่าย " . qty($qm) . " {$p['unit']})", 422);
            }
            $costs = avg_costs($ids);
            foreach ($lines as $l) $out[] = [$l['product_id'], null, -$l['qty_milli'], $costs[$l['product_id']] ?? 0, $l['note']];
        } else {
            $seen = [];
            foreach ($lines as $l) {
                if (isset($seen[$l['product_id']])) throw new AppError($prods[$l['product_id']]['name'] . ' ถูกใส่ซ้ำในการตรวจนับ', 422);
                $seen[$l['product_id']] = true;
                $delta = $l['qty_milli'] - $balance($l['product_id']); // adjust: qty is the counted quantity
                if ($delta !== 0) $out[] = [$l['product_id'], null, $delta, 0, $l['note']];
            }
            if (!$out) throw new AppError('ยอดที่ตรวจนับตรงกับยอดในระบบทุกรายการ ไม่มีอะไรต้องปรับ', 422);
        }
        if ($h['document_id'] && !scalar('SELECT 1 FROM documents WHERE id = ?', [$h['document_id']])) throw new AppError('ไม่พบเอกสารงานขายที่อ้างอิง', 422);
        $no = next_running_no(STOCK_PREFIX[$kind], $h['txn_date'], 'stock_txns', 'txn_no');
        q('INSERT INTO stock_txns (txn_no, kind, txn_date, vendor_id, vendor_name, po_id, document_id, reference, note, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)', [
            $no, $kind, $h['txn_date'], $kind === 'receive' ? $vendorId : null, $kind === 'receive' ? $vendorName : '', $kind === 'receive' ? $h['po_id'] : null,
            $kind === 'issue' ? $h['document_id'] : null, $h['reference'], $h['note'], $userId]);
        $id = last_id();
        foreach ($out as [$pid, $plid, $qm, $cost, $note])
            q('INSERT INTO stock_lines (txn_id, product_id, po_line_id, qty, unit_cost, note) VALUES (?,?,?,?,?,?)', [$id, $pid, $plid, milli_to_dec($qm), $cost, $note]);
        assert_images_exist(array_map(fn($i) => (int)($i['image_id'] ?? 0), $images));
        foreach ($images as $pos => $img)
            q('INSERT IGNORE INTO stock_txn_images (txn_id, image_id, caption, position) VALUES (?,?,?,?)', [$id, (int)$img['image_id'], mb_substr(trim((string)($img['caption'] ?? '')), 0, 200), $pos]);
        if ($kind !== 'issue') q('UPDATE products SET track_stock = 1, updated_at = NOW() WHERE id IN (' . in_list($ids) . ') AND track_stock = 0', $ids);
        if ($kind === 'receive') foreach ($out as [$pid, , , $cost]) if ($cost > 0) q('UPDATE products SET cost = ? WHERE id = ?', [$cost, $pid]);
        return ['id' => $id, 'txn_no' => $no];
    });
}

function void_txn(int $id): void
{
    tx(function () use ($id) {
        $t = one('SELECT * FROM stock_txns WHERE id = ? FOR UPDATE', [$id]);
        if (!$t) throw not_found('รายการสต็อก');
        if ($t['status'] === 'void') throw new AppError('รายการนี้ถูกยกเลิกไปแล้ว', 409);
        if ((int)$t['auto']) throw new AppError('รายการนี้ตัดสต็อกอัตโนมัติจากเอกสารขาย — ให้แก้ไขหรือยกเลิกที่เอกสารขายแทน', 409);
        $lines = all('SELECT product_id, qty FROM stock_lines WHERE txn_id = ?', [$id]);
        $ids = array_values(array_unique(array_map(fn($l) => (int)$l['product_id'], $lines)));
        sort($ids);
        $prods = all('SELECT id, name, unit FROM products WHERE id IN (' . in_list($ids) . ') ORDER BY id FOR UPDATE', $ids);
        $bal = stock_balances($ids);
        $delta = [];
        foreach ($lines as $l) $delta[(int)$l['product_id']] = ($delta[(int)$l['product_id']] ?? 0) + dec_to_milli($l['qty']);
        foreach ($prods as $p) {
            $after = ($bal[(int)$p['id']] ?? 0) - ($delta[(int)$p['id']] ?? 0);
            if ($after < 0) throw new AppError("ยกเลิกไม่ได้ เพราะจะทำให้สต็อก {$p['name']} ติดลบ (" . qty($after) . " {$p['unit']}) — ต้องยกเลิกรายการจ่ายออกที่เกี่ยวข้องก่อน", 409);
        }
        q("UPDATE stock_txns SET status = 'void', voided_at = NOW() WHERE id = ?", [$id]);
    });
}

function add_txn_image(int $txnId, array $in): void
{
    tx(function () use ($txnId, $in) {
        if (!scalar('SELECT 1 FROM stock_txns WHERE id = ? FOR UPDATE', [$txnId])) throw not_found('รายการสต็อก');
        $imageId = (int)($in['image_id'] ?? 0);
        assert_images_exist([$imageId]);
        $n = one('SELECT COUNT(*) AS n, COALESCE(MAX(position), -1) AS p FROM stock_txn_images WHERE txn_id = ?', [$txnId]);
        if ((int)$n['n'] >= MAX_TXN_IMAGES) throw new AppError('แนบรูปได้ไม่เกิน ' . MAX_TXN_IMAGES . ' รูปต่อรายการ', 422);
        q('INSERT IGNORE INTO stock_txn_images (txn_id, image_id, caption, position) VALUES (?,?,?,?)', [$txnId, $imageId, mb_substr(trim((string)($in['caption'] ?? '')), 0, 200), (int)$n['p'] + 1]);
    });
}

function remove_txn_image(int $txnId, int $imageId): void
{
    if (!q('DELETE FROM stock_txn_images WHERE txn_id = ? AND image_id = ?', [$txnId, $imageId])->rowCount()) throw not_found('รูปภาพ');
    delete_image_if_unused($imageId);
}

// ---------- sales ↔ stock ----------

/** Materials a sale consumes: the product itself when it is a stock item, plus its recipe. */
function sale_requirements(array $items): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($i) => $i['product_id'] !== null ? (int)$i['product_id'] : null, $items))));
    if (!$ids) return [];
    $tracked = array_map('intval', array_column(all('SELECT id FROM products WHERE track_stock = 1 AND id IN (' . in_list($ids) . ')', $ids), 'id'));
    $comps = all('SELECT pc.product_id, pc.component_id, pc.qty FROM product_components pc JOIN products cp ON cp.id = pc.component_id
                  WHERE cp.track_stock = 1 AND pc.product_id IN (' . in_list($ids) . ')', $ids);
    $out = [];
    foreach ($items as $it) {
        if ($it['product_id'] === null) continue;
        $pid = (int)$it['product_id'];
        $qm = dec_to_milli($it['qty']);
        if (in_array($pid, $tracked, true)) $out[] = ['product_id' => $pid, 'doc_item_id' => (int)$it['id'], 'qty' => $qm];
        foreach ($comps as $c) {
            if ((int)$c['product_id'] !== $pid) continue;
            $need = div_round_half_up($qm * dec_to_milli($c['qty']), 1000);
            if ($need > 0) $out[] = ['product_id' => (int)$c['component_id'], 'doc_item_id' => (int)$it['id'], 'qty' => $need];
        }
    }
    return $out;
}

/**
 * Keep the automatic stock issue of a sales document in step with it. Runs inside the
 * document's transaction, so a shortage (in "block" mode) rolls back the save.
 */
function sync_sale_stock(int $docId): void
{
    $doc = one('SELECT id, doc_type, doc_no, status, is_sale_root, issue_date FROM documents WHERE id = ?', [$docId]);
    if (!$doc) return;
    $mode = settings()['sale_stock_mode'];
    $existing = all("SELECT id, txn_date FROM stock_txns WHERE document_id = ? AND auto = 1 AND status = 'posted' FOR UPDATE", [$docId]);
    $active = (int)$doc['is_sale_root'] && !in_array($doc['status'], ['draft', 'void', 'rejected'], true) && $mode !== 'off';
    $items = $active ? all('SELECT id, product_id, qty FROM document_items WHERE document_id = ? ORDER BY position', [$docId]) : [];
    $need = $active ? sale_requirements($items) : [];

    if (count($existing) === 1 && $need) { // unchanged since the last sync → keep the existing movement
        $old = all('SELECT product_id, doc_item_id, qty FROM stock_lines WHERE txn_id = ?', [$existing[0]['id']]);
        $key = function (array $rows): string { $m = []; foreach ($rows as [$p, $q]) $m[$p] = ($m[$p] ?? 0) + $q; ksort($m); return json_encode($m); };
        $itemIds = array_map('intval', array_column($items, 'id'));
        $sameItems = !array_filter($old, fn($o) => $o['doc_item_id'] === null || !in_array((int)$o['doc_item_id'], $itemIds, true));
        if ($sameItems && $existing[0]['txn_date'] === $doc['issue_date']
            && $key(array_map(fn($o) => [(int)$o['product_id'], -dec_to_milli($o['qty'])], $old)) === $key(array_map(fn($n) => [$n['product_id'], $n['qty']], $need))) return;
    }
    if ($existing) q("UPDATE stock_txns SET status = 'void', voided_at = NOW() WHERE id IN (" . in_list(array_column($existing, 'id')) . ')', array_column($existing, 'id'));
    if (!$need) return;

    $ids = array_values(array_unique(array_column($need, 'product_id')));
    sort($ids);
    $prods = all('SELECT id, name, unit FROM products WHERE id IN (' . in_list($ids) . ') ORDER BY id FOR UPDATE', $ids);
    if ($mode === 'block') {
        $bal = stock_balances($ids);
        $total = [];
        foreach ($need as $n) $total[$n['product_id']] = ($total[$n['product_id']] ?? 0) + $n['qty'];
        $short = [];
        foreach ($prods as $p) {
            $id = (int)$p['id'];
            if (($bal[$id] ?? 0) < $total[$id]) $short[] = "{$p['name']} (มี " . qty(max($bal[$id] ?? 0, 0)) . ' ต้องใช้ ' . qty($total[$id]) . " {$p['unit']})";
        }
        if ($short) throw new AppError('สต็อกไม่พอสำหรับเอกสารนี้: ' . implode(', ', $short) . ' — รับของเข้าก่อน บันทึกเป็นฉบับร่างไว้ก่อน หรือเปลี่ยนการตั้งค่า "การตัดสต็อกเมื่อขาย"', 422);
    }
    $costs = avg_costs($ids);
    $no = next_running_no(STOCK_PREFIX['issue'], $doc['issue_date'], 'stock_txns', 'txn_no');
    q("INSERT INTO stock_txns (txn_no, kind, txn_date, document_id, reference, note, auto) VALUES (?, 'issue', ?, ?, ?, ?, 1)",
        [$no, $doc['issue_date'], $docId, $doc['doc_no'], 'ตัดสต็อกอัตโนมัติจาก' . DOC_META[$doc['doc_type']]['label'] . ' ' . $doc['doc_no']]);
    $txnId = last_id();
    foreach ($need as $n)
        q('INSERT INTO stock_lines (txn_id, product_id, doc_item_id, qty, unit_cost) VALUES (?,?,?,?,?)', [$txnId, $n['product_id'], $n['doc_item_id'], milli_to_dec(-$n['qty']), $costs[$n['product_id']] ?? 0]);
}

/** Stock issued against a sales document and its material cost. */
function document_stock(int $docId): array
{
    $rows = all("SELECT t.id, t.txn_no, t.auto, p.id AS product_id, p.name, p.unit, l.qty, l.unit_cost
                 FROM stock_txns t JOIN stock_lines l ON l.txn_id = t.id JOIN products p ON p.id = l.product_id
                 WHERE t.document_id = ? AND t.kind = 'issue' AND t.status = 'posted' ORDER BY t.id, l.id", [$docId]);
    foreach ($rows as &$r) { $r['qty_milli'] = -dec_to_milli($r['qty']); $r['cost'] = div_round_half_up($r['qty_milli'] * (int)$r['unit_cost'], 1000); }
    return ['lines' => $rows, 'cost' => array_sum(array_column($rows, 'cost'))];
}

function low_stock(int $limit = 6): array
{
    $r = list_stock('', 'alert');
    return ['count' => count($r['rows']), 'rows' => array_slice($r['rows'], 0, $limit)];
}
