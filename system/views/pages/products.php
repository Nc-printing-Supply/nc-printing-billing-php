<?php /** @var array $rows @var array $all @var string $q */
$tracked = array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'unit' => $p['unit']], array_filter($all, fn($p) => $p['track_stock'])));
$thumb = fn($id, $alt) => $id ? '<img src="' . e(url('/media/' . $id, ['thumb' => 1])) . '" alt="' . e($alt) . '" loading="lazy" class="h-9 w-9 rounded-md border border-line object-cover">'
    : '<div class="flex h-9 w-9 items-center justify-center rounded-md border border-line bg-gray-50 text-gray-300" aria-hidden="true">' . icon('package', 'h-4 w-4') . '</div>';
?>
<div class="space-y-4" x-data="productForm(<?= js($tracked) ?>)">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-bold">สินค้า / บริการ</h1><p class="text-[13px] text-muted">ทั้งหมด <?= count($rows) ?> รายการ</p></div>
    <button class="btn btn-primary" @click="show()"><?= icon('plus', 'h-4 w-4') ?>เพิ่มสินค้า/บริการ</button>
  </div>
  <div class="card">
    <form class="border-b border-line p-3"><div class="relative max-w-md"><span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400"><?= icon('search', 'h-4 w-4') ?></span>
      <input name="q" value="<?= e($q) ?>" class="input !pl-8" placeholder="ค้นหาชื่อ รหัส หรือหมวดหมู่" aria-label="ค้นหาสินค้า"></div></form>
    <?php if (!$rows): ?><?= $q ? empty_state('ไม่พบสินค้าที่ค้นหา', '', '', 'search') : empty_state('ยังไม่มีสินค้า/บริการ', '', '', 'box') ?><?php else: ?>
      <div class="table-wrap"><table class="tbl"><thead><tr><th class="w-12">รูป</th><th class="hidden sm:table-cell">รหัส</th><th>ชื่อสินค้า/บริการ</th><th class="hidden md:table-cell">หมวดหมู่</th><th>หน่วย</th><th class="num">ราคา</th><th class="num hidden sm:table-cell">สต็อก</th><th>สถานะ</th><th class="w-1"></th></tr></thead><tbody>
        <?php foreach ($rows as $p): $js = e(json_encode($p, JSON_UNESCAPED_UNICODE)); ?>
          <tr class="<?= $p['active'] ? '' : 'text-gray-400' ?>"><td class="!py-1.5"><?= $thumb($p['image_id'], $p['name']) ?></td><td class="hidden whitespace-nowrap text-muted sm:table-cell"><?= e($p['code']) ?></td>
            <td class="min-w-[160px]"><span class="block text-[12px] text-muted sm:hidden"><?= e($p['code']) ?></span><button class="text-left font-medium text-brand-600 hover:underline" @click="show(<?= $js ?>)"><?= e($p['name']) ?></button>
              <?php if ($p['components']): ?><span class="ml-1.5"><?= badge('มีสูตรวัตถุดิบ', 'violet') ?></span><?php endif; ?><?php if ($p['description']): ?><div class="max-w-md truncate text-[12px] text-muted"><?= e($p['description']) ?></div><?php endif; ?></td>
            <td class="hidden md:table-cell"><?= e($p['category'] ?: '-') ?></td><td><?= e($p['unit']) ?></td><td class="num"><?= money($p['price']) ?></td>
            <td class="num hidden sm:table-cell"><?= $p['track_stock'] ? '<a class="text-brand-600 hover:underline" href="' . e(url('/app/stock/' . $p['id'])) . '">' . qty($p['balance_milli']) . '</a>' : '<span class="text-gray-400">-</span>' ?></td>
            <td><?= $p['active'] ? badge('ใช้งาน', 'green') : badge('ปิดใช้งาน') ?></td>
            <td class="whitespace-nowrap"><div class="flex justify-end gap-0.5"><button class="icon-btn" title="แก้ไข" aria-label="แก้ไข" @click="show(<?= $js ?>)"><?= icon('edit', 'h-4 w-4') ?></button>
              <button class="icon-btn hover:!bg-red-50 hover:!text-red-600" title="ลบ" aria-label="ลบ" @click="act('/api/products/<?= (int)$p['id'] ?>/delete', {}, 'ลบสินค้าแล้ว', { title: 'ลบสินค้า/บริการ', message: <?= e(json_encode('ต้องการลบ "' . $p['name'] . '" ใช่หรือไม่?', JSON_UNESCAPED_UNICODE)) ?>, confirmText: 'ลบ', danger: true })"><?= icon('trash', 'h-4 w-4') ?></button></div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @keydown.escape.window="open = false" @mousedown.self="open = false">
    <div role="dialog" aria-modal="true" :aria-label="id ? 'แก้ไขสินค้า/บริการ' : 'เพิ่มสินค้า/บริการ'" class="flex max-h-[92vh] w-full flex-col rounded-t-xl bg-white shadow-xl sm:max-w-xl sm:rounded-xl">
      <div class="flex items-center justify-between border-b border-line px-4 py-3"><h3 class="text-[15px] font-semibold" x-text="id ? 'แก้ไขสินค้า/บริการ' : 'เพิ่มสินค้า/บริการ'"></h3><button class="icon-btn" aria-label="ปิด" @click="open = false"><?= icon('x') ?></button></div>
      <form class="grid grid-cols-2 gap-3 overflow-y-auto px-4 py-4" @submit.prevent="save">
        <div x-show="err" class="col-span-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
        <div class="col-span-2"><span class="label">รูปสินค้า / วัตถุดิบ</span>
          <div class="flex items-center gap-3">
            <div class="flex h-20 w-20 items-center justify-center overflow-hidden rounded-md border border-line bg-gray-50"><img x-show="v.image_id" :src="v.image_id ? imageUrl(v.image_id, true) : ''" alt="รูปสินค้า" class="h-full w-full object-cover"><span x-show="!v.image_id" class="text-gray-300"><?= icon('package', 'h-8 w-8') ?></span></div>
            <div class="flex flex-col items-start gap-1.5">
              <label class="btn btn-sm cursor-pointer"><?= icon('upload', 'h-4 w-4') ?><span x-text="uploading ? 'กำลังอัปโหลด...' : (v.image_id ? 'เปลี่ยนรูป' : 'เลือกรูป / ถ่ายรูป')"></span><input type="file" class="hidden" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" @change="pickImage"></label>
              <button type="button" class="btn btn-sm btn-ghost" x-show="v.image_id && !uploading" @click="v.image_id = null"><?= icon('trash', 'h-4 w-4') ?>ลบรูป</button>
              <span class="text-[12px] text-muted">JPG, PNG, WEBP · ระบบย่อขนาดให้อัตโนมัติ</span>
            </div>
          </div></div>
        <div class="col-span-2"><label class="label" for="p-name">ชื่อสินค้า/บริการ <span class="text-red-500">*</span></label><input id="p-name" class="input" :class="fe.name && 'invalid'" x-model="v.name"><p class="err" x-show="fe.name" x-text="fe.name"></p></div>
        <div><label class="label" for="p-code">รหัส</label><input id="p-code" class="input" x-model="v.code"><p class="hint">เว้นว่างเพื่อสร้างอัตโนมัติ</p><p class="err" x-show="fe.code" x-text="fe.code"></p></div>
        <div><label class="label" for="p-cat">หมวดหมู่</label><input id="p-cat" class="input" list="cats" x-model="v.category" placeholder="งานพิมพ์ / สกรีนเสื้อ / สติกเกอร์ / ป้าย"><datalist id="cats"><option value="งานพิมพ์"><option value="สกรีนเสื้อผ้า"><option value="สติกเกอร์"><option value="ป้ายโฆษณา"><option value="ออกแบบ"><option value="วัตถุดิบ"></datalist></div>
        <div><label class="label" for="p-unit">หน่วย <span class="text-red-500">*</span></label><input id="p-unit" class="input" list="units" x-model="v.unit"><datalist id="units"><?php foreach (['ชิ้น', 'ตัว', 'แผ่น', 'ใบ', 'ชุด', 'ตร.ม.', 'ม้วน', 'กล่อง', 'เล่ม', 'งาน', 'ป้าย', 'กก.', 'เมตร'] as $u): ?><option value="<?= $u ?>"><?php endforeach; ?></datalist><p class="err" x-show="fe.unit" x-text="fe.unit"></p></div>
        <div><label class="label" for="p-price">ราคาต่อหน่วย (บาท)</label><input id="p-price" class="input text-right" :class="fe.price && 'invalid'" inputmode="decimal" x-model="v.price" placeholder="0.00"><p class="err" x-show="fe.price" x-text="fe.price"></p></div>
        <div class="col-span-2"><label class="label" for="p-desc">รายละเอียด (แสดงในเอกสาร)</label><textarea id="p-desc" class="input" x-model="v.description"></textarea></div>
        <div class="col-span-2 rounded-md border border-line bg-gray-50 p-3">
          <label class="flex items-center gap-2 text-[14px] font-medium"><input type="checkbox" x-model="v.track_stock">ติดตามสต็อก (วัตถุดิบหรือสินค้าที่นับจำนวนได้)</label>
          <p class="err" x-show="fe.track_stock" x-text="fe.track_stock"></p>
          <div class="mt-2 grid grid-cols-2 gap-3" x-show="v.track_stock">
            <div><label class="label" for="p-min" x-text="`จุดสั่งซื้อ (${v.unit || 'หน่วย'})`"></label><input id="p-min" class="input text-right" inputmode="decimal" x-model="v.min_stock" placeholder="0"><p class="hint">เตือนเมื่อคงเหลือถึงจำนวนนี้</p></div>
            <div><label class="label" for="p-cost">ต้นทุนต่อหน่วย (บาท)</label><input id="p-cost" class="input text-right" inputmode="decimal" x-model="v.cost" placeholder="0.00"><p class="hint">อัปเดตอัตโนมัติเมื่อรับของ</p></div>
          </div>
        </div>
        <div class="col-span-2 rounded-md border border-line p-3">
          <div class="mb-1 font-medium" x-text="`สูตรวัตถุดิบ (ใช้ต่อ 1 ${v.unit || 'หน่วย'} ที่ขาย)`"></div>
          <p class="mb-2 text-[12.5px] text-muted">เมื่อออกใบแจ้งหนี้/ใบกำกับภาษีที่มีรายการนี้ ระบบจะตัดสต็อกวัตถุดิบตามสูตรให้อัตโนมัติ เช่น สกรีนเสื้อ 1 ตัว ใช้เสื้อเปล่า 1 ตัว + หมึก 0.02 กก.</p>
          <p class="err mb-2" x-show="fe.components" x-text="fe.components"></p>
          <template x-for="(r, i) in recipe" :key="i">
            <div class="mb-2 flex gap-2">
              <select class="input" x-model="r.component_id" :aria-label="`วัตถุดิบที่ ${i + 1}`"><option value="">เลือกวัตถุดิบ (สินค้าที่ติดตามสต็อก)</option>
                <template x-for="x in all.filter((x) => x.id !== id)" :key="x.id"><option :value="String(x.id)" x-text="`${x.name} (${x.unit})`" :selected="String(x.id) === r.component_id"></option></template></select>
              <input class="input !w-28 text-right" inputmode="decimal" placeholder="ปริมาณ" x-model="r.qty" :aria-label="`ปริมาณวัตถุดิบที่ ${i + 1}`">
              <span class="w-12 shrink-0 self-center text-[13px] text-muted" x-text="unitOf(r.component_id)"></span>
              <button type="button" class="rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="ลบวัตถุดิบ" @click="recipe.splice(i, 1)"><?= icon('trash', 'h-4 w-4') ?></button>
            </div>
          </template>
          <button type="button" class="btn btn-sm" @click="recipe.push({ component_id: '', qty: '' })"><?= icon('plus', 'h-4 w-4') ?>เพิ่มวัตถุดิบ</button>
        </div>
        <label class="col-span-2 flex items-center gap-2 text-[14px]"><input type="checkbox" x-model="v.active">เปิดใช้งาน (แสดงในรายการให้เลือกตอนออกเอกสาร)</label>
        <button type="submit" class="hidden"></button>
      </form>
      <div class="flex justify-end gap-2 border-t border-line px-4 py-3"><button class="btn" @click="open = false">ยกเลิก</button><button class="btn btn-primary" :disabled="saving || uploading" @click="save" x-text="saving ? 'กำลังบันทึก...' : 'บันทึก'"></button></div>
    </div>
  </div>
</div>
