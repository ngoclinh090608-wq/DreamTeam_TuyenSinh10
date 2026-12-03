<?php
/** Sử dụng chung một layout; mỗi thành viên thay nội dung module của mình ở giai đoạn code. */
$kind = $module['kind'] ?? 'table';
$live = $live ?? false; $liveStats = $liveStats ?? null;
$dashMetrics = $liveStats
  ? [[sprintf('%02d',$liveStats['thiSinh']),'Hồ sơ thí sinh','Đợt '.$liveStats['nam'],'sky'],[sprintf('%02d',$liveStats['truong']),'Trường THPT tham gia','Danh sách trường THPT','purple'],[sprintf('%02d',$liveStats['nvToiDa']),'Nguyện vọng tối đa','NV1 · NV2 · NV3','mint'],[sprintf('%02d',$liveStats['nguyenVong']),'Nguyện vọng đã lập','Tổng số nguyện vọng','orange']]
  : [];
?>
<div class="page-head"><div><div class="eyebrow"><span></span><?= e($module['eyebrow']) ?></div><h1><?= e($module['title']) ?></h1><p><?= e($module['desc']) ?></p></div></div>
<?php if(!$live): ?>
<div class="notice notice-blue" role="alert"><div><strong>Không tải được dữ liệu từ cơ sở dữ liệu.</strong> Hãy kiểm tra kết nối và tên database trong cấu hình cục bộ. Vui lòng thử lại sau hoặc liên hệ quản trị hệ thống.</div></div>
<?php return; endif; ?>

<?php
$directoryMetrics = [];
if ($key === 'schools') {
    $secondarySchools = array_filter($module['rows'], fn(array $row): bool => $row[4] === 'THCS');
    $directoryMetrics = [
        [count($secondarySchools), 'THCS có hồ sơ thí sinh'],
        [count($module['rows']) - count($secondarySchools), 'Trường THPT'],
        [array_sum(array_column($secondarySchools, 3)), 'Hồ sơ thí sinh từ THCS'],
    ];
} elseif ($key === 'staff') {
    $directoryMetrics = [
        [count($module['rows']), 'Cán bộ có tài khoản'],
    ];
}
?>
<?php if ($directoryMetrics): ?>
<div class="metric-grid" aria-label="Tổng quan danh sách">
    <?php foreach ($directoryMetrics as [$count, $label]): ?>
    <div class="metric-card">
        <div class="metric-value"><?= e(number_format($count, 0, ',', '.')) ?></div>
        <div class="metric-label"><?= e($label) ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if($liveStats && $kind === 'dashboard') require __DIR__ . '/school_distribution.php'; ?>
<?php if($kind === 'dashboard'): ?>
<?php if ($dashMetrics): ?>
<div class="metric-grid">
 <?php foreach($dashMetrics as [$value,$label,$hint,$color]): ?>
 <div class="metric-card <?= e($color) ?>"><div class="metric-icon">✳</div><div class="metric-value"><?= e(is_string($value) ? catalog_display_name($value) : $value) ?></div><div class="metric-label"><?= e($label) ?></div><div class="metric-hint"><?= e($hint) ?></div></div>
 <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if($liveStats): ?><div class="dash-panels"><div class="panel"><div class="panel-heading"><div><h2>Nguyện vọng 1 so với chỉ tiêu</h2><p>Số thí sinh đăng ký NV1 / chỉ tiêu từng trường THPT</p></div></div>
 <div class="bars"><?php foreach($liveStats['theoTruong'] as [$tn,$nv1,$ct]): $pc = $ct ? min(100,(int)round($nv1/$ct*100)) : 0; ?><div><span><?= e($tn) ?></span><div><i style="width:<?= $pc ?>%"></i></div><strong><?= (int)$nv1 ?>/<?= (int)$ct ?></strong></div><?php endforeach; ?></div>
 </div><?php else: ?><div class="dash-panels"><?php endif; ?><div class="panel"><div class="panel-heading"><div><h2>Truy cập nhanh</h2><p>Chức năng dành cho tài khoản của bạn</p></div></div>
 <?php require __DIR__ . '/dashboard_quick_links.php'; ?>
 </div></div>
<?php else: ?>
<div class="panel table-panel"><div class="table-toolbar"><div class="table-title"><h2><?= e($module['title']) ?></h2><p><?= $live ? 'Dữ liệu từ cơ sở dữ liệu' : 'Chưa kết nối cơ sở dữ liệu' ?></p></div><div class="toolbar-right"><label class="search-input"><span>⌕</span><input type="search" placeholder="Tìm theo từ khóa..." aria-label="Tìm trong bảng" data-table-search></label></div></div><div class="table-scroll"><table class="data-table"><thead><tr><th>STT</th><?php foreach($module['columns'] as $column): ?><th><?= e($column) ?></th><?php endforeach; ?></tr></thead><tbody><?php if(!$module['rows']): ?><tr><td colspan="<?= count($module['columns'])+1 ?>" class="muted" style="text-align:center;padding:28px"><?= 'Chưa có dữ liệu.' ?></td></tr><?php endif; ?><?php foreach($module['rows'] as $i=>$row): ?><tr data-search-row><td class="muted"><?= $i+1 ?></td><?php foreach($row as $j=>$value): if ($key === 'schools' && $j === 0) continue; ?><td><?php if($j===0): ?><span class="code-tag"><?= e(is_string($value) ? catalog_display_name($value) : $value) ?></span><?php elseif($j===count($row)-1): ?><span class="status <?= (str_contains(ui_lower((string)$value),'đã')||str_contains(ui_lower((string)$value),'sẵn')||str_contains(ui_lower((string)$value),'đủ')) ? 'status-success' : 'status-pending' ?>"><?= e(is_string($value) ? catalog_display_name($value) : $value) ?></span><?php elseif($key === 'staff' && $j === 3): ?><?= e($value) ?><?php elseif($key === 'schools' && $j === 3): ?><?= e($value === null ? '—' : number_format((int)$value, 0, ',', '.')) ?><?php else: ?><?= e(is_string($value) ? catalog_display_name($value) : $value) ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><div class="table-bottom"><span>Hiển thị <strong><?= count($module['rows']) ?></strong> bản ghi<?= $live ? '' : '' ?></span><span class="muted"><?= $live ? 'Dữ liệu đọc từ CSDL' : 'Dữ liệu chưa liên kết CSDL' ?></span></div></div>
<?php endif; ?>
