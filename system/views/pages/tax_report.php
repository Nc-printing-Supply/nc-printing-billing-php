<?php /** @var string $period @var string $tab @var array $r @var array $year @var array $pending */
$s = $r['summary'];
$months = array_map(fn($i) => add_months(period_of(today_iso()), -$i), range(0, 23));
if (!in_array($period, $months, true)) array_unshift($months, $period);
$paidPending = count(array_filter($pending, fn($p) => (int)$p['paid'] > 0));
$tabUrl = fn($t, $p = null) => e(url('/app/tax-report', ['period' => $p ?? $period, 'tab' => $t]));
$c = fn(int $v) => money_input($v); // CSV cell: plain number
$remark = fn($x) => $x['status'] === 'void' ? 'ยกเลิก' : ($x['doc_type'] === 'TX' ? '' : DOC_META[$x['doc_type']]['label'] . ' อ้างอิง ' . ($x['source_no'] ?? '') . ($x['reason'] ? " ({$x['reason']})" : ''));
$csvName = ['summary' => 'สรุปภาษี-' . substr($period, 0, 4), 'sales' => "ภาษีขาย-$period", 'purchases' => "ภาษีซื้อ-$period", 'pending' => 'รอออกใบกำกับภาษี'][$tab] . '.csv';
?>
<div class="space-y-4">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-bold">ภาษีขาย / ภาษีซื้อ</h1><p class="text-[13px] text-muted">รายงานภาษีขาย รายงานภาษีซื้อ และสรุปสำหรับยื่นแบบ ภ.พ.30 · เดือนภาษี <?= period_label($period) ?></p></div>
    <form class="flex flex-wrap gap-2 print:hidden"><input type="hidden" name="tab" value="<?= e($tab) ?>">
      <select name="period" class="input !w-auto" aria-label="เดือนภาษี" onchange="this.form.submit()"><?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $period ? 'selected' : '' ?>><?= period_label($m) ?></option><?php endforeach; ?></select>
      <button type="button" class="btn" onclick="tableCsv(document.querySelector('[data-csv-table]'), <?= e(json_encode($csvName, JSON_UNESCAPED_UNICODE)) ?>)"><?= icon('download', 'h-4 w-4') ?>Excel (CSV)</button>
      <?php if ($tab === 'sales' || $tab === 'purchases'): ?><a class="btn" target="_blank" href="<?= e(url('/print/vat', ['kind' => $tab, 'period' => $period])) ?>"><?= icon('printer', 'h-4 w-4') ?>พิมพ์รายงานแบบกรมสรรพากร</a>
      <?php else: ?><button type="button" class="btn" onclick="window.print()"><?= icon('printer', 'h-4 w-4') ?>พิมพ์</button><?php endif; ?>
    </form>
  </div>
  <div class="flex gap-1 overflow-x-auto border-b border-line print:hidden">
    <?php foreach (['summary' => 'สรุป ภ.พ.30', 'sales' => 'รายงานภาษีขาย', 'purchases' => 'รายงานภาษีซื้อ', 'pending' => 'รอออกใบกำกับภาษี'] as $k => $l): ?>
      <a href="<?= $tabUrl($k) ?>" class="<?= cx('inline-flex items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2 text-[14px]', $tab === $k ? 'border-brand-600 font-semibold text-brand-700' : 'border-transparent text-gray-600 hover:text-ink') ?>"><?= $l ?><?= $k === 'pending' && $pending ? badge((string)count($pending), $paidPending ? 'red' : 'amber') : '' ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab === 'pending'): ?>
    <div class="card">
      <div class="border-b border-line px-4 py-3 text-[13px] text-muted">ใบแจ้งหนี้ที่มี VAT แต่ยังไม่ได้ออกใบกำกับภาษี · ขายสินค้าต้องออกใบกำกับเมื่อส่งมอบ ส่วนงานบริการต้องออกเมื่อได้รับชำระ — รายการที่รับเงินแล้วควรออกใบกำกับภาษีโดยเร็ว</div>
      <?php if (!$pending): ?><?= empty_state('ออกใบกำกับภาษีครบทุกรายการแล้ว', '', '', 'check') ?><?php else: ?>
        <div class="table-wrap"><table class="tbl" data-csv-table><thead><tr><th>วันที่</th><th>ใบแจ้งหนี้</th><th>ลูกค้า</th><th class="num">มูลค่า</th><th class="num">ภาษีขาย</th><th class="num" hidden>รับชำระแล้ว</th><th class="hidden md:table-cell">การชำระ</th><th data-csv-skip></th></tr></thead><tbody>
          <?php foreach ($pending as $p): $paid = (int)$p['paid'] > 0; ?>
            <tr><td class="whitespace-nowrap"><?= thai_date($p['issue_date']) ?></td><td class="whitespace-nowrap"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $p['id'])) ?>"><?= e($p['doc_no']) ?></a></td>
              <td class="max-w-[220px] truncate"><?= e($p['cust_name']) ?></td><td class="num" data-csv="<?= $c((int)$p['vat_base']) ?>"><?= money((int)$p['vat_base']) ?></td><td class="num" data-csv="<?= $c((int)$p['vat']) ?>"><?= money((int)$p['vat']) ?></td>
              <td hidden data-csv="<?= $c((int)$p['paid']) ?>"></td>
              <td class="hidden md:table-cell" data-csv="<?= $paid ? 'รับเงินแล้ว ' . thai_date($p['last_paid']) : '' ?>"><?= $paid ? badge('รับเงินแล้ว ' . ($p['last_paid'] ? thai_date($p['last_paid']) : ''), 'red') : badge($p['pay_status'] ? PAY_STATUS_LABEL[$p['pay_status']] : 'ยังไม่ชำระ', 'amber') ?></td>
              <td class="text-right" data-csv-skip><a class="<?= cx('btn btn-sm', $paid ? 'btn-primary' : '') ?>" href="<?= e(url('/app/documents/new', ['type' => 'TX', 'from' => $p['id']])) ?>">ออกใบกำกับภาษี</a></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>

  <?php elseif ($tab === 'summary'): $txCount = count(array_filter($r['sales'], fn($x) => $x['doc_type'] === 'TX' && $x['status'] !== 'void')); $net = $s['net']; ?>
    <div class="space-y-4">
      <?php if ($paidPending): ?><a href="<?= $tabUrl('pending') ?>" class="card block border-red-200 bg-red-50/60 px-4 py-2.5 text-[13.5px] text-red-700">มีใบแจ้งหนี้ที่รับเงินแล้วแต่ยังไม่ออกใบกำกับภาษี <?= $paidPending ?> รายการ — ภาษีขายของรายการเหล่านี้ยังไม่อยู่ในรายงาน <u>ดูรายการ</u></a><?php endif; ?>
      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="card overflow-hidden"><table class="tbl">
          <thead><tr><th>รายการ</th><th class="num">มูลค่า (บาท)</th><th class="num">ภาษี (บาท)</th></tr></thead>
          <tbody>
            <tr><td>ยอดขายที่ต้องเสียภาษี / ภาษีขาย <span class="text-muted">(<?= $txCount ?> ใบกำกับ)</span></td><td class="num"><?= money($s['sales_base']) ?></td><td class="num font-medium"><?= money($s['output_vat']) ?></td></tr>
            <?php if ($s['credit_notes'] || $s['debit_notes']): ?><tr class="text-[13px] text-muted"><td class="pl-6">รวมผลของใบลดหนี้ <?= money($s['credit_notes']) ?> / ใบเพิ่มหนี้ +<?= money($s['debit_notes']) ?></td><td></td><td></td></tr><?php endif; ?>
            <tr><td>ยอดซื้อที่มีสิทธิ์ขอเครดิต / ภาษีซื้อ <span class="text-muted">(<?= count($r['purchases']) ?> รายการ)</span></td><td class="num"><?= money($s['purchase_base']) ?></td><td class="num font-medium"><?= money($s['input_vat']) ?></td></tr>
            <tr class="bg-gray-50 font-bold"><td><?= $net >= 0 ? 'ภาษีที่ต้องชำระ (ภาษีขาย − ภาษีซื้อ)' : 'ภาษีที่ชำระเกิน (ขอคืน / ยกไปเดือนถัดไป)' ?></td><td></td><td class="<?= cx('num', $net >= 0 ? 'text-red-600' : 'text-emerald-700') ?>"><?= money(abs($net)) ?></td></tr>
          </tbody></table></div>
        <div class="space-y-3">
          <div class="<?= cx('card p-4', $net >= 0 ? 'border-red-200' : 'border-emerald-200') ?>"><div class="text-[13px] text-muted"><?= $net >= 0 ? 'ต้องชำระภาษีเดือนนี้' : 'ชำระเกิน (ขอคืนหรือยกไป)' ?></div>
            <div class="<?= cx('text-2xl font-bold tabular-nums', $net >= 0 ? 'text-red-600' : 'text-emerald-700') ?>">฿<?= money(abs($net)) ?></div>
            <p class="mt-1 text-[12.5px] text-muted">ยื่นแบบ ภ.พ.30 ภายในวันที่ 15 ของเดือนถัดไป (ยื่นออนไลน์ได้ถึงวันที่ 23)</p></div>
          <?php if ($s['non_claimable_count']): ?><div class="card p-4 text-[13px]">ภาษีซื้อต้องห้าม <?= $s['non_claimable_count'] ?> รายการ (<?= money($s['non_claimable_vat']) ?> บาท) ไม่ถูกนำมาหัก</div><?php endif; ?>
          <p class="text-[12px] text-muted print:hidden">ตัวเลขคำนวณจากข้อมูลในระบบเท่านั้น ยังไม่รวมภาษีชำระเกินยกมาจากเดือนก่อน กรุณาให้ผู้ทำบัญชีตรวจสอบก่อนยื่นแบบ</p>
        </div>
      </div>
      <div class="card"><div class="border-b border-line px-4 py-3"><h2 class="font-semibold">ภาพรวมทั้งปี <?= (int)substr($period, 0, 4) + 543 ?></h2></div>
        <div class="table-wrap"><table class="tbl" data-csv-table><thead><tr><th>เดือน</th><th class="num">ยอดขาย</th><th class="num">ภาษีขาย</th><th class="num">ภาษีซื้อ</th><th class="num">ต้องชำระ / (ชำระเกิน)</th></tr></thead><tbody>
          <?php foreach ($year as $y): ?>
            <tr class="<?= $y['period'] === $period ? 'bg-brand-50/60' : '' ?>"><td><a class="text-brand-600 hover:underline" href="<?= $tabUrl('summary', $y['period']) ?>"><?= period_label($y['period']) ?></a></td>
              <td class="num" data-csv="<?= $c($y['sales_base']) ?>"><?= money($y['sales_base']) ?></td><td class="num" data-csv="<?= $c($y['output_vat']) ?>"><?= money($y['output_vat']) ?></td><td class="num" data-csv="<?= $c($y['input_vat']) ?>"><?= money($y['input_vat']) ?></td>
              <td class="<?= cx('num font-medium', $y['net'] > 0 ? 'text-red-600' : ($y['net'] < 0 ? 'text-emerald-700' : '')) ?>" data-csv="<?= $c($y['net']) ?>"><?= $y['net'] < 0 ? '(' . money(-$y['net']) . ')' : money($y['net']) ?></td></tr>
          <?php endforeach; $sum = fn($k) => array_sum(array_column($year, $k)); ?>
          <tr class="bg-gray-50 font-bold"><td>รวมทั้งปี</td><td class="num" data-csv="<?= $c($sum('sales_base')) ?>"><?= money($sum('sales_base')) ?></td><td class="num" data-csv="<?= $c($sum('output_vat')) ?>"><?= money($sum('output_vat')) ?></td><td class="num" data-csv="<?= $c($sum('input_vat')) ?>"><?= money($sum('input_vat')) ?></td><td class="num" data-csv="<?= $c($sum('net')) ?>"><?= money($sum('net')) ?></td></tr>
        </tbody></table></div></div>
    </div>

  <?php elseif ($tab === 'sales'): ?>
    <div class="card">
      <?php if (!$r['sales']): ?><?= empty_state('ไม่มีภาษีขายในเดือนนี้', 'รายงานภาษีขายนับจากใบกำกับภาษี ใบลดหนี้ และใบเพิ่มหนี้ที่ออกในระบบ', '<a class="btn btn-primary" href="' . e(url('/app/documents/new', ['type' => 'TX'])) . '">' . icon('plus', 'h-4 w-4') . 'ออกใบกำกับภาษี</a>') ?><?php else: ?>
        <div class="table-wrap"><table class="tbl" data-csv-table><thead><tr><th>ลำดับ</th><th>วันที่</th><th>เลขที่</th><th>ชื่อผู้ซื้อ</th><th class="hidden md:table-cell">เลขผู้เสียภาษี</th><th class="hidden lg:table-cell">สถานประกอบการ</th><th class="num">มูลค่า</th><th class="num">ภาษี</th><th class="hidden md:table-cell">หมายเหตุ</th></tr></thead><tbody>
          <?php foreach ($r['sales'] as $i => $x): ?>
            <tr class="<?= $x['status'] === 'void' ? 'text-gray-400' : '' ?>"><td><?= $i + 1 ?></td><td class="whitespace-nowrap"><?= thai_date($x['issue_date']) ?></td>
              <td class="whitespace-nowrap" data-csv="<?= e($x['doc_no']) ?>"><a class="text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $x['id'])) ?>"><?= e($x['doc_no']) ?></a><?= $x['doc_type'] !== 'TX' ? '<div class="text-[12px] text-muted">' . DOC_META[$x['doc_type']]['label'] . '</div>' : '' ?></td>
              <td class="max-w-[220px] truncate"><?= e($x['cust_name']) ?></td><td class="hidden md:table-cell"><?= e($x['cust_tax_id'] ?: '-') ?></td><td class="hidden lg:table-cell"><?= e(branch_label($x['cust_branch']) ?: '-') ?></td>
              <td class="<?= cx('num', $x['vat_base'] < 0 ? 'text-red-600' : '') ?>" data-csv="<?= $c((int)$x['vat_base']) ?>"><?= money((int)$x['vat_base']) ?></td><td class="<?= cx('num', $x['vat'] < 0 ? 'text-red-600' : '') ?>" data-csv="<?= $c((int)$x['vat']) ?>"><?= money((int)$x['vat']) ?></td>
              <td class="hidden max-w-[220px] truncate text-[12.5px] md:table-cell" title="<?= e($remark($x)) ?>"><?= e($remark($x)) ?></td></tr>
          <?php endforeach; ?>
          <tr class="bg-gray-50 font-bold" data-csv-skip><td colspan="6" class="text-right">รวม</td><td class="num"><?= money($s['sales_base']) ?></td><td class="num"><?= money($s['output_vat']) ?></td><td class="hidden md:table-cell"></td></tr>
        </tbody></table></div>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <div class="card">
      <?php if (!$r['purchases']): ?><?= empty_state('ไม่มีภาษีซื้อในเดือนนี้', 'บันทึกใบกำกับภาษีจากผู้ขายที่เมนู บันทึกภาษีซื้อ', '<a class="btn btn-primary" href="' . e(url('/app/purchases')) . '">' . icon('plus', 'h-4 w-4') . 'ไปบันทึกภาษีซื้อ</a>') ?><?php else: ?>
        <div class="table-wrap"><table class="tbl" data-csv-table><thead><tr><th>ลำดับ</th><th>วันที่ใบกำกับ</th><th>เลขที่ใบกำกับ</th><th>ชื่อผู้ขาย</th><th class="hidden md:table-cell">เลขผู้เสียภาษี</th><th class="hidden md:table-cell">สถานประกอบการ</th><th class="num">มูลค่า</th><th class="num">ภาษี</th></tr></thead><tbody>
          <?php foreach ($r['purchases'] as $i => $x): ?>
            <tr><td><?= $i + 1 ?></td><td class="whitespace-nowrap"><?= thai_date($x['tax_invoice_date']) ?></td><td class="whitespace-nowrap"><?= e($x['tax_invoice_no']) ?></td><td class="max-w-[240px] truncate"><?= e($x['vendor_name']) ?></td>
              <td class="hidden md:table-cell"><?= e($x['vendor_tax_id']) ?></td><td class="hidden md:table-cell"><?= e(branch_label($x['vendor_branch']) ?: '-') ?></td>
              <td class="num" data-csv="<?= $c((int)$x['vat_base']) ?>"><?= money((int)$x['vat_base']) ?></td><td class="num" data-csv="<?= $c((int)$x['vat']) ?>"><?= money((int)$x['vat']) ?></td></tr>
          <?php endforeach; ?>
          <tr class="bg-gray-50 font-bold" data-csv-skip><td colspan="6" class="text-right">รวม</td><td class="num"><?= money($s['purchase_base']) ?></td><td class="num"><?= money($s['input_vat']) ?></td></tr>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
