<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/services/admission_service.php';
$actor = require_module('admission');
$examId = ui_input('exam'); $error = ''; $plan = null; $schools = []; $exams = []; $history = []; $registrations = [];
$options = ['weights'=>['TOAN'=>1,'VAN'=>1,'NN'=>1], 'allocation'=>[], 'ties'=>[], 'bonuses'=>[]];

if (ui_input('download') === '1') {
    $listId = ui_input('list');
    $downloadExamId = ui_input('exam');
    if (!preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $listId) || $downloadExamId === '') {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Yêu cầu tải danh sách không hợp lệ.');
    }
    try {
        $listStmt = db()->prepare("SELECT ds.maDanhSach, ds.namTuyenSinh
            FROM XetTuyenLanChay r
            JOIN DanhSachKetQuaTuyenSinh ds ON ds.maDanhSach = r.maDanhSach
            WHERE r.maDanhSach = ? AND r.maKyThi = ? LIMIT 1");
        $listStmt->execute([$listId, $downloadExamId]);
        $list = $listStmt->fetch();
        if (!$list) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('Không tìm thấy danh sách xét tuyển.');
        }

        $rowsStmt = db()->prepare("SELECT ts.maThiSinh, ts.hoTen, ts.soBaoDanh, nv.thuTuNguyenVong,
                th.tenTruongTHPT, kq.diemXetTuyen
            FROM KetQuaTuyenSinh ds
            JOIN KetQuaXetTuyen kq ON kq.maKetQua = ds.maKetQuaXetTuyen
            JOIN ThiSinh ts ON ts.maThiSinh = kq.maThiSinh
            JOIN NguyenVong nv ON nv.maNguyenVong = kq.maNguyenVong
            LEFT JOIN TruongTHPT th ON th.maTruongTHPT = kq.maTruongTHPT
            WHERE ds.maDanhSach = ? AND kq.trangThaiXetTuyen = 'Trúng tuyển'
            ORDER BY th.tenTruongTHPT, ts.hoTen, ts.maThiSinh");
        $rowsStmt->execute([$listId]);
        $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

        $file = uc17_tao_excel_trung_tuyen($rows);
        try {
            $fileSize = filesize($file);
            if ($fileSize === false) throw new RuntimeException('Không thể đọc file Excel danh sách xét tuyển.');
            while (ob_get_level() > 0 && ob_end_clean()) {
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="danh-sach-trung-tuyen-lop-10-' . (int)$list['namTuyenSinh'] . '.xlsx"');
            header('Cache-Control: private, no-store');
            header('Content-Length: ' . $fileSize);
            readfile($file);
        } finally {
            if (is_file($file)) unlink($file);
        }
        exit;
    } catch (Throwable $e) {
        error_log('UC17 export: ' . $e->getMessage());
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Không thể tải danh sách xét tuyển lúc này. Vui lòng thử lại sau.');
    }
}

function uc17_bonus_upload_rows(array $file): string {
    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError === UPLOAD_ERR_NO_FILE) return '';
    $fileName = (string)($file['name'] ?? '');
    $tempName = (string)($file['tmp_name'] ?? '');
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if ($uploadError !== UPLOAD_ERR_OK || !in_array($extension, ['csv', 'tsv'], true)
        || (int)($file['size'] ?? 0) <= 0 || (int)($file['size'] ?? 0) > 2 * 1024 * 1024
        || !is_uploaded_file($tempName)) {
        throw new BusinessException('Vui lòng chọn file .csv hoặc .tsv hợp lệ, dung lượng tối đa 2 MB.');
    }
    $handle = fopen($tempName, 'rb');
    if ($handle === false) throw new BusinessException('Không thể đọc file điểm cộng đã tải lên.');
    try {
        $firstLine = '';
        while (($line = fgets($handle)) !== false) if (trim($line) !== '') { $firstLine = $line; break; }
        if ($firstLine === '') throw new BusinessException('File điểm cộng không có dữ liệu.');
        $delimiters = $extension === 'tsv' ? ["\t"] : [',', ';', "\t"];
        $delimiter = $delimiters[0];
        foreach ($delimiters as $candidate) if (substr_count($firstLine, $candidate) > substr_count($firstLine, $delimiter)) $delimiter = $candidate;
        rewind($handle);
        $rows = []; $firstDataRow = true; $rowNumber = 0;
        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNumber++;
            $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)($cells[0] ?? '')) ?? '';
            $cells = array_map(static fn($cell) => trim((string)$cell), $cells);
            if (!array_filter($cells, static fn($cell) => $cell !== '')) continue;
            if ($firstDataRow) {
                $header = strtolower(preg_replace('/[\s_-]+/u', '', $cells[0]) ?? '');
                if (in_array($header, ['mathisinh', 'mãthísinh', 'candidateid'], true)) { $firstDataRow = false; continue; }
                $firstDataRow = false;
            }
            if (count($cells) !== 3) throw new BusinessException('File điểm cộng: dòng ' . $rowNumber . ' phải có đúng 3 cột.');
            $rows[] = implode(', ', $cells);
            if (count($rows) > 10000) throw new BusinessException('File điểm cộng vượt quá 10.000 thí sinh.');
        }
        if (!$rows) throw new BusinessException('File điểm cộng không có dòng thí sinh nào.');
        return implode("\n", $rows);
    } finally { fclose($handle); }
}

