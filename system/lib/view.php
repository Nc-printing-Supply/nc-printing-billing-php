<?php
declare(strict_types=1);

/** Render a template from system/views with variables; returns HTML. */
function render(string $template, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/views/' . $template . '.php';
    return (string)ob_get_clean();
}

/** Render a page inside the app shell (sidebar + topbar). */
function page(string $template, array $vars = [], string $title = ''): never
{
    $content = render('pages/' . $template, $vars);
    echo render('layout', ['content' => $content, 'title' => $title, 'user' => current_user(), 'settings' => settings()]);
    exit;
}

function cx(...$c): string { return implode(' ', array_filter($c, fn($x) => $x !== false && $x !== null && $x !== '')); }

function badge(string $text, string $color = 'gray'): string
{
    $map = ['gray' => 'bg-gray-100 text-gray-600', 'blue' => 'bg-brand-50 text-brand-700', 'green' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700', 'red' => 'bg-red-50 text-red-600', 'violet' => 'bg-violet-50 text-violet-700'];
    return '<span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-[12px] font-medium ' . ($map[$color] ?? $map['gray']) . '">' . e($text) . '</span>';
}

/** Status badge for a document row (needs doc_type, status, pay_status). */
function status_badge(array $d): string
{
    if ($d['status'] === 'void') return '<span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-[12px] text-gray-500 line-through">ยกเลิก</span>';
    if ($d['status'] === 'draft') return badge('ฉบับร่าง');
    $pay = $d['pay_status'] ?? null;
    if ($d['doc_type'] === 'QT') {
        $colors = ['issued' => 'blue', 'accepted' => 'green', 'rejected' => 'red'];
        $label = $d['status'] === 'issued' ? 'รออนุมัติ' : STATUS_LABEL[$d['status']];
        $b = badge($label, $colors[$d['status']] ?? 'gray');
        if ($pay) $b .= ' ' . badge($pay === 'paid' ? 'รับมัดจำครบ' : 'รับมัดจำแล้ว', 'violet');
        return $b;
    }
    if ($d['doc_type'] === 'DO') return badge('ส่งของแล้ว', 'green');
    if ($pay) return badge(PAY_STATUS_LABEL[$pay], ['unpaid' => 'amber', 'partial' => 'violet', 'paid' => 'green', 'overdue' => 'red'][$pay]);
    return badge(STATUS_LABEL[$d['status']] ?? $d['status'], 'blue');
}

/** Inline SVG icon (24×24 stroke paths, same set as the original app). */
function icon(string $name, string $class = 'h-5 w-5'): string
{
    static $paths = null;
    $paths ??= require APP_ROOT . '/lib/icons.php';
    $d = $paths[$name] ?? $paths['info'];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="' . e($class) . '" aria-hidden="true"><path d="' . $d . '"/></svg>';
}

function empty_state(string $title, string $desc = '', string $action = '', string $icon = 'inbox'): string
{
    return '<div class="flex flex-col items-center justify-center px-4 py-14 text-center"><div class="mb-3 rounded-full bg-gray-100 p-3 text-gray-400">' . icon($icon, 'h-7 w-7')
        . '</div><p class="font-semibold text-gray-700">' . e($title) . '</p>' . ($desc ? '<p class="mt-1 max-w-sm text-[13px] text-muted">' . e($desc) . '</p>' : '')
        . ($action ? '<div class="mt-4">' . $action . '</div>' : '') . '</div>';
}

/** Simple pager links preserving the current query string. */
function pager(int $page, int $pageSize, int $count): string
{
    $pages = max(1, (int)ceil($count / $pageSize));
    $q = $_GET;
    $link = function (int $p, string $label, bool $disabled) use ($q) {
        $q['page'] = $p;
        $cls = 'inline-flex h-7 items-center rounded-md border border-line bg-white px-2.5 text-[13px]';
        return $disabled ? '<span class="' . $cls . ' opacity-50">' . $label . '</span>' : '<a class="' . $cls . ' hover:bg-gray-50" href="?' . e(http_build_query($q)) . '">' . $label . '</a>';
    };
    $from = $count ? ($page - 1) * $pageSize + 1 : 0;
    return '<div class="flex items-center justify-between px-3 py-2.5 text-[13px] text-muted"><span>แสดง ' . $from . '–' . min($page * $pageSize, $count) . ' จาก ' . $count . '</span><div class="flex items-center gap-1">'
        . $link($page - 1, '‹ ก่อนหน้า', $page <= 1) . '<span class="px-2">หน้า ' . $page . '/' . $pages . '</span>' . $link($page + 1, 'ถัดไป ›', $page >= $pages) . '</div></div>';
}

function stock_badge(string $level): string { return badge(LEVEL_LABEL[$level] ?? $level, ['out' => 'red', 'low' => 'amber', 'ok' => 'green'][$level] ?? 'gray'); }

function po_badge(string $status, string $receive): string
{
    if ($status === 'ordered') return badge(RECEIVE_LABEL[$receive] ?? $receive, ['full' => 'green', 'partial' => 'violet'][$receive] ?? 'amber');
    if ($status === 'cancelled') return '<span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-[12px] text-gray-500 line-through">' . PO_STATUS_LABEL['cancelled'] . '</span>';
    return badge(PO_STATUS_LABEL[$status] ?? $status, $status === 'closed' ? 'blue' : 'gray');
}

const KIND_COLOR = ['receive' => 'green', 'issue' => 'blue', 'adjust' => 'violet'];

/** Square product thumbnail (or placeholder icon). */
function thumb(?int $imageId, string $alt, int $size = 36): string
{
    $st = "width:{$size}px;height:{$size}px";
    return $imageId ? '<img src="' . e(url('/media/' . $imageId, ['thumb' => 1])) . '" alt="' . e($alt) . '" loading="lazy" style="' . $st . '" class="shrink-0 rounded-md border border-line object-cover">'
        : '<div style="' . $st . '" class="flex shrink-0 items-center justify-center rounded-md border border-line bg-gray-50 text-gray-300" aria-hidden="true">' . icon('package', 'h-4 w-4') . '</div>';
}

function stat_tile(string $label, string $value, string $tone = '', ?string $href = null, bool $active = false): string
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    return '<' . $tag . ' class="' . cx('card block p-3.5', $href ? 'transition hover:shadow-sm' : '', $active ? 'ring-2 ring-brand-200' : '') . '"><div class="text-[12.5px] text-muted">' . e($label)
        . '</div><div class="' . cx('mt-0.5 text-lg font-bold tabular-nums', $tone) . '">' . e($value) . '</div></' . ($href ? 'a' : 'div') . '>';
}
