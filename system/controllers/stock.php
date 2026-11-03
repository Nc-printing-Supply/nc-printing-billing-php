<?php
declare(strict_types=1);

const PO_VARIANT = ['title' => 'ใบสั่งซื้อ', 'title_en' => 'PURCHASE ORDER', 'party_label' => 'ผู้ขาย / Supplier', 'due_label' => 'กำหนดส่งของ',
    'sign' => ['ผู้รับใบสั่งซื้อ (ผู้ขาย)', 'ผู้สั่งซื้อ'], 'show_bank' => false];

function register_routes_stock(Router $r): void
{
    $r->get('/app/stock', 'ctl_stock');
    $r->get('/app/stock/{id}', fn($id) => ctl_stock_card(id_param($id)));
    $r->get('/app/stock-moves', 'ctl_stock_moves');
    $r->get('/app/stock-moves/new', 'ctl_stock_form');
    $r->get('/app/stock-moves/{id}', fn($id) => ctl_stock_move(id_param($id)));
    $r->get('/app/purchase-orders', 'ctl_pos');
    $r->get('/app/purchase-orders/new', fn() => ctl_po_editor(null));
    $r->get('/app/purchase-orders/{id}', fn($id) => ctl_po_view(id_param($id)));
    $r->get('/app/purchase-orders/{id}/edit', fn($id) => ctl_po_editor(id_param($id)));
    $r->get('/print/po/{id}', fn($id) => ctl_print_po(id_param($id)));

    $r->post('/api/stock/txns', fn() => api_json(fn($u) => create_txn(json_body(), (int)$u['id'])));
    $r->post('/api/stock/txns/{id}/void', fn($id) => api_ok(fn() => void_txn(id_param($id))));
    $r->post('/api/stock/txns/{id}/images', fn($id) => api_ok(fn() => add_txn_image(id_param($id), json_body())));
    $r->post('/api/stock/txns/{id}/images/{img}/delete', fn($id, $img) => api_ok(fn() => remove_txn_image(id_param($id), id_param($img))));
    $r->post('/api/purchase-orders', fn() => api_json(fn($u) => save_po(null, json_body(), (int)$u['id'])));
    $r->post('/api/purchase-orders/{id}', fn($id) => api_json(fn($u) => save_po(id_param($id), json_body(), (int)$u['id'])));
    $r->post('/api/purchase-orders/{id}/status', fn($id) => api_ok(function () use ($id) {
        $st = json_body()['status'] ?? '';
        if (!in_array($st, ['draft', 'ordered', 'closed', 'cancelled'], true)) throw new AppError('สถานะไม่ถูกต้อง', 422);
        set_po_status(id_param($id), $st);
    }));
    $r->post('/api/purchase-orders/{id}/delete', fn($id) => api_ok(fn() => delete_po(id_param($id))));
    $r->post('/api/vendors', fn() => api_json(fn() => party_save('vendors', null, json_body())));
    $r->post('/api/vendors/{id}', fn($id) => api_json(fn() => party_save('vendors', id_param($id), json_body())));
}

function ctl_stock(): never
{
    require_user();
    $level = in_array(get_str('level'), ['alert', 'low', 'out', 'ok'], true) ? get_str('level') : '';
    page('stock', ['data' => list_stock(get_str('q'), $level), 'q' => get_str('q'), 'level' => $level], 'สต็อกคงเหลือ');
}

function ctl_stock_card(int $id): never
{
    require_user();
    page('stock_card', stock_card($id), 'บัตรคุมสต็อก');
}

function ctl_stock_moves(): never
{
    require_user();
    if ($open = get_int('open')) redirect(url("/app/stock-moves/$open"));
    $f = ['kind' => in_array(get_str('kind'), ['receive', 'issue', 'adjust'], true) ? get_str('kind') : '', 'q' => get_str('q'),
        'from' => valid_iso_date(get_str('from')) ? get_str('from') : '', 'to' => valid_iso_date(get_str('to')) ? get_str('to') : ''];
    page('stock_moves', ['rows' => list_txns($f), 'f' => $f], 'รับเข้า / จ่ายออก');
}

function ctl_stock_move(int $id): never
{
    require_user();
    page('stock_move', ['t' => get_txn($id)], 'รายการสต็อก');
}

function ctl_stock_form(): never
{
    require_user();
    $kind = in_array(get_str('kind'), ['receive', 'issue', 'adjust'], true) ? get_str('kind') : 'receive';
    $po = null;
    if ($poId = get_int('po')) {
        $po = get_po($poId);
        if ($po['status'] !== 'ordered') throw new AppError("ใบสั่งซื้อ {$po['po_no']} ต้องอยู่ในสถานะ \"สั่งซื้อแล้ว\" จึงจะรับของได้", 409);
        if (!array_filter($po['items'], fn($i) => $i['product_id'] && $i['received_milli'] < $i['qty_milli'])) throw new AppError("ใบสั่งซื้อ {$po['po_no']} รับของครบทุกรายการแล้ว", 409);
    }
    $products = array_map(fn($p) => ['id' => (int)$p['id'], 'code' => $p['code'], 'name' => $p['name'], 'unit' => $p['unit'], 'category' => $p['category'], 'cost' => (int)$p['cost'],
        'track_stock' => $p['track_stock'], 'balance_milli' => (int)$p['balance_milli'], 'image_id' => $p['image_id'] !== null ? (int)$p['image_id'] : null], list_products('', true));
    $docs = $kind === 'issue' ? all("SELECT id, doc_type, doc_no, cust_name, issue_date FROM documents WHERE doc_type <> 'RE' AND status <> 'void' ORDER BY issue_date DESC, id DESC LIMIT 200") : [];
    page('stock_form', ['kind' => $kind, 'po' => $po, 'product' => get_int('product'), 'products' => $products, 'docs' => $docs,
        'vendors' => all('SELECT id, code, name, tax_id FROM vendors ORDER BY name')], STOCK_KIND_LABEL[$kind]);
}

