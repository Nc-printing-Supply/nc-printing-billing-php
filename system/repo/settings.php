<?php
declare(strict_types=1);

function settings(bool $fresh = false): array
{
    static $s = null;
    if ($s !== null && !$fresh) return $s;
    $r = one('SELECT * FROM settings WHERE id = 1') ?? [];
    $formats = json_decode((string)($r['doc_formats'] ?? ''), true) ?: [];
    $notes = json_decode((string)($r['default_notes'] ?? ''), true) ?: [];
    $s = array_merge([
        'company_name' => '', 'brand_name' => 'NC Printing Supply', 'business_desc' => '', 'address' => '', 'tax_id' => '', 'branch' => '', 'phone' => '',
        'email' => '', 'website' => '', 'logo_data_url' => '', 'default_vat_mode' => 'exclusive', 'default_vat_rate_bp' => 700, 'sale_stock_mode' => 'block',
    ], $r);
    $s['default_vat_rate_bp'] = (int)$s['default_vat_rate_bp'];
    $s['bank_accounts'] = json_decode((string)($r['bank_accounts'] ?? '[]'), true) ?: [];
    $s['doc_formats'] = array_replace(default_formats(), array_intersect_key($formats, array_flip(DOC_TYPES)));
    $s['default_notes'] = array_replace(array_fill_keys(DOC_TYPES, ''), array_intersect_key($notes, array_flip(DOC_TYPES)));
    return $s;
}

function save_settings(array $in): array
{
    $v = new V($in);
    $d = [
        'company_name' => $v->str('company_name', 'ชื่อกิจการ', 200, true),
        'brand_name' => $v->str('brand_name', 'ชื่อแบรนด์', 100),
        'business_desc' => $v->str('business_desc', 'ประเภทธุรกิจ', 200),
        'address' => $v->str('address', 'ที่อยู่', 500),
        'tax_id' => $v->taxId('tax_id'),
        'branch' => $v->str('branch', 'สาขา', 50),
        'phone' => $v->str('phone', 'เบอร์โทร', 50),
        'email' => $v->email('email'),
        'website' => $v->str('website', 'เว็บไซต์', 200),
        'default_vat_mode' => $v->enum('default_vat_mode', ['none', 'exclusive', 'inclusive'], 'รูปแบบภาษีไม่ถูกต้อง'),
        'default_vat_rate_bp' => $v->int('default_vat_rate_bp', 'อัตราภาษี', 0, 10000),
        'sale_stock_mode' => $v->enum('sale_stock_mode', ['block', 'allow_negative', 'off'], 'การตัดสต็อกไม่ถูกต้อง', 'block'),
    ];
    $logo = (string)($in['logo_data_url'] ?? '');
    if ($logo !== '' && !preg_match('#^data:image/(png|jpeg|webp|svg\+xml);base64,#', $logo)) $v->fail('logo_data_url', 'ไฟล์โลโก้ต้องเป็น PNG, JPG, WEBP หรือ SVG');
    if (strlen($logo) > 1_500_000) $v->fail('logo_data_url', 'ไฟล์โลโก้ใหญ่เกินไป (ไม่เกิน 1 MB)');
    $banks = [];
    foreach ($v->arr('bank_accounts') as $i => $b) {
        $bv = new V(is_array($b) ? $b : []);
        $row = ['bank' => $bv->str('bank', 'ชื่อธนาคาร', 100, true), 'branch' => $bv->str('branch', 'สาขาธนาคาร', 100),
            'accountNo' => $bv->str('accountNo', 'เลขที่บัญชี', 30, true), 'accountName' => $bv->str('accountName', 'ชื่อบัญชี', 200, true)];
        foreach ($bv->errors as $k => $m) $v->fail("bank_accounts.$i.$k", $m);
        $banks[] = $row;
    }
    if (count($banks) > 5) $v->fail('bank_accounts', 'เพิ่มบัญชีธนาคารได้ไม่เกิน 5 บัญชี');
    $formats = [];
    $inF = is_array($in['doc_formats'] ?? null) ? $in['doc_formats'] : [];
    foreach (DOC_TYPES as $t) {
        $f = is_array($inF[$t] ?? null) ? $inF[$t] : default_formats()[$t];
        $prefix = trim((string)($f['prefix'] ?? ''));
        $pattern = trim((string)($f['pattern'] ?? ''));
        if (!preg_match('#^[A-Za-z0-9\-/]{0,10}$#', $prefix)) $v->fail("doc_formats.$t.prefix", 'ตัวนำหน้าใช้ได้เฉพาะ A-Z 0-9 - / ไม่เกิน 10 ตัว');
        if (!str_contains($pattern, '{SEQ}') || mb_strlen($pattern) > 60) $v->fail("doc_formats.$t.pattern", 'รูปแบบเลขที่ต้องมี {SEQ}');
        $formats[$t] = ['prefix' => $prefix, 'pattern' => $pattern, 'digits' => max(1, min(8, (int)($f['digits'] ?? 4))),
            'reset' => in_array($f['reset'] ?? '', ['monthly', 'yearly', 'never'], true) ? $f['reset'] : 'monthly'];
    }
    $notes = [];
    $inN = is_array($in['default_notes'] ?? null) ? $in['default_notes'] : [];
    foreach (DOC_TYPES as $t) $notes[$t] = mb_substr(trim((string)($inN[$t] ?? '')), 0, 2000);
    $v->done();
    q('UPDATE settings SET company_name=?, brand_name=?, business_desc=?, address=?, tax_id=?, branch=?, phone=?, email=?, website=?, logo_data_url=?,
       bank_accounts=?, default_vat_mode=?, default_vat_rate_bp=?, doc_formats=?, default_notes=?, sale_stock_mode=?, updated_at=NOW() WHERE id=1', [
        $d['company_name'], $d['brand_name'], $d['business_desc'], $d['address'], $d['tax_id'], $d['branch'], $d['phone'], $d['email'], $d['website'], $logo,
        json_encode($banks, JSON_UNESCAPED_UNICODE), $d['default_vat_mode'], $d['default_vat_rate_bp'], json_encode($formats, JSON_UNESCAPED_UNICODE),
        json_encode($notes, JSON_UNESCAPED_UNICODE), $d['sale_stock_mode'],
    ]);
    return settings(true);
}
