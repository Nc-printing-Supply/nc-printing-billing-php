<?php
declare(strict_types=1);

/** Received quantity per PO line (milli) from posted receipts. */
function po_received_sql(string $lineAlias = 'pl'): string
{
    return "(SELECT COALESCE(SUM(l.qty), 0) FROM stock_lines l JOIN stock_txns t ON t.id = l.txn_id AND t.status = 'posted' WHERE l.po_line_id = $lineAlias.id)";
}

/** receive_state: none | partial | full (over lines linked to products). */
function po_select_sql(): string
{
    $rec = po_received_sql();
    return "SELECT po.*, CASE WHEN r.stock_lines = 0 OR r.any_received = 0 THEN 'none' WHEN r.full_lines = r.stock_lines THEN 'full' ELSE 'partial' END AS receive_state
      FROM purchase_orders po
      LEFT JOIN (SELECT pl.po_id, SUM(pl.product_id IS NOT NULL) AS stock_lines, SUM(pl.product_id IS NOT NULL AND $rec >= pl.qty) AS full_lines,
                        MAX($rec > 0) AS any_received FROM po_lines pl GROUP BY pl.po_id) r ON r.po_id = po.id";
}

function list_pos(array $f): array
{
    $where = [];
    $args = [];
    if (($f['q'] ?? '') !== '') { $where[] = '(x.po_no LIKE ? OR x.vendor_name LIKE ? OR x.reference LIKE ?)'; array_push($args, ...array_fill(0, 3, '%' . $f['q'] . '%')); }
    if (!empty($f['from'])) { $where[] = 'x.order_date >= ?'; $args[] = $f['from']; }
    if (!empty($f['to'])) { $where[] = 'x.order_date <= ?'; $args[] = $f['to']; }
    $st = $f['status'] ?? '';
    if ($st === 'pending') $where[] = "x.status = 'ordered' AND x.receive_state <> 'full'";
    elseif (in_array($st, ['none', 'partial', 'full'], true)) { $where[] = "x.status = 'ordered' AND x.receive_state = ?"; $args[] = $st; }
    elseif (in_array($st, ['draft', 'ordered', 'closed', 'cancelled'], true)) { $where[] = 'x.status = ?'; $args[] = $st; }
    return all('SELECT x.* FROM (' . po_select_sql() . ') x ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY x.order_date DESC, x.id DESC LIMIT 500', $args);
}

function get_po(int $id): array
{
    $po = one('SELECT x.* FROM (' . po_select_sql() . ') x WHERE x.id = ?', [$id]);
    if (!$po) throw not_found('ใบสั่งซื้อ');
    $po['items'] = array_map(fn($l) => $l + ['qty_milli' => dec_to_milli($l['qty']), 'received_milli' => dec_to_milli($l['received'])],
        all('SELECT pl.*, ' . po_received_sql() . ' AS received, p.track_stock FROM po_lines pl LEFT JOIN products p ON p.id = pl.product_id WHERE pl.po_id = ? ORDER BY pl.position', [$id]));
    $po['receipts'] = all('SELECT id, txn_no, txn_date, status, reference FROM stock_txns WHERE po_id = ? ORDER BY txn_date, id', [$id]);
    return $po;
}

function validate_po(array $in): array
{
    $v = new V($in);
    $d = [
        'status' => $v->enum('status', ['draft', 'ordered'], 'สถานะไม่ถูกต้อง', 'ordered'),
        'vendor_id' => $v->intOrNull('vendor_id'), 'vendor_name' => $v->str('vendor_name', 'ชื่อผู้จำหน่าย', 200),
        'vendor_tax_id' => $v->taxId('vendor_tax_id'), 'vendor_branch' => $v->str('vendor_branch', 'สาขา', 50), 'vendor_address' => $v->str('vendor_address', 'ที่อยู่', 500),
        'vendor_contact' => $v->str('vendor_contact', 'ผู้ติดต่อ', 100), 'vendor_phone' => $v->str('vendor_phone', 'เบอร์โทร', 50),
        'order_date' => $v->date('order_date', 'วันที่สั่งซื้อ'), 'expected_date' => $v->date('expected_date', 'วันที่ต้องการรับของ', false),
        'reference' => $v->str('reference', 'เลขอ้างอิง', 100), 'vat_mode' => $v->enum('vat_mode', ['none', 'exclusive', 'inclusive'], 'รูปแบบภาษีไม่ถูกต้อง'),
        'vat_rate_bp' => $v->int('vat_rate_bp', 'อัตราภาษี', 0, 10000), 'discount' => $v->int('discount', 'ส่วนลดท้ายบิล', 0, 1_000_000_000_00),
        'notes' => $v->str('notes', 'หมายเหตุ', 2000), 'items' => [], 'deposit' => 0,
    ];
    if ($d['vendor_name'] === '') $v->fail('vendor_name', 'กรุณาเลือกหรือกรอกชื่อผู้จำหน่าย');
    if ($d['expected_date'] && $d['order_date'] && $d['expected_date'] < $d['order_date']) $v->fail('expected_date', 'วันที่รับของต้องไม่ก่อนวันที่สั่งซื้อ');
    $items = $v->arr('items');
    if (!$items) $v->fail('items', 'กรุณาเพิ่มรายการสินค้าอย่างน้อย 1 รายการ');
    foreach ($items as $i => $it) {
        $iv = new V(is_array($it) ? $it : []);
        $row = ['product_id' => $iv->intOrNull('product_id'), 'description' => $iv->str('description', 'รายการ', 1000, true), 'qty_milli' => $iv->int('qty_milli', 'จำนวน', 1, 999_999_999),
            'unit' => $iv->str('unit', 'หน่วย', 30), 'unit_price' => $iv->int('unit_price', 'ราคาต่อหน่วย', 0, 1_000_000_000), 'discount' => $iv->int('discount', 'ส่วนลด', 0, 1_000_000_000_00, 0)];
        foreach ($iv->errors as $k => $m) $v->fail("items.$i.$k", $m);
        $d['items'][] = $row;
    }
    $v->done();
    return $d;
}

