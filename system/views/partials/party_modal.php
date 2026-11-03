<?php /** @var string $table customers|vendors */ $noun = party_noun($table); ?>
<div x-data="partyForm('<?= e($table) ?>')" x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @keydown.escape.window="open = false" @mousedown.self="open = false">
  <div role="dialog" aria-modal="true" :aria-label="id ? 'แก้ไขข้อมูล<?= e($noun) ?>' : 'เพิ่ม<?= e($noun) ?>ใหม่'" class="flex max-h-[92vh] w-full flex-col rounded-t-xl bg-white shadow-xl sm:max-w-xl sm:rounded-xl">
    <div class="flex items-center justify-between border-b border-line px-4 py-3"><h3 class="text-[15px] font-semibold" x-text="id ? 'แก้ไขข้อมูล<?= e($noun) ?>' : 'เพิ่ม<?= e($noun) ?>ใหม่'"></h3>
      <button @click="open = false" class="icon-btn" aria-label="ปิด"><?= icon('x') ?></button></div>
    <form class="grid grid-cols-1 gap-3 overflow-y-auto px-4 py-4 sm:grid-cols-2" @submit.prevent="save">
      <div x-show="err" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700 sm:col-span-2" x-text="err"></div>
      <div class="sm:col-span-2"><label class="label" for="pf-name-<?= e($table) ?>">ชื่อ<?= e($noun) ?> / บริษัท <span class="text-red-500">*</span></label><input id="pf-name-<?= e($table) ?>" class="input" :class="fe.name && 'invalid'" x-model="v.name"><p class="err" x-show="fe.name" x-text="fe.name"></p></div>
      <div><label class="label" for="pf-code-<?= e($table) ?>">รหัส<?= e($noun) ?></label><input id="pf-code-<?= e($table) ?>" class="input" x-model="v.code"><p class="hint">เว้นว่างเพื่อสร้างอัตโนมัติ</p><p class="err" x-show="fe.code" x-text="fe.code"></p></div>
      <div><label class="label" for="pf-tax-<?= e($table) ?>">เลขประจำตัวผู้เสียภาษี</label><input id="pf-tax-<?= e($table) ?>" class="input" :class="fe.tax_id && 'invalid'" inputmode="numeric" maxlength="17" x-model="v.tax_id" placeholder="13 หลัก"><p class="err" x-show="fe.tax_id" x-text="fe.tax_id"></p></div>
      <div><label class="label" for="pf-branch-<?= e($table) ?>">สาขา</label><input id="pf-branch-<?= e($table) ?>" class="input" x-model="v.branch" placeholder="สำนักงานใหญ่ / 00001"></div>
      <div><label class="label" for="pf-contact-<?= e($table) ?>">ผู้ติดต่อ</label><input id="pf-contact-<?= e($table) ?>" class="input" x-model="v.contact"></div>
      <div class="sm:col-span-2"><label class="label" for="pf-addr-<?= e($table) ?>">ที่อยู่</label><textarea id="pf-addr-<?= e($table) ?>" class="input min-h-[64px]" x-model="v.address"></textarea></div>
      <div><label class="label" for="pf-phone-<?= e($table) ?>">เบอร์โทร</label><input id="pf-phone-<?= e($table) ?>" class="input" inputmode="tel" x-model="v.phone"></div>
      <div><label class="label" for="pf-email-<?= e($table) ?>">อีเมล</label><input id="pf-email-<?= e($table) ?>" class="input" :class="fe.email && 'invalid'" type="email" x-model="v.email"><p class="err" x-show="fe.email" x-text="fe.email"></p></div>
      <div class="sm:col-span-2"><label class="label" for="pf-note-<?= e($table) ?>">หมายเหตุ</label><textarea id="pf-note-<?= e($table) ?>" class="input" x-model="v.note"></textarea></div>
      <button type="submit" class="hidden"></button>
    </form>
    <div class="flex justify-end gap-2 border-t border-line px-4 py-3"><button class="btn" @click="open = false">ยกเลิก</button><button class="btn btn-primary" :disabled="saving" @click="save" x-text="saving ? 'กำลังบันทึก...' : 'บันทึก'"></button></div>
  </div>
</div>
