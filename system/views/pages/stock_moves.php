<?php /** @var array $rows @var array $f */ ?>
<div class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">รับเข้า / จ่ายออก</h1><p class="text-[13px] text-muted"><?= count($rows) ?> รายการ</p></div>
    <div class="flex flex-wrap gap-2">
      <a class="btn btn-primary" href="<?= e(url('/app/stock-moves/new', ['kind' => 'receive'])) ?>"><?= icon('arrowDown', 'h-4 w-4') ?>รับเข้า</a>
      <a class="btn" href="<?= e(url('/app/stock-moves/new', ['kind' => 'issue'])) ?>"><?= icon('arrowUp', 'h-4 w-4') ?>จ่ายออก</a>
      <a class="btn" href="<?= e(url('/app/stock-moves/new', ['kind' => 'adjust'])) ?>"><?= icon('clipboard', 'h-4 w-4') ?>ปรับยอด</a>
    </div>
  </div>
  <div class="flex gap-1 overflow-x-auto border-b border-line">
    <?php foreach (['' => 'ทั้งหมด', 'receive' => 'รับเข้า', 'issue' => 'จ่ายออก', 'adjust' => 'ปรับยอด'] as $k => $l): ?>
      <a href="<?= e(url('/app/stock-moves', ['kind' => $k, 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']])) ?>" class="<?= cx('whitespace-nowrap border-b-2 px-3 py-2 text-[14px]', $f['kind'] === $k ? 'border-brand-600 font-semibold text-brand-700' : 'border-transparent text-gray-600 hover:text-ink') ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <form class="grid grid-cols-2 gap-2 border-b border-line p-3 md:grid-cols-4"><input type="hidden" name="kind" value="<?= e($f['kind']) ?>">
      <div class="relative col-span-2"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span><input name="q" value="<?= e($f['q']) ?>" class="input !pl-8" placeholder="ค้นหาเลขที่ สินค้า ผู้จำหน่าย ใบสั่งซื้อ หรืองานขาย" aria-label="ค้นหา"></div>
      <input type="date" name="from" value="<?= e($f['from']) ?>" class="input" aria-label="ตั้งแต่วันที่" onchange="this.form.submit()"><input type="date" name="to" value="<?= e($f['to']) ?>" class="input" aria-label="ถึงวันที่" onchange="this.form.submit()">
    </form>
    <?php if (!$rows): ?><?= empty_state('ยังไม่มีรายการ', 'รับของเข้า จ่ายวัตถุดิบไปใช้ หรือตรวจนับสต็อก จะแสดงที่นี่', '', 'swap') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เลขที่</th><th>ประเภท</th><th>สินค้า</th><th class="hidden md:table-cell">อ้างอิง</th><th class="num hidden sm:table-cell">มูลค่ารับเข้า</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $r): $void = $r['status'] === 'void'; ?>
          <tr class="<?= $void ? 'text-gray-400' : '' ?>"><td class="whitespace-nowrap"><?= thai_date($r['txn_date']) ?></td>
            <td class="whitespace-nowrap"><a class="<?= cx('font-medium text-brand-600 hover:underline', $void ? 'line-through' : '') ?>" href="<?= e(url('/app/stock-moves/' . $r['id'])) ?>"><?= e($r['txn_no']) ?></a></td>
            <td><?= badge(STOCK_KIND_LABEL[$r['kind']], $void ? 'gray' : KIND_COLOR[$r['kind']]) ?><?= $r['auto'] ? ' <span class="text-[11.5px] text-muted">อัตโนมัติ</span>' : '' ?></td>
            <td class="max-w-[280px] truncate" title="<?= e((string)$r['items']) ?>"><?php if ($r['image_count'] > 0): ?><span class="mr-1 inline-flex items-center gap-0.5 rounded bg-gray-100 px-1 text-[11.5px] text-gray-600" title="มีรูป <?= (int)$r['image_count'] ?> รูป"><?= icon('upload', 'h-3 w-3') ?><?= (int)$r['image_count'] ?></span><?php endif; ?><?= e((string)$r['items']) ?></td>
            <td class="hidden max-w-[200px] truncate md:table-cell"><?= e($r['po_no'] ?? ($r['doc_no'] ? DOC_META[$r['doc_type']]['label'] . ' ' . $r['doc_no'] : ($r['vendor_name'] ?: ($r['reference'] ?: '-')))) ?></td>
            <td class="num hidden sm:table-cell"><?= $r['kind'] === 'receive' ? money((int)$r['value']) : '-' ?></td><td><?= $void ? badge('ยกเลิก') : '' ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
