<?php /** @var array $items @var ?int $txnId @var bool $captions (editable captions before saving) */ $txnId = $txnId ?? null; $captions = $captions ?? !$txnId; ?>
<div x-data="gallery(<?= js($items) ?>, { txnId: <?= $txnId ? (int)$txnId : 'null' ?> })" <?= $txnId ? '' : 'x-modelable="items" x-model="images"' ?>>
  <div class="flex flex-wrap gap-3">
    <template x-for="(it, i) in items" :key="it.image_id">
      <div class="w-[104px]">
        <div class="relative">
          <button type="button" class="h-[104px] w-[104px] cursor-zoom-in overflow-hidden rounded-md border border-line bg-gray-50" @click="view = i" :aria-label="`ดูรูปที่ ${i + 1}`"><img :src="imageUrl(it.image_id, true)" alt="" loading="lazy" class="h-full w-full object-cover"></button>
          <button type="button" class="absolute right-1 top-1 rounded-full bg-white/90 p-1 text-gray-600 shadow hover:text-red-600" :aria-label="`ลบรูปที่ ${i + 1}`" @click="remove(it)"><?= icon('x', 'h-3.5 w-3.5') ?></button>
        </div>
        <?php if ($captions): ?><input class="input mt-1 !px-1.5 !py-1 text-[12px]" placeholder="คำอธิบาย" maxlength="200" x-model="it.caption" :aria-label="`คำอธิบายรูปที่ ${i + 1}`">
        <?php else: ?><p class="mt-1 truncate text-[12px] text-muted" x-show="it.caption" x-text="it.caption"></p><?php endif; ?>
      </div>
    </template>
    <template x-for="n in busy"><div class="flex h-[104px] w-[104px] items-center justify-center rounded-md border border-dashed border-line text-[12px] text-muted">กำลังอัปโหลด...</div></template>
    <label x-show="items.length + busy < max" class="flex h-[104px] w-[104px] cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-gray-300 text-[12.5px] text-muted hover:border-brand-500 hover:text-brand-600">
      <?= icon('upload') ?>เพิ่มรูป<span class="text-[11px]" x-text="`${items.length}/${max}`"></span>
      <input type="file" class="hidden" multiple accept="image/jpeg,image/png,image/webp,image/heic,image/heif" @change="add">
    </label>
  </div>
  <div x-show="view !== null" x-cloak class="fixed inset-0 z-[55] flex items-center justify-center bg-black/70 p-4" @click.self="view = null" @keydown.escape.window="view = null">
    <div class="max-w-3xl rounded-xl bg-white p-3 text-center" role="dialog" aria-label="ดูรูป">
      <template x-if="view !== null && items[view]"><div>
        <img :src="imageUrl(items[view].image_id)" alt="" class="max-h-[70vh] w-auto rounded-md object-contain">
        <p class="mt-2 text-[13px]" x-text="items[view].caption || `รูปที่ ${view + 1} จาก ${items.length}`"></p>
        <div class="mt-2 flex justify-center gap-2"><button class="btn btn-sm" :disabled="view === 0" @click="view--">ก่อนหน้า</button><button class="btn btn-sm" @click="view = null">ปิด</button><button class="btn btn-sm" :disabled="view === items.length - 1" @click="view++">ถัดไป</button></div>
      </div></template>
    </div>
  </div>
</div>
