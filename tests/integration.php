<?php
declare(strict_types=1);
// Integration test against a real MySQL/MariaDB (uses system/config.php): php tests/integration.php
define('PUBLIC_ROOT', __DIR__ . '/../public_html');
require __DIR__ . '/../system/bootstrap.php';
DB::init(config()['db']);
$fail = 0; $n = 0;
function check(bool $ok, string $what): void { global $fail, $n; $n++; echo ($ok ? '  ✓ ' : '  ✗ ') . $what . "\n"; if (!$ok) $fail++; }
function expect_error(callable $fn, string $contains, string $what): void {
    try { $fn(); check(false, "$what (no error)"); } catch (AppError $e) { check(str_contains($e->getMessage(), $contains), "$what → " . $e->getMessage()); }
}
$uid = (int)scalar('SELECT id FROM users ORDER BY id LIMIT 1');
$stamp = substr((string)time(), -6);
$today = today_iso();

$c = party_save('customers', null, ['name' => "ลูกค้าทดสอบ $stamp", 'tax_id' => '0000000000099', 'branch' => 'สำนักงานใหญ่']);
check(str_starts_with($c['code'], 'C'), "สร้างลูกค้า {$c['code']}");
expect_error(fn() => party_save('customers', null, ['name' => 'x', 'tax_id' => '123']), '13 หลัก', 'เลขภาษีผิดรูปแบบ');

$mat = save_product(null, ['name' => "กระดาษ $stamp", 'unit' => 'แผ่น', 'price' => 0, 'track_stock' => true, 'cost' => 1000]);
$svc = save_product(null, ['name' => "พิมพ์โปสเตอร์ $stamp", 'unit' => 'ชุด', 'price' => 10000, 'components' => [['component_id' => $mat['id'], 'qty_milli' => 2000]]]);
check(count($svc['components']) === 1, 'สูตรวัตถุดิบ 1 ชุด = กระดาษ 2 แผ่น');
$rc = create_txn(['kind' => 'receive', 'txn_date' => $today, 'lines' => [['product_id' => $mat['id'], 'qty_milli' => 50000, 'unit_cost' => 1000]]], $uid);
check(get_product($mat['id'])['balance_milli'] === 50000, "รับเข้า {$rc['txn_no']} → คงเหลือ 50");

$base = ['doc_type' => 'IV', 'issue_date' => $today, 'customer_id' => $c['id'], 'cust_name' => $c['name'], 'cust_tax_id' => $c['tax_id'], 'vat_mode' => 'exclusive', 'vat_rate_bp' => 700, 'discount' => 0, 'deposit' => 0];
$iv = create_document(validate_document($base + ['items' => [['product_id' => $svc['id'], 'description' => $svc['name'], 'qty_milli' => 10000, 'unit' => 'ชุด', 'unit_price' => 10000]]]), $uid);
$d = get_document($iv['id']);
check($d['total'] === 107000 && $d['vat'] === 7000, "ใบแจ้งหนี้ {$iv['doc_no']} ยอด 1,070.00");
check(get_product($mat['id'])['balance_milli'] === 30000 && $d['stock']['cost'] === 20000, 'ตัดสต็อกอัตโนมัติ 20 แผ่น ต้นทุน 200.00');
expect_error(fn() => create_document(validate_document($base + ['doc_no' => $iv['doc_no'], 'items' => [['description' => 'x', 'qty_milli' => 1000, 'unit_price' => 100]]]), $uid), 'ถูกใช้แล้ว', 'เลขที่ซ้ำ');
expect_error(fn() => create_document(validate_document($base + ['items' => [['product_id' => $svc['id'], 'description' => 'x', 'qty_milli' => 100000, 'unit_price' => 100]]]), $uid), 'สต็อกไม่พอ', 'สต็อกไม่พอ');

$in = draft_from($iv['id']);
$in['items'][0]['qty_milli'] = 12000;
update_document($iv['id'], validate_document($in));
check(get_product($mat['id'])['balance_milli'] === 26000, 'แก้เป็น 12 ชุด → ซิงค์สต็อก (คงเหลือ 26)');
check((int)scalar("SELECT COUNT(*) FROM stock_txns WHERE document_id = ? AND auto = 1 AND status = 'posted'", [$iv['id']]) === 1, 'มีรายการตัดอัตโนมัติ 1 รายการ');

$pay = add_payment($iv['id'], ['paid_at' => $today, 'amount' => 50000, 'method' => 'transfer', 'issue_receipt' => true], $uid);
$d = get_document($iv['id']);
check($d['pay_status'] === 'partial' && $pay['receipt_id'] > 0 && $pay['balance_after'] === 128400 - 50000, 'รับชำระบางส่วน + ออกใบเสร็จ');
$rcpt = get_document($pay['receipt_id']);
check($rcpt['doc_type'] === 'RE' && (int)$rcpt['paid_this_time'] === 50000 && $rcpt['receipt_payment']['paid_to_date'] === 50000, "ใบเสร็จ {$rcpt['doc_no']} ยอดครั้งนี้ 500.00");
expect_error(fn() => add_payment($iv['id'], ['paid_at' => $today, 'amount' => 999999, 'method' => 'cash'], $uid), 'เกินยอดคงเหลือ', 'รับเกินยอด');

