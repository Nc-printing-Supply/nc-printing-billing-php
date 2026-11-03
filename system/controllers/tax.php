<?php
declare(strict_types=1);

const PURCHASE_CATEGORIES = ['วัตถุดิบ - เสื้อ/ผ้า', 'วัตถุดิบ - หมึก/สี', 'วัตถุดิบ - ไวนิล/สติกเกอร์', 'วัตถุดิบ - กระดาษ', 'จ้างผลิตภายนอก', 'ค่าเช่า', 'ค่าน้ำ/ค่าไฟ', 'อุปกรณ์/เครื่องจักร', 'ค่าขนส่ง', 'ค่าโฆษณา', 'อื่น ๆ'];

function register_routes_tax(Router $r): void
{
    $r->get('/app/purchases', 'ctl_purchases');
    $r->get('/app/vendors', 'ctl_vendors');
    $r->get('/app/tax-report', 'ctl_tax_report');
    $r->get('/print/vat', 'ctl_print_vat');
    $r->get('/app/sales-report', 'ctl_sales_report');
    $r->get('/app/settings', 'ctl_settings');

    $r->post('/api/purchases', fn() => api_json(fn($u) => save_purchase(null, json_body(), (int)$u['id'])));
    $r->post('/api/purchases/{id}', fn($id) => api_json(fn($u) => save_purchase(id_param($id), json_body(), (int)$u['id'])));
    $r->post('/api/purchases/{id}/delete', fn($id) => api_ok(fn() => delete_purchase(id_param($id))));
    $r->post('/api/vendors/{id}/delete', fn($id) => api_ok(fn() => party_delete('vendors', id_param($id))));
    $r->post('/api/settings', fn() => api_json(fn() => save_settings(json_body()), 'admin'));
}

function valid_period(string $p): bool { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p); }

function ctl_purchases(): never
{
    require_user();
    $vendorId = get_int('vendor_id');
    $period = get_str('period', $vendorId ? '' : period_of(today_iso()));
    $f = ['period' => valid_period($period) ? $period : '', 'q' => get_str('q'), 'vendor_id' => $vendorId ?: '', 'claimable' => get_str('claimable'), 'paid' => get_str('paid')];
    $prefill = null;
    if ($poId = get_int('po')) { // opened from a purchase order: pre-fill supplier and amounts
        $po = get_po($poId);
        $prefill = ['vendor_id' => $po['vendor_id'] !== null ? (int)$po['vendor_id'] : null, 'vendor_name' => $po['vendor_name'], 'vendor_tax_id' => $po['vendor_tax_id'], 'vendor_branch' => $po['vendor_branch'],
            'vat_rate_bp' => $po['vat_mode'] === 'none' ? 700 : (int)$po['vat_rate_bp'], 'vat_base' => (int)$po['vat_base'], 'vat' => $po['vat_mode'] === 'none' ? null : (int)$po['vat'],
            'description' => "ตามใบสั่งซื้อ {$po['po_no']}"];
    }
    page('purchases', ['data' => list_purchases($f), 'f' => $f, 'prefill' => $prefill, 'vendors' => all('SELECT id, code, name, tax_id, branch, address, contact, phone FROM vendors ORDER BY name')], 'ภาษีซื้อ / ค่าใช้จ่าย');
}

function ctl_vendors(): never
{
    require_user();
    page('vendors', ['rows' => list_vendors(get_str('q')), 'q' => get_str('q')], 'ผู้จำหน่าย');
}

function ctl_tax_report(): never
{
    require_user();
    $period = get_str('period');
    if (!valid_period($period)) $period = period_of(today_iso());
    $tab = in_array(get_str('tab'), ['summary', 'sales', 'purchases', 'pending'], true) ? get_str('tab') : 'summary';
    page('tax_report', ['period' => $period, 'tab' => $tab, 'r' => tax_report($period), 'year' => tax_year((int)substr($period, 0, 4)), 'pending' => pending_tax_invoices()], 'รายงานภาษี');
}

function ctl_print_vat(): never
{
    require_user();
    $period = get_str('period');
    if (!valid_period($period)) $period = period_of(today_iso());
    $kind = get_str('kind') === 'purchases' ? 'purchases' : 'sales';
    echo render('print/page', ['title' => ($kind === 'sales' ? 'รายงานภาษีขาย ' : 'รายงานภาษีซื้อ ') . period_label($period), 'auto' => get_str('auto') === '1', 'landscape' => true,
        'body' => render('partials/vat_register', ['kind' => $kind, 'period' => $period, 'r' => tax_report($period), 'co' => settings()])]);
    exit;
}

function ctl_sales_report(): never
{
    require_user();
    $today = today_iso();
    $from = valid_iso_date(get_str('from')) ? get_str('from') : substr($today, 0, 8) . '01';
    $to = valid_iso_date(get_str('to')) ? get_str('to') : $today;
    if ($to < $from) [$from, $to] = [$to, $from];
    if ((strtotime($to) - strtotime($from)) / 86400 > 3700) throw new AppError('ช่วงวันที่ยาวเกินไป (ไม่เกิน 10 ปี)', 422);
    $cid = get_int('customer_id') ?: null;
    $pid = get_int('product_id') ?: null;
    $tab = in_array(get_str('tab'), ['summary', 'documents', 'products', 'customers', 'materials'], true) ? get_str('tab') : 'summary';
    page('sales_report', ['from' => $from, 'to' => $to, 'customer_id' => $cid, 'product_id' => $pid, 'tab' => $tab, 'r' => sales_report($from, $to, $cid, $pid),
        'customers' => all('SELECT id, name FROM customers ORDER BY name'), 'products' => all('SELECT id, name, code FROM products ORDER BY name')], 'รายงานการขาย');
}

function ctl_settings(): never
{
    $u = require_user();
    $tab = in_array(get_str('tab'), ['company', 'bank', 'docs', 'account'], true) ? get_str('tab') : 'company';
    page('settings', ['s' => settings(true), 'tab' => $tab, 'isAdmin' => $u['role'] === 'admin', 'user' => $u], 'ตั้งค่า');
}
