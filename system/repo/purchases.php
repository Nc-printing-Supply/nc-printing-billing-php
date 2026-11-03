<?php
declare(strict_types=1);

function list_purchases(array $f): array
{
    $where = [];
    $args = [];
    if (($f['q'] ?? '') !== '') { $where[] = '(p.doc_no LIKE ? OR p.vendor_name LIKE ? OR p.tax_invoice_no LIKE ? OR p.description LIKE ?)'; array_push($args, ...array_fill(0, 4, '%' . $f['q'] . '%')); }
    if (!empty($f['period'])) { $where[] = 'p.tax_period = ?'; $args[] = $f['period']; }
    if (!empty($f['vendor_id'])) { $where[] = 'p.vendor_id = ?'; $args[] = (int)$f['vendor_id']; }
    if (in_array($f['claimable'] ?? '', ['0', '1'], true)) { $where[] = 'p.claimable = ?'; $args[] = (int)$f['claimable']; }
    if (in_array($f['paid'] ?? '', ['0', '1'], true)) { $where[] = 'p.paid = ?'; $args[] = (int)$f['paid']; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $rows = all("SELECT p.* FROM purchases p $w ORDER BY p.tax_invoice_date DESC, p.id DESC LIMIT 1000", $args);
    $agg = one("SELECT COUNT(*) AS count, CAST(COALESCE(SUM(vat_base), 0) AS SIGNED) AS base, CAST(COALESCE(SUM(CASE WHEN claimable = 1 THEN vat END), 0) AS SIGNED) AS vat_claimable,
        CAST(COALESCE(SUM(total), 0) AS SIGNED) AS total, CAST(COALESCE(SUM(CASE WHEN paid = 0 THEN total END), 0) AS SIGNED) AS unpaid FROM purchases p $w", $args);
    return ['rows' => $rows] + $agg;
}

function save_purchase(?int $id, array $in, int $userId): array
{
    $v = new V($in);
    $d = [
        'vendor_id' => $v->intOrNull('vendor_id'), 'vendor_name' => $v->str('vendor_name', 'ชื่อผู้จำหน่าย', 200), 'vendor_tax_id' => $v->taxId('vendor_tax_id'),
        'vendor_branch' => $v->str('vendor_branch', 'สาขา', 50), 'tax_invoice_no' => $v->str('tax_invoice_no', 'เลขที่ใบกำกับภาษี', 50),
        'tax_invoice_date' => $v->date('tax_invoice_date', 'วันที่ใบกำกับภาษี'), 'tax_period' => (string)($in['tax_period'] ?? ''),
        'category' => $v->str('category', 'หมวดค่าใช้จ่าย', 100), 'description' => $v->str('description', 'รายละเอียด', 500),
        'vat_rate_bp' => $v->int('vat_rate_bp', 'อัตราภาษี', 0, 10000), 'vat_base' => $v->int('vat_base', 'มูลค่าก่อนภาษี', 1, 1_000_000_000_00),
        'vat' => $v->int('vat', 'ภาษีมูลค่าเพิ่ม', 0, 1_000_000_000_00), 'claimable' => $v->bool('claimable', true), 'paid' => $v->bool('paid'),
        'paid_date' => $v->date('paid_date', 'วันที่จ่ายเงิน', false), 'notes' => $v->str('notes', 'หมายเหตุ', 1000),
    ];
    if ($d['vendor_name'] === '') $v->fail('vendor_name', 'กรุณาเลือกหรือกรอกชื่อผู้จำหน่าย');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $d['tax_period'])) $v->fail('tax_period', 'กรุณาเลือกเดือนภาษี');
    if ($d['vat'] > $d['vat_base']) $v->fail('vat', 'ภาษีมูลค่าเพิ่มมากกว่ามูลค่าสินค้า กรุณาตรวจสอบ');
    if ($d['claimable']) {
        if ($d['vendor_tax_id'] === '') $v->fail('vendor_tax_id', 'ภาษีซื้อที่ขอเครดิตได้ ต้องมีเลขประจำตัวผู้เสียภาษีของผู้ขาย');
        if ($d['tax_invoice_no'] === '') $v->fail('tax_invoice_no', 'กรุณากรอกเลขที่ใบกำกับภาษีของผู้ขาย');
        if ($d['tax_invoice_date'] && !isset($v->errors['tax_period']) && ($e = claim_period_error($d['tax_invoice_date'], $d['tax_period']))) $v->fail('tax_period', $e);
    }
    if ($d['paid'] && !$d['paid_date']) $v->fail('paid_date', 'กรุณาระบุวันที่จ่ายเงิน');
    $v->done();
    return tx(function () use ($id, $d, $userId) {
        if ($d['vendor_tax_id'] !== '' && $d['tax_invoice_no'] !== '') {
            $dup = scalar('SELECT doc_no FROM purchases WHERE vendor_tax_id = ? AND tax_invoice_no = ? AND id <> ? FOR UPDATE', [$d['vendor_tax_id'], $d['tax_invoice_no'], $id ?? 0]);
            if ($dup) throw new AppError("ใบกำกับภาษีเลขที่ {$d['tax_invoice_no']} ของผู้ขายรายนี้ถูกบันทึกแล้ว ($dup) — ห้ามใช้สิทธิ์ซ้ำ", 409, ['tax_invoice_no' => 'บันทึกซ้ำ']);
        }
        $vals = [$d['vendor_id'], $d['vendor_name'], $d['vendor_tax_id'], $d['vendor_branch'], $d['tax_invoice_no'], $d['tax_invoice_date'], $d['tax_period'], $d['category'],
            $d['description'], $d['vat_rate_bp'], $d['vat_base'], $d['vat'], $d['vat_base'] + $d['vat'], (int)$d['claimable'], (int)$d['paid'], $d['paid'] ? $d['paid_date'] : null, $d['notes']];
        if ($id) {
            if (!q('UPDATE purchases SET vendor_id=?, vendor_name=?, vendor_tax_id=?, vendor_branch=?, tax_invoice_no=?, tax_invoice_date=?, tax_period=?, category=?, description=?,
                    vat_rate_bp=?, vat_base=?, vat=?, total=?, claimable=?, paid=?, paid_date=?, notes=?, updated_at=NOW() WHERE id=?', [...$vals, $id])->rowCount()
                && !scalar('SELECT 1 FROM purchases WHERE id = ?', [$id])) throw not_found('รายการซื้อ');
        } else {
            $no = next_running_no('PU', $d['tax_invoice_date'], 'purchases', 'doc_no');
            q('INSERT INTO purchases (vendor_id, vendor_name, vendor_tax_id, vendor_branch, tax_invoice_no, tax_invoice_date, tax_period, category, description, vat_rate_bp,
                 vat_base, vat, total, claimable, paid, paid_date, notes, doc_no, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$vals, $no, $userId]);
            $id = last_id();
        }
        return one('SELECT * FROM purchases WHERE id = ?', [$id]);
    });
}

function delete_purchase(int $id): void
{
    if (!q('DELETE FROM purchases WHERE id = ?', [$id])->rowCount()) throw not_found('รายการซื้อ');
}
