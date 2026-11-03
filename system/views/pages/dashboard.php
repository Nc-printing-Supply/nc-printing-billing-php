<?php
/** @var array $d @var int $year @var ?int $month */
$period = $month ? thai_month($month) . ' ' . ($year + 543) : 'ปี ' . ($year + 543);
$thisYear = (int)substr(today_iso(), 0, 4);
$kpi = function (string $icon, string $tone, string $label, int $value, string $sub, string $href) {
    $t = ['blue' => 'bg-brand-50 text-brand-600', 'green' => 'bg-emerald-50 text-emerald-600', 'amber' => 'bg-amber-50 text-amber-600', 'red' => 'bg-red-50 text-red-600'][$tone];
    return '<a href="' . e($href) . '" class="card block p-3.5 transition hover:shadow-sm sm:p-4"><div class="flex items-start justify-between gap-2"><div class="text-[12.5px] text-muted sm:text-[13px]">' . e($label)
        . '</div><div class="rounded-md p-1.5 ' . $t . '">' . icon($icon, 'h-4 w-4') . '</div></div><div class="mt-1 text-lg font-bold tabular-nums sm:text-[22px]">฿' . money($value)
        . '</div><div class="text-[12px] text-muted">' . e($sub) . '</div></a>';
};
$rows = [];
foreach ($d['monthly'] as $m => $v) $rows[] = ['label' => thai_month_short($m), 'full' => thai_month($m) . ' ' . ($year + 543), 'values' => [$v['sales'], $v['received']]];
?>
<div class="space-y-4">
  <form class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-bold">ภาพรวมธุรกิจ</h1><p class="text-[13px] text-muted">สรุปจากเอกสารและการรับชำระที่บันทึกในระบบ · <?= e($period) ?></p></div>
    <div class="flex gap-2">
      <select name="month" class="input !w-auto" aria-label="เดือน" onchange="this.form.submit()">
        <option value="" <?= $month ? '' : 'selected' ?>>ทั้งปี</option>
        <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>><?= thai_month($m) ?></option><?php endfor; ?>
      </select>
      <select name="year" class="input !w-auto" aria-label="ปี" onchange="this.form.submit()">
        <?php for ($y = $thisYear; $y > $thisYear - 5; $y--): ?><option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y + 543 ?></option><?php endfor; ?>
      </select>
    </div>
  </form>

  <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
    <?= $kpi('trending', 'blue', "ยอดขาย ($period)", $d['sales'], $d['sales_count'] . ' เอกสาร · VAT ' . money($d['vat']), url('/app/sales-report')) ?>
    <?= $kpi('wallet', 'green', "รับชำระ ($period)", $d['received'], $d['received_count'] . ' รายการ', url('/app/payments')) ?>
    <?= $kpi('clock', 'amber', 'ยอดค้างชำระทั้งหมด', $d['outstanding'], $d['outstanding_count'] . ' เอกสาร', url('/app/invoices', ['status' => 'outstanding'])) ?>
    <?= $kpi('alert', 'red', 'เกินกำหนดชำระ', $d['overdue'], $d['overdue_count'] . ' เอกสาร', url('/app/invoices', ['status' => 'overdue'])) ?>
  </div>

  <?php if ($d['stock_alert']['count'] > 0): ?>
    <div class="card flex flex-wrap items-center gap-x-4 gap-y-2 border-amber-200 bg-amber-50/60 px-4 py-3">
      <div class="flex items-center gap-2 font-semibold text-amber-800"><?= icon('package') ?>สต็อกต้องสั่งเพิ่ม <?= $d['stock_alert']['count'] ?> รายการ</div>
      <div class="flex min-w-0 flex-1 flex-wrap gap-x-4 gap-y-1 text-[13px]">
        <?php foreach ($d['stock_alert']['rows'] as $r): ?>
          <a href="<?= e(url('/app/stock/' . $r['id'])) ?>" class="hover:underline"><?= e($r['name']) ?> <span class="font-semibold <?= $r['level'] === 'out' ? 'text-red-600' : 'text-amber-700' ?>"><?= $r['level'] === 'out' ? 'หมด' : 'เหลือ ' . qty($r['balance_milli']) . ' ' . e($r['unit']) ?></span></a>
        <?php endforeach; ?>
      </div>
      <a href="<?= e(url('/app/purchase-orders/new', ['reorder' => 1])) ?>" class="btn btn-sm btn-primary"><?= icon('cart', 'h-4 w-4') ?>สร้างใบสั่งซื้อ</a>
    </div>
  <?php endif; ?>

  <div class="grid gap-4 xl:grid-cols-3">
    <div class="card p-4 xl:col-span-2">
      <h2 class="mb-1 font-semibold">ยอดขายและรับชำระรายเดือน ปี <?= $year + 543 ?></h2>
      <?= render('partials/bar_chart', ['rows' => $rows, 'series' => [['label' => 'ยอดขาย', 'color' => '#3b6ff5'], ['label' => 'รับชำระ', 'color' => '#14a37f']]]) ?>
    </div>
    <div class="card flex flex-col">
      <div class="flex items-center justify-between border-b border-line px-4 py-3"><h2 class="font-semibold">รอรับชำระ</h2><a href="<?= e(url('/app/invoices', ['status' => 'outstanding'])) ?>" class="text-[13px] text-brand-600 hover:underline">ดูทั้งหมด</a></div>
      <?php if (!$d['receivables']): ?><?= empty_state('ไม่มียอดค้างชำระ', 'เอกสารทุกฉบับได้รับชำระครบแล้ว', '', 'check') ?><?php else: ?>
        <ul class="divide-y divide-gray-100">
          <?php foreach ($d['receivables'] as $r): ?>
            <li><a href="<?= e(url('/app/documents/' . $r['id'])) ?>" class="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-gray-50">
              <div class="min-w-0"><div class="truncate text-[13.5px] font-medium"><?= e($r['cust_name']) ?></div><div class="text-[12px] text-muted"><?= e($r['doc_no']) ?> · ครบกำหนด <?= thai_date($r['due_date']) ?></div></div>
              <div class="text-right"><div class="num text-[13.5px] font-semibold"><?= money((int)$r['net_due'] - (int)$r['paid']) ?></div><?= status_badge($r) ?></div>
            </a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3"><h2 class="font-semibold">เอกสารล่าสุด</h2><span class="text-[13px] text-muted">ใบเสนอราคารออนุมัติ <?= $d['pending_quotes'] ?> ฉบับ · <?= money($d['pending_quotes_total']) ?> บาท</span></div>
    <?php if (!$d['recent']): ?>
      <?= empty_state('ยังไม่มีเอกสาร', 'เริ่มต้นด้วยการสร้างใบเสนอราคาหรือใบแจ้งหนี้ฉบับแรก', '<a class="btn btn-primary" href="' . e(url('/app/documents/new', ['type' => 'QT'])) . '">' . icon('plus', 'h-4 w-4') . 'สร้างใบเสนอราคา</a>') ?>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เลขที่</th><th>ประเภท</th><th>ลูกค้า</th><th class="num">ยอดรวม</th><th>สถานะ</th></tr></thead><tbody>
        <?php foreach ($d['recent'] as $r): ?>
          <tr><td class="whitespace-nowrap"><?= thai_date($r['issue_date']) ?></td><td><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $r['id'])) ?>"><?= e($r['doc_no']) ?></a></td>
            <td class="whitespace-nowrap"><?= e(DOC_META[$r['doc_type']]['label']) ?></td><td class="max-w-[260px] truncate"><?= e($r['cust_name']) ?></td><td class="num"><?= money($r['total']) ?></td><td><?= status_badge($r) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