try {
    $exams = db()->query('SELECT k.*,d.namTuyenSinh,d.tenDot FROM KyThi k JOIN DotTuyenSinh d ON d.maDot=k.maDot ORDER BY d.namTuyenSinh DESC,k.maKyThi')->fetchAll();
    if ($examId === '' && $exams) $examId = $exams[0]['maKyThi'];
    $stmt = db()->prepare("SELECT i.*,p.tenTruongTHPT FROM ThongTinTuyenSinh i JOIN TruongTHPT p ON p.maTruongTHPT=i.maTruongTHPT JOIN KyThi k ON k.maDot=i.maDot WHERE k.maKyThi=? ORDER BY i.maTruongTHPT,i.maThongTin");
    $stmt->execute([$examId]); $schools = $stmt->fetchAll();
    foreach ($schools as $school) $options['allocation'][$school['maTruongTHPT']] = [1=>(int)$school['chiTieuTuyenSinh'],2=>0,3=>0];
    $counts = db()->prepare('SELECT n.maTruongTHPT,n.thuTuNguyenVong,COUNT(*) AS total FROM NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh=n.maQuyDinh JOIN DotTuyenSinh d ON d.namTuyenSinh=q.namTuyenSinh JOIN KyThi k ON k.maDot=d.maDot WHERE k.maKyThi=? GROUP BY n.maTruongTHPT,n.thuTuNguyenVong');
    $counts->execute([$examId]);
    foreach ($counts->fetchAll() as $count) $registrations[$count['maTruongTHPT']][$count['thuTuNguyenVong']] = (int)$count['total'];
    $bonusText = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($csrfError = ui_csrf_error()) throw new BusinessException($csrfError);
        if (ui_input('action') === 'save') {
            $preview = $_SESSION['uc17_preview'] ?? null;
            if (!$preview || $preview['exam'] !== $examId || !hash_equals($preview['nonce'], ui_input('preview')) || time()-$preview['time'] > 1800) throw new BusinessException('Bản xem trước đã hết hạn; vui lòng tính lại.');
            // Restore only a server-created preview after nonce/owner-session/expiry checks.
            $plan = $preview['plan'] ?? null;
            $options = $preview['options'];
            $bonusText = implode("\n", array_map(static fn($id, $bonus) => $id . ', ' . ($bonus['priority'] ?? 0) . ', ' . ($bonus['encouragement'] ?? 0), array_keys($options['bonuses']), array_values($options['bonuses'])));
            if (ui_input('confirm') !== '1') throw new BusinessException('Vui lòng xác nhận đã kiểm tra danh sách dự kiến.');
            $id = uc17_save($actor, $examId, $preview['fingerprint'], $preview['options']);
            unset($_SESSION['uc17_preview']);
            flash_set('success', 'Xét tuyển thành công. Đã lưu danh sách ' . $id . '; chưa phê duyệt hoặc công bố.');
            ui_redirect('admission/', ['exam'=>$examId]);
        }
        if (ui_input('action') !== 'preview') throw new BusinessException('Thao tác không hợp lệ.');
        // Hủy bản xem trước cũ ngay cả khi lần tính mới bị lỗi.
        unset($_SESSION['uc17_preview']);
        $options = ['weights'=>is_array($_POST['weights'] ?? null) ? $_POST['weights'] : [],
            'allocation'=>is_array($_POST['allocation'] ?? null) ? $_POST['allocation'] : [],
            'ties'=>is_array($_POST['ties'] ?? null) ? $_POST['ties'] : [], 'bonuses'=>[],
            'closed'=>ui_input('closed') === '1','appealsEnded'=>ui_input('appealsEnded') === '1'];
        $bonusText = ui_input('bonuses');
        $uploadedBonusText = uc17_bonus_upload_rows($_FILES['bonus_file'] ?? []);
        if ($uploadedBonusText !== '') $bonusText = trim($bonusText . "\n" . $uploadedBonusText);
        foreach (preg_split('/\R/u', $bonusText) as $line) {
            if (trim($line) === '') continue;
            $cells = array_map('trim', preg_split('/[\t,]/', $line));
            if (count($cells) !== 3 || $cells[0] === '' || isset($options['bonuses'][$cells[0]])) throw new BusinessException('Mỗi dòng điểm cộng phải là: mã thí sinh, điểm ưu tiên, điểm khuyến khích; không lặp mã.');
            $options['bonuses'][$cells[0]] = ['priority'=>$cells[1], 'encouragement'=>$cells[2]];
        }
        $plan = uc17_preview($examId, $options);
        if (!$plan['unresolved']) $_SESSION['uc17_preview'] = ['exam'=>$examId,'options'=>$options,'plan'=>$plan,'fingerprint'=>$plan['fingerprint'],'nonce'=>bin2hex(random_bytes(16)),'time'=>time()];
    }
    $stmt = db()->prepare("SELECT r.*, ds.namTuyenSinh
        FROM XetTuyenLanChay r
        JOIN DanhSachKetQuaTuyenSinh ds ON ds.maDanhSach = r.maDanhSach
        WHERE r.maKyThi = ?
        ORDER BY r.thoiGian DESC, r.maLan DESC LIMIT 10");
    $stmt->execute([$examId]); $history = $stmt->fetchAll();
} catch (BusinessException $e) { $error = $e->getMessage(); }
catch (Throwable $e) { error_log('UC17: ' . $e->getMessage()); $error = 'Không thể tải hoặc lưu kết quả xét tuyển lúc này. Vui lòng thử lại sau.'; }
ui_page_start('admission','Xét tuyển NV1 – NV2 – NV3','HỘI ĐỒNG TUYỂN SINH','Phân bổ chỉ tiêu, xem trước và xác nhận lưu kết quả xét tuyển.');
ui_flashes();
if ($error !== '') ui_notice('error',$error);
?>
<section class="panel" style="padding:20px;margin-bottom:20px">
<form method="get" action="<?= e(url('admission/')) ?>" class="admission-exam-filter">
<label for="exam-select">Kỳ thi</label><select id="exam-select" name="exam" onchange="this.form.requestSubmit()" required><?php foreach ($exams as $exam): ?><option value="<?= e($exam['maKyThi']) ?>"<?= $examId === $exam['maKyThi'] ? ' selected' : '' ?>><?= e($exam['tenKyThi']) ?></option><?php endforeach; ?></select>
<noscript><button type="submit">Xem chỉ tiêu</button></noscript>
</form>
<form method="post" action="<?= e(url('admission/')) ?>" enctype="multipart/form-data">
<?= csrf_field() ?><input type="hidden" name="exam" value="<?= e($examId) ?>"><input type="hidden" name="action" value="preview">
<div class="table-scroll admission-allocation-scroll" role="region" aria-label="Bảng phân bổ chỉ tiêu, cuộn ngang để xem đầy đủ" tabindex="0"><table class="data-table admission-allocation-table"><colgroup><col class="school-column"><col class="total-column"><?php foreach ([1,2,3] as $nv): ?><col class="quota-column"><col class="tie-column"><?php endforeach; ?></colgroup><thead><tr><th>Trường</th><th>Tổng chỉ tiêu</th><?php foreach ([1,2,3] as $nv): ?><th>Chỉ tiêu NV<?= $nv ?></th><th>Bằng điểm NV<?= $nv ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($schools as $school): $id=$school['maTruongTHPT']; ?><tr><td><?= e($school['tenTruongTHPT']) ?><br><small>Đăng ký NV1/NV2/NV3: <?= (int)($registrations[$id][1] ?? 0) ?>/<?= (int)($registrations[$id][2] ?? 0) ?>/<?= (int)($registrations[$id][3] ?? 0) ?></small></td><td><?= (int)$school['chiTieuTuyenSinh'] ?></td><?php foreach ([1,2,3] as $nv): ?><td><input class="admission-allocation-input" aria-label="<?= e($id . ' chỉ tiêu NV' . $nv) ?>" type="number" min="0" step="1" name="allocation[<?= e($id) ?>][<?= $nv ?>]" value="<?= e((string)($options['allocation'][$id][$nv] ?? 0)) ?>" required></td><td><select class="admission-tie-select" aria-label="<?= e($id . ' bằng điểm NV' . $nv) ?>" name="ties[<?= e($id) ?>][<?= $nv ?>]"><?php foreach ([''=>'Chưa chọn','all'=>'A: Nhận tất cả bằng điểm','higher'=>'B: Nâng điểm chuẩn'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= ($options['ties'][$id][$nv] ?? '') === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<p>Phương án A có thể vượt chỉ tiêu; phương án B chỉ nhận nhóm điểm cao hơn, chấp nhận tuyển thiếu. Khi chưa chọn, danh sách chỉ là tạm tính và không thể lưu.</p>
<h2>Cấu hình xét tuyển</h2>
<p>Điểm xét tuyển = Toán × hệ số + Ngữ văn × hệ số + Ngoại ngữ × hệ số + điểm ưu tiên + điểm khuyến khích. Điểm sau phúc khảo được dùng nếu đã có kết quả. Nhập hệ số theo quy chế nhóm áp dụng.</p>
<p>Xét lần lượt NV1 → NV2 → NV3. Mỗi học sinh chỉ trúng tuyển một nguyện vọng. Chỉ tiêu từng NV độc lập, không tự chuyển chỉ tiêu thừa sang NV sau. Hiện hỗ trợ thi tuyển hệ thường; nguyện vọng chuyên cần quy định và chỉ tiêu riêng.</p>
<div class="field-row"><?php foreach (['TOAN'=>'Toán','VAN'=>'Ngữ văn','NN'=>'Ngoại ngữ'] as $id=>$label): ?><div class="field"><label for="weight-<?= e($id) ?>">Hệ số <?= e($label) ?></label><input id="weight-<?= e($id) ?>" type="number" min="0.01" max="10" step="0.01" name="weights[<?= e($id) ?>]" value="<?= e((string)($options['weights'][$id] ?? 1)) ?>" required></div><?php endforeach; ?></div>
<div class="field"><label for="bonuses">Điểm ưu tiên/khuyến khích đã được xác minh (tùy chọn)</label><textarea id="bonuses" name="bonuses" rows="4" placeholder="TS001, 1.5, 0.5"><?= e($bonusText ?? '') ?></textarea><p>Dán 3 cột từ bảng tính hoặc nhập mỗi dòng: mã thí sinh, điểm ưu tiên, điểm khuyến khích; chấp nhận dấu tab hoặc dấu phẩy. Không khai báo nghĩa là 0; số thập phân dùng dấu chấm. Các giá trị và người xác nhận được lưu vết khi xét tuyển.</p></div>
<div class="field"><label for="bonus-file">Hoặc tải file CSV/TSV (tối đa 2 MB)</label><input id="bonus-file" name="bonus_file" type="file" accept=".csv,.tsv,text/csv,text/tab-separated-values"><p>File gồm 3 cột: mã thí sinh, điểm ưu tiên, điểm khuyến khích; có thể có hàng tiêu đề.</p></div>
<p><label><input type="checkbox" name="closed" value="1"<?= !empty($options['closed']) ? ' checked' : '' ?> required> Tôi xác nhận dữ liệu điểm chính thức đã chốt.</label></p>
<p><label><input type="checkbox" name="appealsEnded" value="1"<?= !empty($options['appealsEnded']) ? ' checked' : '' ?> required> Tôi xác nhận giai đoạn phúc khảo đã kết thúc.</label></p>
<p>Hệ thống kiểm tra thời hạn phúc khảo 7 ngày từ ngày sau công bố điểm và yêu cầu phúc khảo còn chờ xử lý. Nếu dữ liệu đổi sau xem trước, cần tính lại trước khi lưu.</p>
<button class="btn btn-primary" type="submit"<?= !$schools ? ' disabled' : '' ?>>Chạy xét tuyển và xem trước</button>
</form></section>
<?php if ($plan):
    $schoolNames = array_column($schools, 'tenTruongTHPT', 'maTruongTHPT');
?>
<section class="panel" style="padding:20px;margin-bottom:20px"><h2>Danh sách dự kiến</h2>
<p><?= (int)$plan['accepted'] ?> thí sinh dự kiến trúng tuyển. Chưa ghi dữ liệu chính thức.</p>
<?php foreach ($plan['warnings'] as $warning):
    [$schoolCode, $message] = array_pad(explode(' NV', $warning, 2), 2, null);
    $label = $schoolNames[$schoolCode] ?? $schoolCode;
    ui_notice('warning', $message === null ? $warning : $label . ' NV' . $message);
endforeach; ?>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Trường</th><th>NV</th><th>Số trúng tuyển</th><th>Điểm chuẩn dự kiến</th></tr></thead><tbody><?php foreach ($plan['cutoffs'] as $school=>$priorities): foreach ($priorities as $nv=>$cutoff): ?><tr><td><?= e($schoolNames[$school] ?? $school) ?></td><td>NV<?= (int)$nv ?></td><td><?= (int)$cutoff['count'] ?></td><td><?= $cutoff['score'] === null ? '—' : e(number_format($cutoff['score'],2)) ?></td></tr><?php endforeach; endforeach; ?></tbody></table></div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Thí sinh</th><th>Họ tên</th><th>NV</th><th>Trường</th><th>Điểm xét tuyển</th><th>Kết quả</th><th>Lý do</th></tr></thead><tbody><?php foreach ($plan['rows'] as $row): ?><tr><td><?= e($row['maThiSinh']) ?></td><td class="admission-candidate-name"><?= e($row['hoTen']) ?></td><td>NV<?= (int)$row['thuTuNguyenVong'] ?></td><td><?= e($schoolNames[$row['maTruongTHPT']] ?? $row['maTruongTHPT']) ?></td><td><?= $row['diem'] === null ? '—' : e(number_format($row['diem'],2)) ?></td><td><?= e($row['trangThai']) ?></td><td><?= e($row['lyDo']) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php if (!$plan['unresolved']): ?><form method="post" action="<?= e(url('admission/')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="exam" value="<?= e($examId) ?>"><input type="hidden" name="preview" value="<?= e($_SESSION['uc17_preview']['nonce']) ?>"><p><label><input type="checkbox" name="confirm" value="1" required> Tôi đã kiểm tra danh sách dự kiến và xác nhận lưu kết quả.</label></p><button class="btn btn-primary" type="submit">Lưu kết quả xét tuyển chính thức</button></form><?php endif; ?>
</section><?php endif; ?>
<section class="panel" style="padding:20px"><h2>Lịch sử xét tuyển</h2><?php if (!$history): ?><p>Chưa có lần xét tuyển cho kỳ thi này.</p><?php else: ?><div class="table-scroll"><table class="data-table"><thead><tr><th>Thời gian</th><th>Người xác nhận</th><th>Danh sách</th><th>Trúng tuyển</th></tr></thead><tbody><?php foreach ($history as $run): ?><tr><td><?= e($run['thoiGian']) ?></td><td><?= e($run['nguoiThucHien']) ?></td><td><strong>Danh sách trúng tuyển lớp 10 năm <?= (int)$run['namTuyenSinh'] ?></strong><br><a class="btn btn-outline" href="<?= e(url('admission/', ['exam'=>$examId,'download'=>'1','list'=>$run['maDanhSach']])) ?>">Tải danh sách (.xlsx)</a></td><td><?= (int)$run['tongTrungTuyen'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><p>Sau khi danh sách được phê duyệt, vào mục Công bố kết quả tuyển sinh để công bố.</p></section>
<?php ui_page_end(); ?>
