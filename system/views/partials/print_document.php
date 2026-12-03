<?php
/**
 * A4 document, identical on screen and in print.
 * @var array $d document (with items, source, receipt_payment) @var array $co settings @var bool $copy
 * @var bool $prices false = delivery note printed without prices
 * @var array|null $variant overrides for purchase orders: title, title_en, party_label, due_label, sign, show_bank
 */
$copy = $copy ?? false;
$prices = $prices ?? true;
$isDelivery = $d['doc_type'] === 'DO';
$variant = $variant ?? null;
$meta = $variant ?? DOC_META[$d['doc_type']];
$sign = $variant['sign'] ?? ['QT' => ['ผู้อนุมัติสั่งซื้อ', 'ผู้เสนอราคา'], 'DO' => ['ผู้รับของ', 'ผู้ส่งของ'], 'IV' => ['ผู้รับวางบิล', 'ผู้วางบิล'], 'RE' => ['ผู้จ่ายเงิน', 'ผู้รับเงิน'],
    'TX' => ['ผู้จ่ายเงิน', 'ผู้รับเงิน'], 'CN' => ['ผู้รับใบลดหนี้', 'ผู้ออกใบลดหนี้'], 'DN' => ['ผู้รับใบเพิ่มหนี้', 'ผู้ออกใบเพิ่มหนี้']][$d['doc_type']];
