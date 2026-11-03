<?php
declare(strict_types=1);

/* Customers and vendors share the same fields; $table is 'customers' or 'vendors'. */

function party_noun(string $table): string { return $table === 'vendors' ? 'ผู้จำหน่าย' : 'ลูกค้า'; }

function party_next_code(string $table): string
{
    $prefix = $table === 'vendors' ? 'V' : 'C';
    $n = (int)scalar("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 2) AS UNSIGNED)), 0) + 1 FROM $table WHERE code REGEXP ?", ["^{$prefix}[0-9]+$"]);
    return $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

function party_validate(string $table, array $in): array
{
    $noun = party_noun($table);
    $v = new V($in);
    $d = [
        'code' => $v->str('code', "รหัส$noun", 30),
        'name' => $v->str('name', "ชื่อ$noun", 200, true),
        'tax_id' => $v->taxId('tax_id'),
        'branch' => $v->str('branch', 'สาขา', 50),
        'address' => $v->str('address', 'ที่อยู่', 500),
        'contact' => $v->str('contact', 'ชื่อผู้ติดต่อ', 100),
        'phone' => $v->str('phone', 'เบอร์โทร', 50),
        'email' => $v->email('email'),
        'note' => $v->str('note', 'หมายเหตุ', 1000),
    ];
    $v->done();
    return $d;
}

function party_save(string $table, ?int $id, array $in): array
{
    $d = party_validate($table, $in);
    if ($d['code'] === '') $d['code'] = party_next_code($table);
    if (scalar("SELECT 1 FROM $table WHERE LOWER(code) = LOWER(?) AND id <> ?", [$d['code'], $id ?? 0]))
        throw new AppError('รหัส ' . $d['code'] . ' ถูกใช้แล้ว', 409, ['code' => 'รหัสนี้ถูกใช้แล้ว']);
    $vals = [$d['code'], $d['name'], $d['tax_id'], $d['branch'], $d['address'], $d['contact'], $d['phone'], $d['email'], $d['note']];
    if ($id) {
        if (!scalar("SELECT 1 FROM $table WHERE id = ?", [$id])) throw not_found(party_noun($table));
        q("UPDATE $table SET code=?, name=?, tax_id=?, branch=?, address=?, contact=?, phone=?, email=?, note=?, updated_at=NOW() WHERE id=?", [...$vals, $id]);
    } else {
        q("INSERT INTO $table (code, name, tax_id, branch, address, contact, phone, email, note) VALUES (?,?,?,?,?,?,?,?,?)", $vals);
        $id = last_id();
    }
    return one("SELECT * FROM $table WHERE id = ?", [$id]);
}

function list_customers(string $q = ''): array
{
    $like = '%' . $q . '%';
    return all(
        "SELECT c.*,
           (SELECT COUNT(*) FROM documents d WHERE d.customer_id = c.id AND d.status <> 'void') AS doc_count,
           (SELECT CAST(COALESCE(SUM(GREATEST(x.net_due - x.paid, 0)), 0) AS SIGNED) FROM (" . doc_select_sql() . ") x
              WHERE x.customer_id = c.id AND x.pay_status IN ('unpaid','partial','overdue')) AS outstanding
         FROM customers c
         WHERE ? = '' OR c.name LIKE ? OR c.code LIKE ? OR c.tax_id LIKE ? OR c.phone LIKE ? OR c.contact LIKE ?
         ORDER BY c.name LIMIT 1000",
        [$q, $like, $like, $like, $like, $like]
    );
}

function list_vendors(string $q = ''): array
{
    $like = '%' . $q . '%';
    return all(
        "SELECT v.*, (SELECT COUNT(*) FROM purchases p WHERE p.vendor_id = v.id) AS purchase_count,
           (SELECT CAST(COALESCE(SUM(p.total), 0) AS SIGNED) FROM purchases p WHERE p.vendor_id = v.id AND p.paid = 0) AS unpaid
         FROM vendors v
         WHERE ? = '' OR v.name LIKE ? OR v.code LIKE ? OR v.tax_id LIKE ? OR v.phone LIKE ?
         ORDER BY v.name LIMIT 1000",
        [$q, $like, $like, $like, $like]
    );
}

function party_delete(string $table, int $id): void
{
    $n = $table === 'vendors'
        ? (int)scalar('SELECT COUNT(*) FROM purchases WHERE vendor_id = ?', [$id]) + (int)scalar('SELECT COUNT(*) FROM purchase_orders WHERE vendor_id = ?', [$id])
        : (int)scalar('SELECT COUNT(*) FROM documents WHERE customer_id = ?', [$id]);
    if ($n > 0) throw new AppError('ลบไม่ได้ เพราะ' . party_noun($table) . "รายนี้มีเอกสารอยู่ $n ฉบับ", 409);
    if (!q("DELETE FROM $table WHERE id = ?", [$id])->rowCount()) throw not_found(party_noun($table));
}
