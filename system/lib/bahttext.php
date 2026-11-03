<?php
declare(strict_types=1);

function _baht_group(string $n, bool $hasHigher): string
{
    $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
    $out = '';
    $len = strlen($n);
    for ($i = 0; $i < $len; $i++) {
        $d = (int)$n[$i];
        $pos = $len - $i - 1;
        if ($d === 0) continue;
        if ($pos === 1 && $d === 1) $out .= 'สิบ';
        elseif ($pos === 1 && $d === 2) $out .= 'ยี่สิบ';
        elseif ($pos === 0 && $d === 1 && ($hasHigher || ($len > 1 && trim(substr($n, 0, -1), '0') !== ''))) $out .= 'เอ็ด';
        else $out .= $digits[$d] . $units[$pos];
    }
    return $out;
}

function _baht_int(string $s): string
{
    $s = ltrim($s, '0');
    if ($s === '') return '';
    $groups = [];
    while (strlen($s) > 6) { array_unshift($groups, substr($s, -6)); $s = substr($s, 0, -6); }
    array_unshift($groups, $s);
    $out = '';
    foreach ($groups as $i => $g) $out .= _baht_group($g, $i > 0) . ($i < count($groups) - 1 ? 'ล้าน' : '');
    return $out;
}

/** 123450 satang -> "หนึ่งพันสองร้อยสามสิบสี่บาทห้าสิบสตางค์" */
function baht_text(int $satang): string
{
    $neg = $satang < 0;
    $abs = abs($satang);
    $baht = _baht_int((string)intdiv($abs, 100));
    $st = $abs % 100;
    $out = $baht !== '' ? $baht . 'บาท' : '';
    $out .= $st === 0 ? ($baht !== '' ? 'ถ้วน' : 'ศูนย์บาทถ้วน') : _baht_int((string)$st) . 'สตางค์';
    return ($neg ? 'ลบ' : '') . $out;
}
