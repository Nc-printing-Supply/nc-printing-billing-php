<?php
declare(strict_types=1);

/**
 * Documents with paid amount, credit/debit-note adjustment (adj), net amount due and
 * payment status. A note issued against a tax invoice copied from an invoice counts
 * against that invoice (the sale root).
 */
function doc_select_sql(): string
{
    return "SELECT d.*, CAST(COALESCE(p.paid, 0) AS SIGNED) AS paid, CAST(COALESCE(a.adj, 0) AS SIGNED) AS adj,
        CAST(d.total + COALESCE(a.adj, 0) - d.deposit AS SIGNED) AS net_due,
        CASE
          WHEN d.status IN ('void','draft','rejected') THEN NULL
          WHEN d.doc_type = 'QT' THEN CASE WHEN COALESCE(p.paid, 0) = 0 THEN NULL WHEN p.paid >= d.total THEN 'paid' ELSE 'partial' END
          WHEN d.is_sale_root = 0 THEN NULL
          WHEN COALESCE(p.paid, 0) >= d.total + COALESCE(a.adj, 0) - d.deposit THEN 'paid'
          WHEN d.due_date IS NOT NULL AND d.due_date < CURDATE() THEN 'overdue'
          WHEN COALESCE(p.paid, 0) > 0 THEN 'partial'
          ELSE 'unpaid'
        END AS pay_status
      FROM documents d
      LEFT JOIN (SELECT document_id, SUM(amount) AS paid FROM payments GROUP BY document_id) p ON p.document_id = d.id
      LEFT JOIN (
        SELECT CASE WHEN s.doc_type = 'TX' AND s.is_sale_root = 0 AND s.source_id IS NOT NULL THEN s.source_id ELSE s.id END AS root_id,
               SUM(CASE WHEN n.doc_type = 'DN' THEN n.total ELSE -n.total END) AS adj
        FROM documents n JOIN documents s ON s.id = n.source_id
        WHERE n.doc_type IN ('CN','DN') AND n.status NOT IN ('draft','void')
        GROUP BY root_id
      ) a ON a.root_id = d.id";
}

