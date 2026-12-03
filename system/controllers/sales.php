<?php
declare(strict_types=1);

function register_routes_sales(Router $r): void
{
    $r->get('/app', 'ctl_dashboard');
    foreach (DOC_META as $type => $m) $r->get('/app/' . $m['path'], fn() => ctl_documents_list($type));
    $r->get('/app/documents/new', 'ctl_document_new');
    $r->get('/app/documents/{id}', fn($id) => ctl_document_view(id_param($id)));
    $r->get('/app/documents/{id}/edit', fn($id) => ctl_document_edit(id_param($id)));
    $r->get('/print/document/{id}', fn($id) => ctl_print_document(id_param($id)));
    $r->get('/app/customers', 'ctl_customers');
    $r->get('/app/products', 'ctl_products');
    $r->get('/app/payments', 'ctl_payments');
    $r->get('/media/{id}', fn($id) => ctl_media(id_param($id)));

    $r->get('/api/documents/next-number', 'api_next_number');
    $r->post('/api/documents', fn() => api_doc_save(null));
    $r->post('/api/documents/{id}', fn($id) => api_doc_save(id_param($id)));
    $r->post('/api/documents/{id}/duplicate', fn($id) => api_json(fn($u) => duplicate_document(id_param($id), (int)$u['id'])));
    $r->post('/api/documents/{id}/status', fn($id) => api_doc_status(id_param($id)));
    $r->post('/api/documents/{id}/delete', fn($id) => api_ok(fn() => delete_document(id_param($id))));
    $r->post('/api/documents/{id}/payments', fn($id) => api_json(fn($u) => add_payment(id_param($id), json_body(), (int)$u['id'])));
    $r->post('/api/payments/{id}/delete', fn($id) => api_ok(fn() => delete_payment(id_param($id))));
    $r->post('/api/customers', fn() => api_json(fn() => party_save('customers', null, json_body())));
    $r->post('/api/customers/{id}', fn($id) => api_json(fn() => party_save('customers', id_param($id), json_body())));
    $r->post('/api/customers/{id}/delete', fn($id) => api_ok(fn() => party_delete('customers', id_param($id))));
    $r->post('/api/products', fn() => api_json(fn() => save_product(null, json_body())));
    $r->post('/api/products/{id}', fn($id) => api_json(fn() => save_product(id_param($id), json_body())));
    $r->post('/api/products/{id}/delete', fn($id) => api_ok(fn() => delete_product(id_param($id))));
    $r->post('/api/images', fn() => api_json(fn($u) => save_image(json_body(), (int)$u['id'])));
}

function ctl_dashboard(): never
{
    require_user();
    $today = today_iso();
    $year = get_int('year') ?? (int)substr($today, 0, 4);
    $month = isset($_GET['month']) ? (get_int('month') ?: null) : (int)substr($today, 5, 2);
    if ($month !== null && ($month < 1 || $month > 12)) $month = null;
    page('dashboard', ['d' => dashboard($year, $month), 'year' => $year, 'month' => $month], 'ภาพรวม');
}

function ctl_documents_list(string $type): never
{
    require_user();
    $f = ['type' => $type, 'q' => get_str('q'), 'customer_id' => get_int('customer_id'), 'status' => get_str('status'), 'from' => get_str('from'), 'to' => get_str('to'), 'page' => get_int('page') ?? 1];
    foreach (['from', 'to'] as $k) if ($f[$k] !== '' && !valid_iso_date($f[$k])) $f[$k] = '';
    page('documents_list', ['type' => $type, 'f' => $f, 'data' => list_documents($f), 'customers' => all('SELECT id, name FROM customers ORDER BY name')], DOC_META[$type]['label']);
}

/** Data the editor needs besides the document itself. */
function editor_context(): array
{
    return [
        'customers' => all('SELECT id, code, name, tax_id, branch, address, contact, phone FROM customers ORDER BY name'),
        'products' => array_map(fn($p) => ['id' => (int)$p['id'], 'code' => $p['code'], 'name' => $p['name'], 'unit' => $p['unit'], 'price' => (int)$p['price'],
            'description' => $p['description'], 'category' => $p['category'], 'track_stock' => $p['track_stock'], 'balance_milli' => (int)$p['balance_milli'],
            'components' => $p['components'], 'image_id' => $p['image_id'] !== null ? (int)$p['image_id'] : null], list_products('', true)),
    ];
}

