<?php
/** @var string $mode @var ?int $id @var array $doc @var array $meta @var string $next_no @var array $customers @var array $products */
$type = $doc['doc_type'];
$label = DOC_META[$type]['label'];
$init = ['mode' => $mode, 'id' => $id, 'doc' => $doc, 'meta' => $meta, 'next_no' => $next_no, 'customers' => $customers, 'products' => $products,
    'reasons' => NOTE_REASONS[$type] ?? [], 'labels' => array_map(fn($m) => $m['label'], DOC_META)];
$back = $mode === 'edit' ? url("/app/documents/$id") : url('/app/' . DOC_META[$type]['path']);
$grid = 'md:grid-cols-[32px_minmax(0,1fr)_90px_80px_120px_100px_120px_32px]';
?>
<div class="space-y-4 pb-24" x-data="docEditor(<?= js($init) ?>)">
  <div class="flex items-center gap-2">
    <a href="<?= e($back) ?>" class="icon-btn" aria-label="ย้อนกลับ" @click="dirty = false"><?= icon('chevronLeft') ?></a>
    <div><h1 class="text-xl font-bold"><?= $mode === 'edit' ? 'แก้ไข' : 'สร้าง' ?><?= e($label) ?></h1>
      <?php if ($meta['source_no']): ?><p class="text-[13px] text-muted"><?= icon('link', 'mr-1 inline h-3.5 w-3.5') ?><?= is_note($type) ? 'อ้างอิงเอกสารเดิม' : ($mode === 'edit' ? 'อ้างอิงจากเอกสาร' : 'แปลงจากเอกสาร') ?> <?= e($meta['source_no']) ?></p><?php endif; ?></div>
  </div>
  <div data-form-error x-show="err" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
  <?php if ($meta['paid'] > 0): ?><div class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[13.5px] text-amber-800">เอกสารนี้รับชำระแล้ว <?= money($meta['paid']) ?> บาท — ยอดรวมใหม่ต้องไม่น้อยกว่ายอดที่รับชำระแล้ว</div><?php endif; ?>

  <div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-4 lg:col-span-2">
      <h2 class="mb-3 font-semibold">ข้อมูลลูกค้า</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2">
          <label class="label" for="cust">ลูกค้า <span class="text-red-500">*</span></label>
          <div class="relative" x-data="cb()" @click.outside="open = false">
            <input id="cust" class="input" :class="fe.cust_name && 'invalid'" placeholder="พิมพ์ชื่อ/รหัสลูกค้า เพื่อค้นหา" autocomplete="off" x-model="head.cust_name"
              @focus="open = true" @input="head.customer_id = null" @keydown="nav($event, customerList(), (c) => pickCustomer(c))">
            <div x-show="open" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 min-w-[260px] overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
              <template x-for="(c, i) in customerList()" :key="c.id">
                <button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="i === active && 'bg-brand-50'" @mouseenter="active = i" @mousedown.prevent @click="pickCustomer(c); open = false">
                  <div class="font-medium" x-text="c.name"></div><div class="text-[12px] text-muted" x-text="[c.code, c.tax_id, c.phone].filter(Boolean).join(' · ')"></div>
                </button>
              </template>
              <button type="button" class="flex w-full items-center gap-1.5 border-t border-line px-3 py-2 text-left text-[13.5px] font-medium text-brand-600 hover:bg-brand-50" @mousedown.prevent
                @click="open = false; $dispatch('open-party', { table: 'customers', row: { name: head.customer_id ? '' : head.cust_name } })"><?= icon('plus', 'h-4 w-4') ?><span x-text="'เพิ่มลูกค้าใหม่' + (!head.customer_id && head.cust_name ? ` &quot;${head.cust_name}&quot;` : '')"></span></button>
            </div>
          </div>
          <p class="err" x-show="fe.cust_name" x-text="fe.cust_name"></p>
          <p class="mt-1 text-[12px] text-emerald-600" x-show="head.customer_id"><?= icon('check', 'mr-0.5 inline h-3.5 w-3.5') ?>เลือกจากรายชื่อลูกค้าแล้ว</p>
          <p class="hint" x-show="!head.customer_id && head.cust_name">ยังไม่ได้บันทึกในรายชื่อลูกค้า (ใช้ชื่อนี้เฉพาะเอกสารนี้)</p>
        </div>
        <div><label class="label" for="ctax">เลขประจำตัวผู้เสียภาษี</label><input id="ctax" class="input" :class="fe.cust_tax_id && 'invalid'" inputmode="numeric" maxlength="17" x-model="head.cust_tax_id"><p class="err" x-show="fe.cust_tax_id" x-text="fe.cust_tax_id"></p></div>
        <div><label class="label" for="cbranch">สาขา</label><input id="cbranch" class="input" x-model="head.cust_branch" placeholder="สำนักงานใหญ่"></div>
        <div class="sm:col-span-2"><label class="label" for="caddr">ที่อยู่</label><textarea id="caddr" class="input min-h-[60px]" x-model="head.cust_address"></textarea></div>
        <div><label class="label" for="ccontact">ผู้ติดต่อ</label><input id="ccontact" class="input" x-model="head.cust_contact"></div>
        <div><label class="label" for="cphone">เบอร์โทร</label><input id="cphone" class="input" x-model="head.cust_phone"></div>
      </div>
    </section>
    <section class="card space-y-3 p-4">
      <h2 class="font-semibold">ข้อมูลเอกสาร</h2>
      <div><label class="label" for="docno">เลขที่เอกสาร</label><input id="docno" class="input font-medium" :class="fe.doc_no && 'invalid'" x-model="head.doc_no" :placeholder="nextNo || 'อัตโนมัติ'">
        <p class="err" x-show="fe.doc_no" x-text="fe.doc_no"></p>
        <p class="hint" x-show="!fe.doc_no" x-text="mode === 'new' ? (head.doc_no ? 'กำหนดเลขเอง (ระบบจะตรวจไม่ให้ซ้ำ)' : 'ระบบจะออกเลขอัตโนมัติ' + (nextNo ? ': ' + nextNo : '')) : 'แก้ไขได้ ระบบจะตรวจไม่ให้ซ้ำ'"></p></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label" for="idate">วันที่ <span class="text-red-500">*</span></label><input id="idate" type="date" class="input" x-model="head.issue_date"></div>
        <?php if ($type !== 'RE' && $type !== 'DO' && !is_note($type)): ?>
          <div><label class="label" for="ddate"><?= $type === 'QT' ? 'ยืนราคาถึง' : 'ครบกำหนด' ?></label><input id="ddate" type="date" class="input" :class="fe.due_date && 'invalid'" x-model="head.due_date"><p class="err" x-show="fe.due_date" x-text="fe.due_date"></p></div>
        <?php endif; ?>
      </div>
      <div><label class="label" for="ref">เลขอ้างอิง / PO</label><input id="ref" class="input" x-model="head.reference"></div>
      <div><span class="label">ภาษีมูลค่าเพิ่ม</span><div class="flex gap-2">
        <select class="input" x-model="head.vat_mode" aria-label="รูปแบบภาษี"><?php foreach (VAT_MODE_LABEL as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <div class="relative w-24 shrink-0" x-show="head.vat_mode !== 'none'"><input class="input pr-6 text-right" :class="fe.vat_rate_bp && 'invalid'" inputmode="decimal" x-model="head.vat_rate" aria-label="อัตราภาษี"><span class="absolute right-2 top-1/2 -translate-y-1/2 text-muted">%</span></div>
      </div></div>
    </section>
  </div>

  <?php if (is_note($type)): ?>
    <section class="card grid gap-3 p-4 md:grid-cols-[minmax(0,1fr)_300px]">
      <div><label class="label" for="reason">เหตุผลในการ<?= $type === 'CN' ? 'ลดหนี้' : 'เพิ่มหนี้' ?> <span class="text-red-500">*</span></label>
        <input id="reason" class="input" :class="fe.reason && 'invalid'" list="note-reasons" x-model="head.reason" placeholder="เลือกหรือพิมพ์เหตุผล">
        <datalist id="note-reasons"><?php foreach (NOTE_REASONS[$type] as $rr): ?><option value="<?= e($rr) ?>"></option><?php endforeach; ?></datalist>
        <p class="err" x-show="fe.reason" x-text="fe.reason"></p><p class="hint" x-show="!fe.reason">กฎหมายกำหนดให้ต้องระบุเหตุผลในใบลดหนี้/ใบเพิ่มหนี้</p></div>
      <?php if ($meta['orig_value'] !== null): ?>
        <dl class="rounded-md bg-gray-50 p-3 text-[13.5px]">
          <div class="flex justify-between"><dt class="text-gray-600">มูลค่าตามเอกสารเดิม</dt><dd class="num" x-text="M.money(meta.orig_value)"></dd></div>
          <div class="flex justify-between"><dt class="text-gray-600"><?= $type === 'CN' ? 'ลดลง' : 'เพิ่มขึ้น' ?></dt><dd class="num" x-text="M.money(parsed.calc.vatBase)"></dd></div>
          <div class="flex justify-between font-semibold"><dt>มูลค่าที่ถูกต้อง</dt><dd class="num" :class="head.doc_type === 'CN' && parsed.calc.vatBase > meta.orig_value && 'text-red-600'" x-text="M.money(head.doc_type === 'CN' ? meta.orig_value - parsed.calc.vatBase : meta.orig_value + parsed.calc.vatBase)"></dd></div>
        </dl>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="card">
    <div class="flex items-center justify-between border-b border-line px-4 py-3">
      <h2 class="font-semibold"><?= is_note($type) ? 'รายการที่' . ($type === 'CN' ? 'ลดหนี้' : 'เพิ่มหนี้') . ' (เฉพาะส่วนต่าง)' : 'รายการสินค้า / บริการ' ?></h2>
      <span class="text-[12.5px] text-muted" x-text="head.vat_mode === 'inclusive' ? 'ราคาที่กรอกรวม VAT แล้ว' : head.vat_mode === 'exclusive' ? 'ราคาที่กรอกยังไม่รวม VAT' : 'ไม่คิดภาษี'"></span>
    </div>
    <div class="px-4 pt-3" x-show="fe.items"><div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="fe.items"></div></div>
    <div class="hidden gap-2 border-b border-line bg-gray-50 px-4 py-2 text-[12.5px] font-semibold text-gray-600 md:grid <?= $grid ?>">
      <div>#</div><div>รายละเอียด</div><div class="text-right">จำนวน</div><div>หน่วย</div><div class="text-right">ราคา/หน่วย</div><div class="text-right">ส่วนลด</div><div class="text-right">จำนวนเงิน</div><div></div>
    </div>
    <div class="divide-y divide-gray-100">
      <template x-for="(l, i) in lines" :key="l.key">
        <div class="grid grid-cols-6 items-start gap-2 px-4 py-2.5 <?= $grid ?>">
          <div class="col-span-5 pt-1.5 text-[13px] text-muted md:col-span-1"><span x-text="i + 1"></span><span class="md:hidden">. รายการ</span></div>
          <button type="button" class="justify-self-end rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600 md:hidden" aria-label="ลบรายการ" @click="removeLine(l)"><?= icon('trash', 'h-4 w-4') ?></button>
          <div class="col-span-6 md:col-span-1">
            <div class="relative" x-data="cb()" @click.outside="open = false">
              <input class="input" :class="fe[`items.${i}.description`] && 'invalid'" placeholder="พิมพ์ชื่อสินค้า/บริการ หรือค้นหาจากรายการสินค้า" autocomplete="off" :aria-label="`รายละเอียดรายการที่ ${i + 1}`"
                x-model="l.description" @focus="open = true" @input="l.product_id = null" @keydown="nav($event, productList(l), (p) => pickProduct(l, p))">
              <div x-show="open && productList(l).length" x-cloak class="absolute left-0 right-0 z-30 mt-1 max-h-72 min-w-[260px] overflow-y-auto rounded-md border border-line bg-white py-1 shadow-lg" role="listbox">
                <template x-for="(p, k) in productList(l)" :key="p.id">
                  <button type="button" role="option" class="block w-full px-3 py-1.5 text-left text-[13.5px]" :class="k === active && 'bg-brand-50'" @mouseenter="active = k" @mousedown.prevent @click="pickProduct(l, p); open = false">
                    <div class="flex justify-between gap-3"><div><div class="font-medium" x-text="p.name"></div><div class="text-[12px] text-muted" x-text="p.code + ' · ' + (p.category || 'ไม่ระบุหมวด')"></div></div><div class="num text-[13px]" x-text="M.money(p.price) + '/' + p.unit"></div></div>
                  </button>
                </template>
              </div>
            </div>
            <p class="err" x-show="fe[`items.${i}.description`]" x-text="fe[`items.${i}.description`]"></p>
            <p class="mt-1 text-[12px] text-violet-700" x-show="!fe[`items.${i}.description`] && stockHint(l, i)" x-text="stockHint(l, i)"></p>
          </div>
          <div class="col-span-2 md:col-span-1"><span class="label md:hidden">จำนวน</span><input class="input text-right tabular-nums" :class="fe[`items.${i}.qty_milli`] && 'invalid'" inputmode="decimal" :aria-label="`จำนวน รายการที่ ${i + 1}`" x-model="l.qty"><p class="err text-right" x-show="fe[`items.${i}.qty_milli`]" x-text="fe[`items.${i}.qty_milli`]"></p></div>
          <div class="col-span-2 md:col-span-1"><span class="label md:hidden">หน่วย</span><input class="input" :aria-label="`หน่วย รายการที่ ${i + 1}`" x-model="l.unit"></div>
          <div class="col-span-2 md:col-span-1"><span class="label md:hidden">ราคา/หน่วย</span><input class="input text-right tabular-nums" :class="fe[`items.${i}.unit_price`] && 'invalid'" inputmode="decimal" placeholder="0.00" :aria-label="`ราคา/หน่วย รายการที่ ${i + 1}`" x-model="l.price"><p class="err text-right" x-show="fe[`items.${i}.unit_price`]" x-text="fe[`items.${i}.unit_price`]"></p></div>
          <div class="col-span-3 md:col-span-1"><span class="label md:hidden">ส่วนลด (บาท)</span><input class="input text-right tabular-nums" :class="fe[`items.${i}.discount`] && 'invalid'" inputmode="decimal" placeholder="0.00" :aria-label="`ส่วนลด (บาท) รายการที่ ${i + 1}`" x-model="l.discount"><p class="err text-right" x-show="fe[`items.${i}.discount`]" x-text="fe[`items.${i}.discount`]"></p></div>
          <div class="col-span-3 md:col-span-1"><span class="label md:hidden">จำนวนเงิน</span><div class="num rounded-md bg-gray-50 px-2.5 py-1.5 font-medium" :class="parsed.calc.lineAmounts[i] < 0 && 'text-red-600'" x-text="M.money(parsed.calc.lineAmounts[i])"></div></div>
          <button type="button" class="hidden rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600 md:block" aria-label="ลบรายการ" title="ลบรายการ" @click="removeLine(l)"><?= icon('trash', 'h-4 w-4') ?></button>
        </div>
      </template>
    </div>
    <div class="border-t border-line px-4 py-2.5"><button type="button" class="btn btn-sm" @click="addLine"><?= icon('plus', 'h-4 w-4') ?>เพิ่มรายการ</button></div>
  </section>

  <div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-4 lg:col-span-2">
      <label class="label" for="notes">หมายเหตุ / เงื่อนไข (แสดงบนเอกสาร)</label><textarea id="notes" class="input min-h-[96px]" x-model="head.notes"></textarea>
      <template x-if="standaloneSale">
        <div class="mt-3 rounded-md border border-line bg-gray-50 p-3">
          <label class="flex items-center gap-2 text-[14px] font-medium"><input type="checkbox" x-model="fullPay.on"><span x-text="`บันทึกรับชำระเต็มจำนวนทันที (${M.money(parsed.calc.amountDue)} บาท)`"></span></label>
          <div class="mt-2 grid grid-cols-2 gap-2" x-show="fullPay.on">
            <select class="input" x-model="fullPay.method" aria-label="วิธีชำระ"><?php foreach (METHOD_LABEL as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
            <input class="input" placeholder="เลขอ้างอิงการโอน (ถ้ามี)" x-model="fullPay.reference">
          </div>
        </div>
      </template>
    </section>
    <section class="card p-4">
      <dl class="space-y-2 text-[14px]">
        <div class="flex justify-between"><dt class="text-gray-600">รวมเป็นเงิน</dt><dd class="num" x-text="M.money(parsed.calc.subtotal)"></dd></div>
        <div class="flex items-center justify-between gap-3"><dt class="text-gray-600">ส่วนลดท้ายบิล</dt><dd class="w-32"><input class="input text-right" :class="fe.discount && 'invalid'" inputmode="decimal" placeholder="0.00" aria-label="ส่วนลดท้ายบิล" x-model="head.discount"></dd></div>
        <p class="text-right text-[12px] text-red-600" x-show="fe.discount" x-text="fe.discount"></p>
        <div class="flex justify-between"><dt class="text-gray-600">ยอดหลังหักส่วนลด</dt><dd class="num" x-text="M.money(parsed.calc.afterDiscount)"></dd></div>
        <template x-if="head.vat_mode !== 'none'"><div class="space-y-2">
          <div class="flex justify-between text-[13px] text-muted"><dt>มูลค่าก่อนภาษี</dt><dd class="num" x-text="M.money(parsed.calc.vatBase)"></dd></div>
          <div class="flex justify-between"><dt class="text-gray-600" x-text="`ภาษีมูลค่าเพิ่ม ${head.vat_rate || 0}%`"></dt><dd class="num" x-text="M.money(parsed.calc.vat)"></dd></div>
        </div></template>
        <div class="flex justify-between border-t border-line pt-2 text-[16px] font-bold"><dt>จำนวนเงินรวมทั้งสิ้น</dt><dd class="num" x-text="M.money(parsed.calc.total)"></dd></div>
        <?php if (!is_pre_sale($type) && !is_note($type)): ?>
          <div class="flex items-center justify-between gap-3"><dt class="text-gray-600">หักเงินมัดจำ</dt><dd class="w-32"><input class="input text-right" :class="fe.deposit && 'invalid'" inputmode="decimal" placeholder="0.00" aria-label="หักเงินมัดจำ" x-model="head.deposit"></dd></div>
          <p class="text-right text-[12px] text-red-600" x-show="fe.deposit" x-text="fe.deposit"></p>
          <div class="flex justify-between font-semibold text-brand-700" x-show="parsed.calc.deposit > 0"><dt>ยอดที่ต้องชำระ</dt><dd class="num" x-text="M.money(parsed.calc.amountDue)"></dd></div>
        <?php endif; ?>
      </dl>
    </section>
  </div>

  <div class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-3 py-2.5 backdrop-blur lg:left-60">
    <div class="mx-auto flex max-w-[1400px] items-center justify-end gap-2 sm:px-2">
      <div class="mr-auto hidden text-[14px] sm:block">ยอดรวมสุทธิ <b class="text-[16px] tabular-nums" x-text="M.money(parsed.calc.total)"></b> บาท</div>
      <a href="<?= e($back) ?>" class="btn" @click="dirty = false">ยกเลิก</a>
      <?php if ($mode === 'new' || $meta['status'] === 'draft'): ?><button class="btn" :disabled="!!saving" @click="save('draft')" x-text="saving === 'draft' ? 'กำลังบันทึก...' : 'บันทึกร่าง'"></button><?php endif; ?>
      <button class="btn btn-primary" :disabled="!!saving" @click="save('issued')"><?= icon('check', 'h-4 w-4') ?><span x-text="saving === 'issued' ? 'กำลังบันทึก...' : <?= e(json_encode($mode === 'edit' && $meta['status'] !== 'draft' ? 'บันทึกการแก้ไข' : "บันทึก$label", JSON_UNESCAPED_UNICODE)) ?>"></span></button>
    </div>
  </div>
  <?= render('partials/party_modal', ['table' => 'customers']) ?>
</div>
