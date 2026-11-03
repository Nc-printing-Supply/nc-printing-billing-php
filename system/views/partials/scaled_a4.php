<?php /** @var string $html */ ?>
<div x-data="scaleA4()" class="w-full" :style="h ? `height: ${h}px` : ''">
  <div x-ref="page" class="origin-top-left shadow-md" style="width: 794px" :style="`transform: scale(${scale}); margin-left: ${scale === 1 ? 'auto' : 0}; margin-right: auto`"><?= $html ?></div>
</div>
