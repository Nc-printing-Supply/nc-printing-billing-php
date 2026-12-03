<?php
declare(strict_types=1);

const DOC_TYPES = ['QT', 'DO', 'IV', 'RE', 'TX', 'CN', 'DN'];
const CREATABLE_TYPES = ['QT', 'DO', 'IV', 'RE', 'TX'];

const DOC_META = [
    'QT' => ['label' => 'ใบเสนอราคา', 'title' => 'ใบเสนอราคา', 'title_en' => 'QUOTATION', 'path' => 'quotations', 'convert_to' => ['DO', 'IV', 'TX', 'RE']],
    // delivery note: proof of delivery, not a sale (no payment, no VAT report, no stock cut — the invoice does that)
    'DO' => ['label' => 'ใบส่งของ', 'title' => 'ใบส่งของ', 'title_en' => 'DELIVERY NOTE', 'path' => 'delivery-notes', 'convert_to' => ['IV', 'TX', 'RE']],
    'IV' => ['label' => 'ใบแจ้งหนี้', 'title' => 'ใบแจ้งหนี้ / ใบวางบิล', 'title_en' => 'INVOICE', 'path' => 'invoices', 'convert_to' => ['DO', 'TX', 'CN', 'DN']],
    'RE' => ['label' => 'ใบเสร็จรับเงิน', 'title' => 'ใบเสร็จรับเงิน', 'title_en' => 'RECEIPT', 'path' => 'receipts', 'convert_to' => ['CN', 'DN']],
    'TX' => ['label' => 'ใบกำกับภาษี', 'title' => 'ใบกำกับภาษี / ใบเสร็จรับเงิน', 'title_en' => 'TAX INVOICE / RECEIPT', 'path' => 'tax-invoices', 'convert_to' => ['DO', 'CN', 'DN']],
    'CN' => ['label' => 'ใบลดหนี้', 'title' => 'ใบลดหนี้', 'title_en' => 'CREDIT NOTE', 'path' => 'credit-notes', 'convert_to' => []],
    'DN' => ['label' => 'ใบเพิ่มหนี้', 'title' => 'ใบเพิ่มหนี้', 'title_en' => 'DEBIT NOTE', 'path' => 'debit-notes', 'convert_to' => []],
];

const STATUS_LABEL = ['draft' => 'ฉบับร่าง', 'issued' => 'ออกแล้ว', 'accepted' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ', 'void' => 'ยกเลิก'];
const PAY_STATUS_LABEL = ['unpaid' => 'รอชำระ', 'partial' => 'ชำระบางส่วน', 'paid' => 'ชำระแล้ว', 'overdue' => 'เกินกำหนด'];
const METHOD_LABEL = ['cash' => 'เงินสด', 'transfer' => 'โอนเงิน', 'cheque' => 'เช็ค', 'card' => 'บัตรเครดิต', 'other' => 'อื่น ๆ'];
const VAT_MODE_LABEL = ['none' => 'ไม่คิดภาษี', 'exclusive' => 'แยกภาษี (ราคายังไม่รวม VAT)', 'inclusive' => 'รวมภาษี (ราคารวม VAT แล้ว)'];

const NOTE_REASONS = [
    'CN' => ['รับคืนสินค้าที่ชำรุดหรือไม่ตรงตามที่ตกลง', 'ลดราคาเนื่องจากสินค้า/งานพิมพ์ผิดพลาด', 'คำนวณราคาสินค้าสูงกว่าที่เป็นจริง', 'ให้ส่วนลดหลังออกใบกำกับภาษี', 'ยกเลิกบริการบางส่วน'],
    'DN' => ['เพิ่มราคาสินค้า/บริการเนื่องจากส่งมอบเกินกว่าที่ตกลง', 'คำนวณราคาต่ำกว่าที่เป็นจริง', 'เพิ่มงานหรือแก้ไขงานตามที่ลูกค้าขอ'],
];

function is_note(string $t): bool { return $t === 'CN' || $t === 'DN'; }

/** Documents that are not a sale themselves: quotations and delivery notes. */
function is_pre_sale(string $t): bool { return $t === 'QT' || $t === 'DO'; }

function doc_type_from_path(string $p): ?string
{
    foreach (DOC_META as $t => $m) if ($m['path'] === $p) return $t;
    return null;
}

function default_formats(): array
{
    $f = [];
    foreach (DOC_TYPES as $t) $f[$t] = ['prefix' => $t, 'pattern' => '{PREFIX}{YYYY}{MM}-{SEQ}', 'digits' => 4, 'reset' => 'monthly'];
    return $f;
}

function sequence_period(array $fmt, string $isoDate): string
{
    [$y, $m] = explode('-', $isoDate);
    return match ($fmt['reset']) { 'monthly' => "$y-$m", 'yearly' => $y, default => 'all' };
}

function format_doc_no(array $fmt, string $isoDate, int $seq): string
{
    [$y, $m, $d] = explode('-', substr($isoDate, 0, 10));
    $be = (string)((int)$y + 543);
    return strtr($fmt['pattern'], [
        '{PREFIX}' => $fmt['prefix'], '{YYYY}' => $y, '{YY}' => substr($y, 2), '{BBBB}' => $be, '{BB}' => substr($be, 2),
        '{MM}' => $m, '{DD}' => $d, '{SEQ}' => str_pad((string)$seq, (int)$fmt['digits'], '0', STR_PAD_LEFT),
    ]);
}

const TH_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const TH_MONTHS_FULL = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

/** "2026-10-22" -> "22/10/2569" */
function thai_date(?string $iso): string
{
    if (!$iso) return '-';
    [$y, $m, $d] = explode('-', substr($iso, 0, 10));
    return "$d/$m/" . ((int)$y + 543);
}

function thai_month(int $m): string { return TH_MONTHS_FULL[$m - 1]; }
function thai_month_short(int $m): string { return TH_MONTHS[$m - 1]; }

function today_iso(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d'); }

function add_days_iso(string $iso, int $days): string
{
    return (new DateTimeImmutable($iso))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

function valid_iso_date($s): bool
{
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    return checkdate($m, $d, $y);
}

/** Branch as printed in Revenue Department registers. */
function branch_label(?string $b): string
{
    $b = trim((string)$b);
    if ($b === '') return '';
    if (preg_match('/^0+$/', $b) || str_contains($b, 'ใหญ่')) return 'สำนักงานใหญ่';
    if (preg_match('/^\d+$/', $b)) return 'สาขาที่ ' . str_pad($b, 5, '0', STR_PAD_LEFT);
    return $b;
}

/** Payment tracking applies to quotations (deposit) and documents that are the sale itself. */
function can_receive_payment(array $d): bool
{
    return !in_array($d['status'], ['void', 'draft', 'rejected'], true) && ($d['doc_type'] === 'QT' || (int)$d['is_sale_root'] === 1);
}
