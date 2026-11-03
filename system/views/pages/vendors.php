<?php /** @var array $rows @var string $q */ ?>
<div class="space-y-4" x-data @party-saved.window="flashNext('success', 'บันทึกผู้จำหน่าย ' + $event.detail.row.name + ' แล้ว'); location.reload()">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">ผู้จำหน่าย</h1><p class="text-[13px] text-muted">ทั้งหมด <?= count($rows) ?> ราย</p></div>
    <button class="btn btn-primary" @click="$dispatch('open-party', { table: 'vendors' })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มผู้จำหน่าย</button>
  </div>
  <div class="card">
    <form class="border-b border-line p-3"><div class="relative max-w-md"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
      <input name="q" value="<?= e($q) ?>" class="input !pl-8" placeholder="ค้นหาชื่อ รหัส เลขผู้เสียภาษี หรือเบอร์โทร" aria-label="ค้นหาผู้จำหน่าย"></div></form>
    <?php if (!$rows): ?><?= $q ? empty_state('ไม่พบผู้จำหน่ายที่ค้นหา', '', '', 'search') : empty_state('ยังไม่มีผู้จำหน่าย', 'เพิ่มร้านที่ซื้อวัตถุดิบ เช่น ร้านเสื้อ ร้านหมึก ร้านไวนิล เพื่อบันทึกภาษีซื้อได้เร็วขึ้น', '', 'users') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th class="hidden sm:table-cell">รหัส</th><th>ชื่อผู้จำหน่าย</th><th class="hidden md:table-cell">เลขผู้เสียภาษี</th><th class="hidden sm:table-cell">ผู้ติดต่อ / โทร</th><th class="num">รายการซื้อ</th><th class="num">ค้างจ่าย</th><th class="w-1"></th></tr></thead><tbody>
        <?php foreach ($rows as $c): $j = e(json_encode($c, JSON_UNESCAPED_UNICODE)); ?>
          <tr><td class="hidden whitespace-nowrap text-muted sm:table-cell"><?= e($c['code']) ?></td>
            <td class="min-w-[160px]"><span class="block text-[12px] text-muted sm:hidden"><?= e($c['code']) ?></span><button class="text-left font-medium text-brand-600 hover:underline" @click="$dispatch('open-party', { table: 'vendors', row: <?= $j ?> })"><?= e($c['name']) ?></button><?php if ($c['branch']): ?><div class="text-[12px] text-muted"><?= e($c['branch']) ?></div><?php endif; ?></td>
            <td class="hidden whitespace-nowrap md:table-cell"><?= e($c['tax_id'] ?: '-') ?></td><td class="hidden sm:table-cell"><?= e($c['contact'] ?: '-') ?><div class="text-[12px] text-muted"><?= e($c['phone']) ?></div></td>
            <td class="num"><?= (int)$c['purchase_count'] ? '<a class="text-brand-600 hover:underline" href="' . e(url('/app/purchases', ['vendor_id' => $c['id']])) . '">' . (int)$c['purchase_count'] . '</a>' : '0' ?></td>
            <td class="num"><?= (int)$c['unpaid'] ? '<span class="font-medium text-amber-700">' . money((int)$c['unpaid']) . '</span>' : '-' ?></td>
            <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5">
              <button class="icon-btn" title="แก้ไข" aria-label="แก้ไข" @click="$dispatch('open-party', { table: 'vendors', row: <?= $j ?> })"><?= icon('edit', 'h-4 w-4') ?></button>
              <button class="icon-btn hover:!bg-red-50 hover:!text-red-600" title="ลบ" aria-label="ลบ" @click="act('/api/vendors/<?= (int)$c['id'] ?>/delete', {}, 'ลบผู้จำหน่ายแล้ว', { title: 'ลบผู้จำหน่าย', message: <?= e(json_encode('ต้องการลบ "' . $c['name'] . '" ใช่หรือไม่?', JSON_UNESCAPED_UNICODE)) ?>, confirmText: 'ลบ', danger: true })"><?= icon('trash', 'h-4 w-4') ?></button></div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <?= render('partials/party_modal', ['table' => 'vendors']) ?>
</div>
