<?php /** @var array $po @var string $html */ $id = (int)$po['id'];
$received = (bool)array_filter($po['receipts'], fn($r) => $r['status'] === 'posted');
$stockLines = array_filter($po['items'], fn($i) => $i['product_id']);
$canReceive = $po['status'] === 'ordered' && array_filter($stockLines, fn($i) => $i['received_milli'] < $i['qty_milli']);
$editable = in_array($po['status'], ['draft', 'ordered'], true) && !$received;
$st = fn($s, $ok, $ask = null) => "act('/api/purchase-orders/$id/status', { status: '$s' }, '$ok" . "แล้ว'" . ($ask ? ", { title: '$ok', message: " . e(json_encode($ask, JSON_UNESCAPED_UNICODE)) . ", confirmText: 'ยืนยัน', danger: " . ($s === 'cancelled' ? 'true' : 'false') . ' }' : '') . ')'; ?>
<div class="space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-2"><a href="<?= e(url('/app/purchase-orders')) ?>" class="icon-btn mt-0.5" aria-label="กลับ"><?= icon('chevronLeft') ?></a>
      <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold">ใบสั่งซื้อ <?= e($po['po_no']) ?></h1><?= po_badge($po['status'], $po['receive_state']) ?></div>
        <p class="text-[13px] text-muted"><?= e($po['vendor_name']) ?> · สั่งเมื่อ <?= thai_date($po['order_date']) ?><?= $po['expected_date'] ? ' · กำหนดส่ง ' . thai_date($po['expected_date']) : '' ?></p></div></div>
    <div class="flex flex-wrap gap-2">
      <?php if ($editable): ?><a class="btn" href="<?= e(url("/app/purchase-orders/$id/edit")) ?>"><?= icon('edit', 'h-4 w-4') ?>แก้ไข</a><?php endif; ?>
      <a class="btn" target="_blank" href="<?= e(url("/print/po/$id", ['auto' => 1])) ?>"><?= icon('printer', 'h-4 w-4') ?>พิมพ์ / PDF</a>
      <?php if ($po['status'] === 'draft'): ?><button class="btn btn-primary" @click="<?= $st('ordered', 'ยืนยันสั่งซื้อ') ?>"><?= icon('check', 'h-4 w-4') ?>ยืนยันสั่งซื้อ</button><?php endif; ?>
      <?php if ($canReceive): ?><a class="btn btn-primary" href="<?= e(url('/app/stock-moves/new', ['kind' => 'receive', 'po' => $id])) ?>"><?= icon('arrowDown', 'h-4 w-4') ?>รับของ</a><?php endif; ?>
    </div>
  </div>
  <?php if ($po['status'] === 'draft'): ?><div class="rounded-md border border-brand-200 bg-brand-50 px-3 py-2 text-[13.5px] text-brand-800">ฉบับร่าง — กด "ยืนยันสั่งซื้อ" ก่อนจึงจะรับของเข้าสต็อกได้</div><?php endif; ?>
  <?php if ($po['status'] === 'ordered' && !$stockLines): ?><div class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[13.5px] text-amber-800">ใบสั่งซื้อนี้ไม่มีรายการที่เชื่อมกับสินค้าในระบบ จึงรับเข้าสต็อกไม่ได้ — เมื่อได้รับของแล้วให้กด "ปิดใบสั่งซื้อ"</div><?php endif; ?>

  <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
    <div class="space-y-4">
      <section class="card"><div class="border-b border-line px-4 py-3"><h2 class="font-semibold">การรับของ</h2></div>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>รายการ</th><th class="num">สั่ง</th><th class="num">รับแล้ว</th><th class="num">ค้างรับ</th><th class="hidden w-40 sm:table-cell"></th></tr></thead><tbody>
          <?php foreach ($po['items'] as $i): $pct = min(100, $i['qty_milli'] ? $i['received_milli'] / $i['qty_milli'] * 100 : 0); $linked = (bool)$i['product_id']; ?>
            <tr><td><?= $linked ? '<a class="text-brand-600 hover:underline" href="' . e(url('/app/stock/' . $i['product_id'])) . '">' . e($i['description']) . '</a>' : e($i['description']) . ' ' . badge('ไม่เชื่อมสต็อก') ?></td>
              <td class="num whitespace-nowrap"><?= qty($i['qty_milli']) ?> <?= e($i['unit']) ?></td><td class="num text-emerald-700"><?= $linked ? qty($i['received_milli']) : '-' ?></td>
              <td class="<?= cx('num', $linked && $i['received_milli'] < $i['qty_milli'] ? 'font-medium text-amber-700' : '') ?>"><?= $linked ? qty(max(0, $i['qty_milli'] - $i['received_milli'])) : '-' ?></td>
              <td class="hidden sm:table-cell"><?php if ($linked): ?><div class="h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-emerald-500" style="width: <?= round($pct, 1) ?>%"></div></div><?php endif; ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div></section>
      <div class="card overflow-hidden bg-gray-100 p-2 sm:p-4"><?= render('partials/scaled_a4', ['html' => $html]) ?></div>
    </div>
    <div class="space-y-4">
      <section class="card p-4"><h2 class="mb-2 font-semibold">สรุปยอด</h2>
        <dl class="space-y-1.5 text-[14px]">
          <div class="flex justify-between"><dt class="text-gray-600">มูลค่าก่อนภาษี</dt><dd class="num"><?= money((int)$po['vat_base']) ?></dd></div>
          <div class="flex justify-between"><dt class="text-gray-600">ภาษีมูลค่าเพิ่ม</dt><dd class="num"><?= money((int)$po['vat']) ?></dd></div>
          <div class="flex justify-between border-t border-line pt-1.5 font-bold"><dt>ยอดรวมทั้งสิ้น</dt><dd class="num"><?= money((int)$po['total']) ?></dd></div>
        </dl></section>
      <section class="card p-4"><h2 class="mb-2 font-semibold">ใบรับของ</h2>
        <?php if (!$po['receipts']): ?><p class="text-[13px] text-muted">ยังไม่ได้รับของ</p><?php else: ?>
          <ul class="space-y-1.5 text-[13.5px]"><?php foreach ($po['receipts'] as $r): ?>
            <li class="flex justify-between gap-2"><a class="<?= cx('font-medium text-brand-600 hover:underline', $r['status'] === 'void' ? 'line-through opacity-60' : '') ?>" href="<?= e(url('/app/stock-moves/' . $r['id'])) ?>"><?= e($r['txn_no']) ?></a><span class="text-muted"><?= thai_date($r['txn_date']) ?><?= $r['reference'] ? ' · ' . e($r['reference']) : '' ?></span></li>
          <?php endforeach; ?></ul><?php endif; ?></section>
      <section class="card p-4"><h2 class="mb-2 font-semibold">ดำเนินการ</h2>
        <div class="flex flex-col gap-2">
          <?php if (!in_array($po['status'], ['draft', 'cancelled'], true)): ?><a class="btn w-full" href="<?= e(url('/app/purchases', ['po' => $id])) ?>"><?= icon('invoice', 'h-4 w-4') ?>บันทึกภาษีซื้อจากใบสั่งซื้อนี้</a><?php endif; ?>
          <div class="flex flex-wrap gap-2">
            <?php if ($po['status'] === 'ordered'): ?><button class="btn btn-sm" @click="<?= $st('closed', 'ปิดใบสั่งซื้อ', 'ปิดใบสั่งซื้อนี้? รายการที่ยังค้างรับจะไม่รอรับอีก') ?>">ปิดใบสั่งซื้อ</button><?php endif; ?>
            <?php if ($po['status'] === 'closed'): ?><button class="btn btn-sm" @click="<?= $st('ordered', 'เปิดใบสั่งซื้ออีกครั้ง') ?>">เปิดอีกครั้ง</button><?php endif; ?>
            <?php if ($editable): ?><button class="btn btn-sm btn-danger" @click="<?= $st('cancelled', 'ยกเลิกใบสั่งซื้อ', "ยกเลิก {$po['po_no']}? เลขที่นี้จะไม่ถูกใช้ซ้ำ") ?>"><?= icon('ban', 'h-4 w-4') ?>ยกเลิก</button><?php endif; ?>
            <?php if ($po['status'] === 'draft'): ?><button class="btn btn-sm btn-danger" @click="poDelete(<?= $id ?>, <?= e(json_encode($po['po_no'])) ?>)"><?= icon('trash', 'h-4 w-4') ?>ลบฉบับร่าง</button><?php endif; ?>
          </div>
        </div>
        <p class="mt-3 text-[12px] text-muted">แก้ไขล่าสุด <?= e(thai_date(substr((string)$po['updated_at'], 0, 10)) . ' ' . substr((string)$po['updated_at'], 11, 5)) ?></p></section>
    </div>
  </div>
</div>
