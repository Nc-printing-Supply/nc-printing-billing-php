<?php
/** @var string $content @var string $title @var array|null $user @var array $settings */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = substr($path, strlen(base_path())) ?: '/';
$brand = $settings['brand_name'] ?: 'NC Printing Supply';
$nav = [
    [null, [['/app', 'ภาพรวม', 'dashboard']]],
    ['เอกสารขาย', [['/app/quotations', 'ใบเสนอราคา', 'quote'], ['/app/delivery-notes', 'ใบส่งของ', 'package'], ['/app/invoices', 'ใบแจ้งหนี้', 'invoice'], ['/app/receipts', 'ใบเสร็จรับเงิน', 'receipt'],
        ['/app/tax-invoices', 'ใบกำกับภาษี', 'tax'], ['/app/credit-notes', 'ใบลดหนี้', 'arrowDown'], ['/app/debit-notes', 'ใบเพิ่มหนี้', 'arrowUp']]],
    ['การเงิน', [['/app/payments', 'รายการรับชำระ', 'wallet'], ['/app/sales-report', 'รายงานการขาย', 'trending']]],
    ['สต็อกสินค้า', [['/app/stock', 'สต็อกคงเหลือ', 'package'], ['/app/stock-moves', 'รับเข้า / จ่ายออก', 'swap'], ['/app/purchase-orders', 'ใบสั่งซื้อ', 'cart']]],
    ['ภาษีซื้อ / ค่าใช้จ่าย', [['/app/purchases', 'บันทึกภาษีซื้อ', 'invoice'], ['/app/vendors', 'ผู้จำหน่าย', 'users'], ['/app/tax-report', 'รายงานภาษี', 'tax']]],
    ['ข้อมูลหลัก', [['/app/customers', 'ลูกค้า', 'users'], ['/app/products', 'สินค้า/บริการ', 'box']]],
    ['ระบบ', [['/app/settings', 'ตั้งค่า', 'settings']]],
];
$active = fn($href) => $href === '/app' ? $path === '/app' : ($path === $href || str_starts_with($path, $href . '/'));
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$brandBlock = function () use ($brand, $settings) {
    $logo = $settings['logo_data_url'];
    $ini = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $brand), 0, 2)) ?: 'NC';
    return '<div class="flex items-center gap-2.5">' . ($logo ? '<img src="' . e($logo) . '" alt="" class="h-8 w-8 rounded-md object-contain">'
        : '<div class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-[13px] font-bold text-white">' . e($ini) . '</div>')
        . '<div class="leading-tight"><div class="text-[15px] font-bold text-ink">' . e($brand) . '</div><div class="text-[11.5px] text-muted">ระบบออกเอกสาร &amp; บิล</div></div></div>';
};
?><!doctype html>
<html lang="th">
<head>
<meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>"><meta name="base-path" content="<?= e(base_path()) ?>">
<title><?= e($title ? "$title | $brand" : "$brand — ระบบออกเอกสาร") ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/forms.js')) ?>"></script>
<script defer src="<?= e(asset('js/alpine.min.js')) ?>"></script>
</head>
<body x-data="{ menu: false, create: false }">
<?php $sidebar = function () use ($nav, $active, $user, $brandBlock) { ?>
  <nav class="flex h-full flex-col">
    <div class="flex h-14 items-center border-b border-line px-4"><a href="<?= e(url('/app')) ?>"><?= $brandBlock() ?></a></div>
    <div class="flex-1 overflow-y-auto px-2.5 py-3">
      <?php foreach ($nav as [$group, $items]): ?>
        <div class="mb-3">
          <?php if ($group): ?><div class="px-2.5 pb-1 text-[11.5px] font-semibold uppercase tracking-wide text-gray-400"><?= e($group) ?></div><?php endif; ?>
          <?php foreach ($items as [$href, $label, $ic]): ?>
            <a href="<?= e(url($href)) ?>" class="<?= cx('mb-0.5 flex items-center gap-2.5 rounded-md px-2.5 py-2 text-[14px] transition', $active($href) ? 'bg-brand-50 font-semibold text-brand-700' : 'text-gray-600 hover:bg-gray-100 hover:text-ink') ?>"><?= icon($ic, 'h-[18px] w-[18px]') ?><?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="border-t border-line p-3">
      <div class="flex items-center gap-2.5">
        <div class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-200 text-[13px] font-semibold text-gray-600"><?= e(mb_substr($user['name'] ?? '?', 0, 1)) ?></div>
        <div class="min-w-0 flex-1 leading-tight"><div class="truncate text-[13.5px] font-medium"><?= e($user['name'] ?? '') ?></div><div class="truncate text-[12px] text-muted"><?= ($user['role'] ?? '') === 'admin' ? 'ผู้ดูแลระบบ' : 'พนักงาน' ?></div></div>
        <form method="post" action="<?= e(url('/logout')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button title="ออกจากระบบ" aria-label="ออกจากระบบ" class="icon-btn"><?= icon('logout', 'h-[18px] w-[18px]') ?></button></form>
      </div>
    </div>
  </nav>
<?php }; ?>
<div class="min-h-screen">
  <aside class="fixed inset-y-0 left-0 z-30 hidden w-60 border-r border-line bg-white lg:block print:hidden"><?php $sidebar(); ?></aside>
  <div x-show="menu" x-cloak class="fixed inset-0 z-40 lg:hidden" @click="menu=false">
    <div class="absolute inset-0 bg-black/30"></div>
    <aside class="absolute inset-y-0 left-0 w-64 bg-white shadow-xl" @click.stop><?php $sidebar(); ?></aside>
  </div>
  <div class="lg:pl-60">
    <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-line bg-white/95 px-3 backdrop-blur sm:px-5 print:hidden">
      <button class="icon-btn lg:hidden" @click="menu=true" aria-label="เปิดเมนู"><?= icon('menu') ?></button>
      <div class="lg:hidden"><?= $brandBlock() ?></div>
      <div class="flex-1"></div>
      <div class="relative" @click.outside="create=false">
        <button @click="create=!create" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-brand-600 px-3 text-[14px] font-medium text-white hover:bg-brand-700"><?= icon('plus', 'h-4 w-4') ?><span class="hidden sm:inline">สร้างเอกสาร</span><?= icon('chevronDown', 'h-4 w-4') ?></button>
        <div x-show="create" x-cloak class="absolute right-0 mt-1 w-56 overflow-hidden rounded-lg border border-line bg-white py-1 shadow-lg">
          <?php foreach (CREATABLE_TYPES as $t): ?>
            <a href="<?= e(url('/app/documents/new', ['type' => $t])) ?>" class="flex items-center gap-2 px-3 py-2 text-[14px] hover:bg-gray-50"><?= icon(['QT' => 'quote', 'DO' => 'package', 'IV' => 'invoice', 'RE' => 'receipt', 'TX' => 'tax'][$t], 'h-4 w-4 text-gray-500') ?><?= e(DOC_META[$t]['label']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </header>
    <?php if ((!$settings['address'] || !$settings['tax_id']) && $path !== '/app/settings'): ?>
      <div class="border-b border-amber-200 bg-amber-50 px-5 py-2 text-[13px] text-amber-800 print:hidden">ยังไม่ได้กรอกที่อยู่หรือเลขประจำตัวผู้เสียภาษีของกิจการ — ข้อมูลนี้จะแสดงบนเอกสาร <a href="<?= e(url('/app/settings')) ?>" class="font-semibold underline">ไปที่ตั้งค่า</a></div>
    <?php endif; ?>
    <main class="mx-auto max-w-[1400px] px-3 py-4 sm:px-5 sm:py-5"><?= $content ?></main>
  </div>
</div>

<!-- toasts + confirm dialog -->
<div class="pointer-events-none fixed bottom-4 left-4 right-4 z-[60] flex flex-col items-end gap-2 sm:left-auto" aria-live="polite" x-data x-init="<?= $flash ? '$store.ui.toast(' . e(json_encode($flash[0])) . ', ' . e(json_encode($flash[1], JSON_UNESCAPED_UNICODE)) . ')' : '' ?>">
  <template x-for="t in $store.ui.toasts" :key="t.id">
    <div role="status" class="toast-in pointer-events-auto flex max-w-sm items-start gap-2 rounded-lg px-4 py-2.5 text-[14px] text-white shadow-lg" :class="t.kind==='success' ? 'bg-emerald-600' : t.kind==='error' ? 'bg-red-600' : 'bg-gray-800'"><span x-text="t.text"></span></div>
  </template>
</div>
<div x-data x-show="$store.ui.confirmBox" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @keydown.escape.window="$store.ui.closeConfirm(false)">
  <div role="dialog" aria-modal="true" :aria-label="$store.ui.confirmBox?.title" class="w-full rounded-t-xl bg-white shadow-xl sm:max-w-md sm:rounded-xl">
    <div class="border-b border-line px-4 py-3 text-[15px] font-semibold" x-text="$store.ui.confirmBox?.title"></div>
    <div class="px-4 py-4 text-[14px] text-gray-700" x-text="$store.ui.confirmBox?.message"></div>
    <div class="flex justify-end gap-2 border-t border-line px-4 py-3">
      <button class="btn" @click="$store.ui.closeConfirm(false)">ยกเลิก</button>
      <button class="btn" :class="$store.ui.confirmBox?.danger ? '!border-red-600 !bg-red-600 !text-white hover:!bg-red-700' : 'btn-primary'" @click="$store.ui.closeConfirm(true)" x-text="$store.ui.confirmBox?.confirmText || 'ยืนยัน'"></button>
    </div>
  </div>
</div>
</body>
</html>
