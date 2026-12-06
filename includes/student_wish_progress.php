<?php
$publishedByWish = [];
foreach ($studentDashboard['results'] as $publishedResult) $publishedByWish[$publishedResult['maNguyenVong']] = $publishedResult;
$scoresComplete = $studentDashboard['paperCount'] > 0 && count($studentDashboard['scores']) >= $studentDashboard['paperCount'];
// Trúng tuyển ở nguyện vọng nào thì các nguyện vọng sau không xét nữa (không phải trượt)
$acceptedOrder = null;
foreach ($studentDashboard['wishes'] as $w) {
    if ((($publishedByWish[$w['maNguyenVong']] ?? [])['trangThaiXetTuyen'] ?? '') === 'Trúng tuyển') {
        $acceptedOrder = min($acceptedOrder ?? PHP_INT_MAX, (int)$w['thuTuNguyenVong']);
    }
}
?>
<fieldset class="student-preference-group"><legend>Nguyện vọng | Thi tuyển</legend>
<?php foreach ($studentDashboard['wishes'] as $wish):
    $officialResult = $publishedByWish[$wish['maNguyenVong']] ?? null;
    $hasFinalResult = $officialResult && in_array($officialResult['trangThaiXetTuyen'], ['Trúng tuyển','Không trúng tuyển'], true);
    $isSkipped = $acceptedOrder !== null && (int)$wish['thuTuNguyenVong'] > $acceptedOrder;
    $isRejected = !$isSkipped && $hasFinalResult && $officialResult['trangThaiXetTuyen'] === 'Không trúng tuyển';
    $milestones = [
        ['Đã đăng ký', true, 'Nguyện vọng đã ghi nhận'],
        ['Duyệt hồ sơ', $profile['trangThaiDangKyDuThi'] === 'Đã duyệt', $profile['trangThaiDangKyDuThi']],
        ['Cấp số báo danh', (bool)$profile['soBaoDanh'], $profile['soBaoDanh'] ?: 'Chưa được cấp'],
        ['Công bố điểm', $scoresComplete, $scoresComplete ? 'Đã công bố' : 'Chờ công bố đầy đủ'],
        ['Công bố xét tuyển', (bool)$hasFinalResult, $hasFinalResult ? 'Đã công bố' : 'Chưa công bố'],
        ['Kết quả', (bool)$hasFinalResult, $isSkipped ? 'Không xét (đã trúng tuyển NV' . $acceptedOrder . ')' : ($hasFinalResult ? $officialResult['trangThaiXetTuyen'] : 'Chưa công bố')],
    ];
?>
<details class="student-preference"<?= (int)$wish['thuTuNguyenVong'] === 1 ? ' open' : '' ?>>
 <summary><strong>Nguyện vọng <?= (int)$wish['thuTuNguyenVong'] ?></strong><span><?= e(school_display_name($wish['tenTruongTHPT'])) ?><?= !empty($wish['lopChuyen']) && $wish['lopChuyen'] !== 'Thường' ? ' (' . e($wish['lopChuyen']) . ')' : '' ?></span></summary>
 <ol class="student-progress" aria-label="Trạng thái nguyện vọng <?= (int)$wish['thuTuNguyenVong'] ?>">
 <?php foreach ($milestones as $stepIndex => [$stepLabel, $complete, $stepStatus]): $stepClass = $stepIndex === 5 && $isSkipped ? 'is-skipped' : ($stepIndex === 5 && $isRejected ? 'is-rejected' : ($complete ? 'is-complete' : 'is-pending')); ?>
  <li class="<?= $stepClass ?>"><span class="student-progress-marker" aria-hidden="true"><?= $stepIndex === 5 && $isSkipped ? '–' : ($stepIndex === 5 && $isRejected ? '×' : ($complete ? '✓' : $stepIndex + 1)) ?></span><strong><?= e($stepLabel) ?></strong><small><?= e($stepStatus) ?></small></li>
 <?php endforeach; ?>
 </ol>
</details>
<?php endforeach; ?>
<?php if (!$studentDashboard['wishes']): ?><p>Bạn chưa có nguyện vọng đăng ký.</p><?php endif; ?>
</fieldset>
