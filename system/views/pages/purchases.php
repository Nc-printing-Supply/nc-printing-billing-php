<?php /** @var array $data @var array $f @var ?array $prefill @var array $vendors */
$rows = $data['rows'];
$months = array_map(fn($i) => add_months(period_of(today_iso()), -$i), range(0, 23));
$filtered = $f['q'] || $f['vendor_id'] || $f['claimable'] !== '' || $f['paid'] !== '';
$tile = fn($label, $v, $tone = '', $sub = '') => '<div class="card p-3.5"><div class="text-[12.5px] text-muted">' . $label . '</div><div class="' . cx('mt-0.5 text-lg font-bold tabular-nums', $tone) . '">฿' . money((int)$v) . '</div>' . ($sub ? '<div class="text-[12px] text-muted">' . $sub . '</div>' : '') . '</div>';
$sel = fn($name, $opts, $cur, $label, $cls = 'input') => '<select name="' . $name . '" class="' . $cls . '" aria-label="' . $label . '" onchange="this.form.submit()">' . implode('', array_map(fn($k, $l) => '<option value="' . e((string)$k) . '"' . ((string)$cur === (string)$k ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($opts), $opts)) . '</select>';
$pjs = fn($p) => e(json_encode(['id' => (int)$p['id'], 'doc_no' => $p['doc_no'], 'vendor_id' => $p['vendor_id'] !== null ? (int)$p['vendor_id'] : null] + array_intersect_key($p, array_flip(['vendor_name', 'vendor_tax_id', 'vendor_branch', 'tax_invoice_no', 'tax_invoice_date', 'tax_period', 'category', 'description', 'paid_date', 'notes']))
    + ['vat_rate_bp' => (int)$p['vat_rate_bp'], 'vat_base' => (int)$p['vat_base'], 'vat' => (int)$p['vat'], 'claimable' => (bool)$p['claimable'], 'paid' => (bool)$p['paid']], JSON_UNESCAPED_UNICODE));
?>
<div class="space-y-4" x-data="purchaseForm(<?= js(['vendors' => $vendors, 'today' => today_iso(), 'window' => CLAIM_WINDOW_MONTHS, 'prefill' => $prefill]) ?>)">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">ภาษีซื้อ / ค่าใช้จ่าย</h1><p class="text-[13px] text-muted">บันทึกจากใบกำกับภาษีที่ได้รับจากผู้ขาย · <?= $f['period'] ? 'เดือนภาษี ' . period_label($f['period']) : 'ทุกเดือน' ?></p></div>
    <button class="btn btn-primary" @click="show({})"><?= icon('plus', 'h-4 w-4') ?>บันทึกภาษีซื้อ</button>
  </div>
  <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?= $tile('มูลค่าก่อนภาษี', $data['base'], '', $data['count'] . ' รายการ') ?><?= $tile('ภาษีซื้อที่ขอเครดิตได้', $data['vat_claimable'], 'text-brand-700') ?>
    <?= $tile('ยอดรวมทั้งสิ้น', $data['total']) ?><?= $tile('ค้างจ่ายผู้ขาย', $data['unpaid'], $data['unpaid'] ? 'text-amber-700' : '') ?>
  </div>
  <div class="card">
    <form class="grid grid-cols-2 gap-2 border-b border-line p-3 md:grid-cols-6">
      <div class="relative col-span-2"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span><input name="q" value="<?= e($f['q']) ?>" class="input !pl-8" placeholder="ค้นหาผู้ขาย เลขใบกำกับ หรือรายละเอียด" aria-label="ค้นหา"></div>
      <?= $sel('period', ['' => 'ทุกเดือน'] + array_combine($months, array_map('period_label', $months)), $f['period'], 'เดือนภาษี') ?>
      <?= $sel('vendor_id', ['' => 'ผู้จำหน่ายทั้งหมด'] + array_column($vendors, 'name', 'id'), $f['vendor_id'], 'ผู้จำหน่าย') ?>
      <?= $sel('claimable', ['' => 'ภาษีทุกประเภท', '1' => 'ขอเครดิตได้', '0' => 'ภาษีซื้อต้องห้าม'], $f['claimable'], 'ประเภทภาษี') ?>
      <?= $sel('paid', ['' => 'จ่ายแล้ว/ค้างจ่าย', '0' => 'ค้างจ่าย', '1' => 'จ่ายแล้ว'], $f['paid'], 'สถานะจ่ายเงิน') ?>
    </form>
    <?php if (!$rows): ?>
      <?= $filtered ? empty_state('ไม่พบรายการที่ตรงกับเงื่อนไข', '', '', 'search') : empty_state('ยังไม่มีภาษีซื้อ' . ($f['period'] ? 'ในเดือนนี้' : ''), 'บันทึกใบกำกับภาษีจากร้านที่ซื้อวัตถุดิบหรือบริการ เพื่อนำภาษีซื้อไปหักภาษีขาย', '', 'invoice') ?>
    <?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>วันที่ใบกำกับ</th><th>ผู้ขาย</th><th class="hidden md:table-cell">เลขที่ใบกำกับ</th><th class="hidden lg:table-cell">หมวด</th><th class="num">มูลค่า</th><th class="num">ภาษีซื้อ</th><th class="num hidden sm:table-cell">รวม</th><th>สถานะ</th><th class="w-1"></th></tr></thead><tbody>
        <?php foreach ($rows as $p): $j = $pjs($p); ?>
          <tr><td class="whitespace-nowrap"><?= thai_date($p['tax_invoice_date']) ?><div class="text-[12px] text-muted"><?= e($p['doc_no']) ?></div></td>
            <td class="max-w-[220px]"><button class="block max-w-full truncate text-left font-medium text-brand-600 hover:underline" @click="show(<?= $j ?>)"><?= e($p['vendor_name']) ?></button><div class="truncate text-[12px] text-muted"><?= e($p['vendor_tax_id'] ?: 'ไม่มีเลขผู้เสียภาษี') ?></div></td>
            <td class="hidden whitespace-nowrap md:table-cell"><?= e($p['tax_invoice_no'] ?: '-') ?></td><td class="hidden max-w-[160px] truncate lg:table-cell"><?= e($p['category'] ?: '-') ?></td>
            <td class="num"><?= money((int)$p['vat_base']) ?></td>
            <td class="<?= cx('num', $p['claimable'] ? '' : 'text-gray-400 line-through') ?>" title="<?= $p['claimable'] ? '' : 'ภาษีซื้อต้องห้าม ไม่นำไปหักภาษีขาย' ?>"><?= money((int)$p['vat']) ?></td>
            <td class="num hidden font-medium sm:table-cell"><?= money((int)$p['total']) ?></td>
            <td><div class="flex flex-wrap gap-1"><?= $p['paid'] ? badge('จ่ายแล้ว', 'green') : badge('ค้างจ่าย', 'amber') ?><?= $p['claimable'] ? '' : badge('ต้องห้าม') ?><?= $f['period'] === '' ? badge(period_label($p['tax_period']), 'blue') : '' ?></div></td>
            <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5"><button class="icon-btn" title="แก้ไข" aria-label="แก้ไข" @click="show(<?= $j ?>)"><?= icon('edit', 'h-4 w-4') ?></button>
              <button class="icon-btn hover:!bg-red-50 hover:!text-red-600" title="ลบ" aria-label="ลบ" @click="act('/api/purchases/<?= (int)$p['id'] ?>/delete', {}, 'ลบรายการซื้อแล้ว', { title: 'ลบรายการซื้อ', message: <?= e(json_encode("ลบ {$p['doc_no']} ({$p['vendor_name']}) ใช่หรือไม่? ภาษีซื้อของรายการนี้จะหายไปจากรายงาน", JSON_UNESCAPED_UNICODE)) ?>, confirmText: 'ลบ', danger: true })"><?= icon('trash', 'h-4 w-4') ?></button></div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @keydown.escape.window="open = false" @mousedown.self="open = false">
    <div role="dialog" aria-modal="true" :aria-label="id ? `แก้ไขภาษีซื้อ ${docNo}` : 'บันทึกภาษีซื้อ'" class="flex max-h-[92vh] w-full flex-col rounded-t-xl bg-white shadow-xl sm:max-w-3xl sm:rounded-xl">
      <div class="flex items-center justify-between border-b border-line px-4 py-3"><h3 class="text-[15px] font-semibold" x-text="id ? `แก้ไขภาษีซื้อ ${docNo}` : 'บันทึกภาษีซื้อ'"></h3><button class="icon-btn" aria-label="ปิด" @click="open = false"><?= icon('x') ?></button></div>
      <form class="grid grid-cols-1 gap-3 overflow-y-auto px-4 py-4 sm:grid-cols-6" @submit.prevent="save">
        <div x-show="err" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700 sm:col-span-6" x-text="err"></div>
        <div class="sm:col-span-6"><label class="label" for="pu-vendor">ผู้ขาย / ผู้จำหน่าย <span class="text-red-500">*</span></label>
          <div class="relative" x-data="cb()" @click.outside="open = false">
            <input id="pu-vendor" class="input" :class="fe.vendor_name && 'invalid'" placeholder="พิมพ์ชื่อผู้ขายเพื่อค้นหา" autocomplete="off" x-model="v.vendor_name" @focus="open = true" @input="v.vendor_id = null; clear('vendor_name')" @keydown="nav($event, vendorList(), (x) => pickVendor(x))">
            <div x-show="open" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
              <template x-for="(x, i) in vendorList()" :key="x.id"><button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="i === active && 'bg-brand-50'" @mouseenter="active = i" @mousedown.prevent @click="pickVendor(x); open = false"><div class="font-medium" x-text="x.name"></div><div class="text-[12px] text-muted" x-text="[x.code, x.tax_id].filter(Boolean).join(' · ')"></div></button></template>
              <button type="button" class="flex w-full items-center gap-1.5 border-t border-line px-3 py-2 text-left text-[13.5px] font-medium text-brand-600 hover:bg-brand-50" @mousedown.prevent @click="open = false; $dispatch('open-party', { table: 'vendors', row: { name: v.vendor_id ? '' : v.vendor_name } })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มผู้จำหน่ายใหม่</button>
            </div>
          </div><p class="err" x-show="fe.vendor_name" x-text="fe.vendor_name"></p></div>
        <div class="sm:col-span-3"><label class="label" for="pu-tax">เลขประจำตัวผู้เสียภาษีผู้ขาย <span class="text-red-500" x-show="v.claimable">*</span></label><input id="pu-tax" class="input" :class="fe.vendor_tax_id && 'invalid'" inputmode="numeric" maxlength="17" x-model="v.vendor_tax_id" @input="clear('vendor_tax_id')"><p class="err" x-show="fe.vendor_tax_id" x-text="fe.vendor_tax_id"></p></div>
        <div class="sm:col-span-3"><label class="label" for="pu-br">สาขา</label><input id="pu-br" class="input" x-model="v.vendor_branch" placeholder="สำนักงานใหญ่ / 00001"></div>
        <div class="sm:col-span-2"><label class="label" for="pu-no">เลขที่ใบกำกับภาษี <span class="text-red-500" x-show="v.claimable">*</span></label><input id="pu-no" class="input" :class="fe.tax_invoice_no && 'invalid'" x-model="v.tax_invoice_no" @input="clear('tax_invoice_no')"><p class="err" x-show="fe.tax_invoice_no" x-text="fe.tax_invoice_no"></p></div>
        <div class="sm:col-span-2"><label class="label" for="pu-date">วันที่ใบกำกับภาษี <span class="text-red-500">*</span></label><input id="pu-date" type="date" class="input" :class="fe.tax_invoice_date && 'invalid'" x-model="v.tax_invoice_date" @change="onDate()"><p class="err" x-show="fe.tax_invoice_date" x-text="fe.tax_invoice_date"></p></div>
        <div class="sm:col-span-2"><label class="label" for="pu-per">ใช้สิทธิ์ในเดือนภาษี</label>
          <select id="pu-per" class="input" :class="(fe.tax_period || periodErr) && 'invalid'" x-model="v.tax_period" @change="clear('tax_period')"><template x-for="p in periods()" :key="p"><option :value="p" x-text="periodLabel(p)" :selected="p === v.tax_period"></option></template></select>
          <p class="err" x-show="fe.tax_period || periodErr" x-text="fe.tax_period || periodErr"></p><p class="hint" x-show="!(fe.tax_period || periodErr)">ภายใน <?= CLAIM_WINDOW_MONTHS ?> เดือนนับจากเดือนที่ออกใบกำกับ</p></div>
        <div class="sm:col-span-3"><label class="label" for="pu-cat">หมวดค่าใช้จ่าย</label><input id="pu-cat" class="input" list="pcats" x-model="v.category"><datalist id="pcats"><?php foreach (PURCHASE_CATEGORIES as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
        <div class="sm:col-span-3"><label class="label" for="pu-desc">รายละเอียด</label><input id="pu-desc" class="input" x-model="v.description" placeholder="เช่น เสื้อยืดคอกลม 200 ตัว"></div>
        <div class="rounded-md border border-line bg-gray-50 p-3 sm:col-span-6">
          <div class="mb-2 flex flex-wrap gap-3 text-[13.5px]">
            <label class="flex items-center gap-1.5"><input type="radio" value="base" x-model="v.mode" @change="v.vatTouched = false">กรอกมูลค่าก่อนภาษี</label>
            <label class="flex items-center gap-1.5"><input type="radio" value="total" x-model="v.mode" @change="v.vatTouched = false">กรอกยอดรวมที่รวม VAT แล้ว</label>
          </div>
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div><label class="label" for="pu-amt" x-text="v.mode === 'base' ? 'มูลค่าก่อนภาษี *' : 'ยอดรวม (รวม VAT) *'"></label><input id="pu-amt" class="input text-right" :class="fe.amount && 'invalid'" inputmode="decimal" placeholder="0.00" x-model="v.amount" @input="v.vatTouched = false; clear('amount')"><p class="err" x-show="fe.amount" x-text="fe.amount"></p></div>
            <div><label class="label" for="pu-rate">อัตราภาษี (%)</label><input id="pu-rate" class="input text-right" :class="fe.rate && 'invalid'" inputmode="decimal" x-model="v.rate" @input="v.vatTouched = false"></div>
            <div><label class="label" for="pu-vat">ภาษีซื้อ</label><input id="pu-vat" class="input text-right" :class="fe.vat && 'invalid'" inputmode="decimal" :value="v.vatTouched ? v.vat : M.moneyInput(calc.autoVat)" @input="v.vat = $event.target.value; v.vatTouched = true; clear('vat')">
              <p class="err" x-show="fe.vat" x-text="fe.vat"></p><p class="hint" x-show="!fe.vat" x-text="v.vatTouched ? 'แก้ตามใบกำกับแล้ว' : 'คำนวณอัตโนมัติ แก้ได้'"></p></div>
            <div><span class="label">ยอดรวมทั้งสิ้น</span><div class="rounded-md bg-white px-2.5 py-1.5 text-right font-bold tabular-nums" x-text="M.money(calc.total)"></div></div>
          </div>
          <p class="mt-1 text-[12.5px] text-muted" x-show="v.mode === 'total'" x-text="`มูลค่าก่อนภาษี ${M.money(calc.base)} บาท`"></p>
        </div>
        <label class="flex items-start gap-2 text-[14px] sm:col-span-6"><input type="checkbox" class="mt-1" x-model="v.claimable"><span>นำไปหักเป็นภาษีซื้อได้ (มีใบกำกับภาษีเต็มรูปที่ถูกต้อง)<span class="block text-[12.5px] text-muted">ไม่ติ๊ก = ภาษีซื้อต้องห้าม เช่น ใบกำกับอย่างย่อ ค่ารับรอง หรือรถยนต์นั่ง — บันทึกเป็นค่าใช้จ่ายแต่ไม่หักภาษีขาย</span></span></label>
        <div class="flex flex-wrap items-center gap-3 sm:col-span-6"><label class="flex items-center gap-2 text-[14px]"><input type="checkbox" x-model="v.paid">จ่ายเงินผู้ขายแล้ว</label>
          <input type="date" x-show="v.paid" class="input !w-auto" :class="fe.paid_date && 'invalid'" x-model="v.paid_date" aria-label="วันที่จ่ายเงิน"></div>
        <div class="sm:col-span-6"><label class="label" for="pu-notes">หมายเหตุ</label><input id="pu-notes" class="input" x-model="v.notes"></div>
        <button type="submit" class="hidden"></button>
      </form>
      <div class="flex justify-end gap-2 border-t border-line px-4 py-3"><button class="btn" @click="open = false">ยกเลิก</button><button class="btn btn-primary" :disabled="saving" @click="save"><?= icon('check', 'h-4 w-4') ?><span x-text="saving ? 'กำลังบันทึก...' : 'บันทึก'"></span></button></div>
    </div>
  </div>
  <?= render('partials/party_modal', ['table' => 'vendors']) ?>
</div>
