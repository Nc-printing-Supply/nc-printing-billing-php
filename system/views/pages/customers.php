<?php /** @var array $rows @var string $q */ ?>
<div class="space-y-4" x-data @party-saved.window="flashNext('success', 'บันทึกลูกค้า ' + $event.detail.row.name + ' แล้ว'); location.reload()">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">ลูกค้า</h1><p class="text-[13px] text-muted">ทั้งหมด <?= count($rows) ?> ราย</p></div>
    <button class="btn btn-primary" @click="$dispatch('open-party', { table: 'customers' })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มลูกค้า</button>
  </div>
  <div class="card">
    <form class="border-b border-line p-3"><div class="relative max-w-md"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
      <input name="q" value="<?= e($q) ?>" class="input !pl-8" placeholder="ค้นหาชื่อ รหัส เลขผู้เสียภาษี หรือเบอร์โทร" aria-label="ค้นหาลูกค้า"></div></form>
    <?php if (!$rows): ?><?= $q ? empty_state('ไม่พบลูกค้าที่ค้นหา', '', '', 'search') : empty_state('ยังไม่มีลูกค้า', 'เพิ่มลูกค้าเพื่อใช้ออกเอกสารได้รวดเร็วขึ้น', '', 'users') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th class="hidden sm:table-cell">รหัส</th><th>ชื่อลูกค้า</th><th class="hidden md:table-cell">เลขผู้เสียภาษี</th><th class="hidden sm:table-cell">ผู้ติดต่อ / โทร</th><th class="num">เอกสาร</th><th class="num">ค้างชำระ</th><th class="w-1"></th></tr></thead><tbody>
        <?php foreach ($rows as $c): ?>
          <tr><td class="hidden whitespace-nowrap text-muted sm:table-cell"><?= e($c['code']) ?></td>
            <td class="min-w-[160px]"><span class="block text-[12px] text-muted sm:hidden"><?= e($c['code']) ?></span><button class="text-left font-medium text-brand-600 hover:underline" @click="$dispatch('open-party', { table: 'customers', row: <?= e(json_encode($c, JSON_UNESCAPED_UNICODE)) ?> })"><?= e($c['name']) ?></button><?php if ($c['branch']): ?><div class="text-[12px] text-muted"><?= e($c['branch']) ?></div><?php endif; ?></td>
            <td class="hidden whitespace-nowrap md:table-cell"><?= e($c['tax_id'] ?: '-') ?></td>
            <td class="hidden sm:table-cell"><?= e($c['contact'] ?: '-') ?><div class="text-[12px] text-muted"><?= e($c['phone']) ?></div></td>
            <td class="num"><?= (int)$c['doc_count'] ? '<a class="text-brand-600 hover:underline" href="' . e(url('/app/invoices', ['customer_id' => $c['id']])) . '">' . (int)$c['doc_count'] . '</a>' : '0' ?></td>
            <td class="num"><?= (int)$c['outstanding'] ? '<span class="font-medium text-amber-700">' . money($c['outstanding']) . '</span>' : '-' ?></td>
            <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5">
              <a href="<?= e(url('/app/documents/new', ['type' => 'QT', 'customer' => $c['id']])) ?>" title="สร้างใบเสนอราคา" aria-label="สร้างใบเสนอราคา" class="icon-btn hidden sm:block"><?= icon('quote', 'h-4 w-4') ?></a>
              <button class="icon-btn" title="แก้ไข" aria-label="แก้ไข" @click="$dispatch('open-party', { table: 'customers', row: <?= e(json_encode($c, JSON_UNESCAPED_UNICODE)) ?> })"><?= icon('edit', 'h-4 w-4') ?></button>
              <button class="icon-btn hover:!bg-red-50 hover:!text-red-600" title="ลบ" aria-label="ลบ" @click="act('/api/customers/<?= (int)$c['id'] ?>/delete', {}, 'ลบลูกค้าแล้ว', { title: 'ลบลูกค้า', message: <?= e(json_encode('ต้องการลบ "' . $c['name'] . '" ใช่หรือไม่?', JSON_UNESCAPED_UNICODE)) ?>, confirmText: 'ลบ', danger: true })"><?= icon('trash', 'h-4 w-4') ?></button>
            </div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  <?= render('partials/party_modal', ['table' => 'customers']) ?>
</div>
