<?php /** @var array $rows @var array $f */ $filtered = $f['q'] || $f['status'] || $f['from'] || $f['to'];
$sum = array_sum(array_map(fn($r) => $r['status'] === 'cancelled' ? 0 : (int)$r['total'], $rows)); ?>
<div class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">ใบสั่งซื้อ</h1><p class="text-[13px] text-muted"><?= count($rows) ?> รายการ · รวม <?= money($sum) ?> บาท</p></div>
    <div class="flex flex-wrap gap-2">
      <a class="btn" href="<?= e(url('/app/purchase-orders/new', ['reorder' => 1])) ?>"><?= icon('refresh', 'h-4 w-4') ?>สั่งของที่ใกล้หมด</a>
      <a class="btn btn-primary" href="<?= e(url('/app/purchase-orders/new')) ?>"><?= icon('plus', 'h-4 w-4') ?>สร้างใบสั่งซื้อ</a>
    </div>
  </div>
  <div class="card">
    <form class="grid grid-cols-2 gap-2 border-b border-line p-3 md:grid-cols-5">
      <div class="relative col-span-2"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span><input name="q" value="<?= e($f['q']) ?>" class="input !pl-8" placeholder="ค้นหาเลขที่ ผู้จำหน่าย หรือเลขอ้างอิง" aria-label="ค้นหา"></div>
      <select name="status" class="input col-span-2 md:col-span-1" aria-label="สถานะ" onchange="this.form.submit()">
        <?php foreach (['' => 'ทุกสถานะ', 'pending' => 'ค้างรับของ', 'draft' => 'ฉบับร่าง', 'none' => 'รอรับของ', 'partial' => 'รับบางส่วน', 'full' => 'รับครบแล้ว', 'closed' => 'ปิดแล้ว', 'cancelled' => 'ยกเลิก'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select>
      <input type="date" name="from" value="<?= e($f['from']) ?>" class="input" aria-label="ตั้งแต่วันที่" onchange="this.form.submit()"><input type="date" name="to" value="<?= e($f['to']) ?>" class="input" aria-label="ถึงวันที่" onchange="this.form.submit()">
    </form>
    <?php if (!$rows): ?>
      <?= $filtered ? empty_state('ไม่พบใบสั่งซื้อที่ตรงกับเงื่อนไข', '', '', 'search') : empty_state('ยังไม่มีใบสั่งซื้อ', "สร้างใบสั่งซื้อส่งให้ร้าน แล้วกด 'รับของ' เมื่อของมาถึง สต็อกจะเพิ่มให้อัตโนมัติ",
        '<a class="btn btn-primary" href="' . e(url('/app/purchase-orders/new')) . '">' . icon('plus', 'h-4 w-4') . 'สร้างใบสั่งซื้อ</a>', 'cart') ?>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เลขที่</th><th>ผู้จำหน่าย</th><th class="hidden md:table-cell">กำหนดส่ง</th><th class="num">ยอดรวม</th><th>สถานะ</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
          <tr class="<?= $r['status'] === 'cancelled' ? 'text-gray-400' : '' ?>"><td class="whitespace-nowrap"><?= thai_date($r['order_date']) ?></td>
            <td class="whitespace-nowrap"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/purchase-orders/' . $r['id'])) ?>"><?= e($r['po_no']) ?></a></td>
            <td class="max-w-[260px] truncate"><?= e($r['vendor_name']) ?></td><td class="hidden whitespace-nowrap md:table-cell"><?= thai_date($r['expected_date']) ?></td>
            <td class="num font-medium"><?= money((int)$r['total']) ?></td><td><?= po_badge($r['status'], $r['receive_state']) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
