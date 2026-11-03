<?php
declare(strict_types=1);
// Plain PHP unit tests: php tests/run.php
require __DIR__ . '/../system/lib/money.php';
require __DIR__ . '/../system/lib/calc.php';
require __DIR__ . '/../system/lib/bahttext.php';
require __DIR__ . '/../system/lib/domain.php';
require __DIR__ . '/../system/lib/tax.php';

$fail = 0; $n = 0;
function eq($got, $want, string $what): void {
    global $fail, $n; $n++;
    if ($got !== $want) { $fail++; echo "✗ $what: got " . var_export($got, true) . ", want " . var_export($want, true) . "\n"; }
}

// money parsing / formatting
eq(parse_money('1,234.56'), 123456, 'parse 1,234.56');
eq(parse_money('0.1'), 10, 'parse 0.1');
eq(parse_money('19.995'), 2000, 'half-up on parse');
eq(parse_money('abc'), null, 'invalid');
eq(parse_qty('1.5'), 1500, 'qty 1.5');
eq(money(123456), '1,234.56', 'format');
eq(money(-5), '-0.05', 'negative');
eq(dec_to_milli('-1.500'), -1500, 'decimal column');
eq(milli_to_dec(1500), '1.500', 'to decimal');
eq(rate(700), '7', 'rate');

// calculation (same cases as the TypeScript version)
$lines = [['qty_milli' => 3000, 'unit_price' => 33333, 'discount' => 0], ['qty_milli' => 1500, 'unit_price' => 25000, 'discount' => 5000]];
$r = calculate($lines, 0, 'none', 700, 0);
eq($r['subtotal'], 132499, 'no vat subtotal'); eq($r['total'], 132499, 'no vat total');
$r = calculate($lines, 2499, 'exclusive', 700, 50000);
eq($r['after_discount'], 130000, 'after discount'); eq($r['vat'], 9100, 'vat 7%'); eq($r['total'], 139100, 'total'); eq($r['amount_due'], 89100, 'due');
$r = calculate([['qty_milli' => 1000, 'unit_price' => 10700, 'discount' => 0]], 0, 'inclusive', 700, 0);
eq($r['vat'], 700, 'inclusive vat'); eq($r['vat_base'], 10000, 'inclusive base');
eq(calculate([['qty_milli' => 1000, 'unit_price' => 50, 'discount' => 0]], 0, 'exclusive', 700, 0)['vat'], 4, 'vat half-up');
eq(calculate([['qty_milli' => 1500, 'unit_price' => 33333, 'discount' => 50]], 0, 'none', 0, 0)['total'], 49950, '1.5 x 333.33 - 0.50');

// baht text
foreach ([[0, 'ศูนย์บาทถ้วน'], [100, 'หนึ่งบาทถ้วน'], [1100, 'สิบเอ็ดบาทถ้วน'], [2100, 'ยี่สิบเอ็ดบาทถ้วน'], [10100, 'หนึ่งร้อยเอ็ดบาทถ้วน'],
    [123450, 'หนึ่งพันสองร้อยสามสิบสี่บาทห้าสิบสตางค์'], [100000000, 'หนึ่งล้านบาทถ้วน'], [110100000, 'หนึ่งล้านหนึ่งแสนหนึ่งพันบาทถ้วน'],
    [100000100, 'หนึ่งล้านเอ็ดบาทถ้วน'], [25, 'ยี่สิบห้าสตางค์']] as [$v, $t]) eq(baht_text($v), $t, "baht $v");

// tax rules
eq(month_diff('2026-10', '2027-01'), 3, 'month diff'); eq(add_months('2026-11', 2), '2027-01', 'add months');
eq(claim_period_error('2026-10-31', '2027-04'), null, 'within 6 months');
eq(claim_period_error('2026-10-31', '2027-05') !== null, true, 'over 6 months');
eq(period_label('2026-10'), 'ตุลาคม 2569', 'period label');
eq(stock_level(0, 5000), 'out', 'out'); eq(stock_level(5000, 5000), 'low', 'low'); eq(stock_level(5001, 5000), 'ok', 'ok');
eq(format_doc_no(default_formats()['IV'], '2026-10-22', 7), 'IV202610-0007', 'doc no');
eq(branch_label('1'), 'สาขาที่ 00001', 'branch'); eq(thai_date('2026-10-22'), '22/10/2569', 'thai date');

echo $fail ? "\n$fail / $n FAILED\n" : "✓ $n tests passed\n";
exit($fail ? 1 : 0);
