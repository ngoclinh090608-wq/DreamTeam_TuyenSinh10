<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/services/candidate_number_service.php';
require_once dirname(__DIR__) . '/services/exam_service.php';

$user = require_role(['BAN_TUYEN_SINH']);

$error = null;
$details = [];
$rows = [];
$councils = [];
$totalEligible = 0;
$totalPending = 0;
$totalIssued = 0;

$council = ui_input('hoiDong');
$state = ui_input('trangThai') ?: 'pending';
$searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = max(1, (int) filter_var($_GET['page'] ?? '', FILTER_VALIDATE_INT));
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, [25, 50, 100], true)) {
    $perPage = 25;
}

$regWindow = ['is_open' => false, 'deadline' => '', 'message' => ''];
$directoryAvailable = false;
try {
    $regWindow = candidate_number_check_registration_window();
    $councils = db()->query('SELECT h.maHoiDongThi, h.tenHoiDongThi, k.tenKyThi FROM HoiDongThi h JOIN KyThi k ON k.maKyThi=h.maKyThi ORDER BY h.maKyThi, h.maHoiDongThi')->fetchAll();
    $directoryAvailable = true;
} catch (Throwable $e) {
    error_log('candidate number setup: ' . $e->getMessage());
    $error = 'Tạm thời không tải được dữ liệu số báo danh. Vui lòng thử lại sau.';
    http_response_code(503);
}
$registrationBlocked = $regWindow['is_open'];

// Xử lý các yêu cầu POST
if ($directoryAvailable && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($csrf = ui_csrf_error()) throw new BusinessException($csrf);
        if (ui_input('confirm') !== '1') throw new BusinessException('Vui lòng xác nhận thao tác.');
        $exam = candidate_number_exam_scope($council);

        $action = ui_input('action') ?: 'issue';
        if (!in_array($action, ['issue', 'issue_scope', 'revoke', 'revoke_scope', 'revoke_all'], true)) {
            throw new BusinessException('Thao tác không hợp lệ.');
        }

        // Ngoại lệ 2.1: Chặn cấp SBD khi thời gian đăng ký chưa chốt
        if (in_array($action, ['issue', 'issue_scope'], true) && $registrationBlocked) {
            throw new BusinessException('Chưa kết thúc thời gian chốt hồ sơ. Không thể thực hiện cấp SBD lúc này.');
        }

        if ($action === 'revoke_all') {
            if (ui_input('revokeConfirmed') !== '1') throw new BusinessException('Vui lòng xác nhận thu hồi toàn bộ số báo danh.');
            // Alternative Flow 7.1: Hủy/Thu hồi toàn bộ SBD (Reset)
            $count = candidate_revoke_all($user, $council, true);
            flash_set('success', 'Đã hủy và thu hồi toàn bộ số báo danh (' . $count . ' thí sinh). Toàn bộ thí sinh được đưa về trạng thái "Chưa có SBD".');
            ui_redirect('candidates/cap-so-bao-danh.php', ['hoiDong' => $council, 'trangThai' => 'pending']);
        }

        $candidatesPayload = $_POST['candidates_payload'] ?? null;
        if (is_string($candidatesPayload) && $candidatesPayload !== '') {
            $ids = json_decode($candidatesPayload, true);
            if (!is_array($ids)) throw new BusinessException('Danh sách thí sinh không hợp lệ.');
        } else {
            $ids = $_POST['candidates'] ?? [];
            if (!is_array($ids)) throw new BusinessException('Danh sách thí sinh không hợp lệ.');
        }

        if ($action === 'issue_scope') {
            // Basic Flow Bước 4, 5, 6: Cấp cho toàn bộ thí sinh trong phạm vi đang chờ cấp
            $pendingList = candidate_number_directory($council, 'pending');
            $ids = array_column($pendingList, 'maThiSinh');
            if (ui_input('expectedCount') !== (string) count($ids)
                || !hash_equals(hash('sha256', json_encode($ids)), ui_input('scopeFingerprint'))) {
                throw new BusinessException('Số hồ sơ đã thay đổi. Vui lòng kiểm tra và xác nhận lại.');
            }
            if (empty($pendingList)) {
                throw new BusinessException('Không có thí sinh nào đang chờ cấp số báo danh.');
            }
        } elseif ($action === 'revoke_scope') {
            $issuedList = candidate_number_directory($council, 'issued');
            if (empty($issuedList)) {
                throw new BusinessException('Không có thí sinh nào để thu hồi số báo danh.');
            }
            $ids = array_column($issuedList, 'maThiSinh');
        }

        if (empty($ids)) {
            throw new BusinessException('Vui lòng chọn ít nhất một thí sinh để thực hiện.');
        }

        if ($council !== '') {
            $allowed = array_fill_keys(array_column(candidate_number_directory($council, 'all'), 'maThiSinh'), true);
            foreach ($ids as $id) {
                if (!is_string($id) || !isset($allowed[$id])) {
                    throw new BusinessException('Thí sinh không thuộc phạm vi hội đồng đã chọn.');
                }
            }
        }

        if (in_array($action, ['revoke', 'revoke_scope'], true)) {
            $count = candidate_revoke_numbers($user, $ids, true);
            flash_set('success', 'Đã thu hồi số báo danh của ' . $count . ' thí sinh.');
            ui_redirect('candidates/cap-so-bao-danh.php', ['hoiDong' => $council, 'trangThai' => 'pending']);
        } else {
            // Basic Flow Bước 6 & 7: Cấp SBD
            $issued = candidate_issue_numbers($user, $ids, $exam);
            flash_set('success', 'Đã cấp số báo danh cho ' . count($issued) . ' thí sinh.');
            ui_redirect('candidates/cap-so-bao-danh.php', ['hoiDong' => $council, 'trangThai' => 'issued']);
        }
    } catch (BusinessException $e) {
        $error = $e->getMessage();
        $details = $e->details();
    } catch (Throwable $e) {
        error_log('SBD: ' . $e->getMessage());
        $error = 'Không thể xử lý số báo danh. Giao dịch lỗi không lưu thay đổi.';
    }
}

