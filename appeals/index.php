<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/services/appeal_service.php';
$user = require_role(['HOC_SINH', 'HD_PHUC_KHAO']);
$isStudent = has_role($user, ['HOC_SINH']);
$pageNumber = max(1, min(100000, (int)ui_input('page')));
$error = null; $requests = $papers = $subjects = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = ui_csrf_error();
    if (!$error) {
        try {
            // Học sinh nộp đơn phúc khảo tại trường; trên hệ thống chỉ Hội đồng phúc khảo ghi nhận đơn.
            if (!$isStudent && ui_input('action') === 'receive') {
                $id = appeal_receive_at_school($user, ui_input('sbd'), ui_input('subject'), ui_input('reason'));
                flash_set('success', 'Đã tiếp nhận đơn phúc khảo ' . $id . '.');
            } elseif (!$isStudent && ui_input('action') === 'complete') {
                appeal_complete($user, ui_input('request'), ui_input('score'), ui_input('conclusion'), ui_input('evidence'), ui_input('minutes'));
                flash_set('success', 'Đã lưu kết quả, minh chứng, biên bản và cập nhật điểm phúc khảo.');
            } else throw new BusinessException('Thao tác không hợp lệ với vai trò của bạn.');
            ui_redirect('appeals/');
        } catch (BusinessException $e) { $error = $e->getMessage(); }
        catch (Throwable $e) { error_log('appeal write: ' . $e->getMessage()); $error = 'Không thể lưu phúc khảo. Chưa có thay đổi nào được lưu. Vui lòng thử lại.'; }
    }
}
try {
    $requests = appeal_requests($user, $pageNumber);
    if ($isStudent) $papers = appeal_student_papers($user);
    else $subjects = db()->query('SELECT maMonThi, tenMonThi FROM MonThi ORDER BY maMonThi')->fetchAll();
} catch (BusinessException $e) { $error = $e->getMessage(); }
catch (Throwable $e) { error_log('appeal read: ' . $e->getMessage()); $error = 'Không thể tải dữ liệu phúc khảo. Vui lòng thử lại.'; }
ui_page_start('appeals', $isStudent ? 'Kết quả phúc khảo' : 'Kết quả phúc khảo', 'Phúc khảo điểm thi', $isStudent ? 'Xem kết quả phúc khảo các bài thi của bạn. Đơn phúc khảo được nộp trực tiếp tại trường.' : 'Tiếp nhận đơn phúc khảo nộp tại trường và xử lý yêu cầu của kỳ thi được phân công.');
ui_flashes(); if ($error) ui_notice('error', $error);
?>
<?php if ($isStudent): ?>
<div class="ui-notice ui-notice-info appeal-guide" role="note">
  <span class="ui-notice-icon" aria-hidden="true">i</span>
  <div><strong>Nộp đơn phúc khảo tại trường.</strong> Học sinh nộp đơn trực tiếp tại trường THCS hoặc nơi đăng ký dự thi trong thời hạn bên dưới. Hội đồng phúc khảo ghi nhận đơn và cập nhật kết quả; bạn theo dõi kết quả tại trang này.</div>
