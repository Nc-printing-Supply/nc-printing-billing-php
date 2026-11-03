<?php /** @var string $from @var string $to @var ?int $customer_id @var ?int $product_id @var string $tab @var array $r @var array $customers @var array $products */
$s = $r['summary'];
$t = today_iso();
[$y, $m] = array_map('intval', explode('-', $t));
$first = fn($yy, $mm) => sprintf('%04d-%02d-01', $yy, $mm);
$pm = $m === 1 ? 12 : $m - 1; $py = $m === 1 ? $y - 1 : $y; $q0 = intdiv($m - 1, 3) * 3 + 1;
$presets = ['เดือนนี้' => [$first($y, $m), $t], 'เดือนก่อน' => [$first($py, $pm), add_days_iso($first($y, $m), -1)], 'ไตรมาสนี้' => [$first($y, $q0), $t], 'ปีนี้' => [$first($y, 1), $t], '30 วันล่าสุด' => [add_days_iso($t, -29), $t]];
$q = fn(array $o = []) => e(url('/app/sales-report', $o + ['from' => $from, 'to' => $to, 'customer_id' => $customer_id, 'product_id' => $product_id, 'tab' => $tab]));
$pct = fn($a, $b) => $b ? number_format($a / $b * 100, 1) . '%' : '-';
$c = fn(int $v) => money_input($v);
$payColor = ['paid' => 'green', 'overdue' => 'red', 'partial' => 'violet', 'unpaid' => 'amber'];
$lbl = fn($p) => $r['bucket'] === 'day' ? (int)substr($p, 8, 2) . '/' . (int)substr($p, 5, 2) : thai_month_short((int)substr($p, 5, 2)) . ' ' . (((int)substr($p, 0, 4) + 543) % 100);
$full = fn($p) => $r['bucket'] === 'day' ? thai_date($p) : thai_month((int)substr($p, 5, 2)) . ' ' . ((int)substr($p, 0, 4) + 543);
$csvName = 'รายงานการขาย-' . ['summary' => 'สรุป', 'documents' => 'เอกสาร', 'products' => 'สินค้า', 'customers' => 'ลูกค้า', 'materials' => 'วัตถุดิบ'][$tab] . "-{$from}_$to.csv";
?>
<div class="space-y-4">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-bold">รายงานการขาย</h1><p class="text-[13px] text-muted"><?= thai_date($from) ?> – <?= thai_date($to) ?> · นับจากใบแจ้งหนี้ ใบกำกับภาษี/ใบเสร็จที่ออกโดยไม่มีใบแจ้งหนี้ และหักใบลดหนี้/บวกใบเพิ่มหนี้</p></div>
    <div class="flex gap-2 print:hidden">
      <button class="btn" onclick="tableCsv(document.querySelector('[data-csv-table]'), <?= e(json_encode($csvName, JSON_UNESCAPED_UNICODE)) ?>)"><?= icon('download', 'h-4 w-4') ?>Excel (CSV)</button>
      <button class="btn" onclick="window.print()"><?= icon('printer', 'h-4 w-4') ?>พิมพ์</button>
    </div>
  </div>
  <form class="card space-y-2 p-3 print:hidden"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="flex flex-wrap gap-1.5"><?php foreach ($presets as $l => [$f, $tt]): $on = $f === $from && $tt === $to; ?>
      <a href="<?= $q(['from' => $f, 'to' => $tt]) ?>" class="<?= cx('rounded-full border px-3 py-1 text-[13px]', $on ? 'border-brand-500 bg-brand-50 font-semibold text-brand-700' : 'border-line hover:bg-gray-50') ?>"><?= $l ?></a><?php endforeach; ?></div>
    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
      <input type="date" name="from" class="input" value="<?= e($from) ?>" aria-label="ตั้งแต่วันที่" onchange="this.value && this.form.submit()">
      <input type="date" name="to" class="input" value="<?= e($to) ?>" aria-label="ถึงวันที่" onchange="this.value && this.form.submit()">
      <select name="customer_id" class="input" aria-label="ลูกค้า" onchange="this.form.submit()"><option value="">ลูกค้าทั้งหมด</option><?php foreach ($customers as $x): ?><option value="<?= (int)$x['id'] ?>" <?= $customer_id === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select>
      <select name="product_id" class="input" aria-label="สินค้า" onchange="this.form.submit()"><option value="">สินค้า/บริการทั้งหมด</option><?php foreach ($products as $x): ?><option value="<?= (int)$x['id'] ?>" <?= $product_id === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select>
    </div>
  </form>
  <div class="flex gap-1 overflow-x-auto border-b border-line print:hidden">
    <?php foreach (['summary' => 'สรุป', 'documents' => 'ตามเอกสาร', 'products' => 'ตามสินค้า/บริการ', 'customers' => 'ตามลูกค้า', 'materials' => 'วัตถุดิบที่ใช้'] as $k => $l): ?>
      <a href="<?= $q(['tab' => $k]) ?>" class="<?= cx('whitespace-nowrap border-b-2 px-3 py-2 text-[14px]', $tab === $k ? 'border-brand-600 font-semibold text-brand-700' : 'border-transparent text-gray-600 hover:text-ink') ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($s['docs'] === 0 && $tab !== 'materials'): ?>
    <div class="card"><?= empty_state('ไม่มียอดขายในช่วงนี้', 'ลองเลือกช่วงวันที่อื่น หรือล้างตัวกรองลูกค้า/สินค้า', '', 'trending') ?></div>
  <?php elseif ($tab === 'summary'): ?>
    <div class="space-y-4">
      <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <?php foreach ([
          ['ยอดขายก่อนภาษี', '฿' . money($s['net']), "{$s['docs']} เอกสาร · {$s['customers']} ลูกค้า" . ($s['notes'] ? " · รวมใบลด/เพิ่มหนี้ {$s['notes']} ฉบับ" : ''), ''],
          ['ยอดรวม (รวม VAT)', '฿' . money($s['total']), 'VAT ' . money($s['vat']) . ' · เฉลี่ย ' . money($s['avg_per_doc']) . '/เอกสาร', ''],
          ['รับชำระแล้ว / คงค้าง', '฿' . money($s['paid']), 'คงค้าง ' . money($s['outstanding']), ''],
          ['กำไรขั้นต้นโดยประมาณ', '฿' . money($s['profit']), 'ต้นทุนวัตถุดิบ ' . money($s['cost']) . ' · ' . $pct($s['profit'], $s['net']), $s['profit'] < 0 ? 'text-red-600' : 'text-emerald-700'],
        ] as [$l, $v, $sub, $tone]): ?>
          <div class="card p-3.5"><div class="text-[12.5px] text-muted"><?= $l ?></div><div class="<?= cx('mt-0.5 text-lg font-bold tabular-nums sm:text-xl', $tone) ?>"><?= $v ?></div><div class="text-[12px] text-muted"><?= e($sub) ?></div></div>
        <?php endforeach; ?>
      </div>
      <?php if ($s['docs_without_cost'] > 0): ?><p class="text-[12.5px] text-muted">มี <?= $s['docs_without_cost'] ?> เอกสารที่ไม่มีต้นทุนวัตถุดิบ (ขายบริการที่ไม่ได้ตั้งสูตร หรือออกก่อนเปิดตัดสต็อก) — กำไรขั้นต้นของเอกสารเหล่านั้นจะเท่ากับยอดขาย</p><?php endif; ?>
      <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div class="card p-4"><h2 class="mb-2 font-semibold">ยอดขายและต้นทุน<?= $r['bucket'] === 'day' ? 'รายวัน' : 'รายเดือน' ?></h2>
          <?= render('partials/bar_chart', ['rows' => array_map(fn($x) => ['label' => $lbl($x['period']), 'full' => $full($x['period']) . " · {$x['docs']} เอกสาร", 'values' => [(int)$x['net'], (int)$x['cost']]], $r['trend']),
            'series' => [['label' => 'ยอดขายก่อนภาษี', 'color' => '#3b6ff5'], ['label' => 'ต้นทุนวัตถุดิบ', 'color' => '#14a37f']]]) ?></div>
        <div class="card"><div class="border-b border-line px-4 py-3"><h2 class="font-semibold">สินค้า/บริการขายดี</h2></div>
          <ul class="divide-y divide-gray-100"><?php $top = $r['products'][0]['net'] ?? 0; foreach (array_slice($r['products'], 0, 8) as $p): ?>
            <li class="px-4 py-2 text-[13.5px]"><div class="flex justify-between gap-2"><span class="min-w-0 truncate"><?= e($p['name']) ?></span><span class="num font-medium"><?= money((int)$p['net']) ?></span></div>
              <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-500" style="width: <?= $top > 0 ? max(2, round($p['net'] / $top * 100, 1)) : 0 ?>%"></div></div></li>
          <?php endforeach; ?></ul></div>
      </div>
      <table hidden data-csv-table><tr><th>ช่วง</th><th>เอกสาร</th><th>มูลค่าก่อนภาษี</th><th>ภาษี</th><th>ยอดรวม</th><th>ต้นทุนวัตถุดิบ</th><th>กำไรขั้นต้น</th></tr>
        <?php foreach ($r['trend'] as $x): ?><tr><td><?= e($x['period']) ?></td><td><?= $x['docs'] ?></td><td><?= $c($x['net']) ?></td><td><?= $c($x['vat']) ?></td><td><?= $c($x['total']) ?></td><td><?= $c($x['cost']) ?></td><td><?= $c($x['net'] - $x['cost']) ?></td></tr><?php endforeach; ?></table>
    </div>

  <?php elseif ($tab === 'documents'): ?>
    <div class="card table-wrap"><table class="tbl" data-csv-table>
      <thead><tr><th>วันที่</th><th hidden>ประเภท</th><th>เลขที่</th><th>ลูกค้า</th><th class="num">ก่อนภาษี</th><th class="num hidden md:table-cell">ภาษี</th><th class="num">ยอดรวม</th><th hidden>รับชำระแล้ว</th><th class="num hidden lg:table-cell">คงค้าง</th><th class="num hidden sm:table-cell">ต้นทุน</th><th class="num hidden sm:table-cell">กำไรขั้นต้น</th><th class="hidden md:table-cell" data-csv-skip>สถานะ</th></tr></thead>
      <tbody>
        <?php foreach ($r['documents'] as $d): $pf = (int)$d['vat_base'] - (int)$d['cost']; ?>
          <tr><td class="whitespace-nowrap"><?= thai_date($d['issue_date']) ?></td><td hidden><?= DOC_META[$d['doc_type']]['label'] ?></td>
            <td class="whitespace-nowrap" data-csv="<?= e($d['doc_no']) ?>"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $d['id'])) ?>"><?= e($d['doc_no']) ?></a><div class="text-[12px] text-muted"><?= DOC_META[$d['doc_type']]['label'] ?></div></td>
            <td class="max-w-[220px] truncate"><?= e($d['cust_name']) ?></td><td class="num" data-csv="<?= $c((int)$d['vat_base']) ?>"><?= money((int)$d['vat_base']) ?></td><td class="num hidden md:table-cell" data-csv="<?= $c((int)$d['vat']) ?>"><?= money((int)$d['vat']) ?></td>
            <td class="num font-medium" data-csv="<?= $c((int)$d['total']) ?>"><?= money((int)$d['total']) ?></td><td hidden data-csv="<?= $c((int)$d['paid']) ?>"></td><td class="num hidden lg:table-cell" data-csv="<?= $c((int)$d['outstanding']) ?>"><?= money((int)$d['outstanding']) ?></td>
            <td class="num hidden sm:table-cell" data-csv="<?= $c((int)$d['cost']) ?>"><?= (int)$d['cost'] ? money((int)$d['cost']) : '<span class="text-gray-400">-</span>' ?></td>
            <td class="<?= cx('num hidden sm:table-cell', $pf < 0 ? 'text-red-600' : '') ?>" data-csv="<?= $c($pf) ?>"><?= money($pf) ?></td>
            <td class="hidden md:table-cell" data-csv-skip><?= $d['pay_status'] ? badge(PAY_STATUS_LABEL[$d['pay_status']], $payColor[$d['pay_status']] ?? 'gray') : '' ?></td></tr>
        <?php endforeach; ?>
        <tr class="bg-gray-50 font-bold" data-csv-skip><td colspan="3">รวม</td><td class="num"><?= money($s['net']) ?></td><td class="num hidden md:table-cell"><?= money($s['vat']) ?></td><td class="num"><?= money($s['total']) ?></td><td class="num hidden lg:table-cell"><?= money($s['outstanding']) ?></td><td class="num hidden sm:table-cell"><?= money($s['cost']) ?></td><td class="num hidden sm:table-cell"><?= money($s['profit']) ?></td><td class="hidden md:table-cell"></td></tr>
      </tbody></table></div>

  <?php elseif ($tab === 'products'): ?>
    <div class="card table-wrap"><table class="tbl" data-csv-table>
      <thead><tr><th hidden>รหัส</th><th>สินค้า/บริการ</th><th hidden>หมวด</th><th class="num">จำนวน</th><th hidden>หน่วย</th><th class="num">ยอดขายสุทธิ</th><th class="num hidden md:table-cell" data-csv-skip>สัดส่วน</th><th class="num hidden sm:table-cell">ต้นทุนวัตถุดิบ</th><th class="num hidden sm:table-cell">กำไรขั้นต้น</th><th class="num hidden lg:table-cell" data-csv-skip>อัตรากำไร</th><th class="num hidden lg:table-cell">จำนวนเอกสาร</th></tr></thead>
      <tbody><?php foreach ($r['products'] as $p): $net = (int)$p['net']; $cost = (int)$p['cost']; ?>
        <tr><td hidden><?= e($p['code']) ?></td><td data-csv="<?= e($p['name']) ?>"><?= $p['product_id'] ? '<a class="font-medium text-brand-600 hover:underline" href="' . e(url('/app/products')) . '">' . e($p['name']) . '</a>' : e($p['name']) . ' ' . badge('พิมพ์เอง') ?><div class="text-[12px] text-muted"><?= e(implode(' · ', array_filter([$p['code'], $p['category']]))) ?></div></td>
          <td hidden><?= e($p['category']) ?></td><td class="num" data-csv="<?= qty_input($p['qty_milli']) ?>"><?= qty($p['qty_milli']) ?> <span class="text-muted"><?= e((string)$p['unit']) ?></span></td><td hidden><?= e((string)$p['unit']) ?></td>
          <td class="num font-medium" data-csv="<?= $c($net) ?>"><?= money($net) ?></td><td class="num hidden md:table-cell" data-csv-skip><?= $pct($net, $s['net']) ?></td>
          <td class="num hidden sm:table-cell" data-csv="<?= $c($cost) ?>"><?= $cost ? money($cost) : '<span class="text-gray-400">-</span>' ?></td><td class="<?= cx('num hidden sm:table-cell', $net - $cost < 0 ? 'text-red-600' : '') ?>" data-csv="<?= $c($net - $cost) ?>"><?= money($net - $cost) ?></td>
          <td class="num hidden lg:table-cell" data-csv-skip><?= $cost ? $pct($net - $cost, $net) : '-' ?></td><td class="num hidden lg:table-cell"><?= (int)$p['docs'] ?></td></tr>
      <?php endforeach; ?></tbody></table>
      <p class="px-3 py-2 text-[12px] text-muted">ยอดขายสุทธิ = มูลค่าก่อนภาษีหลังปันส่วนส่วนลดท้ายบิลตามสัดส่วน (ผลรวมอาจต่างจากยอดรวมเอกสารไม่กี่สตางค์จากการปัดเศษ) · ต้นทุนนับจากการตัดสต็อกวัตถุดิบตามสูตรของแต่ละรายการ</p></div>

  <?php elseif ($tab === 'customers'): ?>
    <div class="card table-wrap"><table class="tbl" data-csv-table>
      <thead><tr><th>ลูกค้า</th><th class="num">เอกสาร</th><th class="num">ก่อนภาษี</th><th hidden>ภาษี</th><th class="num hidden md:table-cell">ยอดรวม</th><th class="num hidden sm:table-cell">รับชำระแล้ว</th><th class="num">คงค้าง</th><th hidden>ต้นทุนวัตถุดิบ</th><th class="num hidden lg:table-cell">กำไรขั้นต้น</th></tr></thead>
      <tbody><?php foreach ($r['customers'] as $x): ?>
        <tr><td class="max-w-[260px] truncate font-medium"><?= e($x['name']) ?></td><td class="num"><?= (int)$x['docs'] ?></td><td class="num" data-csv="<?= $c((int)$x['net']) ?>"><?= money((int)$x['net']) ?></td><td hidden data-csv="<?= $c((int)$x['vat']) ?>"></td>
          <td class="num hidden md:table-cell" data-csv="<?= $c((int)$x['total']) ?>"><?= money((int)$x['total']) ?></td><td class="num hidden sm:table-cell" data-csv="<?= $c((int)$x['paid']) ?>"><?= money((int)$x['paid']) ?></td>
          <td class="<?= cx('num', $x['outstanding'] > 0 ? 'font-medium text-amber-700' : '') ?>" data-csv="<?= $c((int)$x['outstanding']) ?>"><?= money((int)$x['outstanding']) ?></td><td hidden data-csv="<?= $c((int)$x['cost']) ?>"></td>
          <td class="num hidden lg:table-cell" data-csv="<?= $c($x['net'] - $x['cost']) ?>"><?= money($x['net'] - $x['cost']) ?></td></tr>
      <?php endforeach; ?>
        <tr class="bg-gray-50 font-bold" data-csv-skip><td>รวม</td><td class="num"><?= $s['docs'] ?></td><td class="num"><?= money($s['net']) ?></td><td class="num hidden md:table-cell"><?= money($s['total']) ?></td><td class="num hidden sm:table-cell"><?= money($s['paid']) ?></td><td class="num"><?= money($s['outstanding']) ?></td><td class="num hidden lg:table-cell"><?= money($s['profit']) ?></td></tr>
      </tbody></table></div>

  <?php else: ?>
    <div class="card">
      <?php if (!$r['materials']): ?><?= empty_state('ไม่มีการจ่ายวัตถุดิบในช่วงนี้', 'ตั้งสูตรวัตถุดิบที่หน้าสินค้า/บริการ ระบบจะตัดสต็อกให้เมื่อออกใบแจ้งหนี้', '', 'package') ?><?php else: ?>
        <div class="table-wrap"><table class="tbl" data-csv-table>
          <thead><tr><th hidden>รหัส</th><th>วัตถุดิบ</th><th class="num">ใช้ทั้งหมด</th><th hidden>หน่วย</th><th class="num hidden sm:table-cell">ตัดอัตโนมัติจากการขาย</th><th class="num hidden md:table-cell">จ่ายออกเอง</th><th class="num">ต้นทุน</th></tr></thead>
          <tbody><?php foreach ($r['materials'] as $x): ?>
            <tr><td hidden><?= e($x['code']) ?></td><td data-csv="<?= e($x['name']) ?>"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/stock/' . $x['product_id'])) ?>"><?= e($x['name']) ?></a><div class="text-[12px] text-muted"><?= e($x['code']) ?></div></td>
              <td class="num" data-csv="<?= qty_input($x['qty_milli']) ?>"><?= qty($x['qty_milli']) ?> <span class="text-muted"><?= e($x['unit']) ?></span></td><td hidden><?= e($x['unit']) ?></td>
              <td class="num hidden sm:table-cell" data-csv="<?= qty_input($x['auto_milli']) ?>"><?= qty($x['auto_milli']) ?></td><td class="num hidden md:table-cell" data-csv="<?= qty_input($x['qty_milli'] - $x['auto_milli']) ?>"><?= qty($x['qty_milli'] - $x['auto_milli']) ?></td>
              <td class="num font-medium" data-csv="<?= $c((int)$x['cost']) ?>"><?= money((int)$x['cost']) ?></td></tr>
          <?php endforeach; ?>
            <tr class="bg-gray-50 font-bold" data-csv-skip><td>รวม</td><td></td><td class="hidden sm:table-cell"></td><td class="hidden md:table-cell"></td><td class="num"><?= money(array_sum(array_map(fn($x) => (int)$x['cost'], $r['materials']))) ?></td></tr>
          </tbody></table></div>
      <?php endif; ?>
      <p class="px-3 py-2 text-[12px] text-muted">นับจากรายการ "จ่ายออก" ทั้งหมดในช่วงวันที่ (ทั้งที่ตัดอัตโนมัติจากเอกสารขายและที่บันทึกเอง) มูลค่าตามต้นทุนเฉลี่ย ณ วันที่จ่าย</p>
    </div>
  <?php endif; ?>
</div>
