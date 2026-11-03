<?php /** @var string $type @var array $sources */ $label = DOC_META[$type]['label']; ?>
<div class="space-y-4" x-data="{ q: '' }">
  <div class="flex items-center gap-2">
    <a href="<?= e(url('/app/' . DOC_META[$type]['path'])) ?>" class="icon-btn" aria-label="ย้อนกลับ"><?= icon('chevronLeft') ?></a>
    <div><h1 class="text-xl font-bold">สร้าง<?= e($label) ?></h1><p class="text-[13px] text-muted">ขั้นที่ 1: เลือกเอกสารเดิมที่ต้องการ<?= $type === 'CN' ? 'ลดหนี้' : 'เพิ่มหนี้' ?> (แนะนำใบกำกับภาษี เพื่อให้ปรับภาษีขายได้ถูกต้อง)</p></div>
  </div>
  <div class="card">
    <div class="border-b border-line p-3"><div class="relative max-w-md"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
      <input class="input !pl-8" placeholder="ค้นหาเลขที่เอกสารหรือชื่อลูกค้า" x-model="q" aria-label="ค้นหาเอกสารเดิม" autofocus></div></div>
    <?php if (!$sources): ?><?= empty_state('ไม่พบเอกสารที่ออกแล้ว') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่</th><th>เอกสาร</th><th>ลูกค้า</th><th class="num">ยอดรวม</th><th></th></tr></thead><tbody>
        <?php foreach ($sources as $s): ?>
          <tr x-show="!q || <?= e(json_encode(mb_strtolower($s['doc_no'] . ' ' . $s['cust_name']), JSON_UNESCAPED_UNICODE)) ?>.includes(q.toLowerCase())">
            <td class="whitespace-nowrap"><?= thai_date($s['issue_date']) ?></td><td class="whitespace-nowrap"><b><?= e($s['doc_no']) ?></b><div class="text-[12px] text-muted"><?= e(DOC_META[$s['doc_type']]['label']) ?></div></td>
            <td class="max-w-[260px] truncate"><?= e($s['cust_name']) ?></td><td class="num"><?= money($s['total']) ?></td>
            <td class="text-right"><a class="btn btn-sm btn-primary" href="<?= e(url('/app/documents/new', ['type' => $type, 'from' => $s['id']])) ?>">เลือก</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
