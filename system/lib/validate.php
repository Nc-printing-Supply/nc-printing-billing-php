<?php
declare(strict_types=1);

/**
 * Collects field errors in Thai while reading input; done() throws one AppError
 * (first message + every field) so forms can highlight all problems at once.
 */
final class V
{
    public array $errors = [];
    public function __construct(private array $in) {}

    private function err(string $k, string $msg): void { if (!isset($this->errors[$k])) $this->errors[$k] = $msg; }
    public function fail(string $k, string $msg): void { $this->err($k, $msg); }
    public function raw(string $k) { return $this->in[$k] ?? null; }

    public function str(string $k, string $label, int $max = 200, bool $required = false): string
    {
        $v = $this->in[$k] ?? '';
        if (!is_scalar($v)) $v = '';
        $v = trim((string)$v);
        if ($required && $v === '') $this->err($k, "กรุณากรอก$label");
        if (mb_strlen($v) > $max) $this->err($k, "{$label}ยาวเกิน $max ตัวอักษร");
        return $v;
    }

    public function taxId(string $k): string
    {
        $v = preg_replace('/[-\s]/', '', $this->str($k, 'เลขประจำตัวผู้เสียภาษี', 20));
        if ($v !== '' && !preg_match('/^\d{13}$/', $v)) $this->err($k, 'เลขประจำตัวผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก');
        return $v;
    }

    public function email(string $k): string
    {
        $v = $this->str($k, 'อีเมล', 190);
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $this->err($k, 'รูปแบบอีเมลไม่ถูกต้อง');
        return $v;
    }

    /** Integer (satang, milli, bp …) sent as a JSON number. */
    public function int(string $k, string $label, int $min = 0, int $max = 99_999_999_999, ?int $default = null): int
    {
        $v = $this->in[$k] ?? $default;
        if (!is_int($v) && !(is_float($v) && floor($v) == $v) && !(is_string($v) && preg_match('/^-?\d+$/', $v))) {
            $this->err($k, "{$label}ไม่ถูกต้อง");
            return 0;
        }
        $v = (int)$v;
        if ($v < $min) $this->err($k, $min === 0 ? "{$label}ต้องไม่ติดลบ" : "{$label}ต้องมากกว่า " . ($min - 1));
        if ($v > $max) $this->err($k, "{$label}สูงเกินไป");
        return $v;
    }

    public function intOrNull(string $k): ?int
    {
        $v = $this->in[$k] ?? null;
        if ($v === null || $v === '') return null;
        return is_numeric($v) ? (int)$v : null;
    }

    public function bool(string $k, bool $default = false): bool
    {
        $v = $this->in[$k] ?? $default;
        return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on';
    }

    public function date(string $k, string $label, bool $required = true): ?string
    {
        $v = $this->in[$k] ?? null;
        if ($v === null || $v === '') { if ($required) $this->err($k, "กรุณาระบุ$label"); return null; }
        if (!valid_iso_date($v)) { $this->err($k, "{$label}ไม่ถูกต้อง"); return null; }
        return $v;
    }

    public function enum(string $k, array $allowed, string $msg, ?string $default = null): string
    {
        $v = $this->in[$k] ?? $default;
        if (!in_array($v, $allowed, true)) { $this->err($k, $msg); return (string)($default ?? $allowed[0]); }
        return $v;
    }

    public function arr(string $k): array { $v = $this->in[$k] ?? []; return is_array($v) ? array_values($v) : []; }

    public function done(): void
    {
        if (!$this->errors) return;
        $n = count($this->errors);
        throw new AppError(reset($this->errors) . ($n > 1 ? " (และอีก " . ($n - 1) . " จุด)" : ''), 422, $this->errors);
    }
}