function ctl_document_new(): never
{
    require_user();
    $type = in_array($_GET['type'] ?? '', DOC_TYPES, true) ? $_GET['type'] : 'QT';
    $from = get_int('from');
    if (is_note($type) && !$from) {
        $sources = all('SELECT x.id, x.doc_type, x.doc_no, x.cust_name, x.issue_date, x.total FROM (' . doc_select_sql() . ") x
                        WHERE x.status NOT IN ('draft','void') AND (x.doc_type = 'TX' OR (x.is_sale_root = 1 AND x.doc_type IN ('IV','RE'))) ORDER BY x.issue_date DESC, x.id DESC LIMIT 300");
        page('note_source', ['type' => $type, 'sources' => $sources], 'สร้าง' . DOC_META[$type]['label']);
    }
    $s = settings();
    if ($from) {
        $doc = draft_from($from, $type);
        $meta = ['status' => 'draft', 'paid' => 0, 'source_no' => $doc['source_doc_no'], 'orig_value' => $doc['orig_value']];
    } else {
        $today = today_iso();
        $doc = ['doc_type' => $type, 'doc_no' => '', 'issue_date' => $today, 'due_date' => in_array($type, ['IV', 'QT'], true) ? add_days_iso($today, 30) : null, 'reference' => '',
            'customer_id' => null, 'cust_name' => '', 'cust_tax_id' => '', 'cust_branch' => '', 'cust_address' => '', 'cust_contact' => '', 'cust_phone' => '',
            'vat_mode' => $s['default_vat_mode'], 'vat_rate_bp' => $s['default_vat_rate_bp'], 'discount' => 0, 'deposit' => 0, 'notes' => $s['default_notes'][$type] ?? '',
            'source_id' => null, 'reason' => '', 'items' => [['product_id' => null, 'description' => '', 'qty_milli' => 1000, 'unit' => '', 'unit_price' => 0, 'discount' => 0]]];
        if ($cid = get_int('customer')) {
            $c = one('SELECT * FROM customers WHERE id = ?', [$cid]);
            if ($c) $doc = array_merge($doc, ['customer_id' => (int)$c['id'], 'cust_name' => $c['name'], 'cust_tax_id' => $c['tax_id'], 'cust_branch' => $c['branch'],
                'cust_address' => $c['address'], 'cust_contact' => $c['contact'], 'cust_phone' => $c['phone']]);
        }
        $meta = ['status' => 'draft', 'paid' => 0, 'source_no' => null, 'orig_value' => null];
    }
    page('document_editor', ['mode' => 'new', 'id' => null, 'doc' => $doc, 'meta' => $meta, 'next_no' => peek_next_number($type, $doc['issue_date'])] + editor_context(), 'สร้าง' . DOC_META[$type]['label']);
}

function ctl_document_edit(int $id): never
{
    require_user();
    $d = get_document($id);
    if ($d['status'] === 'void') throw new AppError('เอกสารนี้ถูกยกเลิกแล้ว ไม่สามารถแก้ไขได้', 409);
    $doc = draft_from($id);
    $doc['doc_no'] = $d['doc_no'];
    $doc['issue_date'] = $d['issue_date'];
    $doc['due_date'] = $d['due_date'];
    $doc['reference'] = $d['reference'];
    $doc['notes'] = $d['notes'];
    $meta = ['status' => $d['status'], 'paid' => (int)$d['paid'], 'source_no' => $d['source']['doc_no'] ?? null, 'orig_value' => $d['orig_value'] !== null ? (int)$d['orig_value'] : null];
    page('document_editor', ['mode' => 'edit', 'id' => $id, 'doc' => $doc, 'meta' => $meta, 'next_no' => ''] + editor_context(), 'แก้ไข' . DOC_META[$d['doc_type']]['label']);
}

function ctl_document_view(int $id): never
{
    require_user();
    $d = get_document($id);
    page('document_view', ['d' => $d, 'co' => settings()], DOC_META[$d['doc_type']]['label'] . ' ' . $d['doc_no']);
}

function ctl_print_document(int $id): never
{
    require_user();
    $d = get_document($id);
    $copy = ($_GET['copy'] ?? '') === '1';
    echo render('print/page', ['title' => $d['doc_no'], 'auto' => ($_GET['auto'] ?? '') === '1',
        'links' => [$copy ? 'แสดงต้นฉบับ' : 'แสดงสำเนา' => url("/print/document/$id", ($copy ? [] : ['copy' => 1]) + array_intersect_key($_GET, ['prices' => 1]))],
        'body' => render('partials/print_document', ['d' => $d, 'co' => settings(), 'copy' => $copy, 'prices' => !($d['doc_type'] === 'DO' && ($_GET['prices'] ?? '') === '0')])]);
    exit;
}

function api_next_number(): never
{
    require_user();
    $type = $_GET['type'] ?? '';
    if (!in_array($type, DOC_TYPES, true)) throw new AppError('ประเภทเอกสารไม่ถูกต้อง');
    $date = valid_iso_date($_GET['date'] ?? '') ? $_GET['date'] : today_iso();
    json_out(['doc_no' => peek_next_number($type, $date)]);
}

function api_doc_save(?int $id): never
{
    $u = require_user();
    $in = validate_document(json_body());
    json_out($id ? update_document($id, $in) : create_document($in, (int)$u['id']));
}

function api_doc_status(int $id): never
{
    require_user();
    $st = json_body()['status'] ?? '';
    if (!in_array($st, ['draft', 'issued', 'accepted', 'rejected', 'void'], true)) throw new AppError('สถานะไม่ถูกต้อง', 422);
    set_document_status($id, $st);
    json_out(['ok' => true]);
}

function ctl_customers(): never
{
    require_user();
    page('customers', ['rows' => list_customers(get_str('q')), 'q' => get_str('q')], 'ลูกค้า');
}

function ctl_products(): never
{
    require_user();
    page('products', ['rows' => list_products(get_str('q')), 'all' => list_products(), 'q' => get_str('q')], 'สินค้า/บริการ');
}

function ctl_payments(): never
{
    require_user();
    $f = ['q' => get_str('q'), 'from' => valid_iso_date(get_str('from')) ? get_str('from') : '', 'to' => valid_iso_date(get_str('to')) ? get_str('to') : '',
        'method' => array_key_exists(get_str('method'), METHOD_LABEL) ? get_str('method') : ''];
    page('payments', ['rows' => list_payments($f), 'f' => $f], 'รายการรับชำระ');
}

/** Image file for signed-in users; ids never change content, so the browser may keep it. */
function ctl_media(int $id): never
{
    require_user();
    $img = image_path($id, ($_GET['thumb'] ?? '') === '1');
    if (!$img || !is_file($img['path'])) { http_response_code(404); exit; }
    header('Content-Type: ' . $img['mime']);
    header('Content-Length: ' . filesize($img['path']));
    header('Cache-Control: private, max-age=31536000, immutable');
    readfile($img['path']);
    exit;
}