// 2. Tải danh sách thí sinh theo bộ lọc
try {
    $rows = candidate_number_directory($council, $state, $searchQuery);
} catch (Throwable $e) {
    error_log('SBD load rows: ' . $e->getMessage());
    $rows = [];
    $directoryAvailable = false;
    $error ??= 'Tạm thời không tải được danh sách số báo danh. Vui lòng thử lại sau.';
    if ($e instanceof PDOException) http_response_code(503);
}

// Alternative Flow 7.2: Xuất danh sách SBD (CSV)
if ($directoryAvailable && ui_input('export') === '1') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="danh-sach-so-bao-danh.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, ['STT', 'Mã thí sinh', 'Mã hồ sơ', 'Họ và tên', 'Ngày sinh', 'Số báo danh', 'Điểm thi', 'Phòng thi', 'Trường THCS', 'Trạng thái SBD']);
    $stt = 1;
    foreach ($rows as $row) {
        $sbdText = $row['soBaoDanh'] ?? '';
        $cells = [
            $stt++,
            $row['maThiSinh'],
            $row['maHoSo'],
            $row['hoTen'],
            $row['ngaySinh'] ?? '',
            $sbdText !== '' ? $sbdText : 'Chưa có SBD',
            $row['diemThi'] ?? '',
            $row['phongThi'] ?? 'Chưa phân phòng',
            $row['tenTruongTHCS'] ?? '',
            $sbdText !== '' ? 'Đã cấp SBD' : 'Chờ cấp SBD',
        ];
        fputcsv($out, array_map(static fn($c) => preg_match('/\A[=+@\-\t\r\n]/u', (string)$c) ? "'" . $c : $c, $cells));
    }
    fclose($out);
    exit;
}

// 2.1. Phân trang danh sách thí sinh hiển thị trên bảng (CSV ở trên vẫn xuất toàn bộ danh sách)
$totalRows = count($rows);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$pageRows = array_slice($rows, $offset, $perPage);

$pageUrl = static function (int $targetPage) use ($council, $state, $searchQuery, $perPage): string {
    $params = ['trangThai' => $state, 'page' => $targetPage];
    if ($council !== '') $params['hoiDong'] = $council;
    if ($searchQuery !== '') $params['q'] = $searchQuery;
    if ($perPage !== 25) $params['per_page'] = $perPage;
    return url('candidates/cap-so-bao-danh.php', $params);
};

$pageNumbers = [];
$pageWindow = array_unique(array_merge(
    [1, $totalPages],
    range(max(1, $page - 2), min($totalPages, $page + 2))
));
sort($pageWindow);
$prevNum = null;
foreach ($pageWindow as $num) {
    if ($prevNum !== null && $num - $prevNum > 1) {
        $pageNumbers[] = null;
    }
    $pageNumbers[] = $num;
    $prevNum = $num;
}

// 3. Tính toán số liệu tổng thể (Basic Flow Bước 2)
$pendingIds = [];
try {
    $allCandidatesInScope = candidate_number_directory($council, 'all');
    foreach ($allCandidatesInScope as $cand) {
        if (!empty($cand['soBaoDanh'])) $totalIssued++;
        if ((int) $cand['dieuKienDuThi'] === 1 && $cand['trangThaiDangKyDuThi'] === 'Đã duyệt') {
            $totalEligible++;
            if (empty($cand['soBaoDanh'])) {
                $pendingIds[] = $cand['maThiSinh'];
            }
        }
    }
    $totalPending = count($pendingIds);
} catch (Throwable $e) {
    error_log('SBD stats: ' . $e->getMessage());
}

