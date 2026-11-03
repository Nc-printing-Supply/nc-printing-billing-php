<?php $s = $settings; $brand = $s['brand_name'] ?: 'NC Printing Supply'; ?><!doctype html>
<html lang="th"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>"><meta name="base-path" content="<?= e(base_path()) ?>">
<title>เข้าสู่ระบบ | <?= e($brand) ?></title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>"></script><script defer src="<?= e(asset('js/alpine.min.js')) ?>"></script></head>
<body>
<div class="flex min-h-screen items-center justify-center bg-canvas px-4">
  <div class="w-full max-w-sm" x-data="{ email: '', password: '', err: null, saving: false, fe: {},
      async submit() { const r = await submitForm(this, '/api/auth/login', { email: this.email, password: this.password }); if (r) location.href = <?= e(json_encode(url($next ?: '/app'))) ?>; } }">
    <div class="mb-6 flex items-center justify-center gap-2.5">
      <?php if ($s['logo_data_url']): ?><img src="<?= e($s['logo_data_url']) ?>" alt="" class="h-11 w-11 rounded-lg object-contain"><?php else: ?><div class="flex h-11 w-11 items-center justify-center rounded-lg bg-brand-600 font-bold text-white">NC</div><?php endif; ?>
      <div class="leading-tight"><div class="text-xl font-bold"><?= e($brand) ?></div><div class="text-[11.5px] text-muted">ระบบออกเอกสาร &amp; บิล</div></div>
    </div>
    <form @submit.prevent="submit" class="card space-y-4 p-6 shadow-sm">
      <div><h1 class="text-lg font-semibold">เข้าสู่ระบบ</h1><p class="text-[13px] text-muted"><?= e($s['company_name'] ?: 'ระบบออกเอกสารและจัดการบิล') ?></p></div>
      <div x-show="err" x-cloak class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[13.5px] text-red-700" x-text="err"></div>
      <div><label class="label" for="email">อีเมล</label><input id="email" class="input" type="email" autocomplete="username" x-model="email" required autofocus></div>
      <div><label class="label" for="password">รหัสผ่าน</label><input id="password" class="input" type="password" autocomplete="current-password" x-model="password" required></div>
      <button class="btn btn-primary w-full" type="submit" :disabled="saving"><span x-text="saving ? 'กำลังเข้าสู่ระบบ...' : 'เข้าสู่ระบบ'"></span></button>
    </form>
  </div>
</div>
</body></html>
