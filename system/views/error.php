<!doctype html><html lang="th"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1"><title>เกิดข้อผิดพลาด</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>"></head>
<body><div class="flex min-h-screen items-center justify-center px-4"><div class="card max-w-md p-6 text-center">
<div class="mb-2 text-[40px] font-bold text-gray-300"><?= (int)$status ?></div>
<p class="font-semibold text-gray-700"><?= e($message) ?></p>
<a class="btn mt-4" href="<?= e(url('/app')) ?>">กลับหน้าหลัก</a></div></div></body></html>
