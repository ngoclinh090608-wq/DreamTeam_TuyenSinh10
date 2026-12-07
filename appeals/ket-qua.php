<?php
declare(strict_types=1);
// UC16 Quản lý kết quả phúc khảo: Hội đồng phúc khảo chọn đơn đã tiếp nhận và nhập kết quả.
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/services/appeal_service.php';
$user = require_role(['HD_PHUC_KHAO']);
$ma = trim((string)ui_input('ma'));
$loc = ui_input('loc') === 'xong' ? 'xong' : 'cho';
$error = null; $requests = []; $chon = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = ui_csrf_error();
    if (!$error) {
        try {
            if (ui_input('action') !== 'complete') throw new BusinessException('Thao tác không hợp lệ với vai trò của bạn.');
            appeal_complete($user, ui_input('request'), ui_input('score'), ui_input('conclusion'), ui_input('evidence'), ui_input('minutes'));
            flash_set('success', 'Đã lưu kết quả, minh chứng, biên bản và cập nhật điểm phúc khảo cho đơn ' . ui_input('request') . '.');
            ui_redirect('appeals/ket-qua.php', ['ma' => ui_input('request')]);
        } catch (BusinessException $e) { $error = $e->getMessage(); }
        catch (Throwable $e) { error_log('appeal complete: ' . $e->getMessage()); $error = 'Không thể lưu phúc khảo. Chưa có thay đổi nào được lưu. Vui lòng thử lại.'; }
    }
    if (ui_input('request') !== '') $ma = ui_input('request');
}
try {
    $requests = appeal_requests($user, 1);
    if ($ma !== '') {
        foreach ($requests as $row) if ($row['maYeuCau'] === $ma) $chon = $row;
        if (!$chon) { $error ??= 'Không tìm thấy đơn phúc khảo ' . $ma . ' trong kỳ thi bạn được phân công.'; }
    }
} catch (BusinessException $e) { $error = $e->getMessage(); }
catch (Throwable $e) { error_log('appeal read: ' . $e->getMessage()); $error = 'Không thể tải dữ liệu phúc khảo. Vui lòng thử lại.'; }
$cho = array_values(array_filter($requests, fn($r) => $r['diemSauPhucKhao'] === null));
$xong = array_values(array_filter($requests, fn($r) => $r['diemSauPhucKhao'] !== null));
$diem = static fn($v): string => $v === null ? '—' : number_format((float)$v, 2);
ui_page_start('appeals-result', 'Nhập kết quả phúc khảo', 'Phúc khảo điểm thi', 'Chọn đơn đã tiếp nhận, chấm lại và lưu kết quả kèm minh chứng, biên bản.');
ui_flashes(); if ($error) ui_notice('error', $error);
?>
<?php if ($chon): $done = $chon['diemSauPhucKhao'] !== null; $formId = 'pk-' . $chon['maYeuCau']; ?>
<section class="panel ui-mt" data-appeal-request="<?= e($chon['maYeuCau']) ?>">
<div class="panel-heading"><div><h2>Đơn <?= e($chon['maYeuCau']) ?> · <?= e($chon['tenMonThi']) ?></h2>
<p><?= e(catalog_display_name($chon['tenKyThi'])) ?> · Thí sinh <?= e($chon['maThiSinh']) ?> · Tiếp nhận <?= e(date('d/m/Y H:i', strtotime((string)$chon['ngayYeuCau']))) ?></p></div>
<div class="ui-actions"><a class="btn btn-outline btn-sm" href="<?= e(url('appeals/don.php', ['ma' => $chon['maYeuCau']])) ?>">Tải đơn (Word)</a>
<a class="btn btn-outline btn-sm" href="<?= e(url('appeals/ket-qua.php', ['loc' => $done ? 'xong' : 'cho'])) ?>">← Danh sách</a></div></div>
<p>Lý do: <?= e($chon['lyDo'] ?? '') ?></p>
<p>Điểm đã công bố: <strong><?= e($diem($done ? $chon['diemTruocPhucKhao'] : $chon['diemHienTai'])) ?></strong></p>
<?php if ($done): ?>
<p>Điểm sau phúc khảo: <strong class="appeal-score-changed"><?= e($diem($chon['diemSauPhucKhao'])) ?></strong></p>
<p>Kết luận: <?= e($chon['ketLuan']) ?></p><p>Minh chứng: <?= e($chon['minhChung'] ?? '') ?></p><p>Biên bản: <?= e($chon['bienBan'] ?? '') ?></p>
<?php elseif ($chon['trangThai'] === 'Chờ xử lý'): ?>
<form method="post" class="ui-mt">
<?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="request" value="<?= e($chon['maYeuCau']) ?>">
<div class="field"><label for="<?= e($formId) ?>-score">Điểm sau phúc khảo (0 – <?= e($chon['thangDiem']) ?>, bước <?= e((string)GRADING_BUOC_DIEM) ?>)</label><input id="<?= e($formId) ?>-score" name="score" type="number" min="0" max="<?= e($chon['thangDiem']) ?>" step="<?= e((string)GRADING_BUOC_DIEM) ?>" required value="<?= e(ui_input('score')) ?>"></div>
<div class="field"><label for="<?= e($formId) ?>-conclusion">Kết luận</label><input id="<?= e($formId) ?>-conclusion" name="conclusion" maxlength="100" required value="<?= e(ui_input('conclusion')) ?>"></div>
<p class="muted">Biên bản và minh chứng chỉ bắt buộc khi điểm thay đổi.</p>
<div class="field"><label for="<?= e($formId) ?>-evidence">Thông tin minh chứng đã đối chiếu</label><textarea id="<?= e($formId) ?>-evidence" name="evidence" maxlength="255"><?= e(ui_input('evidence')) ?></textarea></div>
<div class="field"><label for="<?= e($formId) ?>-minutes">Nội dung biên bản</label><textarea id="<?= e($formId) ?>-minutes" name="minutes" maxlength="1000"><?= e(ui_input('minutes')) ?></textarea></div>
<button type="submit" class="btn btn-primary">Xác nhận lưu kết quả phúc khảo</button>
</form>
<?php endif; ?>
</section>
<?php else: ?>
<section class="panel ui-mt">
<div class="panel-heading"><div><h2>Đơn phúc khảo đã tiếp nhận</h2><p>Bấm "Nhập kết quả" ở đơn cần xử lý. Đơn mới được ghi nhận tại mục Tiếp nhận đơn phúc khảo.</p></div></div>
<nav class="ui-actions" aria-label="Lọc đơn">
<a class="btn <?= $loc === 'cho' ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="<?= e(url('appeals/ket-qua.php')) ?>">Chờ xử lý (<?= count($cho) ?>)</a>
<a class="btn <?= $loc === 'xong' ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="<?= e(url('appeals/ket-qua.php', ['loc' => 'xong'])) ?>">Đã có kết quả (<?= count($xong) ?>)</a>
</nav>
<?php $ds = $loc === 'xong' ? $xong : $cho; ?>
<div class="table-scroll ui-mt"><table class="data-table appeal-result-table">
<thead><tr><th>Mã đơn</th><th>Môn thi</th><th>Thí sinh</th><th>Ngày tiếp nhận</th><th>Điểm trước</th><th><?= $loc === 'xong' ? 'Điểm sau' : 'Lý do' ?></th><th></th></tr></thead>
<tbody>
<?php foreach ($ds as $row): ?>
<tr data-appeal-request="<?= e($row['maYeuCau']) ?>">
<td><strong><?= e($row['maYeuCau']) ?></strong></td>
<td><?= e($row['tenMonThi']) ?></td>
<td><?= e($row['maThiSinh']) ?></td>
<td><?= e(date('d/m/Y', strtotime((string)$row['ngayYeuCau']))) ?></td>
<td><?= e($diem($loc === 'xong' ? $row['diemTruocPhucKhao'] : $row['diemHienTai'])) ?></td>
<td><?= $loc === 'xong' ? '<strong>' . e($diem($row['diemSauPhucKhao'])) . '</strong>' : e($row['lyDo'] ?? '') ?></td>
<td><a class="btn <?= $loc === 'xong' ? 'btn-outline' : 'btn-primary' ?> btn-sm" href="<?= e(url('appeals/ket-qua.php', ['ma' => $row['maYeuCau']])) ?>"><?= $loc === 'xong' ? 'Xem' : 'Nhập kết quả' ?></a></td>
</tr>
<?php endforeach; ?>
<?php if (!$ds && !$error): ?><tr><td colspan="7" class="muted ui-align-center"><?= $loc === 'xong' ? 'Chưa có đơn nào có kết quả.' : 'Không còn đơn nào chờ xử lý.' ?></td></tr><?php endif; ?>
</tbody></table></div>
</section>
<?php endif; ?>
<?php ui_page_end(); ?>