// Kiểm tra Ngoại lệ 2.2: Toàn bộ thí sinh đã có SBD
$isAllIssued = ($totalPending === 0 && $totalEligible > 0);

ui_page_start('candidates', 'Cấp số báo danh cho thí sinh', 'Phân hệ Quản lý kỳ thi', 'Đánh số báo danh tự động theo quy tắc A–B–C sau khi chốt thời gian đăng ký và hoàn tất phân phòng thi.');
ui_flashes();
if ($error) ui_notice('error', $error, $details);
if (!$directoryAvailable) {
    ui_page_end();
    return;
}
?>

<div class="sbd-wrapper">
  <!-- ====================================================================
       BASIC FLOW - BƯỚC 2: Hiển thị thông tin quản lý cấp SBD & Chỉ số KPI
       ==================================================================== -->
  <header class="admission-header-card" style="margin-bottom:20px">
    <div class="header-top">
      <div>
        <span class="section-overline">BAN TUYỂN SINH SỞ GD&ĐT · PHÂN HỆ QUẢN LÝ KỲ THI</span>
        <h1 style="margin:4px 0 8px">Cấp số báo danh cho thí sinh</h1>
        <p class="header-desc">
          Tự động đánh số báo danh duy nhất theo thứ tự tiếng Việt A–B–C sau khi kết thúc thời gian đăng ký và hoàn tất phân phòng thi.
        </p>
      </div>
      <div>
        <?php if ($registrationBlocked): ?>
          <span class="sbd-badge-pending" style="font-size:13px;padding:6px 14px">⚠️ Đang mở đăng ký hồ sơ</span>
        <?php elseif ($isAllIssued): ?>
          <span class="sbd-badge-issued" style="font-size:13px;padding:6px 14px">✅ Hoàn tất cấp SBD (100%)</span>
        <?php else: ?>
          <span class="sbd-badge-pending" style="font-size:13px;padding:6px 14px">⏳ Đang chờ cấp SBD (còn <?= $totalPending ?>)</span>
        <?php endif; ?>
      </div>
    </div>

    <!-- 4 ô thống kê quản lý cấp SBD (Bước 2) -->
    <div class="admission-quick-stats">
      <div class="admission-stat-box">
        <span class="stat-label">Tổng thí sinh hợp lệ</span>
        <span class="stat-value"><?= number_format($totalEligible, 0, ',', '.') ?></span>
        <span class="stat-sub">Đã duyệt & đủ điều kiện</span>
      </div>
      <div class="admission-stat-box">
        <span class="stat-label">Chưa có số báo danh</span>
        <span class="stat-value" style="color:<?= $totalPending > 0 ? '#d32f2f' : '#2e7d32' ?>">
          <?= number_format($totalPending, 0, ',', '.') ?>
        </span>
        <span class="stat-sub">Hồ sơ đang chờ đánh số</span>
      </div>
      <div class="admission-stat-box">
        <span class="stat-label">Đã có số báo danh</span>
        <span class="stat-value" style="color:#2e7d32">
          <?= number_format($totalIssued, 0, ',', '.') ?>
        </span>
        <span class="stat-sub">Đã gán SBD duy nhất</span>
      </div>
      <div class="admission-stat-box">
        <span class="stat-label">Tiến độ cấp SBD</span>
        <span class="stat-value">
          <?= $totalEligible > 0 ? round((($totalEligible - $totalPending) / $totalEligible) * 100, 1) : 0 ?>%
        </span>
        <span class="stat-sub"><?= $isAllIssued ? 'Đã hoàn tất toàn bộ' : 'Sẵn sàng xử lý' ?></span>
      </div>
    </div>
  </header>

  <!-- ====================================================================
       BASIC FLOW - BƯỚC 2: Các tiêu chí đánh số báo danh (A-B-C, quy cách SBD)
       ==================================================================== -->
  <section class="sbd-rules-card" aria-labelledby="sbd-criteria-title">
    <h3 id="sbd-criteria-title">
      <span aria-hidden="true">📋</span> Tiêu chí và quy tắc đánh số báo danh (Quy chế tuyển sinh lớp 10)
    </h3>
    <div class="sbd-rules-grid">
      <div class="sbd-rule-item">
        <strong><span>🔤</span> Thứ tự sắp xếp A–B–C</strong>
        <p>Danh sách thí sinh được sắp xếp theo bảng chữ cái tiếng Việt của <strong>Tên → Họ và tên đệm → Ngày sinh</strong>.</p>
      </div>
      <div class="sbd-rule-item">
        <strong><span>🔢</span> Định dạng SBD quy chuẩn</strong>
        <p>Số báo danh gồm tiền tố <strong>SBD</strong> kết hợp 8 chữ số nối tiếp (ví dụ: <code>SBD600001</code>, <code>SBD600002</code>...).</p>
      </div>
      <div class="sbd-rule-item">
        <strong><span>🔒</span> Tính duy nhất & Nối tiếp</strong>
        <p>Mỗi thí sinh có đúng 1 SBD duy nhất. Cấp bổ sung (Luồng 3.1) sẽ sinh số nối tiếp, tuyệt đối không đổi SBD đã cấp.</p>
      </div>
      <div class="sbd-rule-item">
        <strong><span>🔗</span> Liên kết điểm thi & phòng thi</strong>
        <p>SBD gắn liền với thông tin Điểm thi và Phòng thi hợp lệ để hỗ trợ tra cứu điện tử và in Giấy báo dự thi.</p>
      </div>
    </div>
  </section>

  <!-- ====================================================================
       EXCEPTION FLOW 2.1: Chưa kết thúc thời gian đăng ký (Ngoại lệ ở Bước 2)
       1. Hệ thống kiểm tra và phát hiện thời gian đăng ký vẫn đang mở.
       2. Hiển thị cảnh báo “Chưa kết thúc thời gian chốt hồ sơ. Không thể thực hiện cấp SBD lúc này.”
       3. Không cho phép Ban tuyển sinh thực hiện cấp SBD.
       ==================================================================== -->
  <?php if ($registrationBlocked): ?>
    <section class="sbd-alert sbd-alert-warning" role="alert">
      <div class="alert-icon" aria-hidden="true">⚠️</div>
      <div>
        <h3>Chưa kết thúc thời gian chốt hồ sơ. Không thể thực hiện cấp SBD lúc này.</h3>
        <p>
          Hệ thống phát hiện thời gian đăng ký nguyện vọng của thí sinh vẫn đang mở (thời hạn chốt dự kiến: <strong><?= e($regWindow['deadline']) ?></strong>).
        </p>
        <p style="margin:0;font-size:13.5px;color:var(--muted)">
          Hệ thống chỉ cho phép cấp số báo danh sau khi đã khóa sổ đăng ký, chốt dữ liệu và hoàn tất xếp phòng thi. Nút thực hiện cấp số báo danh tạm thời bị khóa.
        </p>
      </div>
    </section>
  <?php endif; ?>

  <!-- ====================================================================
       EXCEPTION FLOW 2.2: Toàn bộ thí sinh đã có Số báo danh
       1. Hệ thống nhận diện toàn bộ thí sinh hợp lệ đã được cấp SBD.
       2. Hệ thống thông báo trạng thái “Hoàn tất”.
       3. Không cho phép thực hiện lại chức năng cấp SBD hàng loạt.
       ==================================================================== -->
  <?php if ($isAllIssued && !$registrationBlocked): ?>
    <section class="sbd-alert sbd-alert-success" role="status">
      <div class="alert-icon" aria-hidden="true">✅</div>
      <div>
        <h3>Trạng thái Hoàn tất: Toàn bộ <?= $totalEligible ?> thí sinh hợp lệ đã được cấp Số báo danh</h3>
        <p>
          Tất cả thí sinh đủ điều kiện dự thi trong phạm vi quản lý đã có số báo danh duy nhất theo đúng quy tắc A–B–C. Hệ thống không cho phép thực hiện lại cấp SBD hàng loạt để tránh trùng lặp hoặc xáo trộn dữ liệu đã công bố.
        </p>
        <div class="alert-actions">
          <a class="btn btn-primary btn-sm" href="<?= e(url('candidates/cap-so-bao-danh.php', ['hoiDong' => $council, 'trangThai' => 'issued', 'export' => '1'])) ?>">
            <span aria-hidden="true">📥</span> Xuất danh sách SBD (CSV)
          </a>
          <button type="button" class="btn btn-outline btn-sm" data-student-dialog-open="modal-revoke-all">
            <span aria-hidden="true">↺</span> Thu hồi toàn bộ số báo danh
          </button>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <!-- ====================================================================
       BASIC FLOW - BƯỚC 3 & ALTERNATIVE FLOW 3.1:
       Chọn thực hiện cấp SBD và lựa chọn phạm vi (Toàn thành phố / Hội đồng thi)
       Tiêu chí: Chỉ cấp cho thí sinh chưa có SBD (Alternative 3.1)
       ==================================================================== -->
  <section class="sbd-filter-bar">
    <form method="get" action="<?= e(url('candidates/cap-so-bao-danh.php')) ?>" class="sbd-filter-form">
      <!-- Chọn phạm vi cấp SBD (Toàn thành phố hoặc theo từng Hội đồng thi) -->
      <div class="field">
        <label for="hoiDongSelect">Phạm vi cấp SBD:</label>
        <select id="hoiDongSelect" name="hoiDong">
          <option value="">-- Toàn thành phố (Tất cả hội đồng) --</option>
          <?php foreach ($councils as $h): ?>
            <option value="<?= e($h['maHoiDongThi']) ?>"<?= $council === $h['maHoiDongThi'] ? ' selected' : '' ?>>
              <?= e($h['tenHoiDongThi']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Tiêu chí lọc danh sách (Alternative Flow 3.1) -->
      <div class="field">
        <label for="trangThaiSelect">Tiêu chí danh sách:</label>
        <select id="trangThaiSelect" name="trangThai">
          <option value="pending"<?= $state === 'pending' ? ' selected' : '' ?>>
            Chỉ cấp cho thí sinh chưa có SBD (<?= $totalPending ?>)
          </option>
          <option value="issued"<?= $state === 'issued' ? ' selected' : '' ?>>
            Đã có số báo danh (<?= $totalIssued ?>)
          </option>
          <option value="all"<?= $state === 'all' ? ' selected' : '' ?>>
            Tất cả thí sinh
          </option>
        </select>
      </div>

      <!-- Ô tìm kiếm nhanh -->
      <div class="field">
        <label for="sbdSearchInput">Tìm kiếm nhanh:</label>
        <input type="search" id="sbdSearchInput" name="q" value="<?= e($searchQuery) ?>" placeholder="Nhập tên, mã thí sinh, SBD, phòng thi...">
      </div>

      <!-- Số dòng mỗi trang -->
      <div class="field" style="min-width:130px;flex:0 0 150px">
        <label for="sbdPerPageSelect">Số dòng / trang:</label>
        <select id="sbdPerPageSelect" name="per_page">
          <?php foreach ([25, 50, 100] as $size): ?>
            <option value="<?= $size ?>"<?= $perPage === $size ? ' selected' : '' ?>><?= $size ?> dòng</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="sbd-filter-actions">
        <button type="submit" class="btn btn-primary">Xem danh sách</button>
        <?php if ($council !== '' || $state !== 'pending' || $searchQuery !== '' || $perPage !== 25): ?>
          <a href="<?= e(url('candidates/cap-so-bao-danh.php')) ?>" class="btn btn-outline">Đặt lại</a>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?= e(url('candidates/cap-so-bao-danh.php', array_filter(['hoiDong' => $council ?: null, 'trangThai' => $state, 'q' => $searchQuery ?: null, 'export' => '1']))) ?>">
          Xuất CSV
        </a>
      </div>
    </form>
  </section>

  <!-- ====================================================================
       BẢNG DANH SÁCH THÍ SINH
       ==================================================================== -->
  <form id="sbdMainForm" method="post" action="<?= e(url('candidates/cap-so-bao-danh.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="confirm" value="1">
    <input type="hidden" name="hoiDong" value="<?= e($council) ?>">
    <input type="hidden" name="trangThai" value="<?= e($state) ?>">
    <input type="hidden" name="candidates_payload" id="candidatesPayload" value="">

    <section class="sbd-table-card">
      <div class="table-top">
        <div>
          Hiển thị <strong><?= $totalRows ? number_format($offset + 1, 0, ',', '.') . '–' . number_format($offset + count($pageRows), 0, ',', '.') : '0' ?></strong>
          / <strong><?= number_format($totalRows, 0, ',', '.') ?></strong> hồ sơ thí sinh
          <?php if ($state === 'pending'): ?>
            (đang chờ cấp SBD)
          <?php elseif ($state === 'issued'): ?>
            (đã được cấp SBD)
          <?php endif; ?>
          · Trang <strong><?= $page ?>/<?= $totalPages ?></strong> · Thứ tự sắp xếp tiếng Việt A–B–C.
        </div>
        <div class="table-actions">
          <label style="font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" id="selectAllCheckbox" onchange="document.querySelectorAll('.cand-checkbox').forEach(cb => cb.checked = this.checked);">
            <span>Chọn tất cả (trang này)</span>
          </label>
        </div>
      </div>

      <div class="table-scroll">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col" style="width:40px;text-align:center">#</th>
              <th scope="col" style="width:50px">STT</th>
              <th scope="col">Mã thí sinh</th>
              <th scope="col">Mã hồ sơ</th>
              <th scope="col">Họ và tên</th>
              <th scope="col">Ngày sinh</th>
              <th scope="col">Số báo danh (SBD)</th>
              <th scope="col">Phòng thi</th>
              <th scope="col">Trường THCS</th>
              <th scope="col">Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($pageRows)): ?>
              <tr>
                <td colspan="10" style="text-align:center;padding:30px;color:var(--muted)">
                  <?php if ($state === 'pending'): ?>
                    🎉 Hoàn tất: Không còn thí sinh hợp lệ nào đang chờ cấp số báo danh trong phạm vi đã chọn.
                  <?php else: ?>
                    Không tìm thấy hồ sơ thí sinh phù hợp với bộ lọc hiện tại.
                  <?php endif; ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($pageRows as $index => $row): ?>
                <?php
                  $hasSBD = !empty($row['soBaoDanh']);
                  $sbdVal = $row['soBaoDanh'] ?? '';
                ?>
                <tr>
                  <td style="text-align:center">
                    <input type="checkbox"
                           name="candidates[]"
                           value="<?= e($row['maThiSinh']) ?>"
                           class="cand-checkbox"
                           aria-label="Chọn thí sinh <?= e($row['maThiSinh']) ?>">
                  </td>
                  <td><?= $offset + $index + 1 ?></td>
                  <td><span class="code-tag"><?= e($row['maThiSinh']) ?></span></td>
                  <td><?= e($row['maHoSo']) ?></td>
                  <td><strong><?= e($row['hoTen']) ?></strong></td>
                  <td><?= !empty($row['ngaySinh']) ? e(date('d/m/Y', strtotime($row['ngaySinh']))) : '—' ?></td>
                  <td>
                    <?php if ($hasSBD): ?>
                      <strong style="color:var(--primary-dark);font-family:monospace;font-size:14px"><?= e($sbdVal) ?></strong>
                    <?php else: ?>
                      <span style="color:var(--muted);font-style:italic">Chưa có SBD</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($row['phongThi']) && $row['phongThi'] !== 'Chưa phân phòng'): ?>
                      <span class="code-tag" style="background:#e8f4fd;color:#0277bd;border-color:#b3e5fc"><?= e($row['phongThi']) ?></span>
                    <?php else: ?>
                      <span style="color:#c62828">Chưa phân phòng</span>
                    <?php endif; ?>
                  </td>
                  <td><?= e(school_display_name($row['tenTruongTHCS'] ?? '')) ?></td>
                  <td>
                    <?php if ($hasSBD): ?>
                      <span class="sbd-badge-issued">Đã cấp SBD</span>
                    <?php else: ?>
                      <span class="sbd-badge-pending">Chờ cấp SBD</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalRows > 0): ?>
        <nav class="table-bottom directory-pagination" aria-label="Phân trang danh sách thí sinh" style="border-top:1px solid var(--border);background:#fafbfc">
          <span>
            Hiển thị <strong><?= number_format($offset + 1, 0, ',', '.') ?>–<?= number_format($offset + count($pageRows), 0, ',', '.') ?></strong>
            / <strong><?= number_format($totalRows, 0, ',', '.') ?></strong> thí sinh
            (Trang <?= $page ?>/<?= $totalPages ?>)
          </span>
          <?php if ($totalPages > 1): ?>
            <div class="ui-actions" style="gap:6px">
              <?php if ($page > 1): ?>
                <a class="btn btn-outline btn-sm" rel="prev" href="<?= e($pageUrl($page - 1)) ?>">← Trang trước</a>
              <?php else: ?>
                <span class="btn btn-outline btn-sm" aria-disabled="true" style="opacity:.45;pointer-events:none">← Trang trước</span>
              <?php endif; ?>

              <?php foreach ($pageNumbers as $num): ?>
                <?php if ($num === null): ?>
                  <span style="padding:0 4px;color:var(--muted)" aria-hidden="true">…</span>
                <?php elseif ($num === $page): ?>
                  <span class="btn btn-primary btn-sm" aria-current="page" style="min-width:36px;justify-content:center"><?= $num ?></span>
                <?php else: ?>
                  <a class="btn btn-outline btn-sm" href="<?= e($pageUrl($num)) ?>" style="min-width:36px;justify-content:center"><?= $num ?></a>
                <?php endif; ?>
              <?php endforeach; ?>

              <?php if ($page < $totalPages): ?>
                <a class="btn btn-outline btn-sm" rel="next" href="<?= e($pageUrl($page + 1)) ?>">Trang sau →</a>
              <?php else: ?>
                <span class="btn btn-outline btn-sm" aria-disabled="true" style="opacity:.45;pointer-events:none">Trang sau →</span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    </section>

    <!-- ====================================================================
         THANH NÚT HÀNH ĐỘNG (ACTION BAR)
         ==================================================================== -->
    <div class="sbd-actions-footer">
      <div class="left-actions">
        <?php if ($state !== 'issued' && !$registrationBlocked && !$isAllIssued): ?>
          <!-- Basic Flow Bước 3, 4: Cấp SBD cho toàn bộ hồ sơ trong phạm vi -->
          <button type="button"
                  class="btn btn-primary"
                  data-student-dialog-open="modal-confirm-issue"
                  <?= empty($rows) ? ' disabled' : '' ?>>
            <span aria-hidden="true">🔢</span> Cấp số báo danh cho <?= count($rows) ?> thí sinh
          </button>
          <!-- Cấp cho các thí sinh được chọn checkbox -->
          <button type="submit"
                  name="action"
                  value="issue"
                  class="btn btn-soft"
                  onclick="return confirm('Xác nhận cấp số báo danh cho các thí sinh đã chọn?');"
                  <?= empty($rows) ? ' disabled' : '' ?>>
            Cấp SBD cho mục đã chọn
          </button>
        <?php endif; ?>

        <?php if ($state !== 'pending' && $totalIssued > 0): ?>
          <!-- Alternative Flow 7.1: Thu hồi SBD đã chọn -->
          <button type="submit"
                  name="action"
                  value="revoke"
                  class="btn btn-outline"
                  onclick="return confirm('Bạn có chắc chắn muốn thu hồi số báo danh của các thí sinh đã chọn?');"
                  <?= empty($rows) ? ' disabled' : '' ?>>
            Thu hồi SBD đã chọn
          </button>
          <!-- Alternative Flow 7.1: Hủy/Thu hồi toàn bộ SBD (Reset) -->
          <button type="button"
                  class="btn btn-outline"
                  style="color:#c62828;border-color:#ef9a9a"
                  data-student-dialog-open="modal-revoke-all">
            Thu hồi toàn bộ số báo danh
          </button>
        <?php endif; ?>
      </div>

      <div class="right-actions">
        <a class="btn btn-outline" href="<?= e(url('candidates/')) ?>">
          ← Danh sách thí sinh
        </a>
        <a class="btn btn-outline" href="<?= e(url('exam/')) ?>">
          Phân hệ Quản lý kỳ thi →
        </a>
      </div>
    </div>
  </form>

  <!-- ====================================================================
       BASIC FLOW - BƯỚC 4 & 5: HỘP THOẠI XÁC NHẬN CẤP SỐ BÁO DANH
       Tách form riêng ngoài #sbdMainForm để không gửi kèm hàng nghìn checkbox candidates[]
       ==================================================================== -->
  <dialog id="modal-confirm-issue" class="student-dialog sbd-confirm-modal" aria-labelledby="confirm-modal-title">
    <form id="sbdIssueScopeForm" method="post" action="<?= e(url('candidates/cap-so-bao-danh.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="confirm" value="1">
      <input type="hidden" name="hoiDong" value="<?= e($council) ?>">
      <input type="hidden" name="trangThai" value="<?= e($state) ?>">
      <input type="hidden" name="expectedCount" value="<?= count($pendingIds) ?>">
      <input type="hidden" name="scopeFingerprint" value="<?= e(hash('sha256', json_encode($pendingIds))) ?>">

      <header class="admission-modal-header" style="margin-bottom:14px;padding-bottom:12px">
        <div>
          <span class="section-overline">XÁC NHẬN THAO TÁC CẤP SỐ BÁO DANH</span>
          <h2 id="confirm-modal-title" style="margin:4px 0">Yêu cầu xác nhận cấp SBD</h2>
        </div>
        <button type="button" data-student-dialog-close class="dialog-close-btn" aria-label="Đóng">×</button>
      </header>

      <!-- Câu hỏi xác nhận chuẩn Use Case -->
      <p class="confirm-question">
        Bạn có chắc chắn muốn cấp Số báo danh cho <span style="color:#d32f2f"><?= count($rows) ?></span> thí sinh? Quá trình này có thể mất vài phút.
      </p>

      <div class="confirm-specs">
        <dl>
          <dt>Phạm vi áp dụng:</dt>
          <dd><?= $council !== '' ? 'Hội đồng thi đã chọn' : 'Toàn thành phố' ?></dd>
          <dt>Số lượng hồ sơ:</dt>
          <dd><?= count($rows) ?> thí sinh hợp lệ (đã duyệt, đã có phòng thi)</dd>
          <dt>Quy tắc đánh số:</dt>
          <dd>Sắp xếp theo thứ tự tiếng Việt A–B–C (Tên → Họ đệm → Ngày sinh)</dd>
          <dt>Dải số SBD:</dt>
          <dd>Tự động sinh số nối tiếp theo dải số cũ, không đổi SBD đã có</dd>
        </dl>
      </div>

      <p style="font-size:13px;color:var(--muted);margin:0 0 20px;line-height:1.5">
        ℹ Sau khi cấp thành công, số báo danh sẽ được tự động liên kết với Phòng thi và Điểm thi tương ứng để sẵn sàng xuất danh sách phòng thi và tra cứu điểm thi.
      </p>

      <footer style="display:flex;justify-content:flex-end;gap:10px">
        <button type="button" class="btn btn-outline" data-student-dialog-close>
          Hủy bỏ
        </button>
        <!-- Bước 5: Nhấn Đồng ý -->
        <button type="submit" name="action" value="issue_scope" class="btn btn-primary">
          Đồng ý thực hiện cấp SBD
        </button>
      </footer>
    </form>
  </dialog>

  <!-- ====================================================================
       ALTERNATIVE FLOW 7.1: HỘP THOẠI XÁC NHẬN HỦY / THU HỒI TOÀN BỘ SBD (RESET)
       Tách form riêng ngoài #sbdMainForm để tránh vượt giới hạn max_input_vars khi chọn nhiều thí sinh
       ==================================================================== -->
  <dialog id="modal-revoke-all" class="student-dialog sbd-confirm-modal" aria-labelledby="revoke-modal-title">
    <form id="sbdRevokeAllForm" method="post" action="<?= e(url('candidates/cap-so-bao-danh.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="confirm" value="1">
      <input type="hidden" name="hoiDong" value="<?= e($council) ?>">
      <input type="hidden" name="trangThai" value="<?= e($state) ?>">

      <header class="admission-modal-header" style="margin-bottom:14px;padding-bottom:12px">
        <div>
          <span class="section-overline" style="color:#c62828">CẢNH BÁO BẢO MẬT NGHIỆP VỤ</span>
          <h2 id="revoke-modal-title" style="margin:4px 0;color:#c62828">Hủy / Thu hồi toàn bộ Số báo danh</h2>
        </div>
        <button type="button" data-student-dialog-close class="dialog-close-btn" aria-label="Đóng">×</button>
      </header>

      <div style="background:#fff8f8;border:1px solid #ffcdd2;padding:14px 18px;border-radius:8px;margin-bottom:18px">
        <p style="margin:0;font-size:14px;color:#b71c1c;line-height:1.6">
          ⚠️ <strong>Chú ý quan trọng:</strong> Hành động này sẽ xóa toàn bộ số báo danh đã tạo trong phạm vi đã chọn và đưa toàn bộ thí sinh về trạng thái <em>"Chưa có SBD"</em>. Chỉ thực hiện khi Ban tuyển sinh phát hiện danh sách thí sinh bị sai lệch cần lập lại từ đầu.
        </p>
      </div>

      <div style="margin-bottom:20px">
        <label style="display:flex;align-items:flex-start;gap:8px;font-size:13.5px;cursor:pointer">
          <input type="checkbox" id="revokeConfirmCheckbox" name="revokeConfirmed" value="1" onchange="document.getElementById('revokeSubmitBtn').disabled = !this.checked;">
          <span>Tôi xác nhận danh sách bị sai lệch và đồng ý thu hồi toàn bộ số báo danh đã tạo.</span>
        </label>
      </div>

      <footer style="display:flex;justify-content:flex-end;gap:10px">
        <button type="button" class="btn btn-outline" data-student-dialog-close>
          Hủy bỏ
        </button>
        <button type="submit" name="action" value="revoke_all" id="revokeSubmitBtn" class="btn btn-primary" style="background:#d32f2f;border-color:#d32f2f" disabled>
          Xác nhận thu hồi toàn bộ SBD
        </button>
      </footer>
    </form>
  </dialog>
</div>

<script>
(function() {
  const form = document.getElementById('sbdMainForm');
  const payload = document.getElementById('candidatesPayload');
  if (!form || !payload) return;

  form.addEventListener('submit', function() {
    const checkboxes = form.querySelectorAll('.cand-checkbox');
    const ids = [];
    checkboxes.forEach(function(cb) {
      if (cb.checked) ids.push(cb.value);
      cb.disabled = true;
    });
    payload.value = JSON.stringify(ids);
  });

  window.addEventListener('pageshow', function() {
    form.querySelectorAll('.cand-checkbox').forEach(function(cb) {
      cb.disabled = false;
    });
  });
})();
</script>

<?php ui_page_end(); ?>
