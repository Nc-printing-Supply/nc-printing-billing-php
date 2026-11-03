<?php
declare(strict_types=1);

const CLAIM_WINDOW_MONTHS = 6;

function period_of(string $iso): string { return substr($iso, 0, 7); }

function month_diff(string $a, string $b): int
{
    [$ay, $am] = array_map('intval', explode('-', $a));
    [$by, $bm] = array_map('intval', explode('-', $b));
    return ($by - $ay) * 12 + ($bm - $am);
}

function add_months(string $period, int $n): string
{
    [$y, $m] = array_map('intval', explode('-', $period));
    $t = $y * 12 + ($m - 1) + $n;
    return sprintf('%04d-%02d', intdiv($t, 12), $t % 12 + 1);
}

/** Input VAT may be claimed in the invoice month or the following 6 months (ม.82/3). */
function claim_period_error(string $invoiceDate, string $period): ?string
{
    $d = month_diff(period_of($invoiceDate), $period);
    if ($d < 0) return 'เดือนภาษีต้องไม่ก่อนเดือนที่ออกใบกำกับภาษี';
    if ($d > CLAIM_WINDOW_MONTHS) return 'ใช้สิทธิ์ภาษีซื้อได้ภายใน ' . CLAIM_WINDOW_MONTHS . ' เดือนนับจากเดือนที่ออกใบกำกับภาษี';
    return null;
}

function period_label(string $period): string
{
    [$y, $m] = array_map('intval', explode('-', $period));
    return thai_month($m) . ' ' . ($y + 543);
}

function vat_from_base(int $base, int $rateBp): int { return div_round_half_up($base * $rateBp, 10000); }

/** stock level: out | low | ok */
function stock_level(int $balanceMilli, int $minMilli): string
{
    if ($balanceMilli <= 0) return 'out';
    if ($minMilli > 0 && $balanceMilli <= $minMilli) return 'low';
    return 'ok';
}
const LEVEL_LABEL = ['out' => 'หมด', 'low' => 'ใกล้หมด', 'ok' => 'ปกติ'];
const STOCK_KIND_LABEL = ['receive' => 'รับเข้า', 'issue' => 'จ่ายออก', 'adjust' => 'ปรับยอด'];
const STOCK_PREFIX = ['receive' => 'GR', 'issue' => 'GI', 'adjust' => 'AJ'];
const PO_STATUS_LABEL = ['draft' => 'ฉบับร่าง', 'ordered' => 'สั่งซื้อแล้ว', 'closed' => 'ปิดแล้ว', 'cancelled' => 'ยกเลิก'];
const RECEIVE_LABEL = ['none' => 'รอรับของ', 'partial' => 'รับบางส่วน', 'full' => 'รับครบแล้ว'];