// tax invoice → credit note
$tx = create_document(validate_document(draft_from($iv['id'], 'TX')), $uid);
$cn = draft_from($tx['id'], 'CN');
$cn['reason'] = 'รับคืนสินค้าที่ชำรุดหรือไม่ตรงตามที่ตกลง';
$cn['items'][0]['qty_milli'] = 2000;
$cnr = create_document(validate_document($cn), $uid);
$cnd = get_document($cnr['id']);
check((int)$cnd['orig_value'] === 120000 && (int)$cnd['vat_base'] === 20000, "ใบลดหนี้ {$cnr['doc_no']} มูลค่าเดิม 1,200 ลด 200");
check(get_document($iv['id'])['net_due'] === 128400 - 21400, 'ยอดค้างใบแจ้งหนี้ลดตามใบลดหนี้');
$cn2 = $cn; $cn2['items'][0]['qty_milli'] = 20000;
expect_error(fn() => create_document(validate_document($cn2), $uid), 'ลดหนี้เกิน', 'ลดหนี้เกินมูลค่า');
expect_error(fn() => set_document_status($tx['id'], 'void'), 'ใบลดหนี้', 'ยกเลิกใบกำกับที่มีใบลดหนี้');
$tr = tax_report(substr($today, 0, 7));
check(in_array(-1400, array_map('intval', array_column($tr['sales'], 'vat')), true), 'ใบลดหนี้อยู่ในรายงานภาษีขายเป็นยอดติดลบ');
check(count(tax_year((int)substr($today, 0, 4))) === 12, 'ภาพรวมภาษีทั้งปี 12 เดือน');

// purchases
$pu = save_purchase(null, ['vendor_name' => 'ร้านทดสอบ', 'vendor_tax_id' => '0000000000077', 'tax_invoice_no' => "T$stamp", 'tax_invoice_date' => $today, 'tax_period' => substr($today, 0, 7), 'vat_rate_bp' => 700, 'vat_base' => 100000, 'vat' => 7000, 'claimable' => true], $uid);
check(str_starts_with($pu['doc_no'], 'PU'), "ภาษีซื้อ {$pu['doc_no']}");
expect_error(fn() => save_purchase(null, ['vendor_name' => 'x', 'vendor_tax_id' => '0000000000077', 'tax_invoice_no' => "T$stamp", 'tax_invoice_date' => $today, 'tax_period' => substr($today, 0, 7), 'vat_rate_bp' => 700, 'vat_base' => 100, 'vat' => 7], $uid), 'ห้ามใช้สิทธิ์ซ้ำ', 'ใบกำกับซื้อซ้ำ');
expect_error(fn() => save_purchase(null, ['vendor_name' => 'x', 'vendor_tax_id' => '0000000000078', 'tax_invoice_no' => 'L1', 'tax_invoice_date' => '2026-01-10', 'tax_period' => '2026-09', 'vat_rate_bp' => 700, 'vat_base' => 100, 'vat' => 7], $uid), '6 เดือน', 'เกิน 6 เดือน');

// purchase order → receive partial
$po = save_po(null, ['vendor_name' => 'ร้านทดสอบ', 'order_date' => $today, 'vat_mode' => 'exclusive', 'vat_rate_bp' => 700, 'discount' => 0, 'items' => [['product_id' => $mat['id'], 'description' => 'กระดาษ', 'qty_milli' => 100000, 'unit' => 'แผ่น', 'unit_price' => 1000]]], $uid);
$pod = get_po($po['id']);
create_txn(['kind' => 'receive', 'txn_date' => $today, 'po_id' => $po['id'], 'lines' => [['product_id' => $mat['id'], 'po_line_id' => $pod['items'][0]['id'], 'qty_milli' => 60000, 'unit_cost' => 1000]]], $uid);
check(get_po($po['id'])['receive_state'] === 'partial', "ใบสั่งซื้อ {$po['po_no']} รับบางส่วน");
expect_error(fn() => create_txn(['kind' => 'receive', 'txn_date' => $today, 'po_id' => $po['id'], 'lines' => [['product_id' => $mat['id'], 'po_line_id' => $pod['items'][0]['id'], 'qty_milli' => 50000]]], $uid), 'รับเกิน', 'รับเกินที่สั่ง');
expect_error(fn() => create_txn(['kind' => 'issue', 'txn_date' => $today, 'lines' => [['product_id' => $mat['id'], 'qty_milli' => 999000]]], $uid), 'ไม่พอ', 'จ่ายเกินสต็อก');
$adj = create_txn(['kind' => 'adjust', 'txn_date' => $today, 'lines' => [['product_id' => $mat['id'], 'qty_milli' => 80000]]], $uid);
check(get_product($mat['id'])['balance_milli'] === 80000, "ปรับยอด {$adj['txn_no']} → 80");
$autoId = (int)scalar("SELECT id FROM stock_txns WHERE document_id = ? AND auto = 1 AND status = 'posted'", [$iv['id']]);
expect_error(fn() => void_txn($autoId), 'อัตโนมัติ', 'ยกเลิกรายการอัตโนมัติจากหน้าสต็อก');
$sr = sales_report($today, $today, null, $svc['id']);
check($sr['summary']['docs'] >= 1 && count($sr['materials']) >= 1, 'รายงานการขายมีข้อมูล');
$row = array_values(array_filter($sr['products'], fn($p) => (int)$p['product_id'] === $svc['id']))[0] ?? null;
check($row && $row['qty_milli'] === 10000 && (int)$row['net'] === 100000, 'รายงานตามสินค้า: สุทธิหลังลดหนี้ 10 ชุด 1,000.00');
$dash = dashboard((int)substr($today, 0, 4), (int)substr($today, 5, 2));
check($dash['sales'] > 0, 'Dashboard ยอดขาย ' . money($dash['sales']));


