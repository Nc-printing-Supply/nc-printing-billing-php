<?php
/** @var array $d @var array $co */
$meta = DOC_META[$d['doc_type']];
$id = (int)$d['id'];
$payable = can_receive_payment($d);
$due = (int)$d['net_due'];
$balance = $due - (int)$d['paid'];
$void = $d['status'] === 'void';
$note = is_note($d['doc_type']);
$next = array_values(array_filter($meta['convert_to'], fn($t) => !is_note($t) || (int)$d['is_sale_root'] || $d['doc_type'] === 'TX'));
// a delivery note is billed once: by the sale it came from, or by the first sale made from it
$billedBy = null;
if ($d['doc_type'] === 'DO') {
    $billedBy = delivery_billed_by($d);
    foreach ($d['children'] as $c) if (!$billedBy && !is_pre_sale($c['doc_type']) && !is_note($c['doc_type']) && $c['status'] !== 'void') $billedBy = DOC_META[$c['doc_type']]['label'] . ' ' . $c['doc_no'];
    if ($billedBy) $next = [];
}
$api = fn($p) => "/api/documents/$id$p";
?>
<div class="space-y-4" x-data>
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-2">
      <a href="<?= e(url('/app/' . $meta['path'])) ?>" class="icon-btn mt-0.5" aria-label="กลับไปรายการ"><?= icon('chevronLeft') ?></a>
      <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold"><?= e($meta['label'] . ' ' . $d['doc_no']) ?></h1><?= status_badge($d) ?></div>
        <p class="text-[13px] text-muted"><?= e($d['cust_name']) ?> · วันที่ <?= thai_date($d['issue_date']) ?></p></div>
    </div>
    <div class="flex flex-wrap gap-2">
      <?php if (!$void): ?><a class="btn" href="<?= e(url("/app/documents/$id/edit")) ?>"><?= icon('edit', 'h-4 w-4') ?>แก้ไข</a><?php endif; ?>
      <button class="btn" @click="api('<?= $api('/duplicate') ?>', { body: {} }).then((r) => { flashNext('success', 'ทำสำเนาเป็นฉบับร่าง ' + r.doc_no + ' แล้ว'); location.href = BASE + '/app/documents/' + r.id + '/edit'; }, (e) => $store.ui.toast('error', e.message))"><?= icon('copy', 'h-4 w-4') ?>ทำสำเนา</button>
      <a class="btn" href="<?= e(url("/print/document/$id", ['auto' => 1])) ?>" target="_blank"><?= icon('printer', 'h-4 w-4') ?>พิมพ์ / PDF</a>
      <?php if ($d['doc_type'] === 'DO'): ?><a class="btn" href="<?= e(url("/print/document/$id", ['auto' => 1, 'prices' => 0])) ?>" target="_blank"><?= icon('printer', 'h-4 w-4') ?>พิมพ์แบบไม่แสดงราคา</a><?php endif; ?>
      <?php if ($payable && $balance > 0): ?><button class="btn btn-primary" @click="$dispatch('open-payment')"><?= icon('money', 'h-4 w-4') ?><?= $d['doc_type'] === 'QT' ? 'รับมัดจำ' : 'รับชำระ' ?></button><?php endif; ?>
    </div>
  </div>
  <?php if ($void): ?><div class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[13.5px] text-amber-800">เอกสารนี้ถูกยกเลิกแล้ว ไม่นำไปคำนวณยอดขายและยอดค้างชำระ</div><?php endif; ?>
  <?php if ($d['status'] === 'draft'): ?><div class="rounded-md border border-brand-200 bg-brand-50 px-3 py-2 text-[13.5px] text-brand-700">เอกสารนี้ยังเป็นฉบับร่าง — <button class="font-semibold underline" @click="act('<?= $api('/status') ?>', { status: 'issued' }, 'ออกเอกสารแล้ว')">ออกเอกสาร</button> เพื่อใช้งานจริงและรับชำระ</div><?php endif; ?>

  <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
    <div class="card overflow-hidden bg-gray-100 p-2 sm:p-4"><?= render('partials/scaled_a4', ['html' => render('partials/print_document', ['d' => $d, 'co' => $co])]) ?></div>
    <div class="space-y-4">
      <section class="card p-4"><h2 class="mb-2 font-semibold">สรุปยอด</h2>
        <dl class="space-y-1.5 text-[14px]">
          <div class="flex justify-between"><dt class="text-gray-600">ยอดรวมทั้งสิ้น</dt><dd class="num font-semibold"><?= money($d['total']) ?></dd></div>
          <?php if ((int)$d['deposit'] > 0): ?><div class="flex justify-between"><dt class="text-gray-600">หักเงินมัดจำ</dt><dd class="num">-<?= money($d['deposit']) ?></dd></div><?php endif; ?>
          <?php if ((int)$d['adj'] !== 0): ?><div class="flex justify-between"><dt class="text-gray-600"><?= (int)$d['adj'] < 0 ? 'ลดหนี้' : 'เพิ่มหนี้' ?> (ใบลดหนี้/ใบเพิ่มหนี้)</dt><dd class="num"><?= (int)$d['adj'] > 0 ? '+' : '' ?><?= money($d['adj']) ?></dd></div><?php endif; ?>
          <?php if ($note && $d['orig_value'] !== null): $ov = (int)$d['orig_value']; ?>
            <div class="flex justify-between"><dt class="text-gray-600">มูลค่าตามเอกสารเดิม</dt><dd class="num"><?= money($ov) ?></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">มูลค่าที่ถูกต้อง</dt><dd class="num"><?= money($d['doc_type'] === 'CN' ? $ov - (int)$d['vat_base'] : $ov + (int)$d['vat_base']) ?></dd></div>
            <p class="pt-1 text-[12.5px] text-muted">เหตุผล: <?= e($d['reason']) ?></p>
          <?php endif; ?>
          <?php if ($d['paid_this_time'] !== null): ?><div class="flex justify-between"><dt class="text-gray-600">ยอดรับชำระตามใบเสร็จนี้</dt><dd class="num font-semibold text-emerald-700"><?= money($d['paid_this_time']) ?></dd></div><?php endif; ?>
          <?php if ($payable): ?>
            <div class="flex justify-between"><dt class="text-gray-600"><?= $d['doc_type'] === 'QT' ? 'รับมัดจำแล้ว' : 'รับชำระแล้ว' ?></dt><dd class="num text-emerald-700"><?= money($d['paid']) ?></dd></div>
            <div class="flex justify-between border-t border-line pt-1.5 font-bold"><dt>คงเหลือ</dt><dd class="num <?= $balance > 0 ? 'text-amber-700' : 'text-emerald-700' ?>"><?= money(max($balance, 0)) ?></dd></div>
            <?php if ((int)$d['paid'] > $due): ?><p class="text-[12.5px] font-medium text-amber-700">รับชำระเกินยอดหลังลดหนี้ <?= money((int)$d['paid'] - $due) ?> บาท — ต้องคืนเงินหรือหักกับงานถัดไป</p><?php endif; ?>
            <?php if ($due > 0): ?><div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-emerald-500" style="width: <?= min(100, (int)$d['paid'] / $due * 100) ?>%"></div></div><?php endif; ?>
          <?php elseif (!$void && $d['status'] !== 'draft' && $d['source'] && !is_pre_sale($d['doc_type'])): ?>
            <p class="pt-1 text-[12.5px] text-muted">การรับชำระบันทึกที่เอกสารต้นทาง <a class="text-brand-600 underline" href="<?= e(url('/app/documents/' . $d['source']['id'])) ?>"><?= e($d['source']['doc_no']) ?></a></p>
          <?php endif; ?>
        </dl>
      </section>

      <?php if ($payable): ?>
        <section class="card">
          <div class="flex items-center justify-between border-b border-line px-4 py-3"><h2 class="font-semibold"><?= $d['doc_type'] === 'QT' ? 'ประวัติรับมัดจำ' : 'ประวัติการรับชำระ' ?></h2>
            <?php if ($balance > 0): ?><button class="btn btn-sm" @click="$dispatch('open-payment')"><?= icon('plus', 'h-4 w-4') ?>เพิ่ม</button><?php endif; ?></div>
          <?php if (!$d['payments']): ?><p class="px-4 py-6 text-center text-[13px] text-muted">ยังไม่มีการรับชำระ</p><?php else: ?>
            <ul class="divide-y divide-gray-100">
              <?php foreach ($d['payments'] as $p): ?>
                <li class="flex items-start justify-between gap-2 px-4 py-2.5 text-[13.5px]">
                  <div><div class="font-medium"><?= money($p['amount']) ?> บาท</div><div class="text-[12px] text-muted"><?= thai_date($p['paid_at']) ?> · <?= e(METHOD_LABEL[$p['method']] ?? '') ?><?= $p['reference'] ? ' · ' . e($p['reference']) : '' ?></div>
                    <?php if ($p['receipt_id']): ?><a href="<?= e(url('/app/documents/' . $p['receipt_id'])) ?>" class="text-[12px] text-brand-600 hover:underline">ใบเสร็จ <?= e($p['receipt_no']) ?></a><?php endif; ?></div>
                  <button class="rounded p-1 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="ลบรายการรับชำระ" title="ลบรายการรับชำระ"
                    @click="act('/api/payments/<?= (int)$p['id'] ?>/delete', {}, 'ลบรายการรับชำระแล้ว', { title: 'ลบรายการรับชำระ', message: <?= e(json_encode('ต้องการลบรายการรับชำระ ' . money($p['amount']) . ' บาท ใช่หรือไม่?' . ($p['receipt_no'] ? ' ใบเสร็จ ' . $p['receipt_no'] . ' จะถูกยกเลิกด้วย' : ''), JSON_UNESCAPED_UNICODE)) ?>, confirmText: 'ลบ', danger: true })"><?= icon('trash', 'h-4 w-4') ?></button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($billedBy && !$void): ?>
        <section class="card p-4 text-[13.5px]"><h2 class="mb-1 font-semibold">การวางบิล</h2><p class="text-muted">ใบส่งของนี้วางบิลแล้วด้วย <?= e($billedBy) ?> — ยอดขาย ภาษี และการตัดสต็อกนับที่เอกสารนั้น</p></section>
      <?php elseif ($d['doc_type'] === 'DO' && !$void): ?>
        <p class="px-1 text-[12.5px] text-muted">ใบส่งของไม่นับเป็นยอดขายและไม่ตัดสต็อก — ออกใบแจ้งหนี้หรือใบกำกับภาษีจากใบส่งของนี้เมื่อวางบิล</p>
      <?php endif; ?>
      <?php if (!$void && ($next || ($d['doc_type'] === 'QT' && $d['status'] !== 'draft'))): ?>
        <section class="card p-4"><h2 class="mb-2 font-semibold">ดำเนินการต่อ</h2>
          <div class="flex flex-col gap-2">
            <?php foreach ($next as $t): ?>
              <?php if ($d['status'] === 'draft'): ?><button class="btn w-full justify-start" disabled><?= icon('arrowRight', 'h-4 w-4') ?>สร้าง<?= e(DOC_META[$t]['label']) ?>จากเอกสารนี้</button>
              <?php else: ?><a class="btn w-full justify-start" href="<?= e(url('/app/documents/new', ['type' => $t, 'from' => $id])) ?>"><?= icon('arrowRight', 'h-4 w-4') ?>สร้าง<?= e(DOC_META[$t]['label']) ?>จากเอกสารนี้</a><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($d['status'] === 'draft' && $next): ?><p class="text-[12px] text-muted">ออกเอกสารก่อนจึงจะแปลงเป็นเอกสารถัดไปได้</p><?php endif; ?>
            <?php if ($d['doc_type'] === 'QT' && $d['status'] !== 'draft'): ?>
              <div class="mt-1 flex gap-2">
                <?php if ($d['status'] !== 'accepted'): ?><button class="btn btn-sm flex-1" @click="act('<?= $api('/status') ?>', { status: 'accepted' }, 'อนุมัติใบเสนอราคาแล้ว')">ลูกค้าอนุมัติ</button><?php endif; ?>
                <?php if ($d['status'] !== 'rejected'): ?><button class="btn btn-sm flex-1" @click="act('<?= $api('/status') ?>', { status: 'rejected' }, 'บันทึกว่าไม่อนุมัติแล้ว')">ไม่อนุมัติ</button><?php endif; ?>
                <?php if ($d['status'] !== 'issued'): ?><button class="btn btn-sm flex-1" @click="act('<?= $api('/status') ?>', { status: 'issued' }, 'เปลี่ยนเป็นรออนุมัติแล้ว')">รออนุมัติ</button><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if ((int)$d['is_sale_root'] || $d['stock']['lines']): ?>
        <section class="card p-4"><h2 class="mb-2 font-semibold">ตัดสต็อก / ต้นทุนวัตถุดิบ</h2>
          <?php if (!$d['stock']['lines']): ?><p class="text-[13px] text-muted"><?= $d['status'] === 'draft' ? 'ฉบับร่างยังไม่ตัดสต็อก — จะตัดเมื่อออกเอกสาร' : ($void ? 'เอกสารยกเลิกแล้ว สต็อกถูกคืนแล้ว' : 'รายการในเอกสารนี้ไม่มีสินค้าที่ติดตามสต็อกหรือสูตรวัตถุดิบ') ?></p>
          <?php else: ?>
            <ul class="space-y-1 text-[13.5px]"><?php foreach ($d['stock']['lines'] as $l): ?><li class="flex justify-between gap-2"><a href="<?= e(url('/app/stock/' . $l['product_id'])) ?>" class="min-w-0 truncate hover:underline"><?= e($l['name']) ?> <span class="text-muted"><?= qty($l['qty_milli']) ?> <?= e($l['unit']) ?></span></a><span class="num shrink-0"><?= money($l['cost']) ?></span></li><?php endforeach; ?></ul>
            <dl class="mt-2 space-y-1 border-t border-line pt-2 text-[13.5px]">
              <div class="flex justify-between"><dt class="text-gray-600">ต้นทุนวัตถุดิบ</dt><dd class="num"><?= money($d['stock']['cost']) ?></dd></div>
              <?php if ((int)$d['is_sale_root']): $gp = (int)$d['vat_base'] - $d['stock']['cost']; ?><div class="flex justify-between font-semibold"><dt>กำไรขั้นต้นโดยประมาณ</dt><dd class="num <?= $gp < 0 ? 'text-red-600' : 'text-emerald-700' ?>"><?= money($gp) ?></dd></div><?php endif; ?>
            </dl>
            <p class="mt-2 text-[12px] text-muted"><?php foreach (array_unique(array_column($d['stock']['lines'], 'txn_no', 'id')) as $tid => $no): ?><a href="<?= e(url('/app/stock-moves', ['open' => $tid])) ?>" class="mr-2 text-brand-600 hover:underline"><?= e($no) ?> (อัตโนมัติ)</a><?php endforeach; ?></p>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <section class="card p-4"><h2 class="mb-2 font-semibold">เอกสารที่เกี่ยวข้อง</h2>
        <?php if (!$d['source'] && !$d['children']): ?><p class="text-[13px] text-muted">ยังไม่มีเอกสารที่เชื่อมโยง</p><?php else: ?>
          <ul class="space-y-1.5 text-[13.5px]">
            <?php if ($d['source']): ?><li class="flex items-center justify-between gap-2"><span class="text-muted">ต้นทาง</span><a class="font-medium text-brand-600 hover:underline" href="<?= e(url('/app/documents/' . $d['source']['id'])) ?>"><?= e(DOC_META[$d['source']['doc_type']]['label'] . ' ' . $d['source']['doc_no']) ?></a></li><?php endif; ?>
            <?php foreach ($d['children'] as $c): ?><li class="flex items-center justify-between gap-2"><span class="text-muted"><?= thai_date($c['issue_date']) ?></span><span class="flex items-center gap-1.5"><a class="font-medium text-brand-600 hover:underline <?= $c['status'] === 'void' ? 'line-through opacity-60' : '' ?>" href="<?= e(url('/app/documents/' . $c['id'])) ?>"><?= e(DOC_META[$c['doc_type']]['label'] . ' ' . $c['doc_no']) ?></a><?= $c['status'] === 'draft' ? badge('ร่าง') : '' ?></span></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <section class="card p-4"><h2 class="mb-2 font-semibold">จัดการเอกสาร</h2>
        <div class="flex flex-wrap gap-2">
          <?php if ($d['status'] === 'draft'): ?>
            <button class="btn btn-sm btn-primary" @click="act('<?= $api('/status') ?>', { status: 'issued' }, 'ออกเอกสารแล้ว')">ออกเอกสาร</button>
            <button class="btn btn-sm btn-danger" @click="(async () => { if (!(await $store.ui.confirm({ title: 'ลบฉบับร่าง', message: 'ลบฉบับร่าง <?= e($d['doc_no']) ?> ถาวร?', confirmText: 'ลบ', danger: true }))) return; try { await api('<?= $api('/delete') ?>', { body: {} }); flashNext('success', 'ลบฉบับร่างแล้ว'); location.href = BASE + '/app/<?= $meta['path'] ?>'; } catch (e) { $store.ui.toast('error', e.message); } })()"><?= icon('trash', 'h-4 w-4') ?>ลบฉบับร่าง</button>
          <?php elseif (!$void): ?>
            <button class="btn btn-sm btn-danger" @click="act('<?= $api('/status') ?>', { status: 'void' }, 'ยกเลิกเอกสารแล้ว', { title: 'ยกเลิกเอกสาร', message: 'ยกเลิก <?= e($d['doc_no']) ?>? เลขที่นี้จะไม่ถูกนำกลับมาใช้ซ้ำ และเอกสารจะไม่ถูกนับในยอดขาย', confirmText: 'ยกเลิกเอกสาร', danger: true })"><?= icon('ban', 'h-4 w-4') ?>ยกเลิกเอกสาร</button>
          <?php endif; ?>
          <a class="btn btn-sm" href="<?= e(url("/print/document/$id", ['copy' => 1, 'auto' => 1])) ?>" target="_blank"><?= icon('printer', 'h-4 w-4') ?>พิมพ์สำเนา</a>
        </div>
        <p class="mt-3 text-[12px] text-muted">แก้ไขล่าสุด <?= e(date('d/m/', strtotime($d['updated_at'])) . ((int)date('Y', strtotime($d['updated_at'])) + 543) . date(' H:i', strtotime($d['updated_at']))) ?></p>
      </section>
    </div>
  </div>

  <?php if ($payable): ?>
  <div x-data="paymentForm(<?= $id ?>, <?= max($balance, 0) ?>)" @open-payment.window="show()" x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @keydown.escape.window="open = false" @mousedown.self="open = false">
    <div role="dialog" aria-modal="true" aria-label="<?= $d['doc_type'] === 'QT' ? 'รับเงินมัดจำ' : 'รับชำระ' ?> — <?= e($d['doc_no']) ?>" class="flex max-h-[92vh] w-full flex-col rounded-t-xl bg-white shadow-xl sm:max-w-xl sm:rounded-xl">
      <div class="flex items-center justify-between border-b border-line px-4 py-3"><h3 class="text-[15px] font-semibold"><?= $d['doc_type'] === 'QT' ? 'รับเงินมัดจำ' : 'รับชำระ' ?> — <?= e($d['doc_no']) ?></h3><button class="icon-btn" aria-label="ปิด" @click="open = false"><?= icon('x') ?></button></div>
      <div class="space-y-3 overflow-y-auto px-4 py-4">
        <div x-show="err" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
        <div class="flex justify-between rounded-md bg-gray-50 px-3 py-2 text-[14px]"><span>ยอดคงเหลือ</span><b class="tabular-nums" x-text="M.money(balance) + ' บาท'"></b></div>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label" for="pay-date">วันที่รับชำระ <span class="text-red-500">*</span></label><input id="pay-date" type="date" class="input" x-model="v.paid_at"></div>
          <div><label class="label" for="pay-amt">ยอดรับชำระ (บาท) <span class="text-red-500">*</span></label><input id="pay-amt" class="input text-right font-semibold" :class="fe.amount && 'invalid'" inputmode="decimal" x-model="v.amount"><p class="err" x-show="fe.amount" x-text="fe.amount"></p></div>
        </div>
        <div class="flex flex-wrap gap-1.5"><?php foreach ([0.3 => '30%', 0.5 => '50%', 1 => 'เต็มจำนวน'] as $f => $l): ?><button type="button" class="rounded-full border border-line px-2.5 py-0.5 text-[12.5px] hover:bg-gray-50" @click="preset(<?= $f ?>)"><?= $l ?></button><?php endforeach; ?></div>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label" for="pay-method">วิธีชำระ</label><select id="pay-method" class="input" x-model="v.method"><?php foreach (METHOD_LABEL as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div><label class="label" for="pay-ref">เลขอ้างอิง</label><input id="pay-ref" class="input" x-model="v.reference" placeholder="เลขที่โอน/เช็ค"></div>
        </div>
        <div><label class="label" for="pay-note">หมายเหตุ</label><input id="pay-note" class="input" x-model="v.note"></div>
        <label class="flex items-center gap-2 text-[14px]"><input type="checkbox" x-model="v.issue_receipt">ออกใบเสร็จรับเงินสำหรับการชำระครั้งนี้อัตโนมัติ</label>
        <p class="text-[13px] text-muted" x-show="amt > 0 && amt <= balance" x-text="'คงเหลือหลังชำระ ' + M.money(balance - amt) + ' บาท'"></p>
      </div>
      <div class="flex justify-end gap-2 border-t border-line px-4 py-3"><button class="btn" @click="open = false">ยกเลิก</button><button class="btn btn-primary" :disabled="saving" @click="save" x-text="saving ? 'กำลังบันทึก...' : 'บันทึกรับชำระ'"></button></div>
    </div>
  </div>
  <?php endif; ?>
</div>