function save_po(?int $id, array $in, int $userId): array
{
    $d = validate_po($in);
    $t = doc_totals($d);
    return tx(function () use ($id, $d, $t, $userId) {
        $head = [$d['vendor_id'], $d['vendor_name'], $d['vendor_tax_id'], $d['vendor_branch'], $d['vendor_address'], $d['vendor_contact'], $d['vendor_phone'], $d['order_date'],
            $d['expected_date'], $d['reference'], $d['vat_mode'], $d['vat_mode'] === 'none' ? 0 : $d['vat_rate_bp'], $t['subtotal'], $t['discount'], $t['vat_base'], $t['vat'], $t['total'], $d['notes'], $d['status']];
        if ($id) {
            $cur = one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$id]);
            if (!$cur) throw not_found('ใบสั่งซื้อ');
            if (!in_array($cur['status'], ['draft', 'ordered'], true)) throw new AppError('ใบสั่งซื้อที่ปิดหรือยกเลิกแล้วแก้ไขไม่ได้', 409);
            if (scalar("SELECT 1 FROM stock_txns WHERE po_id = ? AND status = 'posted' LIMIT 1", [$id])) throw new AppError("ใบสั่งซื้อนี้รับของแล้ว แก้ไขไม่ได้ — ใช้ 'ปิดใบสั่งซื้อ' แล้วออกใบใหม่แทน", 409);
            q('UPDATE purchase_orders SET vendor_id=?, vendor_name=?, vendor_tax_id=?, vendor_branch=?, vendor_address=?, vendor_contact=?, vendor_phone=?, order_date=?,
                 expected_date=?, reference=?, vat_mode=?, vat_rate_bp=?, subtotal=?, discount=?, vat_base=?, vat=?, total=?, notes=?, status=?, updated_at=NOW() WHERE id=?', [...$head, $id]);
            $no = $cur['po_no'];
        } else {
            $no = next_running_no('PO', $d['order_date'], 'purchase_orders', 'po_no');
            q('INSERT INTO purchase_orders (vendor_id, vendor_name, vendor_tax_id, vendor_branch, vendor_address, vendor_contact, vendor_phone, order_date, expected_date,
                 reference, vat_mode, vat_rate_bp, subtotal, discount, vat_base, vat, total, notes, status, po_no, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$head, $no, $userId]);
            $id = last_id();
        }
        q('DELETE FROM po_lines WHERE po_id = ?', [$id]);
        foreach ($d['items'] as $i => $it)
            q('INSERT INTO po_lines (po_id, position, product_id, description, qty, unit, unit_price, discount, amount) VALUES (?,?,?,?,?,?,?,?,?)',
                [$id, $i + 1, $it['product_id'], $it['description'], milli_to_dec($it['qty_milli']), $it['unit'], $it['unit_price'], $it['discount'], $t['line_amounts'][$i]]);
        return ['id' => $id, 'po_no' => $no];
    });
}

function set_po_status(int $id, string $status): void
{
    $po = get_po($id);
    $received = (bool)array_filter($po['receipts'], fn($r) => $r['status'] === 'posted');
    if ($status === $po['status']) return;
    if ($po['status'] === 'cancelled') throw new AppError('ใบสั่งซื้อนี้ถูกยกเลิกแล้ว', 409);
    if ($status === 'cancelled' && $received) throw new AppError("ใบสั่งซื้อนี้รับของแล้ว ยกเลิกไม่ได้ — ใช้ 'ปิดใบสั่งซื้อ' แทน", 409);
    if ($status === 'draft' && $received) throw new AppError('ใบสั่งซื้อที่รับของแล้วเปลี่ยนเป็นฉบับร่างไม่ได้', 409);
    if ($status === 'closed' && $po['status'] === 'draft') throw new AppError('ฉบับร่างปิดไม่ได้ ให้ลบหรือยกเลิกแทน', 409);
    q('UPDATE purchase_orders SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
}

function delete_po(int $id): void
{
    if (get_po($id)['status'] !== 'draft') throw new AppError("ลบได้เฉพาะฉบับร่าง ใบที่สั่งซื้อแล้วให้ใช้ 'ยกเลิก'", 409);
    q('DELETE FROM purchase_orders WHERE id = ?', [$id]);
}