// delivery note: quotation → delivery note (no sale, no stock) → invoice (sale, stock cut, deposit carried over)
$balBefore = get_product($mat['id'])['balance_milli'];
$qt = create_document(validate_document(['doc_type' => 'QT'] + $base + ['items' => [['product_id' => $svc['id'], 'description' => $svc['name'], 'qty_milli' => 5000, 'unit' => 'ชุด', 'unit_price' => 10000]]]), $uid);
add_payment($qt['id'], ['paid_at' => $today, 'amount' => 20000, 'method' => 'cash'], $uid);
$do = create_document(validate_document(draft_from($qt['id'], 'DO')), $uid);
$dd = get_document($do['id']);
check(str_starts_with($do['doc_no'], 'DO') && !(int)$dd['is_sale_root'] && $dd['pay_status'] === null && (int)$dd['deposit'] === 0, "ใบส่งของ {$do['doc_no']} จากใบเสนอราคา ไม่นับเป็นยอดขาย");
check(get_product($mat['id'])['balance_milli'] === $balBefore, 'ใบส่งของไม่ตัดสต็อก');
expect_error(fn() => add_payment($do['id'], ['paid_at' => $today, 'amount' => 100, 'method' => 'cash'], $uid), 'รับชำระ', 'ใบส่งของรับชำระไม่ได้');
$ivDraft = draft_from($do['id'], 'IV');
check($ivDraft['deposit'] === 20000 && $ivDraft['reference'] === $do['doc_no'], 'ใบแจ้งหนี้จากใบส่งของ ดึงมัดจำจากใบเสนอราคา 200.00');
$iv2 = create_document(validate_document($ivDraft), $uid);
check((int)get_document($iv2['id'])['is_sale_root'] === 1 && get_product($mat['id'])['balance_milli'] === $balBefore - 10000, 'ออกใบแจ้งหนี้จากใบส่งของ → เป็นยอดขายและตัดสต็อก');
expect_error(fn() => create_document(validate_document(draft_from($do['id'], 'TX')), $uid), 'วางบิลแล้ว', 'ใบส่งของวางบิลได้ครั้งเดียว');
$do2 = create_document(validate_document(draft_from($iv2['id'], 'DO')), $uid);
expect_error(fn() => create_document(validate_document(draft_from($do2['id'], 'IV')), $uid), 'ไม่ต้องออกเอกสารขายซ้ำ', 'ใบส่งของที่ออกจากใบแจ้งหนี้ ห้ามออกใบแจ้งหนี้ซ้ำ');

// backup: export → import back must leave every table identical
$sum = fn() => array_map(fn($t) => one("CHECKSUM TABLE `$t`")['Checksum'], array_combine(array_diff(BACKUP_TABLES, ['images']), array_diff(BACKUP_TABLES, ['images'])));
$before = $sum();
$counts = import_backup(export_backup());
check($sum() === $before && $counts['documents'] === (int)scalar('SELECT COUNT(*) FROM documents'), 'สำรองข้อมูลแล้วนำเข้ากลับ ข้อมูลเหมือนเดิมทุกตาราง');
expect_error(fn() => import_backup('not a backup'), 'ไม่ใช่ไฟล์ข้อมูล', 'ไฟล์นำเข้าไม่ถูกต้อง');
expect_error(fn() => import_backup(gzencode('{"format":"nc-billing-backup","version":1,"tables":{"users":[],"settings":[]}}')), 'ไม่สมบูรณ์', 'ไฟล์นำเข้าไม่มีผู้ใช้');
echo $fail ? "\n$fail / $n FAILED\n" : "\n✓ $n checks passed\n";
exit($fail ? 1 : 0);
