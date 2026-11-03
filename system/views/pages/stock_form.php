<?php /** @var string $kind @var ?array $po @var int $product @var array $products @var array $docs @var array $vendors */
$title = ['receive' => 'รับของเข้าสต็อก', 'issue' => 'จ่ายของออกจากสต็อก', 'adjust' => 'ตรวจนับ / ปรับยอดสต็อก'][$kind];
$init = ['kind' => $kind, 'label' => STOCK_KIND_LABEL[$kind], 'products' => $products, 'vendors' => $vendors, 'product' => $product ?: null, 'today' => today_iso(),
    'docs' => array_map(fn($d) => ['id' => (int)$d['id'], 'label' => DOC_META[$d['doc_type']]['label'] . ' ' . $d['doc_no'], 'doc_no' => $d['doc_no'], 'cust_name' => $d['cust_name'], 'date' => thai_date($d['issue_date'])], $docs),
    'po' => $po ? ['id' => (int)$po['id'], 'po_no' => $po['po_no'], 'vendor_id' => $po['vendor_id'] !== null ? (int)$po['vendor_id'] : null, 'vendor_name' => $po['vendor_name'],
        'items' => array_values(array_map(fn($i) => ['id' => (int)$i['id'], 'product_id' => (int)$i['product_id'], 'description' => $i['description'], 'unit_price' => (int)$i['unit_price'], 'qty_milli' => $i['qty_milli'], 'received_milli' => $i['received_milli']],
            array_filter($po['items'], fn($i) => $i['product_id'] && $i['received_milli'] < $i['qty_milli'])))] : null];
