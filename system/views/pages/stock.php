<?php /** @var array $data @var string $q @var string $level */ $rows = $data['rows']; $lv = fn($l) => url('/app/stock', ['q' => $q, 'level' => $l]); ?>
<div class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">สต็อกคงเหลือ</h1><p class="text-[13px] text-muted">วัตถุดิบและสินค้าที่เปิดติดตามสต็อก</p></div>
    <div class="flex flex-wrap gap-2">
      <a class="btn btn-primary" href="<?= e(url('/app/stock-moves/new', ['kind' => 'receive'])) ?>"><?= icon('arrowDown', 'h-4 w-4') ?>รับเข้า</a>
      <a class="btn" href="<?= e(url('/app/stock-moves/new', ['kind' => 'issue'])) ?>"><?= icon('arrowUp', 'h-4 w-4') ?>จ่ายออก</a>
      <a class="btn" href="<?= e(url('/app/stock-moves/new', ['kind' => 'adjust'])) ?>"><?= icon('clipboard', 'h-4 w-4') ?>ตรวจนับ / ปรับยอด</a>
      <?php if ($data['low'] + $data['out']): ?><a class="btn" href="<?= e(url('/app/purchase-orders/new', ['reorder' => 1])) ?>"><?= icon('cart', 'h-4 w-4') ?>สั่งซื้อสินค้าที่ใกล้หมด</a><?php endif; ?>
    </div>
  </div>
  <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?= stat_tile('รายการที่ติดตาม', $data['count'] . ' รายการ', '', $lv(''), $level === '') ?>
    <?= stat_tile('มูลค่าสต็อก (ต้นทุนเฉลี่ย)', '฿' . money($data['total_value'])) ?>
    <?= stat_tile('ใกล้หมด (ถึงจุดสั่งซื้อ)', $data['low'] . ' รายการ', $data['low'] ? 'text-amber-700' : '', $lv('low'), $level === 'low') ?>
    <?= stat_tile('หมดสต็อก', $data['out'] . ' รายการ', $data['out'] ? 'text-red-600' : '', $lv('out'), $level === 'out') ?>
  </div>
  <div class="card">
    <form class="flex flex-wrap gap-2 border-b border-line p-3">
      <div class="relative min-w-[220px] flex-1 sm:max-w-md"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
        <input name="q" value="<?= e($q) ?>" class="input !pl-8" placeholder="ค้นหาชื่อ รหัส หรือหมวดหมู่" aria-label="ค้นหาสินค้า"></div>
      <select name="level" class="input !w-auto" aria-label="สถานะสต็อก" onchange="this.form.submit()">
        <?php foreach (['' => 'ทุกสถานะ', 'alert' => 'ต้องสั่งเพิ่ม (ใกล้หมด + หมด)', 'low' => 'ใกล้หมด', 'out' => 'หมด', 'ok' => 'ปกติ'] as $k => $l): ?><option value="<?= $k ?>" <?= $level === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php if (!$rows): ?>
      <?= $q || $level ? empty_state('ไม่พบสินค้าที่ตรงกับเงื่อนไข', '', '', 'search') : empty_state('ยังไม่มีสินค้าที่ติดตามสต็อก', 'เปิด "ติดตามสต็อก" ในหน้าสินค้า/บริการ หรือรับของเข้าครั้งแรกเพื่อเริ่มนับสต็อก',
        '<div class="flex gap-2"><a class="btn" href="' . e(url('/app/products')) . '">ไปหน้าสินค้า</a><a class="btn btn-primary" href="' . e(url('/app/stock-moves/new', ['kind' => 'receive'])) . '">' . icon('arrowDown', 'h-4 w-4') . 'รับของเข้า</a></div>', 'package') ?>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th class="w-12">รูป</th><th class="hidden sm:table-cell">รหัส</th><th>สินค้า</th><th class="num">คงเหลือ</th><th class="num hidden md:table-cell">จุดสั่งซื้อ</th><th class="num hidden lg:table-cell">ต้นทุนเฉลี่ย</th><th class="num hidden sm:table-cell">มูลค่า</th><th>สถานะ</th><th class="hidden lg:table-cell">เคลื่อนไหวล่าสุด</th><th class="w-1"></th></tr></thead><tbody>
        <?php foreach ($rows as $r): $tone = $r['level'] === 'out' ? 'text-red-600' : ($r['level'] === 'low' ? 'text-amber-700' : ''); ?>
          <tr><td class="!py-1.5"><?= thumb($r['image_id'] !== null ? (int)$r['image_id'] : null, $r['name'], 40) ?></td><td class="hidden whitespace-nowrap text-muted sm:table-cell"><?= e($r['code']) ?></td>
            <td class="min-w-[160px]"><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/stock/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="text-[12px] text-muted"><span class="sm:hidden"><?= e($r['code']) ?><?= $r['category'] ? ' · ' : '' ?></span><?= e($r['category']) ?></div></td>
            <td class="num font-semibold <?= $tone ?>"><?= qty((int)$r['balance_milli']) ?> <span class="font-normal text-muted"><?= e($r['unit']) ?></span></td>
            <td class="num hidden md:table-cell"><?= $r['min_stock_milli'] ? qty((int)$r['min_stock_milli']) : '-' ?></td><td class="num hidden lg:table-cell"><?= money($r['avg_cost']) ?></td><td class="num hidden sm:table-cell"><?= money($r['value']) ?></td>
            <td><?= stock_badge($r['level']) ?></td><td class="hidden whitespace-nowrap lg:table-cell"><?= thai_date($r['last_move']) ?></td>
            <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5">
              <a class="icon-btn" title="รับเข้า" aria-label="รับเข้า <?= e($r['name']) ?>" href="<?= e(url('/app/stock-moves/new', ['kind' => 'receive', 'product' => $r['id']])) ?>"><?= icon('arrowDown', 'h-4 w-4') ?></a>
              <a class="icon-btn" title="จ่ายออก" aria-label="จ่ายออก <?= e($r['name']) ?>" href="<?= e(url('/app/stock-moves/new', ['kind' => 'issue', 'product' => $r['id']])) ?>"><?= icon('arrowUp', 'h-4 w-4') ?></a></div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