$rp = $d['receipt_payment'] ?? null;
$src = $d['source'] ?? null;
$balanceAfter = $rp && $src ? (int)$src['net_due'] - (int)$rp['paid_to_date'] : null;
$showBank = ($variant ? $variant['show_bank'] : in_array($d['doc_type'], ['QT', 'IV'], true)) && $co['bank_accounts'];
$words = $rp ? (int)$rp['amount'] : (int)$d['total'] - (int)$d['deposit'];
$isNote = is_note($d['doc_type']);
$title = $variant['title'] ?? $meta['title'];
$titleEn = $variant['title_en'] ?? $meta['title_en'];
?>
<div class="a4 relative mx-auto bg-white text-[12.5px] leading-[1.45] text-black">
  <?php if ($d['status'] === 'void'): ?><div class="pointer-events-none absolute inset-0 flex items-center justify-center"><span class="rotate-[-25deg] rounded border-4 border-red-500/60 px-6 text-[64px] font-bold text-red-500/50">ยกเลิก</span></div><?php endif; ?>
  <?php if ($d['status'] === 'draft'): ?><div class="pointer-events-none absolute inset-0 flex items-center justify-center"><span class="rotate-[-25deg] text-[72px] font-bold text-gray-300/70">ฉบับร่าง</span></div><?php endif; ?>
  <header class="flex items-start justify-between gap-6">
    <div class="flex min-w-0 gap-3">
      <?php if ($co['logo_data_url']): ?><img src="<?= e($co['logo_data_url']) ?>" alt="" class="h-16 w-16 shrink-0 object-contain"><?php endif; ?>
      <div class="min-w-0">
        <div class="text-[15px] font-bold"><?= e($co['company_name'] ?: $co['brand_name']) ?></div>
        <?php if ($co['brand_name'] && $co['company_name']): ?><div class="text-[12px] text-gray-600"><?= e($co['brand_name']) ?></div><?php endif; ?>
        <?php if ($co['address']): ?><div class="whitespace-pre-line"><?= e($co['address']) ?></div><?php endif; ?>
        <?php if ($co['tax_id']): ?><div>เลขประจำตัวผู้เสียภาษี <?= e($co['tax_id']) ?><?= $co['branch'] ? ' (' . e($co['branch']) . ')' : '' ?></div><?php endif; ?>
        <div><?= e(implode(' · ', array_filter([$co['phone'] ? 'โทร ' . $co['phone'] : '', $co['email'], $co['website']]))) ?></div>
      </div>
    </div>
    <div class="shrink-0 text-right">
      <div class="text-[20px] font-bold leading-tight text-brand-700"><?= e($title) ?></div>
      <div class="text-[11.5px] tracking-wider text-gray-500"><?= e($titleEn) ?></div>
      <div class="mt-1 inline-block rounded border border-gray-400 px-2 text-[11.5px]"><?= $copy ? 'สำเนา / COPY' : 'ต้นฉบับ / ORIGINAL' ?></div>
    </div>
  </header>

  <section class="mt-4 grid grid-cols-[1fr_230px] gap-3">
    <div class="rounded border border-gray-300 p-2.5">
      <div class="text-[11.5px] text-gray-500"><?= e($variant['party_label'] ?? 'ลูกค้า / Customer') ?></div>
      <div class="font-semibold"><?= e($d['cust_name']) ?></div>
      <?php if ($d['cust_address']): ?><div class="whitespace-pre-line"><?= e($d['cust_address']) ?></div><?php endif; ?>
      <?php if ($d['cust_tax_id']): ?><div>เลขประจำตัวผู้เสียภาษี <?= e($d['cust_tax_id']) ?><?= $d['cust_branch'] ? ' (' . e($d['cust_branch']) . ')' : '' ?></div><?php endif; ?>
      <?php if ($d['cust_contact'] || $d['cust_phone']): ?><div><?= e(implode(' · ', array_filter([$d['cust_contact'] ? 'ผู้ติดต่อ ' . $d['cust_contact'] : '', $d['cust_phone'] ? 'โทร ' . $d['cust_phone'] : '']))) ?></div><?php endif; ?>
    </div>
    <table class="rounded border border-gray-300 text-[12px]"><tbody class="[&_td]:px-2.5 [&_td]:py-[3px]">
      <tr><td class="text-gray-500">เลขที่</td><td class="text-right font-semibold"><?= e($d['doc_no']) ?></td></tr>
      <tr><td class="text-gray-500">วันที่</td><td class="text-right"><?= thai_date($d['issue_date']) ?></td></tr>
      <?php if ($d['due_date']): ?><tr><td class="text-gray-500"><?= e($variant['due_label'] ?? ($d['doc_type'] === 'QT' ? 'ยืนราคาถึง' : 'ครบกำหนด')) ?></td><td class="text-right"><?= thai_date($d['due_date']) ?></td></tr><?php endif; ?>
      <?php if ($d['reference']): ?><tr><td class="text-gray-500">อ้างอิง</td><td class="text-right"><?= e($d['reference']) ?></td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <?php if ($isNote && $src): ?>
    <section class="mt-3 rounded border border-gray-300 p-2.5 text-[12px]">
      <div>อ้างอิง<?= e(DOC_META[$src['doc_type']]['label']) ?>เลขที่ <b><?= e($src['doc_no']) ?></b> ลงวันที่ <?= thai_date($src['issue_date']) ?></div>
      <div>เหตุผลในการ<?= $d['doc_type'] === 'CN' ? 'ลดหนี้' : 'เพิ่มหนี้' ?>: <b><?= e($d['reason'] ?: '-') ?></b></div>
    </section>
  <?php endif; ?>

  <table class="mt-3 w-full border-collapse text-[12px]">
    <thead><tr class="bg-brand-50 [&_th]:border-y [&_th]:border-gray-300 [&_th]:px-2 [&_th]:py-1.5 [&_th]:font-semibold">
      <th class="w-8 text-center">ลำดับ</th><th class="text-left">รายละเอียด</th><th class="w-[68px] text-right">จำนวน</th><th class="w-[52px] text-left">หน่วย</th>
      <?php if ($prices): ?><th class="w-[86px] text-right">ราคา/หน่วย</th><th class="w-[70px] text-right">ส่วนลด</th><th class="w-[96px] text-right">จำนวนเงิน</th><?php endif; ?>
    </tr></thead>
    <tbody>
      <?php foreach ($d['items'] as $i => $it): ?>
        <tr class="break-inside-avoid align-top [&_td]:border-b [&_td]:border-gray-200 [&_td]:px-2 [&_td]:py-1.5">
          <td class="text-center"><?= $i + 1 ?></td><td class="whitespace-pre-line"><?= e($it['description']) ?></td>
          <td class="text-right tabular-nums"><?= qty($it['qty_milli']) ?></td><td><?= e($it['unit']) ?></td>
          <?php if ($prices): ?><td class="text-right tabular-nums"><?= money($it['unit_price']) ?></td><td class="text-right tabular-nums"><?= (int)$it['discount'] ? money($it['discount']) : '-' ?></td>
          <td class="text-right tabular-nums"><?= money($it['amount']) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <section class="<?= cx('mt-3 grid gap-4 break-inside-avoid', $prices ? 'grid-cols-[1fr_260px]' : 'grid-cols-1') ?>">
    <div>
      <?php if ($prices): ?><div class="rounded bg-gray-100 px-2.5 py-1.5 text-center font-semibold">(<?= e(baht_text($words)) ?>)</div><?php endif; ?>
      <?php if ($isDelivery): ?><div class="<?= $prices ? 'mt-2 ' : '' ?>rounded border border-gray-300 px-2.5 py-1.5">ได้รับสินค้าตามรายการข้างต้นครบถ้วนและอยู่ในสภาพเรียบร้อยแล้ว
        <span class="text-gray-500">(รวม <?= count($d['items']) ?> รายการ)</span></div><?php endif; ?>
      <?php if ($d['notes']): ?><div class="mt-2"><div class="font-semibold">หมายเหตุ</div><div class="whitespace-pre-line"><?= e($d['notes']) ?></div></div><?php endif; ?>
      <?php if ($showBank): ?>
        <div class="mt-2"><div class="font-semibold">ช่องทางการชำระเงิน</div>
          <?php foreach ($co['bank_accounts'] as $b): ?><div><?= e($b['bank']) ?><?= $b['branch'] ? ' สาขา' . e($b['branch']) : '' ?> · เลขที่บัญชี <?= e($b['accountNo']) ?> · ชื่อบัญชี <?= e($b['accountName']) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($rp): ?>
        <div class="mt-2 rounded border border-gray-300 p-2"><div class="font-semibold">รายละเอียดการรับชำระ</div>
          <div>วันที่ <?= thai_date($rp['paid_at']) ?> · <?= e(METHOD_LABEL[$rp['method']] ?? $rp['method']) ?><?= $rp['reference'] ? ' · อ้างอิง ' . e($rp['reference']) : '' ?></div>
          <?php if ($src): ?><div>ชำระตาม<?= e(DOC_META[$src['doc_type']]['label']) ?> <?= e($src['doc_no']) ?></div><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($prices): ?><table class="w-full text-[12.5px]"><tbody class="[&_td]:py-[3px]">
      <?php if ($isNote && $d['orig_value'] !== null): $ov = (int)$d['orig_value']; ?>
        <tr><td>มูลค่าตามเอกสารเดิม</td><td class="text-right tabular-nums"><?= money($ov) ?></td></tr>
        <tr><td>มูลค่าที่ถูกต้อง</td><td class="text-right tabular-nums"><?= money($d['doc_type'] === 'CN' ? $ov - (int)$d['vat_base'] : $ov + (int)$d['vat_base']) ?></td></tr>
        <tr class="font-semibold"><td>ผลต่าง (<?= $d['doc_type'] === 'CN' ? 'ลดลง' : 'เพิ่มขึ้น' ?>)</td><td class="text-right tabular-nums"><?= money($d['vat_base']) ?></td></tr>
        <tr><td colspan="2" class="border-b border-gray-300 !py-0"></td></tr>
      <?php endif; ?>
      <tr><td>รวมเป็นเงิน</td><td class="text-right tabular-nums"><?= money($d['subtotal']) ?></td></tr>
      <?php if ((int)$d['discount'] > 0): ?>
        <tr><td>ส่วนลด</td><td class="text-right tabular-nums"><?= money($d['discount']) ?></td></tr>
        <tr><td>ยอดหลังหักส่วนลด</td><td class="text-right tabular-nums"><?= money((int)$d['subtotal'] - (int)$d['discount']) ?></td></tr>
      <?php endif; ?>
      <?php if ($d['vat_mode'] !== 'none'): ?>
        <tr><td>มูลค่าก่อนภาษี<?= $d['vat_mode'] === 'inclusive' ? ' (ราคารวมภาษี)' : '' ?></td><td class="text-right tabular-nums"><?= money($d['vat_base']) ?></td></tr>
        <tr><td>ภาษีมูลค่าเพิ่ม <?= rate($d['vat_rate_bp']) ?>%</td><td class="text-right tabular-nums"><?= money($d['vat']) ?></td></tr>
      <?php endif; ?>
      <tr class="border-t border-gray-400 font-bold [&_td]:pt-1.5"><td>จำนวนเงินรวมทั้งสิ้น</td><td class="text-right tabular-nums"><?= money($d['total']) ?></td></tr>
      <?php if ((int)$d['deposit'] > 0): ?>
        <tr><td>หักเงินมัดจำ</td><td class="text-right tabular-nums"><?= money($d['deposit']) ?></td></tr>
        <tr class="font-bold"><td>ยอดที่ต้องชำระ</td><td class="text-right tabular-nums"><?= money((int)$d['total'] - (int)$d['deposit']) ?></td></tr>
      <?php endif; ?>
      <?php if ($rp): ?>
        <tr class="border-t border-gray-300 font-bold text-brand-700 [&_td]:pt-1.5"><td>ยอดรับชำระครั้งนี้</td><td class="text-right tabular-nums"><?= money($rp['amount']) ?></td></tr>
        <?php if ($balanceAfter !== null): ?><tr><td>ยอดคงเหลือหลังชำระ</td><td class="text-right tabular-nums"><?= money(max(0, $balanceAfter)) ?></td></tr><?php endif; ?>
      <?php endif; ?>
    </tbody></table><?php else: ?><div></div><?php endif; ?>
  </section>

  <section class="mt-10 grid grid-cols-2 gap-10 break-inside-avoid text-center text-[12px]">
    <?php foreach ($sign as $i => $s): ?>
      <div><div class="mx-auto mb-1 h-10 w-52 border-b border-dotted border-gray-500"></div><div><?= e($s) ?></div><div class="text-gray-500">วันที่ ......../......../........</div>
        <?php if ($i === 1): ?><div class="text-gray-500">ในนาม <?= e($co['company_name'] ?: $co['brand_name']) ?></div><?php endif; ?></div>
    <?php endforeach; ?>
  </section>
</div>
