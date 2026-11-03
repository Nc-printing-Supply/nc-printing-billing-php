<?php
declare(strict_types=1);

/*
 * Money is integer satang (1 baht = 100 satang), quantities are integer thousandths
 * ("milli") and VAT rates are basis points (7% = 700). Rounding is half-up, once per
 * line and once for VAT, so the screen, the database and the printout always agree.
 * Same rules as assets/js/money.js — keep them in step.
 */

/** Round a/b half-up (away from zero). */
function div_round_half_up(int $a, int $b): int
{
    if ($b === 0) throw new DivisionByZeroError();
    $neg = ($a < 0) !== ($b < 0);
    $a = abs($a);
    $b = abs($b);
    $q = intdiv($a * 2 + $b, $b * 2);
    return $neg ? -$q : $q;
}

/** Parse a decimal string into an integer scaled by 10^$scale. Returns null when not a number. */
function parse_decimal($input, int $scale): ?int
{
    $s = preg_replace('/[,\s฿]/u', '', trim((string)($input ?? '')));
    if ($s === '' || !preg_match('/^(-)?(\d*)(?:\.(\d*))?$/', $s, $m)) return null;
    $int = $m[2] ?? '';
    $frac = $m[3] ?? '';
    if ($int === '' && $frac === '') return null;
    if (strlen(ltrim($int, '0')) > 15) return null;
    $padded = substr($frac . str_repeat('0', $scale + 1), 0, $scale + 1);
    $v = (int)($int === '' ? '0' : $int) * (10 ** $scale) + (int)(substr($padded, 0, $scale) ?: '0');
    if ((int)$padded[$scale] >= 5) $v++; // half-up on the extra digit
    return ($m[1] ?? '') === '-' ? -$v : $v;
}

function parse_money($s): ?int { return parse_decimal($s, 2); }
function parse_qty($s): ?int { return parse_decimal($s, 3); }
function parse_rate($s): ?int { return parse_decimal($s, 2); }

function format_scaled(int $v, int $scale, int $minFrac, bool $grouping = true): string
{
    $neg = $v < 0;
    $abs = (string)abs($v);
    $abs = str_pad($abs, $scale + 1, '0', STR_PAD_LEFT);
    $int = substr($abs, 0, -$scale) ?: '0';
    $frac = substr($abs, -$scale);
    while (strlen($frac) > $minFrac && str_ends_with($frac, '0')) $frac = substr($frac, 0, -1);
    if ($grouping) $int = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $int);
    return ($neg ? '-' : '') . $int . ($frac !== '' ? '.' . $frac : '');
}

/** 123450 -> "1,234.50" */
function money(int|string|null $satang): string { return format_scaled((int)$satang, 2, 2); }
/** 123450 -> "1234.50" (for input fields) */
function money_input(int|string|null $satang): string { return format_scaled((int)$satang, 2, 2, false); }
/** 1500 -> "1.5" */
function qty(int|string|null $milli): string { return format_scaled((int)$milli, 3, 0); }
function qty_input(int|string|null $milli): string { return format_scaled((int)$milli, 3, 0, false); }
/** 700 -> "7" */
function rate(int|string|null $bp): string { return format_scaled((int)$bp, 2, 0, false); }

/** DECIMAL column string from MySQL ("-1.500") -> milli (-1500), without floats. */
function dec_to_milli($s): int { return parse_decimal((string)$s, 3) ?? 0; }
/** milli -> DECIMAL string for SQL ("1.500") */
function milli_to_dec(int $milli): string { return format_scaled($milli, 3, 3, false); }
