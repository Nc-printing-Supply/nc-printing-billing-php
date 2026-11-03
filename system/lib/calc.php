<?php
declare(strict_types=1);

/** Line amount = round(qty × unit price) − line discount, all in satang. */
function line_amount(int $qtyMilli, int $unitPrice, int $discount): int
{
    return div_round_half_up($qtyMilli * $unitPrice, 1000) - $discount;
}

/**
 * Document totals. $lines: [['qty_milli'=>, 'unit_price'=>, 'discount'=>], ...]
 * vat_mode: none | exclusive (prices exclude VAT) | inclusive (prices include VAT).
 */
function calculate(array $lines, int $billDiscount, string $vatMode, int $vatRateBp, int $deposit): array
{
    $amounts = array_map(fn($l) => line_amount((int)$l['qty_milli'], (int)$l['unit_price'], (int)$l['discount']), $lines);
    $subtotal = array_sum($amounts);
    $after = $subtotal - $billDiscount;
    $vat = 0;
    $base = $after;
    $total = $after;
    if ($vatMode === 'exclusive') {
        $vat = div_round_half_up($after * $vatRateBp, 10000);
        $total = $after + $vat;
    } elseif ($vatMode === 'inclusive') {
        $vat = div_round_half_up($after * $vatRateBp, 10000 + $vatRateBp);
        $base = $after - $vat;
    }
    return [
        'line_amounts' => $amounts, 'subtotal' => $subtotal, 'discount' => $billDiscount, 'after_discount' => $after,
        'vat_base' => $base, 'vat' => $vat, 'total' => $total, 'deposit' => $deposit, 'amount_due' => $total - $deposit,
    ];
}
