<?php
declare(strict_types=1);

/** Settings row for a fresh install (address, tax ID, logo and bank are left for the owner to fill in). */
function seed_defaults(array $v): void
{
    q('INSERT INTO settings (id, company_name, brand_name, business_desc, address, phone, logo_data_url, bank_accounts, doc_formats, default_notes)
       VALUES (1, ?, ?, ?, "", ?, "", "[]", ?, ?)', [
        $v['company_name'] ?? '', $v['brand_name'] ?? 'NC Printing Supply', 'งานพิมพ์ สกรีนเสื้อผ้า สติกเกอร์ และป้ายโฆษณา', $v['phone'] ?? '',
        json_encode(default_formats(), JSON_UNESCAPED_UNICODE),
        json_encode(['QT' => "ยืนราคา 30 วัน · ชำระมัดจำ 50% ก่อนเริ่มงาน ส่วนที่เหลือชำระเมื่อส่งมอบงาน\nระยะเวลาผลิตประมาณ 5-7 วันทำการหลังอนุมัติแบบ",
            'DO' => 'กรุณาตรวจสอบสินค้าให้ครบถ้วนก่อนลงนามรับของ', 'IV' => 'กรุณาชำระเงินภายในวันครบกำหนด', 'RE' => 'ขอบคุณที่ใช้บริการ', 'TX' => 'ขอบคุณที่ใช้บริการ', 'CN' => '', 'DN' => ''], JSON_UNESCAPED_UNICODE),
    ]);
}
