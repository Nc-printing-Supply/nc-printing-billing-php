<?php /** @var string $title @var string $body @var bool $auto @var array $links [label => url] @var bool $landscape */ ?><!doctype html>
<html lang="th"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php if (!empty($landscape)): ?><style>@page { size: A4 landscape; margin: 10mm; } .reg td, .reg th { border: 1px solid #9ca3af; padding: 3px 6px; } .reg thead { display: table-header-group; }</style><?php endif; ?>
</head><body class="bg-gray-200 py-6 print:bg-white print:py-0">
<div class="no-print mx-auto mb-4 flex max-w-[<?= !empty($landscape) ? '297mm' : '210mm' ?>] flex-wrap items-center gap-2 px-3 text-[14px]">
  <b class="mr-auto"><?= e($title) ?></b>
  <?php foreach ($links ?? [] as $label => $href): ?><a class="rounded-md border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50" href="<?= e($href) ?>"><?= e($label) ?></a><?php endforeach; ?>
  <button class="rounded-md bg-brand-600 px-3 py-1.5 font-medium text-white hover:bg-brand-700" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button>
</div>
<p class="no-print mx-auto mb-3 max-w-[210mm] px-3 text-[12.5px] text-gray-600">ต้องการไฟล์ PDF: กด "พิมพ์ / บันทึกเป็น PDF" แล้วเลือกเครื่องพิมพ์ "บันทึกเป็น PDF" (Save as PDF) · ขนาด A4 · ไม่มีขอบกระดาษ</p>
<div class="shadow-lg print:shadow-none" style="width: <?= !empty($landscape) ? '297mm' : '210mm' ?>; margin: 0 auto"><?= $body ?></div>
<?php if (!empty($auto)): ?><script>document.fonts.ready.then(() => setTimeout(() => window.print(), 300));</script><?php endif; ?>
</body></html>
