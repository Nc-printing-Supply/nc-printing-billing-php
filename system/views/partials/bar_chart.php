<?php
/**
 * Grouped bar chart (server-rendered SVG + Alpine hover tooltip, table toggle).
 * @var array $rows [['label' => 'ม.ค.', 'full' => 'มกราคม', 'values' => [satang, satang]], ...]
 * @var array $series [['label' => 'ยอดขาย', 'color' => '#3b6ff5'], ...]
 */
$maxV = max(1, ...array_merge(...array_map(fn($r) => $r['values'], $rows)));
$pow = 10 ** floor(log10($maxV));
$max = $pow;
foreach ([1, 2, 2.5, 5, 10] as $m) if ($m * $pow >= $maxV) { $max = $m * $pow; break; }
[$W, $H, $L, $B, $T] = [720, 220, 52, 22, 8];
$bw = ($W - $L) / max(count($rows), 1);
$barW = max(2, min(14, $bw / (count($series) + 1)));
$y = fn($v) => $T + ($H - $T - $B) * (1 - $v / $max);
$every = (int)ceil(count($rows) / 12);
$short = function ($v) { $b = $v / 100; return $b >= 1e6 ? round($b / 1e6, 1) . ' ล.' : ($b >= 1e3 ? round($b / 1e3, 1) . ' พ.' : (string)round($b)); };
$tips = array_map(fn($r) => ['t' => $r['full'], 'v' => array_map('money', $r['values'])], $rows);
?>
<div x-data="{ hover: null, table: false, tips: <?= js($tips) ?> }">
  <div class="mb-2 flex items-center gap-4 text-[12.5px] text-gray-600">
    <?php foreach ($series as $s): ?><span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: <?= e($s['color']) ?>"></span><?= e($s['label']) ?></span><?php endforeach; ?>
    <button class="ml-auto text-brand-600 hover:underline print:hidden" @click="table = !table" x-text="table ? 'ดูเป็นกราฟ' : 'ดูเป็นตาราง'"></button>
  </div>
  <div x-show="table" x-cloak class="table-wrap"><table class="tbl"><thead><tr><th>ช่วง</th><?php foreach ($series as $s): ?><th class="num"><?= e($s['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><?= e($r['full']) ?></td><?php foreach ($r['values'] as $v): ?><td class="num"><?= money($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
  </tbody></table></div>
  <div x-show="!table" class="relative">
    <svg viewBox="0 0 <?= $W ?> <?= $H ?>" class="h-auto w-full" role="img" aria-label="กราฟ <?= e(implode(' และ ', array_column($series, 'label'))) ?>">
      <?php foreach ([0, .25, .5, .75, 1] as $f): $yy = $y($f * $max); ?>
        <line x1="<?= $L ?>" x2="<?= $W ?>" y1="<?= $yy ?>" y2="<?= $yy ?>" stroke="#eef0f3"/><text x="<?= $L - 6 ?>" y="<?= $yy + 4 ?>" text-anchor="end" font-size="10.5" fill="#9ca3af"><?= e($short($f * $max)) ?></text>
      <?php endforeach; ?>
      <?php foreach ($rows as $i => $r): $cx = $L + $bw * $i + $bw / 2; $n = count($r['values']); ?>
        <g @mouseenter="hover = <?= $i ?>" @mouseleave="hover = null">
          <rect x="<?= $L + $bw * $i ?>" y="<?= $T ?>" width="<?= $bw ?>" height="<?= $H - $T - $B ?>" :fill="hover === <?= $i ?> ? '#f3f5f9' : 'transparent'"/>
          <?php foreach ($r['values'] as $si => $v): $h = max(0, $H - $B - $y(max($v, 0))); if ($h <= 0) continue; $x = $cx - ($n * ($barW + 2)) / 2 + $si * ($barW + 2); ?>
            <rect x="<?= $x ?>" y="<?= $H - $B - $h ?>" width="<?= $barW ?>" height="<?= $h ?>" rx="<?= min(3, $barW / 2) ?>" fill="<?= e($series[$si]['color']) ?>"/>
          <?php endforeach; ?>
          <?php if ($i % $every === 0): ?><text x="<?= $cx ?>" y="<?= $H - 6 ?>" text-anchor="middle" font-size="10.5" fill="#6b7280"><?= e($r['label']) ?></text><?php endif; ?>
        </g>
      <?php endforeach; ?>
      <line x1="<?= $L ?>" x2="<?= $W ?>" y1="<?= $H - $B ?>" y2="<?= $H - $B ?>" stroke="#d1d5db"/>
    </svg>
    <template x-if="hover !== null">
      <div class="pointer-events-none absolute top-2 rounded-md border border-line bg-white px-3 py-2 text-[12.5px] shadow-md" :style="`left: ${Math.min(75, ((<?= $L ?> + <?= $bw ?> * hover + <?= $bw ?>) / <?= $W ?>) * 100)}%`">
        <div class="mb-1 font-semibold" x-text="tips[hover].t"></div>
        <?php foreach ($series as $si => $s): ?><div class="flex items-center gap-2"><span class="h-2 w-2 rounded-sm" style="background: <?= e($s['color']) ?>"></span><?= e($s['label']) ?><span class="ml-auto pl-3 tabular-nums" x-text="tips[hover].v[<?= $si ?>]"></span></div><?php endforeach; ?>
      </div>
    </template>
  </div>
</div>
