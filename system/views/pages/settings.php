<?php /** @var array $s @var string $tab @var bool $isAdmin @var array $user */
$init = ['s' => array_intersect_key($s, array_flip(['company_name', 'brand_name', 'business_desc', 'address', 'tax_id', 'branch', 'phone', 'email', 'website', 'logo_data_url', 'bank_accounts', 'default_vat_mode', 'default_vat_rate_bp', 'doc_formats', 'default_notes', 'sale_stock_mode'])),
    'tab' => $tab, 'today' => today_iso()];
$tabs = ['company' => 'ข้อมูลกิจการ', 'bank' => 'บัญชีธนาคาร', 'docs' => 'ภาษีและเลขที่เอกสาร', 'account' => 'บัญชีผู้ใช้'];
?>
<div class="space-y-4 pb-20" x-data="settingsForm(<?= js($init) ?>)">
  <div><h1 class="text-xl font-bold">ตั้งค่า</h1><p class="text-[13px] text-muted">ข้อมูลในหน้านี้จะแสดงบนหัวเอกสารทุกฉบับ<?= $isAdmin ? '' : ' · เฉพาะผู้ดูแลระบบเท่านั้นที่แก้ไขได้' ?></p></div>
  <div class="flex gap-1 overflow-x-auto border-b border-line">
    <?php foreach ($tabs as $k => $l): ?><button type="button" @click="tab = '<?= $k ?>'" class="whitespace-nowrap border-b-2 px-3 py-2 text-[14px]" :class="tab === '<?= $k ?>' ? 'border-brand-600 font-semibold text-brand-700' : 'border-transparent text-gray-600 hover:text-ink'"><?= $l ?></button><?php endforeach; ?>
  </div>
  <div data-form-error x-show="err" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>

  <section x-show="tab === 'company'" class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
    <div class="sm:col-span-2"><span class="label">โลโก้</span>
      <div class="flex items-center gap-3">
        <div class="flex h-20 w-20 items-center justify-center overflow-hidden rounded-lg border border-dashed border-gray-300 bg-gray-50"><img x-show="s.logo_data_url" :src="s.logo_data_url" alt="โลโก้" class="h-full w-full object-contain"><span x-show="!s.logo_data_url" class="text-gray-400"><?= icon('upload', 'h-6 w-6') ?></span></div>
        <label class="btn cursor-pointer">อัปโหลดโลโก้<input type="file" class="hidden" accept="image/png,image/jpeg,image/webp,image/svg+xml" @change="onLogo($event)"></label>
        <button type="button" class="btn btn-sm btn-ghost" x-show="s.logo_data_url" @click="s.logo_data_url = ''">ลบโลโก้</button>
      </div><p class="err" x-show="fe.logo_data_url" x-text="fe.logo_data_url"></p></div>
    <div class="sm:col-span-2"><label class="label" for="st-name">ชื่อกิจการ (ตามจดทะเบียน) <span class="text-red-500">*</span></label><input id="st-name" class="input" :class="fe.company_name && 'invalid'" x-model="s.company_name"><p class="err" x-show="fe.company_name" x-text="fe.company_name"></p></div>
    <div><label class="label" for="st-brand">ชื่อแบรนด์</label><input id="st-brand" class="input" x-model="s.brand_name"></div>
    <div><label class="label" for="st-biz">ประเภทธุรกิจ</label><input id="st-biz" class="input" x-model="s.business_desc"></div>
    <div class="sm:col-span-2"><label class="label" for="st-addr">ที่อยู่</label><textarea id="st-addr" class="input min-h-[72px]" x-model="s.address"></textarea><p class="hint">ระบบไม่ได้กรอกให้ — กรุณากรอกที่อยู่จริงตามหนังสือรับรอง</p></div>
    <div><label class="label" for="st-tax">เลขประจำตัวผู้เสียภาษี</label><input id="st-tax" class="input" :class="fe.tax_id && 'invalid'" inputmode="numeric" maxlength="17" x-model="s.tax_id"><p class="err" x-show="fe.tax_id" x-text="fe.tax_id"></p><p class="hint" x-show="!fe.tax_id">13 หลัก</p></div>
    <div><label class="label" for="st-br">สาขา</label><input id="st-br" class="input" placeholder="สำนักงานใหญ่" x-model="s.branch"></div>
    <div><label class="label" for="st-ph">เบอร์โทร</label><input id="st-ph" class="input" x-model="s.phone"></div>
    <div><label class="label" for="st-em">อีเมล</label><input id="st-em" class="input" :class="fe.email && 'invalid'" x-model="s.email"><p class="err" x-show="fe.email" x-text="fe.email"></p></div>
    <div class="sm:col-span-2"><label class="label" for="st-web">เว็บไซต์ / Facebook / LINE</label><input id="st-web" class="input" x-model="s.website"></div>
  </section>

  <section x-show="tab === 'bank'" x-cloak class="card p-4">
    <p class="mb-3 text-[13px] text-muted">บัญชีธนาคารจะแสดงในใบเสนอราคาและใบแจ้งหนี้ (สูงสุด 5 บัญชี)</p>
    <p x-show="!s.bank_accounts.length" class="mb-3 rounded-md bg-gray-50 px-3 py-4 text-center text-[13px] text-muted">ยังไม่ได้เพิ่มบัญชีธนาคาร</p>
    <div class="space-y-3">
      <template x-for="(b, i) in s.bank_accounts" :key="i">
        <div class="grid grid-cols-2 gap-2 rounded-md border border-line p-3 md:grid-cols-[1fr_1fr_1fr_1fr_auto]">
          <div><label class="label">ธนาคาร</label><input class="input" :class="fe[`bank_accounts.${i}.bank`] && 'invalid'" x-model="b.bank" placeholder="เช่น กสิกรไทย" :aria-label="`ธนาคาร บัญชีที่ ${i + 1}`"><p class="err" x-show="fe[`bank_accounts.${i}.bank`]" x-text="fe[`bank_accounts.${i}.bank`]"></p></div>
          <div><label class="label">สาขา</label><input class="input" x-model="b.branch" :aria-label="`สาขา บัญชีที่ ${i + 1}`"></div>
          <div><label class="label">เลขที่บัญชี</label><input class="input" :class="fe[`bank_accounts.${i}.accountNo`] && 'invalid'" x-model="b.accountNo" :aria-label="`เลขที่บัญชี ${i + 1}`"><p class="err" x-show="fe[`bank_accounts.${i}.accountNo`]" x-text="fe[`bank_accounts.${i}.accountNo`]"></p></div>
          <div><label class="label">ชื่อบัญชี</label><input class="input" :class="fe[`bank_accounts.${i}.accountName`] && 'invalid'" x-model="b.accountName" :aria-label="`ชื่อบัญชี ${i + 1}`"><p class="err" x-show="fe[`bank_accounts.${i}.accountName`]" x-text="fe[`bank_accounts.${i}.accountName`]"></p></div>
          <div class="col-span-2 flex items-end justify-end md:col-span-1"><button type="button" class="btn btn-sm btn-danger" @click="s.bank_accounts.splice(i, 1)"><?= icon('trash', 'h-4 w-4') ?>ลบ</button></div>
        </div>
      </template>
    </div>
    <button type="button" class="btn btn-sm mt-3" x-show="s.bank_accounts.length < 5" @click="s.bank_accounts.push({ bank: '', branch: '', accountNo: '', accountName: s.company_name })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มบัญชี</button>
  </section>

  <div x-show="tab === 'docs'" x-cloak class="space-y-4">
    <section class="card grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
      <h2 class="font-semibold sm:col-span-2">ภาษีมูลค่าเพิ่ม (ค่าเริ่มต้นของเอกสารใหม่)</h2>
      <div><label class="label" for="st-vm">รูปแบบภาษี</label><select id="st-vm" class="input" x-model="s.default_vat_mode"><?php foreach (VAT_MODE_LABEL as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="st-vr">อัตราภาษี (%)</label><input id="st-vr" class="input" :class="fe.default_vat_rate_bp && 'invalid'" inputmode="decimal" x-model="rate"><p class="err" x-show="fe.default_vat_rate_bp" x-text="fe.default_vat_rate_bp"></p></div>
    </section>
    <section class="card p-4"><h2 class="font-semibold">การตัดสต็อกเมื่อขาย</h2>
      <p class="mb-3 text-[12.5px] text-muted">ใบแจ้งหนี้ และใบกำกับภาษี/ใบเสร็จที่ออกโดยไม่มีใบแจ้งหนี้ จะตัดสต็อกสินค้าที่ติดตามสต็อก และวัตถุดิบตามสูตรของสินค้าให้อัตโนมัติ ยกเลิกเอกสารแล้วสต็อกคืนให้เอง</p>
      <div class="space-y-2 text-[14px]">
        <?php foreach (['block' => 'ตัดสต็อกอัตโนมัติ และไม่ให้ออกเอกสารถ้าสต็อกไม่พอ (แนะนำ)', 'allow_negative' => 'ตัดสต็อกอัตโนมัติ ถึงสต็อกไม่พอก็ออกเอกสารได้ (สต็อกติดลบได้)', 'off' => 'ไม่ตัดสต็อกอัตโนมัติ (บันทึกจ่ายออกเอง)'] as $k => $l): ?>
          <label class="flex items-start gap-2"><input type="radio" class="mt-1" name="sale_stock_mode" value="<?= $k ?>" x-model="s.sale_stock_mode"><?= $l ?></label>
        <?php endforeach; ?>
      </div></section>
    <section class="card">
      <div class="border-b border-line px-4 py-3"><h2 class="font-semibold">รูปแบบเลขที่เอกสาร</h2>
        <p class="text-[12.5px] text-muted">ตัวแปร: {PREFIX} ตัวนำหน้า · {YYYY}/{YY} ปี ค.ศ. · {BBBB}/{BB} ปี พ.ศ. · {MM} เดือน · {SEQ} ลำดับ (ต้องมี). ระบบตรวจไม่ให้เลขซ้ำ</p></div>
      <div class="divide-y divide-gray-100">
        <?php foreach (DOC_TYPES as $t): $m = "s.doc_formats.$t"; $fe = fn($k) => "fe['doc_formats.$t.$k']"; ?>
          <div class="grid grid-cols-2 gap-2 px-4 py-3 md:grid-cols-[150px_100px_1fr_90px_130px_170px]">
            <div class="col-span-2 font-medium md:col-span-1 md:pt-6"><?= DOC_META[$t]['label'] ?></div>
            <div><label class="label">ตัวนำหน้า</label><input class="input" :class="<?= $fe('prefix') ?> && 'invalid'" x-model="<?= $m ?>.prefix" @input="<?= $m ?>.prefix = $event.target.value.toUpperCase()" aria-label="ตัวนำหน้า <?= DOC_META[$t]['label'] ?>"><p class="err" x-show="<?= $fe('prefix') ?>" x-text="<?= $fe('prefix') ?>"></p></div>
            <div><label class="label">รูปแบบ</label><input class="input font-mono text-[13px]" :class="<?= $fe('pattern') ?> && 'invalid'" x-model="<?= $m ?>.pattern" aria-label="รูปแบบ <?= DOC_META[$t]['label'] ?>"><p class="err" x-show="<?= $fe('pattern') ?>" x-text="<?= $fe('pattern') ?>"></p></div>
            <div><label class="label">จำนวนหลัก</label><input type="number" min="1" max="8" class="input" x-model.number="<?= $m ?>.digits" aria-label="จำนวนหลัก <?= DOC_META[$t]['label'] ?>"></div>
            <div><label class="label">เริ่มนับใหม่</label><select class="input" x-model="<?= $m ?>.reset" aria-label="เริ่มนับใหม่ <?= DOC_META[$t]['label'] ?>"><option value="monthly">ทุกเดือน</option><option value="yearly">ทุกปี</option><option value="never">ไม่เริ่มใหม่</option></select></div>
            <div><span class="label">ตัวอย่าง</span><div class="rounded-md bg-gray-50 px-2.5 py-1.5 font-medium" x-text="preview(<?= $m ?>)"></div></div>
          </div>
        <?php endforeach; ?>
      </div></section>
    <section class="card grid grid-cols-1 gap-3 p-4 md:grid-cols-2"><h2 class="font-semibold md:col-span-2">หมายเหตุเริ่มต้นของแต่ละเอกสาร</h2>
      <?php foreach (DOC_TYPES as $t): ?><div><label class="label" for="nt-<?= $t ?>"><?= DOC_META[$t]['label'] ?></label><textarea id="nt-<?= $t ?>" class="input min-h-[72px]" x-model="s.default_notes.<?= $t ?>"></textarea></div><?php endforeach; ?>
    </section>
  </div>

  <div x-show="tab === 'account'" x-cloak class="space-y-4">
    <form class="card max-w-md space-y-3 p-4" x-data="{ v: { current: '', next: '', confirm: '' }, err: null, fe: {}, saving: false }"
      @submit.prevent="if (v.next !== v.confirm) { err = 'รหัสผ่านใหม่และยืนยันไม่ตรงกัน'; fe = { confirm: 'ไม่ตรงกัน' }; return; } submitForm($data, '/api/auth/password', { current: v.current, next: v.next }, { success: 'เปลี่ยนรหัสผ่านแล้ว', onOk: () => (v = { current: '', next: '', confirm: '' }) })">
      <h2 class="font-semibold">เปลี่ยนรหัสผ่าน</h2>
      <p class="text-[13px] text-muted">เข้าสู่ระบบในชื่อ <?= e($user['name']) ?> (<?= e($user['email']) ?>)</p>
      <div x-show="err" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
      <div><label class="label" for="pw-cur">รหัสผ่านปัจจุบัน</label><input id="pw-cur" type="password" class="input" autocomplete="current-password" x-model="v.current"><p class="err" x-show="fe.current" x-text="fe.current"></p></div>
      <div><label class="label" for="pw-new">รหัสผ่านใหม่</label><input id="pw-new" type="password" class="input" autocomplete="new-password" x-model="v.next"><p class="err" x-show="fe.next" x-text="fe.next"></p><p class="hint" x-show="!fe.next">อย่างน้อย 8 ตัวอักษร</p></div>
      <div><label class="label" for="pw-cf">ยืนยันรหัสผ่านใหม่</label><input id="pw-cf" type="password" class="input" autocomplete="new-password" x-model="v.confirm"><p class="err" x-show="fe.confirm" x-text="fe.confirm"></p></div>
      <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'กำลังบันทึก...' : 'เปลี่ยนรหัสผ่าน'"></button>
    </form>
    <?php if ($isAdmin): ?><?= render('partials/backup_panel') ?><?php endif; ?>
  </div>

  <?php if ($isAdmin): ?>
  <div x-show="tab !== 'account'" class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 px-3 py-2.5 backdrop-blur lg:left-60">
    <div class="mx-auto flex max-w-[1400px] justify-end"><button class="btn btn-primary" :disabled="saving" @click="save()"><?= icon('check', 'h-4 w-4') ?><span x-text="saving ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'"></span></button></div>
  </div>
  <?php endif; ?>
</div>
