<?php /** Revenue Department layout of รายงานภาษีขาย / รายงานภาษีซื้อ. @var string $kind @var string $period @var array $r @var array $co */
$sales = $kind === 'sales';
$title = $sales ? 'รายงานภาษีขาย' : 'รายงานภาษีซื้อ';
$rows = $sales
    ? array_map(fn($x) => ['date' => thai_date($x['issue_date']), 'no' => $x['doc_no'], 'name' => $x['cust_name'], 'tax' => $x['cust_tax_id'], 'branch' => branch_label($x['cust_branch']),
        'base' => (int)$x['vat_base'], 'vat' => (int)$x['vat'], 'note' => $x['status'] === 'void' ? 'ยกเลิก' : ($x['doc_type'] === 'TX' ? '' : DOC_META[$x['doc_type']]['label'] . ' อ้างอิง ' . ($x['source_no'] ?? ''))], $r['sales'])
    : array_map(fn($x) => ['date' => thai_date($x['tax_invoice_date']), 'no' => $x['tax_invoice_no'], 'name' => $x['vendor_name'], 'tax' => $x['vendor_tax_id'], 'branch' => branch_label($x['vendor_branch']),
        'base' => (int)$x['vat_base'], 'vat' => (int)$x['vat'], 'note' => ''], $r['purchases']);
$base = $sales ? $r['summary']['sales_base'] : $r['summary']['purchase_base'];
$vat = $sales ? $r['summary']['output_vat'] : $r['summary']['input_vat'];
?>
<div class="bg-white p-[10mm] text-[11.5px] text-black print:p-0">
  <h1 class="text-center text-[16px] font-bold"><?= $title ?></h1>
  <div class="mt-1 text-center">เดือนภาษี <?= period_label($period) ?></div>
  <div class="mt-3 grid grid-cols-2 gap-x-6 gap-y-0.5">
    <div>ชื่อผู้ประกอบการ: <b><?= e($co['company_name'] ?: '-') ?></b></div><div class="text-right">เลขประจำตัวผู้เสียภาษีอากร: <b><?= e($co['tax_id'] ?: '-') ?></b></div>
    <div>ชื่อสถานประกอบการ: <?= e($co['brand_name'] ?: ($co['company_name'] ?: '-')) ?></div><div class="text-right"><?= e(branch_label($co['branch']) ?: 'สำนักงานใหญ่') ?></div>
    <div class="col-span-2">ที่อยู่: <?= e($co['address'] ?: '-') ?></div>
  </div>
  <table class="reg mt-3 w-full border-collapse">
    <thead>
      <tr class="bg-gray-100 text-center"><th rowspan="2" class="w-10">ลำดับ</th><th colspan="2">ใบกำกับภาษี</th><th rowspan="2"><?= $sales ? 'ชื่อผู้ซื้อสินค้า/ผู้รับบริการ' : 'ชื่อผู้ขายสินค้า/ผู้ให้บริการ' ?></th>
        <th rowspan="2" class="w-32">เลขประจำตัวผู้เสียภาษีอากร</th><th rowspan="2" class="w-28">สถานประกอบการ</th><th rowspan="2" class="w-28">มูลค่าสินค้าหรือบริการ</th><th rowspan="2" class="w-24">จำนวนเงินภาษีมูลค่าเพิ่ม</th><?= $sales ? '<th rowspan="2" class="w-40">หมายเหตุ</th>' : '' ?></tr>
      <tr class="bg-gray-100 text-center"><th class="w-20">วัน เดือน ปี</th><th class="w-32">เลขที่</th></tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="<?= $sales ? 9 : 8 ?>" class="py-6 text-center text-gray-500">ไม่มีรายการ</td></tr><?php endif; ?>
      <?php foreach ($rows as $i => $x): ?>
        <tr class="break-inside-avoid"><td class="text-center"><?= $i + 1 ?></td><td class="text-center"><?= $x['date'] ?></td><td><?= e($x['no']) ?></td><td><?= e($x['name']) ?></td><td class="text-center"><?= e($x['tax']) ?></td><td><?= e($x['branch']) ?></td>
          <td class="text-right tabular-nums"><?= money($x['base']) ?></td><td class="text-right tabular-nums"><?= money($x['vat']) ?></td><?= $sales ? '<td>' . e($x['note']) . '</td>' : '' ?></tr>
      <?php endforeach; ?>
      <tr class="font-bold"><td colspan="6" class="text-right">รวม</td><td class="text-right tabular-nums"><?= money($base) ?></td><td class="text-right tabular-nums"><?= money($vat) ?></td><?= $sales ? '<td></td>' : '' ?></tr>
    </tbody>
  </table>
  <div class="mt-2 text-[10.5px] text-gray-600">พิมพ์จากระบบ <?= e($co['brand_name'] ?: $co['company_name']) ?> · ใบลดหนี้แสดงเป็นจำนวนติดลบ · ใบกำกับที่ยกเลิกแสดงยอดเป็นศูนย์</div>
</div>
