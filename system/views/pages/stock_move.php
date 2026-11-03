<?php /** @var array $t */ $k = $t['kind']; ?>
<div class="mx-auto max-w-4xl space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-2"><a href="<?= e(url('/app/stock-moves')) ?>" class="icon-btn mt-0.5" aria-label="กลับ"><?= icon('chevronLeft') ?></a>
      <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold"><?= e(STOCK_KIND_LABEL[$k] . ' ' . $t['txn_no']) ?></h1><?= $t['status'] === 'void' ? badge('ยกเลิก') : badge(STOCK_KIND_LABEL[$k], KIND_COLOR[$k]) ?><?= $t['auto'] ? badge('ตัดสต็อกอัตโนมัติจากงานขาย', 'violet') : '' ?></div>
        <p class="text-[13px] text-muted"><?= thai_date($t['txn_date']) ?></p></div></div>
    <?php if ($t['status'] === 'posted' && !$t['auto']): ?>
      <button class="btn btn-danger" @click="act('/api/stock/txns/<?= (int)$t['id'] ?>/void', {}, 'ยกเลิก <?= e($t['txn_no']) ?> แล้ว', { title: 'ยกเลิกรายการสต็อก', message: 'ยกเลิก <?= e($t['txn_no']) ?>? ยอดสต็อกจะถูกคืนกลับเหมือนไม่เคยทำรายการนี้', confirmText: 'ยกเลิกรายการ', danger: true })"><?= icon('ban', 'h-4 w-4') ?>ยกเลิกรายการ</button>
    <?php endif; ?>
  </div>
  <?php if ($t['status'] === 'void'): ?><div class="rounded-md bg-gray-100 px-3 py-2 text-[14px] text-gray-600">รายการนี้ถูกยกเลิกแล้ว ไม่นับในยอดสต็อก</div><?php endif; ?>
  <?php if ($t['auto']): ?><div class="rounded-md border border-violet-200 bg-violet-50 px-3 py-2 text-[13.5px] text-violet-800">รายการนี้สร้างอัตโนมัติจากเอกสารขาย แก้ไขหรือยกเลิกได้ที่เอกสารต้นทาง (ยกเลิกเอกสารแล้วสต็อกจะคืนให้เอง)</div><?php endif; ?>
  <div class="card space-y-4 p-4 text-[14px]">
    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 sm:grid-cols-[auto_1fr_auto_1fr]">
      <dt class="text-muted">วันที่</dt><dd><?= thai_date($t['txn_date']) ?></dd>
      <?php if ($t['vendor_name']): ?><dt class="text-muted">ผู้จำหน่าย</dt><dd><?= e($t['vendor_name']) ?></dd><?php endif; ?>
      <?php if ($t['po_no']): ?><dt class="text-muted">ใบสั่งซื้อ</dt><dd><a class="text-brand-600 hover:underline" href="<?= e(url('/app/purchase-orders/' . $t['po_id'])) ?>"><?= e($t['po_no']) ?></a></dd><?php endif; ?>
      <?php if ($t['doc_no']): ?><dt class="text-muted">ใช้กับงาน</dt><dd><a class="text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $t['document_id'])) ?>"><?= e(DOC_META[$t['doc_type']]['label'] . ' ' . $t['doc_no']) ?></a></dd><?php endif; ?>
      <?php if ($t['reference']): ?><dt class="text-muted">เลขอ้างอิง</dt><dd><?= e($t['reference']) ?></dd><?php endif; ?>
      <?php if ($t['note']): ?><dt class="text-muted">หมายเหตุ</dt><dd class="whitespace-pre-line"><?= e($t['note']) ?></dd><?php endif; ?>
    </dl>
    <div class="table-wrap rounded-md border border-line"><table class="tbl"><thead><tr><th>สินค้า</th><th class="num"><?= $k === 'adjust' ? 'ปรับ (+/−)' : 'จำนวน' ?></th><?php if ($k === 'receive'): ?><th class="num">ต้นทุน/หน่วย</th><th class="num">รวม</th><?php endif; ?></tr></thead><tbody>
      <?php $sum = 0; foreach ($t['lines'] as $l): $qm = $l['qty_milli']; $amt = div_round_half_up($qm * (int)$l['unit_cost'], 1000); $sum += $amt; ?>
        <tr><td><div class="flex items-center gap-2"><?= thumb($l['image_id'] !== null ? (int)$l['image_id'] : null, $l['name'], 32) ?><div><a class="text-brand-600 hover:underline" href="<?= e(url('/app/stock/' . $l['product_id'])) ?>"><?= e($l['name']) ?></a><div class="text-[12px] text-muted"><?= e($l['code']) ?><?= $l['note'] ? ' · ' . e($l['note']) : '' ?></div></div></div></td>
          <td class="num whitespace-nowrap"><?= $k === 'adjust' && $qm > 0 ? '+' : '' ?><?= qty($k === 'issue' ? -$qm : $qm) ?> <?= e($l['unit']) ?></td>
          <?php if ($k === 'receive'): ?><td class="num"><?= money((int)$l['unit_cost']) ?></td><td class="num"><?= money($amt) ?></td><?php endif; ?></tr>
      <?php endforeach; ?>
      <?php if ($k === 'receive' && count($t['lines']) > 1): ?><tr class="font-semibold"><td colspan="3" class="text-right">รวม</td><td class="num"><?= money($sum) ?></td></tr><?php endif; ?>
    </tbody></table></div>
    <div><div class="mb-1.5 font-semibold">รูปภาพประกอบ</div>
      <?= render('partials/gallery', ['items' => array_map(fn($i) => ['image_id' => (int)$i['image_id'], 'caption' => $i['caption']], $t['images']), 'txnId' => (int)$t['id']]) ?>
      <p class="mt-1.5 text-[12px] text-muted">เช่น รูปใบส่งของ สภาพสินค้าที่รับ หรือหลักฐานการเบิกใช้ (สูงสุด <?= MAX_TXN_IMAGES ?> รูป)</p></div>
  </div>
</div>
