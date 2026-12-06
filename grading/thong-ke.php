<?php
declare(strict_types=1);
/** UC14 – Thống kê kết quả chấm thi (Actor: Hội đồng chấm thi). Chỉ đọc dữ liệu. */
require_once dirname(__DIR__) . '/includes/grading_ui.php';
$nguoiDung = require_role(['HD_CHAM_THI']);   // UC14 – Hội đồng chấm thi

$maKyThi = ui_input('kyThi');
$maMonThi = ui_input('monThi');
$daThongKe = isset($_GET['thongKe']);

$dsKyThi = $dsMonThi = []; $tk = null; $phanBo = []; $loi = null; $loiHeThong = null;
try {
    $dsKyThi = grading_ds_ky_thi();
    $dsMonThi = grading_ds_mon_thi();
    if ($daThongKe) $tk = thongKeKetQuaChamThi($maKyThi, $maMonThi);
} catch (GradingException $e) {
    $loi = $e->getMessage();
} catch (Throwable $e) {
    error_log('UC14: ' . $e->getMessage());
    $loiHeThong = TB_LOI_THONG_KE;
}
$thang = null; $tenMon = '';
foreach ($dsMonThi as $m) if ($m['maMonThi'] === $maMonThi) { $thang = $m['thangDiem']; $tenMon = $m['tenMonThi']; }
if ($tk) {
    try {
        $phanBo = phanBoDiemChamThi($maKyThi, $maMonThi, (float)($thang ?? 10));
    } catch (Throwable $e) {
        error_log('UC14 phan bo: ' . $e->getMessage());
    }
}
$tongBai = (int)($tk['tongBai'] ?? 0);
$daCham = (int)($tk['soBaiDaCham'] ?? 0);
$tienDo = $tongBai > 0 ? $daCham / $tongBai * 100 : 0.0;
$maxPhanBo = $phanBo ? max(array_column($phanBo, 'soBai')) : 0;

ui_page_start('grading', 'Thống kê kết quả chấm thi', 'Chấm thi · Thống kê', 'Chọn kỳ thi và môn thi để xem tổng số bài đã chấm, điểm trung bình, điểm cao nhất và thấp nhất.');
grading_tabs('grading', 'thong-ke.php');
if ($loiHeThong) ui_notice('error', $loiHeThong);
?>
<section class="panel">
  <div class="panel-heading"><div><h2>Phạm vi thống kê</h2><p>Có thể đổi kỳ thi hoặc môn thi rồi bấm Thống kê lại.</p></div></div>
  <form method="get" class="ui-search ui-search-two" novalidate>
    <input type="hidden" name="thongKe" value="1">
    <?php ui_select('kyThi', 'Kỳ thi', $dsKyThi, 'maKyThi', 'tenKyThi', $maKyThi, '-- Chọn kỳ thi --'); ?>
    <?php ui_select('monThi', 'Môn thi', $dsMonThi, 'maMonThi', 'tenMonThi', $maMonThi, '-- Chọn môn thi --'); ?>
    <div class="field ui-search-btn"><button class="btn btn-primary" type="submit">▥ Thống kê</button></div>
  </form>
</section>

<?php if ($loi) ui_notice($loi === TB_CHON_KY_MON ? 'warning' : 'info', $loi); ?>

<?php if ($tk): ?>
<h2 class="ui-section-title">Kết quả thống kê môn <?= e($tenMon) ?></h2>
<section class="panel grading-progress" aria-label="Tiến độ chấm">
  <div class="grading-progress-head">
    <strong>Tiến độ chấm</strong>
    <span><?= e(number_format($tienDo, 1, ',', '.')) ?>%</span>
  </div>
  <div class="grading-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $tongBai ?>" aria-valuenow="<?= $daCham ?>" aria-label="Số bài đã chấm">
    <div style="width: <?= e(number_format(min(100, $tienDo), 2, '.', '')) ?>%"></div>
  </div>
  <div class="grading-progress-foot">
    <span><?= e(number_format($daCham, 0, ',', '.')) ?> / <?= e(number_format($tongBai, 0, ',', '.')) ?> bài đã chấm</span>
    <span>Còn <?= e(number_format($tongBai - $daCham, 0, ',', '.')) ?> bài chưa chấm</span>
  </div>
</section>
<div class="metric-grid ui-metrics">
  <div class="metric-card sky"><div class="metric-value"><?= e(number_format($daCham, 0, ',', '.')) ?></div><div class="metric-label">Tổng số bài đã chấm</div><div class="metric-hint">trên <?= e(number_format($tongBai, 0, ',', '.')) ?> bài thi</div></div>
  <div class="metric-card purple"><div class="metric-value"><?= e(grading_fmt_diem($tk['diemTrungBinh'])) ?></div><div class="metric-label">Điểm trung bình</div><div class="metric-hint">thang điểm <?= e(grading_fmt_diem($thang)) ?></div></div>
  <div class="metric-card mint"><div class="metric-value"><?= e(grading_fmt_diem($tk['diemCaoNhat'])) ?></div><div class="metric-label">Điểm cao nhất</div></div>
  <div class="metric-card orange"><div class="metric-value"><?= e(grading_fmt_diem($tk['diemThapNhat'])) ?></div><div class="metric-label">Điểm thấp nhất</div></div>
</div>

<?php if ($phanBo): ?>
<section class="panel grading-dist">
  <div class="panel-heading"><div><h2>Phân bố điểm</h2><p>Số bài đã chấm trong từng khoảng điểm (thang điểm <?= e(grading_fmt_diem($thang)) ?>).</p></div></div>
  <table class="grading-dist-chart">
    <caption class="sr-only">Phân bố điểm môn <?= e($tenMon) ?></caption>
    <thead class="sr-only"><tr><th scope="col">Khoảng điểm</th><th scope="col">Số bài</th><th scope="col">Tỉ lệ</th></tr></thead>
    <tbody>
    <?php foreach ($phanBo as $kh): $rong = $maxPhanBo > 0 ? $kh['soBai'] / $maxPhanBo * 100 : 0; ?>
      <tr title="<?= e($kh['nhan'] . ': ' . number_format($kh['soBai'], 0, ',', '.') . ' bài (' . number_format($kh['tiLe'], 1, ',', '.') . '%)') ?>">
        <th scope="row"><?= e($kh['nhan']) ?></th>
        <td class="grading-dist-bar"><span style="width: <?= e(number_format($rong, 2, '.', '')) ?>%"></span></td>
        <td class="grading-dist-value"><strong><?= e(number_format($kh['soBai'], 0, ',', '.')) ?></strong> bài <small>(<?= e(number_format($kh['tiLe'], 1, ',', '.')) ?>%)</small></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php endif; ?>
<?php ui_page_end();
