<?php
/** Bảng điều khiển theo vai trò (dữ liệu từ services/role_dashboard_service.php). */
$d = $roleDashboard;
?>
<div class="page-head"><div><div class="eyebrow"><span></span><?= e($module['eyebrow']) ?></div><h1><?= e($module['title']) ?></h1><p><?= e($module['desc']) ?></p></div></div>
<?php if (!$d): ?>
<div class="notice notice-blue" role="alert"><div><strong>Không tải được dữ liệu bảng điều khiển.</strong> Hãy kiểm tra kết nối cơ sở dữ liệu và thử lại.</div></div>
<?php return; endif; ?>

<div class="metric-grid">
 <?php foreach ($d['metrics'] as [$value, $label, $hint, $color]): ?>
 <div class="metric-card <?= e($color) ?>"><div class="metric-value"><?= e((string)$value) ?></div><div class="metric-label"><?= e($label) ?></div><div class="metric-hint"><?= e($hint) ?></div></div>
 <?php endforeach; ?>
</div>

<div class="dash-panels role-dash-panels">
 <section class="panel">
  <div class="panel-heading"><div><h2><?= e($d['progress']['title']) ?></h2><p><?= e($d['progress']['desc']) ?></p></div></div>
  <div class="role-progress">
   <?php foreach ($d['progress']['rows'] as [$label, $sub, $done, $total]): $pc = $total > 0 ? min(100, $done / $total * 100) : 0; ?>
   <div class="role-progress-row">
    <div class="role-progress-text"><strong><?= e($label) ?></strong><small><?= e($sub) ?></small></div>
    <div class="role-progress-track" role="progressbar" aria-label="<?= e($label) ?>" aria-valuemin="0" aria-valuemax="<?= (int)$total ?>" aria-valuenow="<?= (int)$done ?>"><i style="width:<?= e(number_format($pc, 1, '.', '')) ?>%"></i></div>
    <div class="role-progress-value"><strong><?= e(number_format((int)$done, 0, ',', '.')) ?>/<?= e(number_format((int)$total, 0, ',', '.')) ?></strong><small><?= e(number_format($pc, 0)) ?>%</small></div>
   </div>
   <?php endforeach; ?>
   <?php if (!$d['progress']['rows']): ?><p class="muted">Chưa có dữ liệu cho năm <?= (int)$d['nam'] ?>.</p><?php endif; ?>
  </div>
 </section>

 <div class="role-dash-side">
  <section class="panel">
   <div class="panel-heading"><div><h2>Việc cần xử lý</h2><p>Số mục còn tồn đọng trong nghiệp vụ của bạn</p></div></div>
   <ul class="role-todo">
    <?php foreach ($d['todo'] as $t): [$label, $sub, $count, $path] = $t; $count = (int)$count; ?>
    <li><a href="<?= e(url($path)) ?>" class="<?= $count > 0 ? 'is-pending' : 'is-done' ?>">
     <span class="role-todo-count"><?= $count > 0 ? e(number_format($count, 0, ',', '.')) : '✓' ?></span>
     <span class="role-todo-text"><strong><?= e($label) ?></strong><small><?= $count > 0 ? e($sub) : 'Đã hoàn tất' ?></small></span>
     <span class="role-todo-arrow" aria-hidden="true">→</span>
    </a></li>
    <?php endforeach; ?>
    <?php if (!$d['todo']): ?><li class="muted">Không có việc tồn đọng.</li><?php endif; ?>
   </ul>
  </section>
  <section class="panel">
   <div class="panel-heading"><div><h2>Truy cập nhanh</h2><p>Chức năng dành cho tài khoản của bạn</p></div></div>
   <?php require __DIR__ . '/dashboard_quick_links.php'; ?>
  </section>
 </div>
</div>

<?php if (!empty($d['table'])): $tb = $d['table']; ?>
<section class="panel table-panel ui-mt">
 <div class="table-toolbar"><div class="table-title"><h2><?= e($tb['title']) ?></h2><p><?= e($tb['desc']) ?></p></div>
  <?php if (!empty($tb['link'])): ?><a class="text-link" href="<?= e(url($tb['link'][0])) ?>"><?= e($tb['link'][1]) ?></a><?php endif; ?></div>
 <div class="table-scroll"><table class="data-table">
  <thead><tr><?php foreach ($tb['head'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
   <?php foreach ($tb['rows'] as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
   <?php if (!$tb['rows']): ?><tr><td colspan="<?= count($tb['head']) ?>" class="muted ui-align-center"><?= e($tb['empty']) ?></td></tr><?php endif; ?>
  </tbody>
 </table></div>
</section>
<?php endif; ?>
