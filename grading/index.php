<?php
declare(strict_types=1);
/** Trang chính module Chấm thi & điểm: dẫn tới UC12, UC13, UC14. */
require_once dirname(__DIR__) . '/includes/grading_ui.php';
$nguoiDung = require_role(['HD_CHAM_THI']);   // UC12–UC14 – Hội đồng chấm thi

ui_page_start('grading', 'Kết quả chấm thi', 'Chấm thi · Sửa điểm · Thống kê', 'Tra cứu lịch sử chỉnh sửa, cập nhật kết quả chấm và thống kê điểm theo kỳ thi, môn thi.');
$chucNang = [
    ['nhap-diem.php', '✎', 'Nhập điểm thi', 'Nhập điểm theo mã phách bằng file Excel của túi bài.'],
    ['lich-su.php', '↺', 'Lịch sử chỉnh sửa điểm', 'Tra cứu các lần sửa điểm theo mã phách.'],
    ['cap-nhat.php', '✓', 'Cập nhật kết quả chấm thi', 'Điều chỉnh điểm và ghi lý do cập nhật.'],
    ['thong-ke.php', '▥', 'Thống kê kết quả chấm thi', 'Xem tiến độ chấm và phân bố điểm theo môn.'],
];
?>
<div class="ui-link-grid">
  <?php foreach ($chucNang as [$file, $icon, $ten, $moTa]): ?>
  <a class="ui-link-card" href="<?= e(url('grading/' . $file)) ?>">
    <span class="quick-icon" aria-hidden="true"><?= e($icon) ?></span>
    <span class="ui-link-card-text"><strong><?= e($ten) ?></strong><small><?= e($moTa) ?></small></span>
    <span class="ui-link-card-arrow" aria-hidden="true">→</span>
  </a>
  <?php endforeach; ?>
</div>
<?php ui_page_end();
