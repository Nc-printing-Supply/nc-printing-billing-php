<?php /** @var array $rows @var array $f */ $sum = array_sum(array_column($rows, 'amount')); ?>
<div class="space-y-4">
  <div><h1 class="text-xl font-bold">รายการรับชำระ</h1><p class="text-[13px] text-muted"><?= count($rows) ?> รายการ · รวม <?= money($sum) ?> บาท</p></div>
  <div class="card">
    <form class="grid grid-cols-2 gap-2 border-b border-line p-3 md:grid-cols-5">
      <div class="relative col-span-2"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span><input name="q" value="<?= e($f['q']) ?>" class="input !pl-8" placeholder="ค้นหาเลขเอกสาร ลูกค้า หรือเลขอ้างอิง" aria-label="ค้นหา"></div>
      <select name="method" class="input" aria-label="วิธีชำระ" onchange="this.form.submit()"><option value="">ทุกวิธีชำระ</option><?php foreach (METHOD_LABEL as $k => $l): ?><option value="<?= $k ?>" <?= $f['method'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <input type="date" name="from" value="<?= e($f['from']) ?>" class="input" aria-label="ตั้งแต่วันที่" onchange="this.form.submit()"><input type="date" name="to" value="<?= e($f['to']) ?>" class="input" aria-label="ถึงวันที่" onchange="this.form.submit()">
    </form>
    <?php if (!$rows): ?><?= empty_state('ไม่มีรายการรับชำระ', 'บันทึกรับชำระได้จากหน้ารายละเอียดใบแจ้งหนี้', '', 'wallet') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เอกสาร</th><th>ลูกค้า</th><th class="hidden sm:table-cell">วิธีชำระ</th><th class="hidden md:table-cell">อ้างอิง</th><th>ใบเสร็จ</th><th class="num">จำนวนเงิน</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
          <tr><td class="whitespace-nowrap"><?= thai_date($r['paid_at']) ?></td>
            <td class="whitespace-nowrap"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $r['document_id'])) ?>"><?= e($r['doc_no']) ?></a><div class="text-[12px] text-muted"><?= $r['doc_type'] === 'QT' ? 'มัดจำ' : e(DOC_META[$r['doc_type']]['label']) ?></div></td>
            <td class="max-w-[220px] truncate"><?= e($r['cust_name']) ?></td><td class="hidden sm:table-cell"><?= e(METHOD_LABEL[$r['method']] ?? '') ?></td><td class="hidden text-muted md:table-cell"><?= e($r['reference'] ?: '-') ?></td>
            <td class="whitespace-nowrap"><?= $r['receipt_id'] ? '<a class="text-brand-600 hover:underline" href="' . e(url('/app/documents/' . $r['receipt_id'])) . '">' . e($r['receipt_no']) . '</a>' : '-' ?></td><td class="num font-medium"><?= money($r['amount']) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