$cancel = $po ? url('/app/purchase-orders/' . $po['id']) : url('/app/stock');
$cols = 'md:grid-cols-[minmax(0,1fr)_130px_140px_150px_32px]';
?>
<div class="space-y-4 pb-24" x-data="stockForm(<?= js($init) ?>)">
  <div class="flex items-center gap-2"><a href="<?= e($cancel) ?>" class="icon-btn" aria-label="ย้อนกลับ"><?= icon('chevronLeft') ?></a>
    <div><h1 class="text-xl font-bold"><?= e($title) ?></h1><?php if ($po): ?><p class="text-[13px] text-muted">รับตามใบสั่งซื้อ <?= e($po['po_no']) ?> · <?= e($po['vendor_name']) ?></p><?php endif; ?></div></div>
  <div data-form-error x-show="err" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
  <?php if ($kind === 'adjust'): ?><div class="rounded-md border border-brand-200 bg-brand-50 px-3 py-2 text-[13.5px] text-brand-800">กรอก "จำนวนที่นับได้จริง" ระบบจะคำนวณส่วนต่างกับยอดในระบบและปรับให้อัตโนมัติ</div><?php endif; ?>

  <section class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
    <div><label class="label" for="s-date">วันที่ <span class="text-red-500">*</span></label><input id="s-date" type="date" class="input" :class="fe.txn_date && 'invalid'" x-model="head.txn_date"><p class="err" x-show="fe.txn_date" x-text="fe.txn_date"></p></div>
    <?php if ($kind === 'receive'): ?>
      <div class="lg:col-span-2"><label class="label" for="s-vendor">ผู้จำหน่าย</label>
        <?php if ($po): ?><div class="input bg-gray-50"><?= e($po['vendor_name']) ?></div><?php else: ?>
        <div class="relative" x-data="cb()" @click.outside="open = false">
          <input id="s-vendor" class="input" placeholder="เลือกหรือพิมพ์ชื่อร้าน (ไม่บังคับ)" autocomplete="off" x-model="head.vendor_name" @focus="open = true" @input="head.vendor_id = null" @keydown="nav($event, vendorList(), (v) => pickVendor(v))">
          <div x-show="open && vendorList().length" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
            <template x-for="(v, i) in vendorList()" :key="v.id"><button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="i === active && 'bg-brand-50'" @mouseenter="active = i" @mousedown.prevent @click="pickVendor(v); open = false"><div class="font-medium" x-text="v.name"></div><div class="text-[12px] text-muted" x-text="v.code"></div></button></template>
          </div>
        </div><?php endif; ?></div>
    <?php elseif ($kind === 'issue'): ?>
      <div class="lg:col-span-2"><label class="label" for="s-doc">ใช้กับงาน (ไม่บังคับ)</label>
        <div class="relative" x-data="cb()" @click.outside="open = false">
          <input id="s-doc" class="input" placeholder="พิมพ์เลขที่เอกสารหรือชื่อลูกค้า" autocomplete="off" x-model="head.doc_search" @focus="open = true" @input="head.document_id = null" @keydown="nav($event, docList(), (d) => pickDoc(d))">
          <div x-show="open && docList().length" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
            <template x-for="(d, i) in docList()" :key="d.id"><button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="i === active && 'bg-brand-50'" @mouseenter="active = i" @mousedown.prevent @click="pickDoc(d); open = false"><div class="font-medium" x-text="d.label"></div><div class="text-[12px] text-muted" x-text="d.cust_name + ' · ' + d.date"></div></button></template>
          </div>
        </div><p class="hint">อ้างอิงใบเสนอราคา/ใบแจ้งหนี้ของงานที่ใช้วัตถุดิบ</p></div>
    <?php endif; ?>
    <div class="<?= $kind === 'adjust' ? 'lg:col-span-3' : '' ?>"><label class="label" for="s-ref"><?= $kind === 'receive' ? 'เลขที่ใบส่งของ / อ้างอิง' : 'เลขอ้างอิง' ?></label><input id="s-ref" class="input" x-model="head.reference" maxlength="100"></div>
  </section>

  <section class="card">
    <div class="hidden gap-2 border-b border-line bg-gray-50 px-4 py-2 text-[12.5px] font-semibold text-gray-600 md:grid <?= $cols ?>">
      <div>สินค้า</div><div class="text-right"><?= $kind === 'adjust' ? 'ยอดในระบบ' : 'คงเหลือปัจจุบัน' ?></div><div class="text-right"><?= $kind === 'adjust' ? 'นับได้จริง' : 'จำนวน' ?></div>
      <div class="text-right"><?= $kind === 'receive' ? 'ต้นทุน/หน่วย' : ($kind === 'adjust' ? 'ส่วนต่าง' : 'คงเหลือหลังจ่าย') ?></div><div></div>
    </div>
    <div class="px-4 pt-3" x-show="fe.lines" x-cloak><div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="fe.lines"></div></div>
    <div class="divide-y divide-gray-100">
      <template x-for="(l, i) in lines" :key="l.key">
        <div class="grid grid-cols-2 items-start gap-2 px-4 py-2.5 <?= $cols ?>">
          <div class="col-span-2 md:col-span-1">
            <template x-if="l.po_line_id"><div class="input bg-gray-50" x-text="l.search"></div></template>
            <template x-if="!l.po_line_id">
              <div class="relative" x-data="cb()" @click.outside="open = false">
                <input class="input" :class="fe[`lines.${i}.product_id`] && 'invalid'" placeholder="ค้นหาสินค้า" autocomplete="off" :aria-label="`สินค้ารายการที่ ${i + 1}`" x-model="l.search"
                  @focus="open = true" @input="l.product_id = null" @keydown="nav($event, productList(l), (p) => pickProduct(l, p))">
                <div x-show="open && productList(l).length" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 min-w-[280px] overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
                  <template x-for="(p, k) in productList(l)" :key="p.id">
                    <button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="k === active && 'bg-brand-50'" @mouseenter="active = k" @mousedown.prevent @click="pickProduct(l, p); open = false">
                      <div class="flex items-center justify-between gap-3"><div class="flex items-center gap-2">
                        <img x-show="p.image_id" :src="p.image_id ? imageUrl(p.image_id, true) : ''" alt="" class="h-[30px] w-[30px] rounded border border-line object-cover"><div x-show="!p.image_id" class="h-[30px] w-[30px] rounded border border-line bg-gray-50"></div>
                        <div><div class="font-medium" x-text="p.name"></div><div class="text-[12px] text-muted" x-text="p.code + (p.track_stock ? '' : ' · ยังไม่ติดตามสต็อก')"></div></div></div>
                        <div class="num text-[13px]" x-text="p.track_stock ? `${M.qty(p.balance_milli)} ${p.unit}` : ''"></div></div>
                    </button>
                  </template>
                </div>
              </div>
            </template>
            <p class="err" x-show="fe[`lines.${i}.product_id`]" x-text="fe[`lines.${i}.product_id`]"></p>
            <p class="mt-1 text-[12px] text-muted" x-show="l.po_line_id" x-text="`สั่ง ${M.qty(l.ordered)} · รับแล้ว ${M.qty(l.received)} ${prod(l)?.unit || ''}`"></p>
          </div>
          <div class="pt-1.5 text-[13.5px] tabular-nums md:text-right"><span class="text-muted md:hidden"><?= $kind === 'adjust' ? 'ยอดในระบบ ' : 'คงเหลือ ' ?></span><span x-text="prod(l) ? `${M.qty(prod(l).balance_milli)} ${prod(l).unit}` : '-'"></span></div>
          <div><span class="label md:hidden"><?= $kind === 'adjust' ? 'นับได้จริง' : 'จำนวน' ?></span>
            <input class="input text-right" :class="fe[`lines.${i}.qty_milli`] && 'invalid'" inputmode="decimal" x-model="l.qty" :aria-label="`<?= $kind === 'adjust' ? 'นับได้จริง' : 'จำนวน' ?> รายการที่ ${i + 1}`">
            <p class="err text-right" x-show="fe[`lines.${i}.qty_milli`]" x-text="fe[`lines.${i}.qty_milli`]"></p></div>
          <div>
            <?php if ($kind === 'receive'): ?><span class="label md:hidden">ต้นทุน/หน่วย</span><input class="input text-right" :class="fe[`lines.${i}.unit_cost`] && 'invalid'" inputmode="decimal" placeholder="0.00" x-model="l.cost" :aria-label="`ต้นทุน รายการที่ ${i + 1}`">
            <?php else: ?><div class="num pt-1.5 font-medium" :class="'<?= $kind ?>' === 'issue' && after(l) != null && after(l) < 0 && 'text-red-600'"><span class="font-normal text-muted md:hidden"><?= $kind === 'adjust' ? 'ส่วนต่าง ' : 'หลังจ่าย ' ?></span><span x-text="afterText(l)"></span></div><?php endif; ?>
          </div>
          <button type="button" x-show="!l.po_line_id || lines.length > 1" @click="removeLine(l)" class="justify-self-end rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="ลบรายการ" title="ลบรายการ"><?= icon('trash', 'h-4 w-4') ?></button>
        </div>
      </template>
    </div>
    <?php if (!$po): ?><div class="border-t border-line px-4 py-2.5"><button type="button" class="btn btn-sm" @click="addLine()"><?= icon('plus', 'h-4 w-4') ?>เพิ่มรายการ</button></div><?php endif; ?>
  </section>

  <section class="card p-4">
    <div class="mb-1 font-semibold">รูปภาพประกอบ <span class="text-[12.5px] font-normal text-muted">(ไม่บังคับ)</span></div>
    <p class="mb-2 text-[12.5px] text-muted"><?= ['receive' => 'เช่น รูปใบส่งของ หรือสภาพสินค้าที่ได้รับ', 'issue' => 'เช่น รูปวัตถุดิบที่เบิก หรืองานที่ผลิต', 'adjust' => 'เช่น รูปสินค้าเสียหาย หรือชั้นวางที่ตรวจนับ'][$kind] ?> · ถ่ายจากมือถือได้เลย ระบบย่อขนาดให้</p>
    <?= render('partials/gallery', ['items' => []]) ?>
  </section>
  <section class="card p-4"><label class="label" for="s-note">หมายเหตุ</label><textarea id="s-note" class="input" x-model="head.note" maxlength="1000" placeholder="<?= ['receive' => '', 'issue' => 'เช่น เบิกไปผลิตงานสกรีนเสื้อทีมฟุตบอล', 'adjust' => 'เช่น ตรวจนับสิ้นเดือน / ของเสียหาย'][$kind] ?>"></textarea></section>

  <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-3 py-2.5 backdrop-blur lg:left-60">
    <div class="mx-auto flex max-w-[1400px] items-center justify-end gap-2 sm:px-2">
      <?php if ($kind === 'receive'): ?><div class="mr-auto hidden text-[14px] sm:block">มูลค่ารับเข้า <b class="tabular-nums" x-text="M.money(totalCost)"></b> บาท</div><?php endif; ?>
      <a class="btn" href="<?= e($cancel) ?>">ยกเลิก</a>
      <button class="btn btn-primary" :disabled="saving" @click="save()"><?= icon('check', 'h-4 w-4') ?><span x-text="saving ? 'กำลังบันทึก...' : 'บันทึก<?= STOCK_KIND_LABEL[$kind] ?>'"></span></button>
    </div>
  </div>
</div>
