<?php /** @var ?int $id @var array $po @var array $products @var array $vendors */
$init = ['id' => $id, 'status' => $po['status'], 'products' => $products, 'vendors' => $vendors,
    'po' => array_intersect_key($po, array_flip(['vendor_id', 'vendor_name', 'vendor_tax_id', 'vendor_branch', 'vendor_address', 'vendor_contact', 'vendor_phone', 'order_date', 'expected_date', 'reference', 'vat_mode', 'vat_rate_bp', 'discount', 'notes']))
        + ['items' => array_map(fn($i) => ['product_id' => $i['product_id'] !== null ? (int)$i['product_id'] : null, 'description' => $i['description'], 'unit' => $i['unit'], 'unit_price' => (int)$i['unit_price'], 'discount' => (int)$i['discount'], 'qty_milli' => (int)$i['qty_milli']], $po['items'])]];
$back = $id ? url("/app/purchase-orders/$id") : url('/app/purchase-orders');
$cols = 'md:grid-cols-[minmax(0,1fr)_90px_80px_120px_100px_120px_32px]';
$lineInput = fn($label, $model, $err, $cls) => '<div class="' . $cls . '"><span class="label md:hidden">' . $label . '</span><input class="input text-right tabular-nums" :class="fe[`items.${i}.' . $err . '`] && \'invalid\'" inputmode="decimal" placeholder="0" x-model="l.' . $model . '" :aria-label="`' . $label . ' รายการที่ ${i + 1}`"><p class="err text-right" x-show="fe[`items.${i}.' . $err . '`]" x-text="fe[`items.${i}.' . $err . '`]"></p></div>';
?>
<div class="space-y-4 pb-24" x-data="poEditor(<?= js($init) ?>)">
  <div class="flex items-center gap-2"><a href="<?= e($back) ?>" class="icon-btn" aria-label="ย้อนกลับ"><?= icon('chevronLeft') ?></a><h1 class="text-xl font-bold"><?= $id ? 'แก้ไขใบสั่งซื้อ ' . e($po['po_no']) : 'สร้างใบสั่งซื้อ' ?></h1></div>
  <div data-form-error x-show="err" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>

  <div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-4 lg:col-span-2"><h2 class="mb-3 font-semibold">ผู้จำหน่าย</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2"><label class="label" for="vend">ผู้จำหน่าย <span class="text-red-500">*</span></label>
          <div class="relative" x-data="cb()" @click.outside="open = false">
            <input id="vend" class="input" :class="fe.vendor_name && 'invalid'" placeholder="พิมพ์ชื่อร้านเพื่อค้นหา" autocomplete="off" x-model="head.vendor_name" @focus="open = true" @input="head.vendor_id = null" @keydown="nav($event, vendorList(), (v) => pickVendor(v))">
            <div x-show="open" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 min-w-[260px] overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
              <template x-for="(v, i) in vendorList()" :key="v.id"><button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="i === active && 'bg-brand-50'" @mouseenter="active = i" @mousedown.prevent @click="pickVendor(v); open = false"><div class="font-medium" x-text="v.name"></div><div class="text-[12px] text-muted" x-text="[v.code, v.phone].filter(Boolean).join(' · ')"></div></button></template>
              <button type="button" class="flex w-full items-center gap-1.5 border-t border-line px-3 py-2 text-left text-[13.5px] font-medium text-brand-600 hover:bg-brand-50" @mousedown.prevent
                @click="open = false; $dispatch('open-party', { table: 'vendors', row: { name: head.vendor_id ? '' : head.vendor_name } })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มผู้จำหน่ายใหม่</button>
            </div>
          </div><p class="err" x-show="fe.vendor_name" x-text="fe.vendor_name"></p></div>
        <div><label class="label" for="vtax">เลขประจำตัวผู้เสียภาษี</label><input id="vtax" class="input" :class="fe.vendor_tax_id && 'invalid'" x-model="head.vendor_tax_id"><p class="err" x-show="fe.vendor_tax_id" x-text="fe.vendor_tax_id"></p></div>
        <div><label class="label" for="vcon">ผู้ติดต่อ / โทร</label><input id="vcon" class="input" readonly placeholder="จากข้อมูลผู้จำหน่าย" :value="[head.vendor_contact, head.vendor_phone].filter(Boolean).join(' · ')"></div>
        <div class="sm:col-span-2"><label class="label" for="vaddr">ที่อยู่</label><textarea id="vaddr" class="input min-h-[56px]" x-model="head.vendor_address"></textarea></div>
      </div></section>
    <section class="card space-y-3 p-4"><h2 class="font-semibold">ข้อมูลใบสั่งซื้อ</h2>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label" for="odate">วันที่สั่งซื้อ <span class="text-red-500">*</span></label><input id="odate" type="date" class="input" x-model="head.order_date"></div>
        <div><label class="label" for="edate">กำหนดส่งของ</label><input id="edate" type="date" class="input" :class="fe.expected_date && 'invalid'" x-model="head.expected_date"><p class="err" x-show="fe.expected_date" x-text="fe.expected_date"></p></div>
      </div>
      <div><label class="label" for="pref">เลขอ้างอิง</label><input id="pref" class="input" x-model="head.reference"></div>
      <div><span class="label">ภาษีมูลค่าเพิ่ม</span><div class="flex gap-2">
        <select class="input" x-model="head.vat_mode" aria-label="รูปแบบภาษี"><?php foreach (VAT_MODE_LABEL as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <div class="relative w-24 shrink-0" x-show="head.vat_mode !== 'none'"><input class="input pr-6 text-right" :class="fe.vat_rate_bp && 'invalid'" inputmode="decimal" x-model="head.vat_rate" aria-label="อัตราภาษี"><span class="absolute right-2 top-1/2 -translate-y-1/2 text-muted">%</span></div>
      </div></div>
    </section>
  </div>

  <section class="card"><div class="border-b border-line px-4 py-3"><h2 class="font-semibold">รายการสั่งซื้อ</h2></div>
    <div class="hidden gap-2 border-b border-line bg-gray-50 px-4 py-2 text-[12.5px] font-semibold text-gray-600 md:grid <?= $cols ?>"><div>รายการ</div><div class="text-right">จำนวน</div><div>หน่วย</div><div class="text-right">ราคา/หน่วย</div><div class="text-right">ส่วนลด</div><div class="text-right">จำนวนเงิน</div><div></div></div>
    <p class="px-4 pt-3 text-[13px] text-red-600" x-show="fe.items" x-text="fe.items"></p>
    <div class="divide-y divide-gray-100">
      <template x-for="(l, i) in lines" :key="l.key">
        <div class="grid grid-cols-6 items-start gap-2 px-4 py-2.5 <?= $cols ?>">
          <div class="col-span-6 md:col-span-1">
            <div class="relative" x-data="cb()" @click.outside="open = false">
              <input class="input" :class="fe[`items.${i}.description`] && 'invalid'" placeholder="ค้นหาสินค้า/วัตถุดิบ หรือพิมพ์รายการ" autocomplete="off" :aria-label="`รายการที่ ${i + 1}`" x-model="l.description" @focus="open = true" @input="l.product_id = null" @keydown="nav($event, productList(l), (p) => pickProduct(l, p))">
              <div x-show="open && productList(l).length" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 min-w-[260px] overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
                <template x-for="(p, k) in productList(l)" :key="p.id"><button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="k === active && 'bg-brand-50'" @mouseenter="active = k" @mousedown.prevent @click="pickProduct(l, p); open = false">
                  <div class="flex justify-between gap-3"><div><div class="font-medium" x-text="p.name"></div><div class="text-[12px] text-muted" x-text="p.code + (p.track_stock ? ` · คงเหลือ ${M.qty(p.balance_milli)} ${p.unit}` : '')"></div></div><div class="num text-[13px]" x-text="p.cost ? `ทุน ${M.money(p.cost)}` : ''"></div></div></button></template>
              </div>
            </div>
            <p class="err" x-show="fe[`items.${i}.description`]" x-text="fe[`items.${i}.description`]"></p>
            <p class="mt-1 text-[12px] text-emerald-600" x-show="!fe[`items.${i}.description`] && prod(l)" x-text="prod(l)?.track_stock ? `เชื่อมกับสต็อก · คงเหลือ ${M.qty(prod(l).balance_milli)} ${prod(l).unit}` : 'เชื่อมกับสินค้า (จะเปิดติดตามสต็อกเมื่อรับของ)'"></p>
          </div>
          <?= $lineInput('จำนวน', 'qty', 'qty_milli', 'col-span-2 md:col-span-1') ?>
          <div class="col-span-2 md:col-span-1"><span class="label md:hidden">หน่วย</span><input class="input" x-model="l.unit" :aria-label="`หน่วย รายการที่ ${i + 1}`"></div>
          <?= $lineInput('ราคา/หน่วย', 'price', 'unit_price', 'col-span-2 md:col-span-1') ?>
          <?= $lineInput('ส่วนลด (บาท)', 'discount', 'discount', 'col-span-3 md:col-span-1') ?>
          <div class="col-span-2 md:col-span-1"><span class="label md:hidden">จำนวนเงิน</span><div class="num rounded-md bg-gray-50 px-2.5 py-1.5 font-medium" x-text="M.money(parsed.calc.lineAmounts[i])"></div></div>
          <button type="button" @click="removeLine(l)" class="justify-self-end rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="ลบรายการ" title="ลบรายการ"><?= icon('trash', 'h-4 w-4') ?></button>
        </div>
      </template>
    </div>
    <div class="border-t border-line px-4 py-2.5"><button type="button" class="btn btn-sm" @click="addLine()"><?= icon('plus', 'h-4 w-4') ?>เพิ่มรายการ</button></div>
  </section>

  <div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-4 lg:col-span-2"><label class="label" for="pnotes">หมายเหตุ / เงื่อนไข (แสดงบนใบสั่งซื้อ)</label><textarea id="pnotes" class="input min-h-[96px]" x-model="head.notes"></textarea></section>
    <section class="card p-4"><dl class="space-y-2 text-[14px]">
      <div class="flex justify-between"><dt class="text-gray-600">รวมเป็นเงิน</dt><dd class="num" x-text="M.money(parsed.calc.subtotal)"></dd></div>
      <div class="flex items-center justify-between gap-3"><dt class="text-gray-600">ส่วนลดท้ายบิล</dt><dd class="w-32"><input class="input text-right" :class="fe.discount && 'invalid'" inputmode="decimal" placeholder="0.00" aria-label="ส่วนลดท้ายบิล" x-model="head.discount"></dd></div>
      <p class="text-right text-[12px] text-red-600" x-show="fe.discount" x-text="fe.discount"></p>
      <template x-if="head.vat_mode !== 'none'"><div class="flex justify-between"><dt class="text-gray-600" x-text="`ภาษีมูลค่าเพิ่ม ${head.vat_rate || 0}%`"></dt><dd class="num" x-text="M.money(parsed.calc.vat)"></dd></div></template>
      <div class="flex justify-between border-t border-line pt-2 text-[16px] font-bold"><dt>จำนวนเงินรวมทั้งสิ้น</dt><dd class="num" x-text="M.money(parsed.calc.total)"></dd></div>
    </dl></section>
  </div>

  <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-3 py-2.5 backdrop-blur lg:left-60">
    <div class="mx-auto flex max-w-[1400px] items-center justify-end gap-2 sm:px-2">
      <div class="mr-auto hidden text-[14px] sm:block">ยอดรวม <b class="tabular-nums" x-text="M.money(parsed.calc.total)"></b> บาท</div>
      <a class="btn" href="<?= e($back) ?>">ยกเลิก</a>
      <?php if ($po['status'] === 'draft'): ?><button class="btn" :disabled="!!saving" @click="save('draft')" x-text="saving === 'draft' ? 'กำลังบันทึก...' : 'บันทึกร่าง'"></button><?php endif; ?>
      <button class="btn btn-primary" :disabled="!!saving" @click="save('ordered')"><?= icon('check', 'h-4 w-4') ?><span x-text="saving === 'ordered' ? 'กำลังบันทึก...' : '<?= $po['status'] === 'ordered' ? 'บันทึกการแก้ไข' : 'บันทึกและสั่งซื้อ' ?>'"></span></button>
    </div>
  </div>
  <?= render('partials/party_modal', ['table' => 'vendors']) ?>
</div>
