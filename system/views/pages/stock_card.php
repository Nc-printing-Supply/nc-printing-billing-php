<?php /** @var array $product @var array $moves */ $p = $product; $tone = $p['level'] === 'out' ? 'text-red-600' : ($p['level'] === 'low' ? 'text-amber-700' : '');
$nu = fn($k) => e(url('/app/stock-moves/new', ['kind' => $k, 'product' => $p['id']])); ?>
<div class="space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-2">
      <a href="<?= e(url('/app/stock')) ?>" class="icon-btn mt-0.5" aria-label="กลับ"><?= icon('chevronLeft') ?></a>
      <?php if ($p['image_id']): ?><a href="<?= e(url('/media/' . $p['image_id'])) ?>" target="_blank"><?= thumb((int)$p['image_id'], $p['name'], 64) ?></a><?php else: ?><?= thumb(null, $p['name'], 64) ?><?php endif; ?>
      <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold"><?= e($p['name']) ?></h1><?= $p['track_stock'] ? stock_badge($p['level']) : badge('ไม่ได้ติดตามสต็อก') ?></div>
        <p class="text-[13px] text-muted"><?= e($p['code']) ?><?= $p['category'] ? ' · ' . e($p['category']) : '' ?> · บัตรคุมสต็อก</p></div>
    </div>
    <div class="flex flex-wrap gap-2"><a class="btn btn-primary" href="<?= $nu('receive') ?>"><?= icon('arrowDown', 'h-4 w-4') ?>รับเข้า</a><a class="btn" href="<?= $nu('issue') ?>"><?= icon('arrowUp', 'h-4 w-4') ?>จ่ายออก</a><a class="btn" href="<?= $nu('adjust') ?>"><?= icon('clipboard', 'h-4 w-4') ?>ปรับยอด</a></div>
  </div>
  <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?= stat_tile('คงเหลือ', qty((int)$p['balance_milli']) . ' ' . $p['unit'], $tone) ?>
    <?= stat_tile('จุดสั่งซื้อ', $p['min_stock_milli'] ? qty((int)$p['min_stock_milli']) . ' ' . $p['unit'] : 'ไม่ได้ตั้ง') ?>
    <?= stat_tile('ต้นทุนเฉลี่ย / ล่าสุด', money($p['avg_cost']) . ' / ' . money((int)$p['cost'])) ?>
    <?= stat_tile('มูลค่าคงเหลือ', '฿' . money(div_round_half_up(max((int)$p['balance_milli'], 0) * $p['avg_cost'], 1000))) ?>
  </div>
  <div class="card">
    <div class="border-b border-line px-4 py-3"><h2 class="font-semibold">ความเคลื่อนไหว</h2></div>
    <?php if (!$moves): ?><?= empty_state('ยังไม่มีความเคลื่อนไหว', '', '', 'swap') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เลขที่</th><th>ประเภท</th><th class="hidden md:table-cell">อ้างอิง</th><th class="num">เข้า</th><th class="num">ออก</th><th class="num">คงเหลือ</th><th class="num hidden sm:table-cell">ต้นทุน/หน่วย</th></tr></thead><tbody>
        <?php foreach ($moves as $m): $qm = $m['qty_milli']; ?>
          <tr><td class="whitespace-nowrap"><?= thai_date($m['txn_date']) ?></td><td class="whitespace-nowrap"><a class="text-brand-600 hover:underline" href="<?= e(url('/app/stock-moves/' . $m['txn_id'])) ?>"><?= e($m['txn_no']) ?></a></td>
            <td><?= badge(STOCK_KIND_LABEL[$m['kind']], KIND_COLOR[$m['kind']]) ?></td>
            <td class="hidden max-w-[260px] truncate text-[13px] md:table-cell"><?php if ($m['po_no']): ?><a class="text-brand-600 hover:underline" href="<?= e(url('/app/purchase-orders/' . $m['po_id'])) ?>"><?= e($m['po_no']) ?></a><?php elseif ($m['doc_no']): ?><a class="text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $m['document_id'])) ?>"><?= e($m['doc_no']) ?></a><?php else: ?><?= e($m['vendor_name'] ?: ($m['reference'] ?: ($m['txn_note'] ?: ($m['note'] ?: '-')))) ?><?php endif; ?></td>
            <td class="num text-emerald-700"><?= $qm > 0 ? qty($qm) : '' ?></td><td class="num text-red-600"><?= $qm < 0 ? qty(-$qm) : '' ?></td><td class="num font-semibold"><?= qty($m['balance_milli']) ?></td>
            <td class="num hidden sm:table-cell"><?= $m['kind'] === 'receive' ? money((int)$m['unit_cost']) : '-' ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <p class="text-[12px] text-muted">แสดงเฉพาะรายการที่ยังไม่ถูกยกเลิก<?php if (!$p['image_id']): ?> · <a class="text-brand-600 hover:underline" href="<?= e(url('/app/products')) ?>">เพิ่มรูปสินค้าได้ที่หน้าสินค้า/บริการ</a><?php endif; ?></p>
</div>