function ctl_pos(): never
{
    require_user();
    $f = ['q' => get_str('q'), 'status' => get_str('status'), 'from' => valid_iso_date(get_str('from')) ? get_str('from') : '', 'to' => valid_iso_date(get_str('to')) ? get_str('to') : ''];
    page('purchase_orders', ['rows' => list_pos($f), 'f' => $f], 'ใบสั่งซื้อ');
}

function ctl_po_editor(?int $id): never
{
    require_user();
    $s = settings();
    $products = array_map(fn($p) => ['id' => (int)$p['id'], 'code' => $p['code'], 'name' => $p['name'], 'unit' => $p['unit'], 'cost' => (int)$p['cost'], 'category' => $p['category'],
        'track_stock' => $p['track_stock'], 'balance_milli' => (int)$p['balance_milli'], 'min_stock_milli' => (int)$p['min_stock_milli']], list_products('', true));
    if ($id) {
        $po = get_po($id);
        if (!in_array($po['status'], ['draft', 'ordered'], true) || array_filter($po['receipts'], fn($r) => $r['status'] === 'posted'))
            throw new AppError('ใบสั่งซื้อนี้แก้ไขไม่ได้ (รับของแล้ว ปิด หรือยกเลิกแล้ว)', 409);
    } else {
        $today = today_iso();
        $items = [];
        if (get_int('reorder')) // pre-fill items that reached their reorder point
            foreach ($products as $p) if ($p['track_stock'] && $p['min_stock_milli'] > 0 && $p['balance_milli'] <= $p['min_stock_milli'])
                $items[] = ['product_id' => $p['id'], 'description' => $p['name'], 'unit' => $p['unit'], 'unit_price' => $p['cost'], 'discount' => 0, 'qty_milli' => max($p['min_stock_milli'] * 2 - $p['balance_milli'], 1000)];
        $po = ['status' => 'draft', 'vendor_id' => null, 'vendor_name' => '', 'vendor_tax_id' => '', 'vendor_branch' => '', 'vendor_address' => '', 'vendor_contact' => '', 'vendor_phone' => '',
            'order_date' => $today, 'expected_date' => add_days_iso($today, 7), 'reference' => '', 'vat_mode' => $s['default_vat_mode'], 'vat_rate_bp' => $s['default_vat_rate_bp'], 'discount' => 0,
            'notes' => '', 'items' => $items ?: [['product_id' => null, 'description' => '', 'unit' => '', 'unit_price' => 0, 'discount' => 0, 'qty_milli' => 1000]]];
    }
    page('po_editor', ['id' => $id, 'po' => $po, 'products' => $products, 'vendors' => all('SELECT id, code, name, tax_id, branch, address, contact, phone FROM vendors ORDER BY name')], $id ? 'แก้ไขใบสั่งซื้อ' : 'สร้างใบสั่งซื้อ');
}

/** A purchase order shaped like a document for the shared A4 template. */
function po_print_doc(array $po): array
{
    return ['doc_type' => 'QT', 'doc_no' => $po['po_no'], 'status' => $po['status'] === 'cancelled' ? 'void' : $po['status'], 'issue_date' => $po['order_date'], 'due_date' => $po['expected_date'],
        'reference' => $po['reference'], 'cust_name' => $po['vendor_name'], 'cust_tax_id' => $po['vendor_tax_id'], 'cust_branch' => $po['vendor_branch'], 'cust_address' => $po['vendor_address'],
        'cust_contact' => $po['vendor_contact'], 'cust_phone' => $po['vendor_phone'], 'vat_mode' => $po['vat_mode'], 'vat_rate_bp' => $po['vat_rate_bp'], 'subtotal' => $po['subtotal'],
        'discount' => $po['discount'], 'vat_base' => $po['vat_base'], 'vat' => $po['vat'], 'total' => $po['total'], 'deposit' => 0, 'notes' => $po['notes'], 'reason' => '', 'orig_value' => null,
        'items' => $po['items'], 'source' => null, 'receipt_payment' => null];
}

function ctl_po_view(int $id): never
{
    require_user();
    $po = get_po($id);
    page('po_view', ['po' => $po, 'html' => render('partials/print_document', ['d' => po_print_doc($po), 'co' => settings(), 'variant' => PO_VARIANT])], 'ใบสั่งซื้อ ' . $po['po_no']);
}

function ctl_print_po(int $id): never
{
    require_user();
    $po = get_po($id);
    echo render('print/page', ['title' => $po['po_no'], 'auto' => ($_GET['auto'] ?? '') === '1',
        'body' => render('partials/print_document', ['d' => po_print_doc($po), 'co' => settings(), 'variant' => PO_VARIANT])]);
    exit;
}