</div>
<section class="panel ui-mt"><div class="panel-heading"><div><h2>Thời hạn nộp đơn phúc khảo</h2><p>Theo từng bài thi đã công bố điểm (giờ Việt Nam).</p></div></div>
<?php if (!$papers && !$error): ?><p class="muted">Chưa có bài thi được công bố điểm.</p><?php endif; ?>
<ul class="appeal-deadlines"><?php foreach ($papers as $paper): $window = appeal_window($paper['thoiDiemCongBo']); ?>
<li><strong><?= e($paper['tenMonThi']) ?></strong> · <?= e(catalog_display_name($paper['tenKyThi'])) ?> · Điểm <?= e(number_format((float)$paper['diemThi'], 2)) ?>
<span><?php if ($paper['maYeuCau']): ?>Đã nộp đơn phúc khảo<?php elseif ($window['start']): ?><?= e($window['start']->format('d/m/Y H:i')) ?> – <?= e($window['end']->modify('-1 second')->format('d/m/Y H:i')) ?><?= $window['open'] ? ' · đang tiếp nhận' : ' · ngoài thời hạn' ?><?php else: ?>Chưa có lịch tiếp nhận<?php endif; ?></span></li>
<?php endforeach; ?></ul></section>
<?php else: ?>
<section class="panel ui-mt"><div class="panel-heading"><div><h2>Tiếp nhận đơn phúc khảo</h2><p>Nhập đơn học sinh nộp tại trường. Hệ thống kiểm tra điểm đã công bố, thời hạn 7 ngày và đơn trùng.</p></div></div>
<form method="post" class="appeal-intake">
<?= csrf_field() ?><input type="hidden" name="action" value="receive">
<div class="field"><label for="appeal-sbd">Số báo danh</label><input id="appeal-sbd" name="sbd" maxlength="20" required value="<?= e(ui_input('sbd')) ?>" placeholder="VD: SBD600001"></div>
<div class="field"><label for="appeal-subject">Môn thi</label><select id="appeal-subject" name="subject" required>
<option value="">Chọn môn thi</option>
<?php foreach ($subjects as $m): ?><option value="<?= e($m['maMonThi']) ?>"<?= ui_input('subject') === $m['maMonThi'] ? ' selected' : '' ?>><?= e($m['tenMonThi']) ?></option><?php endforeach; ?>
</select></div>
<div class="field appeal-intake-reason"><label for="appeal-reason">Lý do (theo đơn)</label><textarea id="appeal-reason" name="reason" maxlength="500" required><?= e(ui_input('reason')) ?></textarea></div>
<button class="btn btn-primary" type="submit">Ghi nhận đơn phúc khảo</button>
</form></section>
<?php endif; ?>
<section class="panel ui-mt"><h2><?= $isStudent ? 'Kết quả phúc khảo của tôi' : 'Danh sách đơn phúc khảo đã tiếp nhận' ?></h2>
<?php if ($isStudent): ?>
<p class="muted">Đơn đã nộp tại trường sẽ xuất hiện ở đây sau khi Hội đồng phúc khảo ghi nhận.</p>
<div class="table-scroll"><table class="data-table appeal-result-table">
<thead><tr><th>Môn thi</th><th>Kỳ thi</th><th>Ngày nộp đơn</th><th>Trạng thái</th><th>Điểm trước</th><th>Điểm sau phúc khảo</th><th>Kết luận</th><th>Đơn</th></tr></thead>
<tbody>
<?php foreach ($requests as $row): $done = $row['diemSauPhucKhao'] !== null; $changed = $done && (float)$row['diemSauPhucKhao'] !== (float)$row['diemTruocPhucKhao']; ?>
<tr data-appeal-request="<?= e($row['maYeuCau']) ?>">
<td><strong><?= e($row['tenMonThi']) ?></strong><br><small class="muted">Mã đơn <?= e($row['maYeuCau']) ?></small></td>
<td><?= e(catalog_display_name($row['tenKyThi'])) ?></td>
<td><?= e(date('d/m/Y', strtotime((string)$row['ngayYeuCau']))) ?></td>
<td><span class="status <?= $done ? 'status-success' : 'status-pending' ?>"><?= e($done ? 'Đã có kết quả' : $row['trangThai']) ?></span></td>
<td><?= $done ? e(number_format((float)$row['diemTruocPhucKhao'], 2)) : e($row['diemHienTai'] === null ? '—' : number_format((float)$row['diemHienTai'], 2)) ?></td>
<td><?php if ($done): ?><strong class="<?= $changed ? 'appeal-score-changed' : '' ?>"><?= e(number_format((float)$row['diemSauPhucKhao'], 2)) ?></strong><?= $changed ? ' <small>(' . ((float)$row['diemSauPhucKhao'] > (float)$row['diemTruocPhucKhao'] ? '+' : '') . e(number_format((float)$row['diemSauPhucKhao'] - (float)$row['diemTruocPhucKhao'], 2)) . ')</small>' : '' ?><?php else: ?><span class="muted">Đang chấm phúc khảo</span><?php endif; ?></td>
<td><?= $done ? e($row['ketLuan']) : '—' ?></td>
<td><a class="btn btn-outline btn-sm" href="<?= e(url('appeals/don.php', ['ma' => $row['maYeuCau']])) ?>" title="Tải đơn phúc khảo dạng Word">Tải đơn</a></td>
</tr>
<?php endforeach; ?>
<?php if (!$requests && !$error): ?><tr><td colspan="8" class="muted ui-align-center">Bạn chưa có đơn phúc khảo nào được ghi nhận.</td></tr><?php endif; ?>
</tbody></table></div>
<?php else: ?>
<?php if ($requests || $pageNumber > 1): ?><p class="muted">Đơn của kỳ thi bạn được phân công · Trang <?= $pageNumber ?> (tối đa 200 đơn mỗi trang).</p><?php endif; ?>
<?php if (!$requests && !$error): ?><p class="muted">Chưa tiếp nhận đơn phúc khảo nào. Nhập đơn học sinh nộp tại trường ở ô "Tiếp nhận đơn phúc khảo" phía trên.</p><?php endif; ?>
<?php foreach ($requests as $row): ?>
<article class="ui-mt" data-appeal-request="<?= e($row['maYeuCau']) ?>">
<h3><?= e($row['maYeuCau']) ?> · <?= e($row['tenMonThi']) ?></h3>
<p><a class="btn btn-outline btn-sm" href="<?= e(url('appeals/don.php', ['ma' => $row['maYeuCau']])) ?>">Tải đơn phúc khảo (Word)</a></p>
<p><?= e(catalog_display_name($row['tenKyThi'])) ?><?= !$isStudent ? ' · ' . e($row['maThiSinh']) : '' ?> · <?= e($row['trangThai']) ?></p>
<p>Lý do: <?= e($row['lyDo'] ?? '') ?></p>
<p>Điểm hiện tại: <strong><?= $row['diemHienTai'] === null ? 'Chưa có điểm' : e(number_format((float)$row['diemHienTai'], 2)) ?></strong></p>
<?php if ($row['diemSauPhucKhao'] !== null): ?>
<p>Điểm trước phúc khảo: <strong><?= e(number_format((float)$row['diemTruocPhucKhao'], 2)) ?></strong> · Điểm sau phúc khảo: <strong><?= e(number_format((float)$row['diemSauPhucKhao'], 2)) ?></strong></p>
<p>Kết luận: <?= e($row['ketLuan']) ?></p><p>Minh chứng: <?= e($row['minhChung'] ?? '') ?></p><p>Biên bản: <?= e($row['bienBan'] ?? '') ?></p>
<?php elseif (!$isStudent && $row['trangThai'] === 'Chờ xử lý'): $formId = 'pk-' . $row['maYeuCau']; ?>
<details><summary>Nhập kết quả phúc khảo</summary><form method="post">
<?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="request" value="<?= e($row['maYeuCau']) ?>">
<div class="field"><label for="<?= e($formId) ?>-score">Điểm sau phúc khảo (0 – <?= e($row['thangDiem']) ?>, bước <?= e((string)GRADING_BUOC_DIEM) ?>)</label><input id="<?= e($formId) ?>-score" name="score" type="number" min="0" max="<?= e($row['thangDiem']) ?>" step="<?= e((string)GRADING_BUOC_DIEM) ?>" required></div>
<div class="field"><label for="<?= e($formId) ?>-conclusion">Kết luận</label><input id="<?= e($formId) ?>-conclusion" name="conclusion" maxlength="100" required></div>
<p>Biên bản và minh chứng chỉ bắt buộc khi điểm thay đổi.</p>
<div class="field"><label for="<?= e($formId) ?>-evidence">Thông tin minh chứng đã đối chiếu</label><textarea id="<?= e($formId) ?>-evidence" name="evidence" maxlength="255"></textarea></div>
<div class="field"><label for="<?= e($formId) ?>-minutes">Nội dung biên bản</label><textarea id="<?= e($formId) ?>-minutes" name="minutes" maxlength="1000"></textarea></div>
<button type="submit" class="btn btn-primary">Xác nhận lưu kết quả phúc khảo</button>
</form></details>
<?php endif; ?></article>
<?php endforeach; ?>
<?php endif; ?>
<nav class="ui-actions ui-mt" aria-label="Phân trang yêu cầu phúc khảo">
<?php if ($pageNumber > 1): ?><a class="btn btn-outline" href="<?= e(url('appeals/', ['page' => $pageNumber - 1])) ?>">Trang trước</a><?php endif; ?>
<?php if (count($requests) === 200 && $pageNumber < 100000): ?><a class="btn btn-outline" href="<?= e(url('appeals/', ['page' => $pageNumber + 1])) ?>">Trang sau</a><?php endif; ?>
</nav></section>
<?php ui_page_end(); ?>
