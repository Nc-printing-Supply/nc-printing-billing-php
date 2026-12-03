<?php
/** @var string $type @var array $f @var array $data @var array $customers */
$meta = DOC_META[$type];
$payable = in_array($type, ['IV', 'TX'], true);
$note = is_note($type);
$statusOptions = [
    'QT' => ['draft' => 'ฉบับร่าง', 'issued' => 'รออนุมัติ', 'accepted' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ', 'void' => 'ยกเลิก'],
    'IV' => ['draft' => 'ฉบับร่าง', 'outstanding' => 'ค้างชำระทั้งหมด', 'unpaid' => 'รอชำระ', 'partial' => 'ชำระบางส่วน', 'overdue' => 'เกินกำหนด', 'paid' => 'ชำระแล้ว', 'void' => 'ยกเลิก'],
    'TX' => ['draft' => 'ฉบับร่าง', 'issued' => 'ออกแล้ว', 'unpaid' => 'รอชำระ', 'partial' => 'ชำระบางส่วน', 'paid' => 'ชำระแล้ว', 'void' => 'ยกเลิก'],
][$type] ?? ['draft' => 'ฉบับร่าง', 'issued' => 'ออกแล้ว', 'void' => 'ยกเลิก'];
$filtered = $f['q'] !== '' || $f['customer_id'] || $f['status'] !== '' || $f['from'] !== '' || $f['to'] !== '';
$newUrl = url('/app/documents/new', ['type' => $type]);
?>
<div class="space-y-4" x-data>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold"><?= e($meta['label']) ?></h1>
      <p class="text-[13px] text-muted">ทั้งหมด <?= $data['count'] ?> รายการ · ยอดรวม <?= money($data['sum_total']) ?> บาท<?= $payable && $data['sum_outstanding'] ? ' · ค้างชำระ ' . money($data['sum_outstanding']) . ' บาท' : '' ?></p></div>
    <a href="<?= e($newUrl) ?>" class="btn btn-primary"><?= icon('plus', 'h-4 w-4') ?>สร้าง<?= e($meta['label']) ?></a>
  </div>
  <div class="card">
    <form class="grid grid-cols-2 gap-2 border-b border-line p-3 md:grid-cols-6">
      <div class="relative col-span-2"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
        <input name="q" value="<?= e($f['q']) ?>" class="input !pl-8" placeholder="ค้นหาเลขที่เอกสาร ชื่อลูกค้า หรือเลขอ้างอิง" aria-label="ค้นหา"></div>
      <select name="customer_id" class="input col-span-2 md:col-span-1" aria-label="ลูกค้า" onchange="this.form.submit()">
        <option value="">ลูกค้าทั้งหมด</option><?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$f['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
      <select name="status" class="input col-span-2 md:col-span-1" aria-label="สถานะ" onchange="this.form.submit()">
        <option value="">ทุกสถานะ</option><?php foreach ($statusOptions as $k => $l): ?><option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <input type="date" name="from" value="<?= e($f['from']) ?>" class="input" aria-label="ตั้งแต่วันที่" onchange="this.form.submit()">
      <input type="date" name="to" value="<?= e($f['to']) ?>" class="input" aria-label="ถึงวันที่" onchange="this.form.submit()">
      <button class="hidden" type="submit">ค้นหา</button>
    </form>
    <?php if ($filtered): ?><div class="flex items-center gap-2 border-b border-line bg-gray-50 px-3 py-1.5 text-[12.5px] text-muted"><?= icon('search', 'h-3.5 w-3.5') ?> กำลังกรองข้อมูล<a class="ml-auto text-brand-600 hover:underline" href="<?= e(url('/app/' . $meta['path'])) ?>">ล้างตัวกรอง</a></div><?php endif; ?>
    <?php if (!$data['rows']): ?>
      <?= $filtered ? empty_state('ไม่พบเอกสารที่ตรงกับเงื่อนไข', 'ลองเปลี่ยนคำค้นหาหรือล้างตัวกรอง', '', 'search')
        : empty_state('ยังไม่มี' . $meta['label'], 'กดปุ่ม "สร้าง' . $meta['label'] . '" เพื่อเริ่มต้น', '<a class="btn btn-primary" href="' . e($newUrl) . '">' . icon('plus', 'h-4 w-4') . 'สร้าง' . e($meta['label']) . '</a>') ?>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>วันที่</th><th>เลขที่เอกสาร</th><th>ลูกค้า</th><th class="hidden md:table-cell"><?= $note ? 'อ้างอิงเอกสารเดิม' : 'อ้างอิง' ?></th>
          <?php if ($type !== 'RE' && $type !== 'DO' && !$note): ?><th class="hidden lg:table-cell"><?= $type === 'QT' ? 'ยืนราคาถึง' : 'ครบกำหนด' ?></th><?php endif; ?>
          <th class="num">ยอดรวม</th><?php if ($payable): ?><th class="num hidden sm:table-cell">คงค้าง</th><?php endif; ?><?php if ($type === 'RE'): ?><th class="num hidden sm:table-cell">รับชำระ</th><?php endif; ?>
          <th>สถานะ</th><th class="w-1"></th></tr></thead>
        <tbody>
          <?php foreach ($data['rows'] as $r): $bal = (int)$r['net_due'] - (int)$r['paid']; ?>
            <tr class="<?= $r['status'] === 'void' ? 'text-gray-400' : '' ?>">
              <td class="whitespace-nowrap"><?= thai_date($r['issue_date']) ?></td>
              <td class="whitespace-nowrap"><a href="<?= e(url('/app/documents/' . $r['id'])) ?>" class="font-medium text-brand-600 hover:underline"><?= e($r['doc_no']) ?></a></td>
              <td class="max-w-[240px] truncate" title="<?= e($r['cust_name']) ?>"><?= e($r['cust_name']) ?></td>
              <td class="hidden max-w-[140px] truncate text-muted md:table-cell"><?= e($r['reference'] ?: '-') ?></td>
              <?php if ($type !== 'RE' && $type !== 'DO' && !$note): ?><td class="hidden whitespace-nowrap lg:table-cell"><?= thai_date($r['due_date']) ?></td><?php endif; ?>
              <td class="num font-medium"><?= money($r['total']) ?></td>
              <?php if ($payable): ?><td class="num hidden sm:table-cell"><?= $r['pay_status'] && $bal > 0 ? money($bal) : '-' ?></td><?php endif; ?>
              <?php if ($type === 'RE'): ?><td class="num hidden sm:table-cell"><?= money($r['paid_this_time'] ?? $r['total']) ?></td><?php endif; ?>
              <td><?= status_badge($r) ?></td>
              <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5">
                <a href="<?= e(url('/app/documents/' . $r['id'])) ?>" title="ดู" aria-label="ดู" class="icon-btn"><?= icon('eye', 'h-4 w-4') ?></a>
                <?php if ($r['status'] !== 'void'): ?><a href="<?= e(url('/app/documents/' . $r['id'] . '/edit')) ?>" title="แก้ไข" aria-label="แก้ไข" class="icon-btn"><?= icon('edit', 'h-4 w-4') ?></a><?php endif; ?>
                <button title="ทำสำเนา" aria-label="ทำสำเนา" class="icon-btn" @click="api('/api/documents/<?= (int)$r['id'] ?>/duplicate', { body: {} }).then((d) => { $store.ui.toast('success', 'ทำสำเนาเป็นฉบับร่าง ' + d.doc_no + ' แล้ว'); location.href = BASE + '/app/documents/' + d.id + '/edit'; }, (e) => $store.ui.toast('error', e.message))"><?= icon('copy', 'h-4 w-4') ?></button>
                <a href="<?= e(url('/print/document/' . $r['id'], ['auto' => 1])) ?>" target="_blank" title="พิมพ์" aria-label="พิมพ์" class="icon-btn hidden sm:block"><?= icon('printer', 'h-4 w-4') ?></a>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <?= pager($data['page'], $data['page_size'], $data['count']) ?>
    <?php endif; ?>
  </div>
</div>
