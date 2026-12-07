<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';
require_once dirname(__DIR__) . '/services/live_data.php';

$admissionPath = $admissionPath ?? 'admission-info/';
$onHome = $admissionPath === '#schools';

$admissionSearch = $admissionSearch ?? (is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '');
$filterRegion = $filterRegion ?? (is_string($_GET['khu_vuc'] ?? null) ? trim($_GET['khu_vuc']) : 'all');
$filterSchool = $filterSchool ?? (is_string($_GET['truong'] ?? null) ? trim($_GET['truong']) : 'all');
$filterEducation = $filterEducation ?? (is_string($_GET['he_dao_tao'] ?? null) ? trim($_GET['he_dao_tao']) : 'all');
$filterMethod = $filterMethod ?? (is_string($_GET['phuong_thuc'] ?? null) ? trim($_GET['phuong_thuc']) : 'all');
$admissionYears = live_admission_years();
$defaultYear = $admissionYears[0] ?? null;
$filterYearRaw = is_string($_GET['nam'] ?? null) ? trim($_GET['nam']) : '';
$filterYear = $filterYearRaw === 'all' ? 'all' : (($filterYearRaw !== '' && in_array((int)$filterYearRaw, $admissionYears, true)) ? (int)$filterYearRaw : $defaultYear);
$yearParam = ($filterYear !== null && $filterYear !== $defaultYear) ? (string)$filterYear : null; // chỉ đưa lên URL khi khác năm mặc định
$viewMode = $viewMode ?? ((isset($_GET['view']) && $_GET['view'] === 'table') ? 'table' : 'grid');

// Retrieve all published admission notices (unfiltered base)
$baseNotices = live_student_admission_info('', ['year' => $filterYear]);
$hasAnyAdmissionData = !empty($baseNotices);

// Retrieve active list of notices
if (!isset($admissionNotices) || $admissionNotices === null) {
    $admissionNotices = live_student_admission_info($admissionSearch, [
        'region' => $filterRegion,
        'school' => $filterSchool,
        'education' => $filterEducation,
        'method' => $filterMethod,
        'year' => $filterYear,
    ]);
}

// Build distinct filter options from base dataset
$distinctRegions = [];
$distinctSchools = [];
$distinctEducations = [];
$distinctMethods = [];

if ($hasAnyAdmissionData) {
    foreach ($baseNotices as $n) {
        $rKey = $n['maKhuVuc'] ?? $n['tenKhuVuc'];
        if (!isset($distinctRegions[$rKey])) {
            $distinctRegions[$rKey] = [
                'code' => $n['maKhuVuc'] ?? '',
                'name' => $n['tenKhuVuc'] ?? '',
                'districts' => $n['quanHuyen'] ?? '',
            ];
        }
        $sKey = $n['maTruongTHPT'];
        if (!isset($distinctSchools[$sKey])) {
            $distinctSchools[$sKey] = [
                'code' => $sKey,
                'name' => $n['tenTruongTHPT'],
            ];
        }
        if (!empty($n['heDaoTao']) && !in_array($n['heDaoTao'], $distinctEducations, true)) {
            $distinctEducations[] = $n['heDaoTao'];
        }
        if (!empty($n['phuongThucTuyenSinh']) && !in_array($n['phuongThucTuyenSinh'], $distinctMethods, true)) {
            $distinctMethods[] = $n['phuongThucTuyenSinh'];
        }
    }
}

// Count visible stats
$visibleCount = is_array($admissionNotices) ? count($admissionNotices) : 0;
$visibleQuota = 0;
if (is_array($admissionNotices)) {
    foreach ($admissionNotices as $row) {
        $visibleQuota += (int)($row['chiTieuTuyenSinh'] ?? 0);
    }
}

// Gộp thông tin tuyển sinh theo trường: mỗi thẻ là một trường, bên trong là các đợt tuyển sinh
$schoolGroups = [];
foreach (($admissionNotices ?? []) as $row) {
    $code = (string)($row['maTruongTHPT'] ?? '');
    $schoolGroups[$code] ??= ['info' => $row, 'notices' => [], 'quota' => 0];
    $schoolGroups[$code]['notices'][] = $row;
    $schoolGroups[$code]['quota'] += (int)($row['chiTieuTuyenSinh'] ?? 0);
}
$allSchoolGroups = [];
foreach (($baseNotices ?? []) as $row) {
    $code = (string)($row['maTruongTHPT'] ?? '');
    $allSchoolGroups[$code] ??= ['info' => $row, 'notices' => [], 'quota' => 0];
    $allSchoolGroups[$code]['notices'][] = $row;
    $allSchoolGroups[$code]['quota'] += (int)($row['chiTieuTuyenSinh'] ?? 0);
}
$visibleCount = count($schoolGroups);