function list_documents(array $f): array
{
    $where = [];
    $args = [];
    if (!empty($f['type'])) { $where[] = 'x.doc_type = ?'; $args[] = $f['type']; }
    if (($f['q'] ?? '') !== '') { $where[] = '(x.doc_no LIKE ? OR x.cust_name LIKE ? OR x.reference LIKE ?)'; array_push($args, ...array_fill(0, 3, '%' . $f['q'] . '%')); }
    if (!empty($f['customer_id'])) { $where[] = 'x.customer_id = ?'; $args[] = (int)$f['customer_id']; }
    if (!empty($f['from'])) { $where[] = 'x.issue_date >= ?'; $args[] = $f['from']; }
    if (!empty($f['to'])) { $where[] = 'x.issue_date <= ?'; $args[] = $f['to']; }
    $st = $f['status'] ?? '';
    if (in_array($st, ['draft', 'issued', 'accepted', 'rejected', 'void'], true)) { $where[] = 'x.status = ?'; $args[] = $st; }
    elseif ($st === 'outstanding') $where[] = "x.pay_status IN ('unpaid','partial','overdue')";
    elseif (in_array($st, ['unpaid', 'partial', 'paid', 'overdue'], true)) { $where[] = 'x.pay_status = ?'; $args[] = $st; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $pageSize = min(max((int)($f['page_size'] ?? 20), 1), 100);
    $page = max((int)($f['page'] ?? 1), 1);
    $base = 'FROM (' . doc_select_sql() . ") x $w";
    $rows = all("SELECT x.* $base ORDER BY x.issue_date DESC, x.id DESC LIMIT $pageSize OFFSET " . (($page - 1) * $pageSize), $args);
    $agg = one("SELECT COUNT(*) AS count, CAST(COALESCE(SUM(CASE WHEN x.status <> 'void' THEN x.total END), 0) AS SIGNED) AS total,
        CAST(COALESCE(SUM(CASE WHEN x.pay_status IN ('unpaid','partial','overdue') THEN GREATEST(x.net_due - x.paid, 0) END), 0) AS SIGNED) AS outstanding $base", $args);
    return ['rows' => $rows, 'count' => (int)$agg['count'], 'sum_total' => (int)$agg['total'], 'sum_outstanding' => (int)$agg['outstanding'], 'page' => $page, 'page_size' => $pageSize];
}

function get_document(int $id): array
{
    $d = one('SELECT * FROM (' . doc_select_sql() . ') x WHERE x.id = ?', [$id]);
    if (!$d) throw not_found('เอกสาร');
    $d['items'] = array_map(fn($i) => $i + ['qty_milli' => dec_to_milli($i['qty'])], all('SELECT * FROM document_items WHERE document_id = ? ORDER BY position', [$id]));
    $d['payments'] = all('SELECT p.*, r.doc_no AS receipt_no, r.status AS receipt_status FROM payments p LEFT JOIN documents r ON r.id = p.receipt_id
                          WHERE p.document_id = ? ORDER BY p.paid_at, p.id', [$id]);
    $d['source'] = $d['source_id'] ? one('SELECT x.id, x.doc_type, x.doc_no, x.issue_date, x.vat_base, x.total, x.deposit, x.paid, x.net_due, x.status
                                          FROM (' . doc_select_sql() . ') x WHERE x.id = ?', [$d['source_id']]) : null;
    $d['children'] = all('SELECT id, doc_type, doc_no, status, issue_date, total, paid_this_time FROM documents WHERE source_id = ? ORDER BY id', [$id]);
    // receipt issued for one payment: that payment and the amount paid up to it
    $rp = one('SELECT p.id, p.document_id, p.paid_at, p.amount, p.method, p.reference FROM payments p WHERE p.receipt_id = ?', [$id]);
    if ($rp) $rp['paid_to_date'] = (int)scalar('SELECT COALESCE(SUM(amount), 0) FROM payments q WHERE q.document_id = ? AND (q.paid_at < ? OR (q.paid_at = ? AND q.id <= ?))',
        [$rp['document_id'], $rp['paid_at'], $rp['paid_at'], $rp['id']]);
    $d['receipt_payment'] = $rp;
    $d['stock'] = document_stock($id);
    return $d;
}

/** Validate a document form (JSON) into a normalized input array. */
function validate_document(array $in): array
{
    $v = new V($in);
    $type = $v->enum('doc_type', DOC_TYPES, 'ประเภทเอกสารไม่ถูกต้อง');
    $d = [
        'doc_type' => $type,
        'doc_no' => $v->str('doc_no', 'เลขที่เอกสาร', 40),
        'status' => $v->enum('status', ['draft', 'issued'], 'สถานะไม่ถูกต้อง', 'issued'),
        'issue_date' => $v->date('issue_date', 'วันที่เอกสาร'),
        'due_date' => $v->date('due_date', 'วันครบกำหนด', false),
        'reference' => $v->str('reference', 'เลขอ้างอิง', 100),
        'customer_id' => $v->intOrNull('customer_id'),
        'cust_name' => $v->str('cust_name', 'ชื่อลูกค้า', 200),
        'cust_tax_id' => $v->taxId('cust_tax_id'),
        'cust_branch' => $v->str('cust_branch', 'สาขา', 50),
        'cust_address' => $v->str('cust_address', 'ที่อยู่ลูกค้า', 500),
        'cust_contact' => $v->str('cust_contact', 'ผู้ติดต่อ', 100),
        'cust_phone' => $v->str('cust_phone', 'เบอร์โทรลูกค้า', 50),
        'vat_mode' => $v->enum('vat_mode', ['none', 'exclusive', 'inclusive'], 'รูปแบบภาษีไม่ถูกต้อง'),
        'vat_rate_bp' => $v->int('vat_rate_bp', 'อัตราภาษี', 0, 10000),
        'discount' => $v->int('discount', 'ส่วนลดท้ายบิล', 0, 1_000_000_000_00),
        'deposit' => $v->int('deposit', 'เงินมัดจำ', 0, 1_000_000_000_00),
        'notes' => $v->str('notes', 'หมายเหตุ', 2000),
        'reason' => $v->str('reason', 'เหตุผล', 500),
        'source_id' => $v->intOrNull('source_id'),
        'items' => [],
        'receive_full_payment' => null,
    ];
    if ($d['cust_name'] === '') $v->fail('cust_name', 'กรุณาเลือกหรือกรอกชื่อลูกค้า');
    if ($d['due_date'] && $d['issue_date'] && $d['due_date'] < $d['issue_date']) $v->fail('due_date', 'วันครบกำหนดต้องไม่ก่อนวันที่เอกสาร');
    $items = $v->arr('items');
    if (!$items) $v->fail('items', 'กรุณาเพิ่มรายการสินค้าอย่างน้อย 1 รายการ');
    if (count($items) > 200) $v->fail('items', 'รายการสินค้าเกิน 200 รายการ');
    foreach ($items as $i => $it) {
        $iv = new V(is_array($it) ? $it : []);
        $row = [
            'product_id' => $iv->intOrNull('product_id'),
            'description' => $iv->str('description', 'ชื่อรายการสินค้า', 1000, true),
            'qty_milli' => $iv->int('qty_milli', 'จำนวน', 1, 999_999_999),
            'unit' => $iv->str('unit', 'หน่วย', 30),
            'unit_price' => $iv->int('unit_price', 'ราคาต่อหน่วย', 0, 1_000_000_000),
            'discount' => $iv->int('discount', 'ส่วนลดรายการ', 0, 1_000_000_000_00, 0),
        ];
        foreach ($iv->errors as $k => $m) $v->fail("items.$i.$k", $m);
        $d['items'][] = $row;
    }
    if (is_note($type)) {
        if (!$d['source_id']) $v->fail('source_id', 'ใบลดหนี้/ใบเพิ่มหนี้ต้องอ้างอิงเอกสารเดิม');
        if ($d['reason'] === '') $v->fail('reason', 'กรุณาระบุเหตุผลในการลดหนี้/เพิ่มหนี้ (กฎหมายกำหนดให้ต้องมี)');
    }
    $rf = $in['receive_full_payment'] ?? null;
    if (is_array($rf)) {
        $d['receive_full_payment'] = ['method' => in_array($rf['method'] ?? '', array_keys(METHOD_LABEL), true) ? $rf['method'] : 'cash',
            'reference' => mb_substr(trim((string)($rf['reference'] ?? '')), 0, 100)];
    }
    $v->done();
    return $d;
}

function doc_totals(array $in): array
{
    $t = calculate($in['items'], $in['discount'], $in['vat_mode'], $in['vat_mode'] === 'none' ? 0 : $in['vat_rate_bp'], $in['deposit']);
    foreach ($t['line_amounts'] as $i => $a)
        if ($a < 0) throw new AppError('ส่วนลดของรายการที่ ' . ($i + 1) . ' มากกว่าราคารวมของรายการ', 422, ["items.$i.discount" => 'ส่วนลดมากกว่ายอดรายการ']);
    if ($t['after_discount'] < 0) throw new AppError('ส่วนลดท้ายบิลมากกว่ายอดรวมสินค้า', 422, ['discount' => 'ส่วนลดมากกว่ายอดรวม']);
    if ($t['amount_due'] < 0) throw new AppError('เงินมัดจำมากกว่ายอดรวมสุทธิ', 422, ['deposit' => 'มัดจำมากกว่ายอดรวม']);
    return $t;
}

function doc_no_exists(string $type, string $no, int $exceptId = 0): bool
{
    return (bool)scalar('SELECT 1 FROM documents WHERE doc_type = ? AND doc_no = ? AND id <> ?', [$type, $no, $exceptId]);
}

/** Next running number in a monthly/yearly sequence; the upsert row-locks it for the transaction. */
function take_sequence(string $key, string $period): int
{
    q('INSERT INTO doc_sequences (doc_type, period, last_no) VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)', [$key, $period]);
    return (int)scalar('SELECT LAST_INSERT_ID()');
}

function take_next_number(string $type, string $isoDate): string
{
    $fmt = settings()['doc_formats'][$type];
    $period = sequence_period($fmt, $isoDate);
    for ($i = 0; $i < 1000; $i++) {
        $no = format_doc_no($fmt, $isoDate, take_sequence($type, $period));
        if (!doc_no_exists($type, $no)) return $no;
    }
    throw new AppError('ไม่สามารถออกเลขที่เอกสารได้ กรุณาตรวจสอบรูปแบบเลขที่ในหน้าตั้งค่า');
}

function peek_next_number(string $type, string $isoDate): string
{
    $fmt = settings()['doc_formats'][$type];
    $n = (int)scalar('SELECT last_no FROM doc_sequences WHERE doc_type = ? AND period = ?', [$type, sequence_period($fmt, $isoDate)]) + 1;
    while (doc_no_exists($type, format_doc_no($fmt, $isoDate, $n))) $n++;
    return format_doc_no($fmt, $isoDate, $n);
}

/** Internal running numbers (PU, PO, GR, GI, AJ): PREFIX + YYYYMM + "-" + 4 digits. */
function next_running_no(string $prefix, string $isoDate, string $table, string $column): string
{
    $period = substr($isoDate, 0, 7);
    for ($i = 0; $i < 1000; $i++) {
        $no = $prefix . str_replace('-', '', $period) . '-' . str_pad((string)take_sequence($prefix, $period), 4, '0', STR_PAD_LEFT);
        if (!scalar("SELECT 1 FROM $table WHERE $column = ?", [$no])) return $no;
    }
    throw new AppError('ออกเลขที่เอกสารไม่ได้ กรุณาลองใหม่');
}

function write_items(int $docId, array $items, array $amounts): void
{
    q('DELETE FROM document_items WHERE document_id = ?', [$docId]);
    foreach ($items as $i => $it)
        q('INSERT INTO document_items (document_id, position, product_id, description, qty, unit, unit_price, discount, amount) VALUES (?,?,?,?,?,?,?,?,?)',
            [$docId, $i + 1, $it['product_id'], $it['description'], milli_to_dec($it['qty_milli']), $it['unit'], $it['unit_price'], $it['discount'], $amounts[$i]]);
}

function check_customer(?int $id): void
{
    if ($id !== null && !scalar('SELECT 1 FROM customers WHERE id = ?', [$id])) throw new AppError('ไม่พบลูกค้าที่เลือก กรุณาเลือกใหม่', 422, ['customer_id' => 'ไม่พบลูกค้า']);
}

/** Value of the original sale after earlier notes (excluding $exceptId); a credit note may not take it below zero. */
function note_base(array $in, int $vatBase, int $exceptId = 0): int
{
    $src = one('SELECT id, doc_type, doc_no, status, is_sale_root, vat_base FROM documents WHERE id = ? FOR UPDATE', [$in['source_id']]);
    if (!$src) throw new AppError('ไม่พบเอกสารต้นฉบับที่อ้างอิง', 422);
    if (!in_array($src['doc_type'], ['IV', 'RE', 'TX'], true) || (!(int)$src['is_sale_root'] && $src['doc_type'] !== 'TX'))
        throw new AppError('ออกใบลดหนี้/ใบเพิ่มหนี้ได้จากใบกำกับภาษี ใบแจ้งหนี้ หรือใบเสร็จที่เป็นการขายเท่านั้น', 422);
    if (in_array($src['status'], ['draft', 'void'], true)) throw new AppError("เอกสาร {$src['doc_no']} ยังไม่ได้ออกหรือถูกยกเลิกแล้ว จึงลดหนี้/เพิ่มหนี้ไม่ได้", 422);
    $adj = (int)scalar("SELECT COALESCE(SUM(CASE WHEN doc_type = 'DN' THEN vat_base ELSE -vat_base END), 0) FROM documents
                        WHERE source_id = ? AND doc_type IN ('CN','DN') AND status NOT IN ('draft','void') AND id <> ?", [$src['id'], $exceptId]);
    $current = (int)$src['vat_base'] + $adj;
    if ($in['doc_type'] === 'CN' && $vatBase > $current)
        throw new AppError("ลดหนี้เกินมูลค่าคงเหลือของ {$src['doc_no']} (คงเหลือ " . money($current) . ' บาท ก่อนภาษี)', 422);
    return $current;
}

function create_document(array $in, int $userId, array $opts = []): array
{
    $t = doc_totals($in);
    return tx(function () use ($in, $userId, $opts, $t) {
        check_customer($in['customer_id']);
        $isRoot = $in['doc_type'] !== 'QT' && $in['doc_type'] !== 'DO' && !is_note($in['doc_type']);
        $origValue = null;
        if ($in['source_id']) {
            $s = one('SELECT id, doc_type, doc_no, status, source_id FROM documents WHERE id = ? FOR UPDATE', [$in['source_id']]);
            if (!$s) throw new AppError('ไม่พบเอกสารต้นทาง', 422);
            if ($s['status'] === 'void') throw new AppError('เอกสารต้นทางถูกยกเลิกแล้ว ไม่สามารถแปลงได้', 422);
            if (empty($opts['force_not_root']) && !in_array($in['doc_type'], DOC_META[$s['doc_type']]['convert_to'], true))
                throw new AppError('ไม่สามารถแปลง' . DOC_META[$s['doc_type']]['label'] . 'เป็น' . DOC_META[$in['doc_type']]['label'] . 'ได้', 422);
            if ($s['doc_type'] === 'DO' && $isRoot && delivery_billed_by($s)) // a delivery note made from an invoice is already billed
                throw new AppError("ใบส่งของ {$s['doc_no']} ออกจาก" . delivery_billed_by($s) . ' แล้ว ไม่ต้องออกเอกสารขายซ้ำ', 422);
            if ($s['doc_type'] === 'DO' && $isRoot && ($dup = scalar("SELECT doc_no FROM documents WHERE source_id = ? AND doc_type IN ('IV','RE','TX') AND status <> 'void' LIMIT 1", [$s['id']])))
                throw new AppError("ใบส่งของ {$s['doc_no']} วางบิลแล้วด้วยเอกสาร $dup", 422);
            if (!is_pre_sale($s['doc_type'])) $isRoot = false;
            if (is_note($in['doc_type'])) $origValue = note_base($in, $t['vat_base']);
            if ($s['doc_type'] === 'QT' && in_array($s['status'], ['issued', 'draft'], true)) q("UPDATE documents SET status = 'accepted', updated_at = NOW() WHERE id = ?", [$s['id']]);
        }
        if (!empty($opts['force_not_root'])) $isRoot = false;
        if (is_note($in['doc_type']) && $t['deposit'] > 0) throw new AppError('ใบลดหนี้/ใบเพิ่มหนี้หักเงินมัดจำไม่ได้', 422);
        $no = trim($in['doc_no']);
        if ($no !== '') {
            if (doc_no_exists($in['doc_type'], $no)) throw new AppError("เลขที่เอกสาร $no ถูกใช้แล้ว กรุณาเปลี่ยนเลขที่ หรือเว้นว่างเพื่อออกเลขอัตโนมัติ", 409, ['doc_no' => 'เลขที่นี้ถูกใช้แล้ว']);
        } else $no = take_next_number($in['doc_type'], $in['issue_date']);
        q('INSERT INTO documents (doc_type, doc_no, status, issue_date, due_date, reference, customer_id, cust_name, cust_tax_id, cust_branch, cust_address,
             cust_contact, cust_phone, vat_mode, vat_rate_bp, subtotal, discount, vat_base, vat, total, deposit, paid_this_time, is_sale_root, notes,
             source_id, created_by, reason, orig_value) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $in['doc_type'], $no, $in['status'], $in['issue_date'], $in['due_date'], $in['reference'], $in['customer_id'], $in['cust_name'], $in['cust_tax_id'],
            $in['cust_branch'], $in['cust_address'], $in['cust_contact'], $in['cust_phone'], $in['vat_mode'], $in['vat_mode'] === 'none' ? 0 : $in['vat_rate_bp'],
            $t['subtotal'], $t['discount'], $t['vat_base'], $t['vat'], $t['total'], $t['deposit'], $opts['paid_this_time'] ?? null, (int)$isRoot, $in['notes'],
            $in['source_id'], $userId, is_note($in['doc_type']) ? $in['reason'] : '', $origValue,
        ]);
        $id = last_id();
        write_items($id, $in['items'], $t['line_amounts']);
        sync_sale_stock($id);
        if ($in['receive_full_payment'] && $isRoot && $in['status'] === 'issued' && $t['amount_due'] > 0)
            q('INSERT INTO payments (document_id, paid_at, amount, method, reference, note, created_by) VALUES (?,?,?,?,?,?,?)',
                [$id, $in['issue_date'], $t['amount_due'], $in['receive_full_payment']['method'], $in['receive_full_payment']['reference'], 'รับชำระเต็มจำนวนเมื่อออกเอกสาร', $userId]);
        return ['id' => $id, 'doc_no' => $no];
    });
}

function update_document(int $id, array $in): array
{
    $t = doc_totals($in);
    return tx(function () use ($id, $in, $t) {
        q('SELECT id FROM documents WHERE id = ? FOR UPDATE', [$id]);
        $cur = one('SELECT * FROM (' . doc_select_sql() . ') x WHERE x.id = ?', [$id]);
        if (!$cur) throw not_found('เอกสาร');
        if ($cur['status'] === 'void') throw new AppError('เอกสารที่ยกเลิกแล้วแก้ไขไม่ได้', 409);
        if ($in['doc_type'] !== $cur['doc_type']) throw new AppError('ไม่สามารถเปลี่ยนประเภทเอกสารได้ ให้ใช้การแปลงเอกสารแทน', 422);
        check_customer($in['customer_id']);
        $paid = (int)$cur['paid'];
        if ($paid > 0 && $t['total'] + (int)$cur['adj'] - $t['deposit'] < $paid)
            throw new AppError('ยอดรวมใหม่ (' . money($t['total'] + (int)$cur['adj'] - $t['deposit']) . ') น้อยกว่ายอดที่รับชำระแล้ว (' . money($paid) . ' บาท)', 422);
        if ($paid > 0 && $in['status'] === 'draft') throw new AppError('เอกสารที่มีการรับชำระแล้วเปลี่ยนเป็นฉบับร่างไม่ได้', 422);
        $origValue = $cur['orig_value'] !== null ? (int)$cur['orig_value'] : null;
        if (is_note($cur['doc_type'])) {
            if ($in['source_id'] !== (int)$cur['source_id']) throw new AppError('เปลี่ยนเอกสารต้นฉบับของใบลดหนี้/ใบเพิ่มหนี้ไม่ได้', 422);
            if ($t['deposit'] > 0) throw new AppError('ใบลดหนี้/ใบเพิ่มหนี้หักเงินมัดจำไม่ได้', 422);
            $origValue = note_base($in, $t['vat_base'], $id);
        }
        $no = trim($in['doc_no']) ?: $cur['doc_no'];
        if ($no !== $cur['doc_no'] && doc_no_exists($cur['doc_type'], $no, $id)) throw new AppError("เลขที่เอกสาร $no ถูกใช้แล้ว", 409, ['doc_no' => 'เลขที่นี้ถูกใช้แล้ว']);
        // keep accepted/rejected states of quotations when re-saving
        $status = $in['status'] === 'issued' && in_array($cur['status'], ['accepted', 'rejected'], true) ? $cur['status'] : $in['status'];
        q('UPDATE documents SET doc_no=?, status=?, issue_date=?, due_date=?, reference=?, customer_id=?, cust_name=?, cust_tax_id=?, cust_branch=?, cust_address=?,
             cust_contact=?, cust_phone=?, vat_mode=?, vat_rate_bp=?, subtotal=?, discount=?, vat_base=?, vat=?, total=?, deposit=?, notes=?, reason=?, orig_value=?,
             updated_at=NOW() WHERE id=?', [
            $no, $status, $in['issue_date'], $in['due_date'], $in['reference'], $in['customer_id'], $in['cust_name'], $in['cust_tax_id'], $in['cust_branch'],
            $in['cust_address'], $in['cust_contact'], $in['cust_phone'], $in['vat_mode'], $in['vat_mode'] === 'none' ? 0 : $in['vat_rate_bp'], $t['subtotal'],
            $t['discount'], $t['vat_base'], $t['vat'], $t['total'], $t['deposit'], $in['notes'], is_note($cur['doc_type']) ? $in['reason'] : '', $origValue, $id,
        ]);
        write_items($id, $in['items'], $t['line_amounts']);
        sync_sale_stock($id);
        return ['id' => $id, 'doc_no' => $no];
    });
}

/** For a delivery note made from a sale document, the sale it belongs to ("ใบแจ้งหนี้ IV…"); null when it still needs billing. */
function delivery_billed_by(array $do): ?string
{
    if (empty($do['source_id'])) return null;
    $src = one('SELECT doc_type, doc_no FROM documents WHERE id = ?', [$do['source_id']]);
    return $src && !is_pre_sale($src['doc_type']) ? DOC_META[$src['doc_type']]['label'] . ' ' . $src['doc_no'] : null;
}

/** Quotation behind a document (itself, or the quotation a delivery note came from). */
function quotation_of(array $d): ?array
{
    if ($d['doc_type'] === 'QT') return $d;
    if ($d['doc_type'] !== 'DO' || empty($d['source_id'])) return null;
    $q = one("SELECT * FROM (" . doc_select_sql() . ") x WHERE x.id = ? AND x.doc_type = 'QT'", [$d['source_id']]);
    return $q ?: null;
}

/** Pre-VAT value of a sale after its issued credit/debit notes. */
function current_value(int $id): int
{
    return (int)scalar("SELECT d.vat_base + COALESCE((SELECT SUM(CASE WHEN n.doc_type = 'DN' THEN n.vat_base ELSE -n.vat_base END) FROM documents n
        WHERE n.source_id = d.id AND n.doc_type IN ('CN','DN') AND n.status NOT IN ('draft','void')), 0) FROM documents d WHERE d.id = ?", [$id]);
}

/** Form-ready data copied from an existing document (duplicate, or convert when $target is given). */
function draft_from(int $id, ?string $target = null): array
{
    $d = get_document($id);
    $type = $target ?? $d['doc_type'];
    $converting = $target !== null;
    if ($converting && !in_array($type, DOC_META[$d['doc_type']]['convert_to'], true))
        throw new AppError('ไม่สามารถแปลง' . DOC_META[$d['doc_type']]['label'] . 'เป็น' . DOC_META[$type]['label'] . 'ได้', 422);
    if ($converting && $d['status'] === 'void') throw new AppError('เอกสารนี้ถูกยกเลิกแล้ว ไม่สามารถแปลงได้', 422);
    $today = today_iso();
    $quote = $converting && !is_pre_sale($type) ? quotation_of($d) : null; // deposit taken on the quotation
    return [
        'doc_type' => $type, 'doc_no' => '', 'status' => 'issued', 'issue_date' => $today,
        'due_date' => in_array($type, ['IV', 'QT'], true) ? add_days_iso($today, 30) : null,
        'reason' => $converting ? '' : $d['reason'],
        'reference' => $converting ? $d['doc_no'] : $d['reference'],
        'customer_id' => $d['customer_id'] !== null ? (int)$d['customer_id'] : null,
        'cust_name' => $d['cust_name'], 'cust_tax_id' => $d['cust_tax_id'], 'cust_branch' => $d['cust_branch'], 'cust_address' => $d['cust_address'],
        'cust_contact' => $d['cust_contact'], 'cust_phone' => $d['cust_phone'], 'vat_mode' => $d['vat_mode'], 'vat_rate_bp' => (int)$d['vat_rate_bp'],
        'discount' => (int)$d['discount'],
        'deposit' => is_note($type) || $type === 'DO' ? 0 : ($converting ? ($quote ? min((int)$quote['paid'], (int)$quote['total']) : (int)$d['deposit']) : (int)$d['deposit']),
        'notes' => $converting ? (settings()['default_notes'][$type] ?: $d['notes']) : $d['notes'],
        'source_id' => $converting ? $d['id'] : (is_note($type) ? (int)$d['source_id'] : null),
        'items' => array_map(fn($i) => ['product_id' => $i['product_id'] !== null ? (int)$i['product_id'] : null, 'description' => $i['description'],
            'qty_milli' => $i['qty_milli'], 'unit' => $i['unit'], 'unit_price' => (int)$i['unit_price'], 'discount' => (int)$i['discount']], $d['items']),
        'receive_full_payment' => null,
        'source_doc_no' => $converting ? $d['doc_no'] : ($d['source']['doc_no'] ?? null),
        'orig_value' => $converting && is_note($type) ? current_value($d['id']) : (is_note($type) ? ($d['orig_value'] !== null ? (int)$d['orig_value'] : null) : null),
    ];
}

function duplicate_document(int $id, int $userId): array
{
    $d = draft_from($id);
    $d['status'] = 'draft';
    if (!is_note($d['doc_type'])) $d['source_id'] = null;
    return create_document($d, $userId);
}

function set_document_status(int $id, string $status): void
{
    tx(function () use ($id, $status) {
        q('SELECT id FROM documents WHERE id = ? FOR UPDATE', [$id]);
        $cur = one('SELECT * FROM (' . doc_select_sql() . ') x WHERE x.id = ?', [$id]);
        if (!$cur) throw not_found('เอกสาร');
        if ($cur['status'] === 'void') throw new AppError('เอกสารนี้ถูกยกเลิกแล้ว', 409);
        if ($status === 'void' && (int)$cur['paid'] > 0) throw new AppError('เอกสารนี้มีการรับชำระแล้ว กรุณาลบรายการรับชำระก่อนยกเลิกเอกสาร', 409);
        if (in_array($status, ['void', 'draft'], true)) {
            $notes = all("SELECT doc_no FROM documents WHERE source_id = ? AND doc_type IN ('CN','DN') AND status NOT IN ('draft','void')", [$id]);
            if ($notes) throw new AppError('มีใบลดหนี้/ใบเพิ่มหนี้อ้างอิงเอกสารนี้อยู่ (' . implode(', ', array_column($notes, 'doc_no')) . ') กรุณายกเลิกก่อน', 409);
        }
        if (in_array($status, ['accepted', 'rejected'], true) && $cur['doc_type'] !== 'QT') throw new AppError('สถานะนี้ใช้ได้กับใบเสนอราคาเท่านั้น', 422);
        if ($status === 'draft' && (int)$cur['paid'] > 0) throw new AppError('เอกสารที่มีการรับชำระแล้วเปลี่ยนเป็นฉบับร่างไม่ได้', 409);
        q('UPDATE documents SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
        if ($status === 'void') q('UPDATE payments SET receipt_id = NULL WHERE receipt_id = ?', [$id]);
        sync_sale_stock($id);
    });
}

function delete_document(int $id): void
{
    $d = get_document($id);
    if ($d['status'] !== 'draft') throw new AppError("ลบได้เฉพาะเอกสารฉบับร่าง เอกสารที่ออกแล้วให้ใช้ 'ยกเลิกเอกสาร' เพื่อรักษาลำดับเลขที่", 409);
    if ($d['payments']) throw new AppError('เอกสารนี้มีรายการรับชำระ ลบไม่ได้', 409);
    tx(function () use ($id) {
        q('UPDATE documents SET source_id = NULL WHERE source_id = ?', [$id]);
        q('DELETE FROM documents WHERE id = ?', [$id]);
    });
}

// ---------- payments ----------

function add_payment(int $docId, array $in, int $userId): array
{
    $v = new V($in);
    $p = [
        'paid_at' => $v->date('paid_at', 'วันที่รับชำระ'),
        'amount' => $v->int('amount', 'ยอดรับชำระ', 1),
        'method' => $v->enum('method', array_keys(METHOD_LABEL), 'กรุณาเลือกวิธีชำระเงิน'),
        'reference' => $v->str('reference', 'เลขอ้างอิง', 100),
        'note' => $v->str('note', 'หมายเหตุ', 500),
        'issue_receipt' => $v->bool('issue_receipt'),
    ];
    $v->done();
    $doc = get_document($docId);
    if (!can_receive_payment($doc)) {
        if ($doc['status'] === 'draft') throw new AppError('กรุณาออกเอกสาร (เปลี่ยนจากฉบับร่าง) ก่อนรับชำระ', 422);
        if ($doc['status'] === 'void') throw new AppError('เอกสารที่ยกเลิกแล้วรับชำระไม่ได้', 422);
        throw new AppError('เอกสารนี้รับชำระไม่ได้ ให้รับชำระที่เอกสารต้นทาง', 422);
    }
    return tx(function () use ($docId, $doc, $p, $userId) {
        q('SELECT id FROM documents WHERE id = ? FOR UPDATE', [$docId]);
        $paid = (int)scalar('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE document_id = ?', [$docId]);
        $balance = (int)$doc['net_due'] - $paid;
        if ($balance <= 0) throw new AppError('เอกสารนี้ชำระครบแล้ว', 422);
        if ($p['amount'] > $balance) throw new AppError('ยอดรับชำระเกินยอดคงเหลือ (คงเหลือ ' . money($balance) . ' บาท)', 422, ['amount' => 'ไม่เกิน ' . money($balance)]);
        q('INSERT INTO payments (document_id, paid_at, amount, method, reference, note, created_by) VALUES (?,?,?,?,?,?,?)',
            [$docId, $p['paid_at'], $p['amount'], $p['method'], $p['reference'], $p['note'], $userId]);
        $paymentId = last_id();
        $receiptId = null;
        if ($p['issue_receipt']) {
            $draft = draft_from($docId);
            $draft = array_merge($draft, ['doc_type' => 'RE', 'issue_date' => $p['paid_at'], 'due_date' => null, 'reference' => $doc['doc_no'], 'source_id' => $docId,
                'notes' => settings()['default_notes']['RE'] ?? '', 'reason' => '', 'deposit' => (int)$doc['deposit']]);
            $receiptId = create_document($draft, $userId, ['paid_this_time' => $p['amount'], 'force_not_root' => true])['id'];
            q('UPDATE payments SET receipt_id = ? WHERE id = ?', [$receiptId, $paymentId]);
        }
        return ['payment_id' => $paymentId, 'receipt_id' => $receiptId, 'balance_after' => $balance - $p['amount']];
    });
}

function delete_payment(int $paymentId): void
{
    tx(function () use ($paymentId) {
        $p = one('SELECT receipt_id FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
        if (!$p) throw not_found('รายการรับชำระ');
        q('DELETE FROM payments WHERE id = ?', [$paymentId]);
        if ($p['receipt_id']) q("UPDATE documents SET status = 'void', updated_at = NOW() WHERE id = ?", [$p['receipt_id']]);
    });
}

function list_payments(array $f): array
{
    $like = '%' . ($f['q'] ?? '') . '%';
    return all("SELECT p.*, d.doc_type, d.doc_no, d.cust_name, r.doc_no AS receipt_no
        FROM payments p JOIN documents d ON d.id = p.document_id LEFT JOIN documents r ON r.id = p.receipt_id
        WHERE (? = '' OR d.doc_no LIKE ? OR d.cust_name LIKE ? OR p.reference LIKE ?)
          AND (? = '' OR p.paid_at >= ?) AND (? = '' OR p.paid_at <= ?) AND (? = '' OR p.method = ?)
        ORDER BY p.paid_at DESC, p.id DESC LIMIT 500",
        [$f['q'] ?? '', $like, $like, $like, $f['from'] ?? '', $f['from'] ?? '', $f['to'] ?? '', $f['to'] ?? '', $f['method'] ?? '', $f['method'] ?? '']);
}