// Trạng thái đợt tuyển sinh theo thời gian đăng ký nguyện vọng của năm tuyển sinh
$admissionWindows = [];
try {
    if (function_exists('live_available') && live_available()) {
        foreach (db()->query('SELECT namTuyenSinh, MIN(thoiGianBatDau) bd, MAX(thoiGianKetThuc) kt FROM QuyDinhNguyenVong GROUP BY namTuyenSinh') as $w) {
            $admissionWindows[(int)$w['namTuyenSinh']] = [$w['bd'], $w['kt']];
        }
    }
} catch (Throwable $e) {
    error_log('admission windows: ' . $e->getMessage());
}
$admissionRoundState = static function (array $notice) use ($admissionWindows): array {
    $w = $admissionWindows[(int)($notice['namTuyenSinh'] ?? 0)] ?? null;
    if (!$w) return ['open', 'Đang công bố', null];
    $now = time(); $bd = strtotime((string)$w[0]); $kt = strtotime((string)$w[1]);
    $range = date('j/n/Y', $bd) . ' - ' . date('j/n/Y', $kt);
    if ($now < $bd) return ['soon', 'Sắp mở', $range];
    if ($now > $kt) return ['closed', 'Đã kết thúc', $range];
    return ['open', 'Đang mở', $range];
};
$admissionFeeText = static fn(float $fee): string => $fee > 0 ? number_format($fee, 0, ',', '.') . ' đồng' : 'Theo quy định công lập';
$hasAdvancedFilter = $filterRegion !== 'all' || $filterEducation !== 'all' || $filterMethod !== 'all' || $yearParam !== null;
$schoolIcon = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Zm-7 9.2v4L12 20l7-3.8v-4L12 16l-7-3.8Z"/></svg>';
?>
<div class="admission-portal-wrapper adm" data-admission-container data-active-region="<?= e($filterRegion) ?>">
  <?php if (!$onHome): ?>
  <nav class="public-breadcrumb" aria-label="Đường dẫn">
    <a href="<?= e(url()) ?>">Trang chủ</a>
    <span aria-hidden="true">/</span>
    <span aria-current="page">Xem thông tin tuyển sinh lớp 10</span>
  </nav>
  <?php endif; ?>

  <?php if ($baseNotices === null): ?>
    <p role="status">Tạm thời không tải được thông tin tuyển sinh. Vui lòng thử lại sau.</p>
  <?php elseif (!$hasAnyAdmissionData): ?>
    <!-- EXCEPTION FLOW 2.1: Chưa có thông tin tuyển sinh -->
    <section class="admission-exception-panel admission-exception-empty" role="alert" aria-labelledby="empty-admission-title">
      <div class="exception-icon" aria-hidden="true">📢</div>
      <div class="exception-content">
        <h2 id="empty-admission-title">Chưa có thông tin tuyển sinh</h2>
        <p>Hiện tại hệ thống chưa tới kỳ công bố thông tin tuyển sinh vào lớp 10 cho năm học này hoặc thông tin chưa được công bố chính thức.</p>
        <div class="exception-actions">
          <a class="btn btn-primary" href="<?= e(url()) ?>">← Quay lại Trang chủ</a>
          <a class="btn btn-outline" href="<?= e(url('admission-info/huong-dan.php')) ?>">Xem quy trình &amp; hướng dẫn</a>
        </div>
      </div>
    </section>
  <?php else: ?>

    <!-- ALTERNATIVE FLOW 3.1: Tìm kiếm nhanh + lọc nâng cao -->
    <section class="adm-search" aria-label="Tìm trường tuyển sinh">
      <div class="adm-search-head">
        <span class="adm-search-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2Zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12Z"/></svg></span>
        <h1<?= $onHome ? ' id="school-title"' : '' ?>>Tìm trường tuyển sinh</h1>
        <button type="button" class="adm-filter-toggle" aria-expanded="<?= $hasAdvancedFilter ? 'true' : 'false' ?>" aria-controls="adm-advanced" data-adm-filter-toggle>
          <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M3 4h18l-7 8.5V19l-4 2v-8.5L3 4Z"/></svg> Lọc nâng cao
        </button>
      </div>
      <form method="get" action="<?= e(url($admissionPath)) ?>" class="adm-search-form">
        <?php if ($filterRegion !== 'all'): ?><input type="hidden" name="khu_vuc" value="<?= e($filterRegion) ?>"><?php endif; ?>
        <?php if ($filterEducation !== 'all'): ?><input type="hidden" name="he_dao_tao" value="<?= e($filterEducation) ?>"><?php endif; ?>
        <?php if ($filterMethod !== 'all'): ?><input type="hidden" name="phuong_thuc" value="<?= e($filterMethod) ?>"><?php endif; ?>
        <?php if ($yearParam !== null): ?><input type="hidden" name="nam" value="<?= e($yearParam) ?>"><?php endif; ?>
        <label class="adm-search-input">
          <span class="visually-hidden">Nhập tên trường cần tìm</span>
          <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 4.9 14.3l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0 0 10 2Zm0 2a6 6 0 1 1 0 12 6 6 0 0 1 0-12Z"/></svg>
          <input type="search" id="admission-search-input" name="q" value="<?= e($admissionSearch) ?>"
                 placeholder="Nhập tên trường, mã trường hoặc quận/huyện cần tìm..." data-admission-live-search autocomplete="off">
        </label>
      </form>
      <div class="adm-advanced" id="adm-advanced"<?= $hasAdvancedFilter ? '' : ' hidden' ?>>
        <div class="adm-advanced-group" role="group" aria-label="Lọc theo khu vực tuyển sinh">
          <span class="adm-advanced-label">Khu vực</span>
          <a href="<?= e(url($admissionPath, array_filter(['q' => $admissionSearch ?: null, 'nam' => $yearParam]))) ?>" class="region-chip<?= $filterRegion === 'all' ? ' active' : '' ?>" data-region-filter-btn="all" aria-pressed="<?= $filterRegion === 'all' ? 'true' : 'false' ?>">Tất cả</a>
          <?php foreach ($distinctRegions as $rCode => $rInfo): $rActive = ($filterRegion === $rCode || $filterRegion === $rInfo['name']); ?>
            <a href="<?= e(url($admissionPath, array_filter(['khu_vuc' => $rCode, 'q' => $admissionSearch ?: null, 'nam' => $yearParam]))) ?>" class="region-chip<?= $rActive ? ' active' : '' ?>" data-region-filter-btn="<?= e($rCode) ?>" aria-pressed="<?= $rActive ? 'true' : 'false' ?>" title="<?= e($rInfo['districts']) ?>"><?= e($rInfo['name']) ?></a>
          <?php endforeach; ?>
        </div>
        <form method="get" action="<?= e(url($admissionPath)) ?>" class="adm-advanced-group">
          <?php if ($admissionSearch !== ''): ?><input type="hidden" name="q" value="<?= e($admissionSearch) ?>"><?php endif; ?>
          <?php if ($filterRegion !== 'all'): ?><input type="hidden" name="khu_vuc" value="<?= e($filterRegion) ?>"><?php endif; ?>
          <?php if ($admissionYears): ?>
          <label>Năm tuyển sinh
            <select name="nam" onchange="this.form.submit()" data-admission-year>
              <?php foreach ($admissionYears as $y): ?><option value="<?= $y ?>"<?= $filterYear === $y ? ' selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
              <option value="all"<?= $filterYear === 'all' ? ' selected' : '' ?>>Tất cả các năm</option>
            </select>
          </label>
          <?php endif; ?>
          <label>Hệ đào tạo
            <select name="he_dao_tao" onchange="this.form.submit()">
              <option value="all">Tất cả</option>
              <?php foreach ($distinctEducations as $v): ?><option<?= $filterEducation === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label>Phương thức tuyển sinh
            <select name="phuong_thuc" onchange="this.form.submit()">
              <option value="all">Tất cả</option>
              <?php foreach ($distinctMethods as $v): ?><option<?= $filterMethod === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
          </label>
          <noscript><button class="btn btn-primary btn-sm">Lọc</button></noscript>
          <?php if ($hasAdvancedFilter || $admissionSearch !== ''): ?><a class="adm-reset-link" href="<?= e(url($admissionPath)) ?>">Xóa bộ lọc</a><?php endif; ?>
        </form>
      </div>
    </section>

    <div class="adm-summary">
      <span>Tìm thấy <strong class="adm-count" data-admission-count data-count-format="number"><?= $visibleCount ?></strong> trường</span>
      <span class="adm-summary-quota">Tổng chỉ tiêu <strong data-admission-total-quota><?= number_format($visibleQuota, 0, ',', '.') ?></strong> học sinh</span>
    </div>

    <!-- EXCEPTION FLOW 3.1: Không tìm thấy kết quả -->
    <?php if ($visibleCount === 0): ?>
      <section class="admission-exception-panel admission-exception-notfound" role="alert" aria-labelledby="notfound-title">
        <div class="exception-icon" aria-hidden="true">🔍</div>
        <div class="exception-content">
          <h2 id="notfound-title">Không tìm thấy thông tin phù hợp với từ khóa</h2>
          <p>Không tìm thấy trường THPT nào phù hợp với từ khóa <strong>«<?= e($admissionSearch) ?>»</strong><?= $hasAdvancedFilter ? ' và bộ lọc đã chọn' : '' ?>. Hãy kiểm tra chính tả hoặc thử tên trường ngắn gọn, mã trường (2601) hay quận/huyện.</p>
          <div class="exception-actions">
            <button type="button" class="btn btn-primary" data-reset-search-btn>Nhập lại từ khóa</button>
            <a class="btn btn-outline" href="<?= e(url($admissionPath)) ?>">Xem tất cả thông tin tuyển sinh</a>
          </div>
        </div>
      </section>
    <?php endif; ?>
    <section id="admission-notfound-client" class="admission-exception-panel admission-exception-notfound" role="alert" hidden>
      <div class="exception-icon" aria-hidden="true">🔍</div>
      <div class="exception-content">
        <h2>Không tìm thấy thông tin phù hợp với từ khóa</h2>
        <p>Không tìm thấy trường THPT nào phù hợp với từ khóa <strong data-search-keyword-display></strong>.</p>
        <div class="exception-actions">
          <button type="button" class="btn btn-primary" data-reset-search-btn>Nhập lại từ khóa</button>
        </div>
      </div>
    </section>

    <!-- BASIC FLOW bước 2–3: danh mục trường THPT dạng thẻ -->
    <?php if ($visibleCount > 0): ?>
      <section class="adm-grid" data-admission-grid aria-label="Danh sách trường tuyển sinh">
        <?php foreach ($schoolGroups as $schoolCode => $g):
          $info = $g['info'];
          $dialogId = 'admission-modal-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$schoolCode);
          $rounds = count($g['notices']);
          $openRounds = count(array_filter($g['notices'], fn($n) => $admissionRoundState($n)[0] === 'open'));
        ?>
          <article class="adm-card" data-admission-item data-school="<?= e($schoolCode) ?>" data-region="<?= e($info['maKhuVuc'] ?? '') ?>" data-quota="<?= (int)$g['quota'] ?>">
            <div class="adm-card-top">
              <span class="adm-card-icon" aria-hidden="true"><?= $schoolIcon ?></span>
              <div class="adm-card-title">
                <div class="adm-card-badges">
                  <span class="adm-type" title="Mã trường"><?= e((string)$schoolCode) ?></span>
                  <span class="adm-rounds<?= $openRounds ? ' is-open' : '' ?>"><?= $openRounds ? $openRounds . ' đợt mở' : $rounds . ' đợt tuyển sinh' ?></span>
                </div>
                <h2>
                  <button type="button" class="adm-card-link" data-student-dialog-open="<?= e($dialogId) ?>" aria-haspopup="dialog" aria-controls="<?= e($dialogId) ?>"><?= e(school_display_name($info['tenTruongTHPT'] ?? '')) ?></button>
                </h2>
              </div>
            </div>
            <p class="adm-card-addr"><span class="adm-dot" aria-hidden="true"></span><span><?= e(trim(($info['tenKhuVuc'] ?? '') . ' · ' . ($info['quanHuyen'] ?? ''), ' ·') . ($filterYear === 'all' && !empty($info['namTuyenSinh']) ? ' · Năm ' . (int)$info['namTuyenSinh'] : '')) ?></span></p>
            <div class="adm-card-more"><div>
              <dl class="adm-card-facts">
                <div><dt>Hệ đào tạo</dt><dd><?= e($info['heDaoTao'] ?? 'Công lập') ?></dd></div>
                <div class="is-accent"><dt>Tổng chỉ tiêu</dt><dd><?= number_format((int)$g['quota'], 0, ',', '.') ?></dd></div>
              </dl>
              <div class="adm-card-foot">
                <span><?= e($schoolCode) ?></span>
                <span class="adm-card-cta" aria-hidden="true">Xem đợt tuyển sinh →</span>
              </div>
            </div></div>
          </article>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <!-- BASIC FLOW bước 4–5: hộp thoại chi tiết trường và danh sách đợt tuyển sinh -->
    <?php foreach ($allSchoolGroups as $schoolCode => $g):
      $info = $g['info'];
      $dialogId = 'admission-modal-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$schoolCode);
    ?>
      <dialog id="<?= e($dialogId) ?>" class="student-dialog adm-modal" aria-labelledby="<?= e($dialogId) ?>-title">
        <header class="adm-modal-head">
          <span class="adm-card-icon is-lg" aria-hidden="true"><?= $schoolIcon ?></span>
          <div>
            <h2 id="<?= e($dialogId) ?>-title"><?= e(school_display_name($info['tenTruongTHPT'] ?? '')) ?></h2>
          </div>
          <button type="button" class="adm-modal-close" data-student-dialog-close aria-label="Đóng thông tin chi tiết <?= e($info['tenTruongTHPT'] ?? '') ?>" autofocus>×</button>
        </header>
        <p class="adm-modal-addr"><?= e(trim(($info['tenKhuVuc'] ?? '') . ' · ' . ($info['quanHuyen'] ?? ''), ' ·')) ?></p>
        <dl class="adm-modal-facts">
          <div><dt>Mã trường</dt><dd><?= e($schoolCode) ?></dd></div>
          <div><dt>Khu vực tuyển sinh</dt><dd><?= e($info['tenKhuVuc'] ?? '') ?></dd></div>
          <div><dt>Tổng chỉ tiêu</dt><dd><?= number_format((int)$g['quota'], 0, ',', '.') ?> học sinh</dd></div>
        </dl>

        <div class="adm-rounds-head">
          <h3><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M7 2h2v2h6V2h2v2h3v18H4V4h3V2Zm11 8H6v10h12V10Z"/></svg> Danh sách đợt tuyển sinh</h3>
          <span class="adm-rounds-count"><?= count($g['notices']) ?> đợt</span>
        </div>
        <?php foreach ($g['notices'] as $n): [$stKey, $stText, $stRange] = $admissionRoundState($n); ?>
          <article class="adm-round is-<?= e($stKey) ?>">
            <div class="adm-round-top">
              <h4><?= e($n['tenDot'] ?? 'Tuyển sinh lớp 10') ?> <span class="adm-type">Lớp 10</span></h4>
              <span class="adm-round-state"><?= e($stText) ?></span>
            </div>
            <ul class="adm-round-meta">
              <?php if ($stRange): ?><li title="Thời gian đăng ký nguyện vọng">📅 <?= e($stRange) ?></li><?php endif; ?>
              <li>📝 <?= e($n['phuongThucTuyenSinh'] ?? 'Thi tuyển') ?></li>
              <li class="adm-round-quota">👥 <strong><?= (int)($n['chiTieuTuyenSinh'] ?? 0) ?></strong> HS</li>
            </ul>
            <dl class="adm-round-specs">
              <div><dt>Hệ đào tạo</dt><dd><?= e($n['heDaoTao'] ?? 'Công lập') ?></dd></div>
              <div><dt>Phương thức tuyển sinh</dt><dd><?= e($n['phuongThucTuyenSinh'] ?? 'Thi tuyển') ?></dd></div>
              <div><dt>Học phí theo thông tin công bố</dt><dd><?= e($admissionFeeText((float)($n['hocPhi'] ?? 0))) ?></dd></div>
            </dl>
            <details class="adm-round-detail"<?= count($g['notices']) === 1 ? ' open' : '' ?>>
              <summary>Nội dung tuyển sinh chi tiết</summary>
              <div><?= nl2br(e((string)($n['noiDungChiTiet'] ?? 'Chưa có nội dung chi tiết.'))) ?></div>
            </details>
          </article>
        <?php endforeach; ?>

        <footer class="adm-modal-foot">
          <button type="button" class="btn btn-outline" data-student-print>🖨 In thông tin</button>
          <a href="<?= e(url('aspirations/')) ?>" class="btn btn-primary">Đăng ký nguyện vọng →</a>
        </footer>
      </dialog>
    <?php endforeach; ?>

  <?php endif; ?>
</div>
