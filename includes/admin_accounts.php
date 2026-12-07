<?php
declare(strict_types=1);
/**
 * Trang Quản trị hệ thống (vai trò QUAN_TRI), được admin/index.php nạp.
 * - Danh sách tài khoản: tìm kiếm, lọc vai trò/trạng thái, phân trang.
 * - Thêm tài khoản, cập nhật thông tin/vai trò, khóa – mở khóa, đặt lại mật khẩu.
 * - Bảng phân quyền theo vai trò; tab theo dõi đăng nhập gần nhất.
 * Biến vào: $account (tài khoản đang đăng nhập).
 */
require_once dirname(__DIR__) . '/services/account_service.php';

$baseUrl = url('admin/');
$muc = (string)($_GET['muc'] ?? '');
$activity = $muc === 'hoat-dong';
$maChon = trim((string)($_GET['ma'] ?? $_POST['ma'] ?? ''));
$them = isset($_GET['them']);
$loiForm = null;
$form = [];

/* ---------- Xử lý thao tác (POST → Redirect → GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $form = $_POST;
    if (!csrf_verify()) {
        $loiForm = new BusinessException('Phiên làm việc đã hết hạn hoặc yêu cầu không hợp lệ. Vui lòng thử lại.');
    } else {
        try {
            switch ($action) {
                case 'them':
                    $maMoi = tk_tao($_POST);
                    flash_set('success', 'Đã thêm tài khoản ' . trim((string)$_POST['tenDangNhap']) . ' (' . $maMoi . ').');
                    header('Location: ' . $baseUrl . '?ma=' . rawurlencode($maMoi), true, 303); exit;
                case 'sua':
                    tk_cap_nhat($maChon, $_POST, $account);
                    flash_set('success', 'Đã cập nhật thông tin tài khoản.');
                    break;
                case 'khoa':
                    tk_khoa($maChon, $account);
                    flash_set('success', 'Đã khóa tài khoản. Người dùng không thể đăng nhập cho đến khi được mở khóa.');
                    break;
                case 'mo_khoa':
                    tk_mo_khoa($maChon);
                    flash_set('success', 'Đã mở khóa tài khoản.');
                    break;
                case 'dat_lai_mk':
                    tk_dat_lai_mat_khau($maChon, (string)($_POST['matKhau'] ?? ''), (string)($_POST['nhapLai'] ?? ''));
                    flash_set('success', 'Đã đặt lại mật khẩu. Hãy gửi mật khẩu mới cho người dùng.');
                    break;
                default:
                    throw new BusinessException('Thao tác không hợp lệ.');
            }
            header('Location: ' . $baseUrl . '?ma=' . rawurlencode($maChon), true, 303); exit;
        } catch (BusinessException $e) {
            $loiForm = $e;
        } catch (PDOException $e) {
            error_log('admin accounts: ' . $e->getMessage());
            $loiForm = new BusinessException('Không thể lưu thay đổi lúc này. Dữ liệu được giữ nguyên, vui lòng thử lại.');
        }
    }
    if ($action === 'them') $them = true;
}

/* ---------- Đọc dữ liệu ---------- */
$q = trim((string)($_GET['q'] ?? ''));
$locVaiTro = (string)($_GET['vai_tro'] ?? '');
$locTrangThai = (string)($_GET['trang_thai'] ?? '');
$kichThuoc = (int)($_GET['per'] ?? 10);
if (!in_array($kichThuoc, TK_KICH_THUOC_TRANG, true)) $kichThuoc = 10;
$trang = max(1, (int)($_GET['page'] ?? 1));

$loadError = false;
$adminStats = null; $ds = null; $rowsActivity = []; $tk = null; $canBo = []; $demVaiTro = [];
try {
    $adminStats = db()->query("SELECT COUNT(*) tong,
        SUM(trangThai = 'Hoạt động' AND (khoaDen IS NULL OR khoaDen <= NOW())) hoatDong,
        SUM(trangThai <> 'Hoạt động' OR khoaDen > NOW()) biKhoa,
        SUM(lanDangNhapCuoi >= NOW() - INTERVAL 7 DAY) dangNhap7,
        COUNT(DISTINCT vaiTro) vaiTro, SUM(vaiTro = 'HOC_SINH') hocSinh
        FROM TaiKhoan")->fetch();
    if ($activity) {
        $rowsActivity = db()->query('SELECT tenDangNhap, hoTen, vaiTro, lanDangNhapCuoi FROM TaiKhoan WHERE lanDangNhapCuoi IS NOT NULL ORDER BY lanDangNhapCuoi DESC, tenDangNhap')->fetchAll();
    } elseif ($maChon !== '') {
        $tk = tk_lay($maChon);
        $canBo = tk_ds_can_bo();
    } elseif ($them) {
        $canBo = tk_ds_can_bo();
    } else {
        $ds = tk_danh_sach($q, $locVaiTro, $locTrangThai, $trang, $kichThuoc);
        $demVaiTro = tk_dem_theo_vai_tro();
    }
} catch (PDOException $exception) {
    error_log('admin account list: ' . $exception->getMessage());
    $loadError = true;
}

/** Nhãn trạng thái có màu. */
$nhanTrangThai = static function (array $r): string {
    $tt = tk_trang_thai_hien_thi($r);
    $cls = ['Hoạt động' => 'status-success', 'Tạm khóa' => 'status-pending', 'Bị khóa' => 'acc-status-locked'][$tt];
    $title = $tt === 'Tạm khóa' ? ' title="Sai mật khẩu nhiều lần, tự mở lúc ' . e(ui_fmt_time((string)$r['khoaDen'])) . '"' : '';
    return '<span class="status ' . $cls . '"' . $title . '>' . e($tt) . '</span>';
};
$nhanVaiTro = static fn(string $v): string => '<span class="acc-role acc-role-' . e(strtolower(str_replace('_', '-', $v))) . '">' . e(ten_vai_tro($v)) . '</span>';

/** Ô chọn vai trò + liên kết dùng chung cho thêm/sửa. */
$oVaiTro = static function (array $f, array $canBo) : void { ?>
      <div class="field"><label for="acc-vaitro">Vai trò <span>*</span></label>
        <select id="acc-vaitro" name="vaiTro" data-acc-role>
          <option value="">— Chọn vai trò —</option>
          <?php foreach (tk_thu_tu_vai_tro() as $ma => $ten): ?><option value="<?= e($ma) ?>"<?= ($f['vaiTro'] ?? '') === $ma ? ' selected' : '' ?>><?= e($ten) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field" data-acc-link="staff"><label for="acc-canbo">Cán bộ liên kết</label>
        <select id="acc-canbo" name="maCanBo">
          <option value="">— Không gắn cán bộ —</option>
          <?php foreach ($canBo as $c): $dangGan = $c['tenDangNhap'] !== null && ($f['maCanBo'] ?? '') !== $c['maCanBo']; ?>
          <option value="<?= e($c['maCanBo']) ?>"<?= ($f['maCanBo'] ?? '') === $c['maCanBo'] ? ' selected' : '' ?><?= $dangGan ? ' disabled' : '' ?>><?= e($c['maCanBo'] . ' – ' . $c['hoTen'] . ($dangGan ? ' (đã có tài khoản ' . $c['tenDangNhap'] . ')' : '')) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field" data-acc-link="student"><label for="acc-thisinh">Mã thí sinh <span>*</span></label>
        <input id="acc-thisinh" name="maThiSinh" value="<?= e($f['maThiSinh'] ?? '') ?>" maxlength="20" placeholder="Ví dụ: TSD000003"></div>
<?php };

$page_title = 'Quản trị hệ thống';
$layout = 'dashboard';
$active = 'admin';
require __DIR__ . '/header.php';
?>
<div class="page-head"><div><div class="eyebrow"><span></span>Tổng quan quản trị</div><h1>Quản trị hệ thống</h1><p>Quản lý tài khoản người dùng, phân quyền theo vai trò và theo dõi hoạt động đăng nhập.</p></div></div>
<?php foreach (flash_take() as $f): ?><div class="ui-notice ui-notice-<?= e($f['type']) ?>" role="status"><span class="ui-notice-icon" aria-hidden="true">✓</span><div><strong><?= e($f['message']) ?></strong></div></div><?php endforeach; ?>
<?php if ($loiForm): ?><div class="ui-notice ui-notice-error" role="alert"><span class="ui-notice-icon" aria-hidden="true">!</span><div><strong><?= e($loiForm->getMessage()) ?></strong><?php if ($loiForm->details()): ?><ul><?php foreach ($loiForm->details() as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul><?php endif; ?></div></div><?php endif; ?>

<?php if ($adminStats): ?>
<div class="metric-grid">
    <?php foreach ([
        [$adminStats['tong'], 'Tài khoản', number_format((int)$adminStats['hocSinh'], 0, ',', '.') . ' tài khoản học sinh', 'sky'],
        [$adminStats['hoatDong'], 'Đang hoạt động', 'Có thể đăng nhập', 'mint'],
        [$adminStats['biKhoa'], 'Bị khóa / tạm khóa', 'Ngừng hoạt động hoặc sai mật khẩu nhiều lần', 'orange'],
        [$adminStats['dangNhap7'], 'Đăng nhập 7 ngày qua', (int)$adminStats['vaiTro'] . ' vai trò trong hệ thống', 'purple'],
    ] as [$value, $label, $hint, $color]): ?>
    <div class="metric-card <?= e($color) ?>"><div class="metric-value"><?= e(number_format((int)$value, 0, ',', '.')) ?></div><div class="metric-label"><?= e($label) ?></div><div class="metric-hint"><?= e($hint) ?></div></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<nav class="ui-tabs" aria-label="Chức năng quản trị">
    <a href="<?= e($baseUrl) ?>"<?= $activity ? '' : ' class="is-active" aria-current="page"' ?>>Quản lý tài khoản người dùng</a>
    <a href="<?= e($baseUrl . '?muc=hoat-dong') ?>"<?= $activity ? ' class="is-active" aria-current="page"' : '' ?>>Theo dõi hoạt động hệ thống</a>
</nav>

<?php if ($loadError): ?>
<section class="panel"><p role="alert">Không tải được dữ liệu. Vui lòng thử lại sau.</p></section>

<?php elseif ($activity): /* ---------- Tab hoạt động ---------- */ ?>
<section class="panel table-panel">
    <div class="table-toolbar"><div class="table-title"><h2>Đăng nhập gần nhất theo tài khoản</h2><p>Sắp xếp từ mới nhất.</p></div></div>
    <?php if (!$rowsActivity): ?><p class="acc-empty">Chưa ghi nhận đăng nhập.</p><?php else: ?>
    <div class="table-scroll"><table class="data-table">
        <thead><tr><th>Tên đăng nhập</th><th>Họ và tên</th><th>Vai trò</th><th>Lần đăng nhập gần nhất</th></tr></thead>
        <tbody><?php foreach ($rowsActivity as $row): ?>
            <tr><td><strong><?= e($row['tenDangNhap']) ?></strong></td><td><?= e($row['hoTen']) ?></td><td><?= $nhanVaiTro((string)$row['vaiTro']) ?></td><td><?= e(ui_fmt_time((string)$row['lanDangNhapCuoi'])) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php elseif ($them): /* ---------- Thêm tài khoản ---------- */ ?>
<p class="ui-back"><a href="<?= e($baseUrl) ?>">← Danh sách tài khoản</a></p>
<section class="panel">
    <div class="panel-heading"><div><h2>Thêm tài khoản mới</h2><p>Mã tài khoản được hệ thống tự sinh. Mật khẩu được lưu dạng mã hóa.</p></div></div>
    <form method="post" class="acc-form" novalidate>
        <?= csrf_field() ?>
        <div class="acc-form-grid">
            <div class="field"><label for="acc-ten">Tên đăng nhập <span>*</span></label><input id="acc-ten" name="tenDangNhap" value="<?= e($form['tenDangNhap'] ?? '') ?>" maxlength="50" autocomplete="off" placeholder="Ví dụ: cb10 hoặc SBD600003"></div>
            <div class="field"><label for="acc-hoten">Họ và tên <span>*</span></label><input id="acc-hoten" name="hoTen" value="<?= e($form['hoTen'] ?? '') ?>" maxlength="100"></div>
            <?php $oVaiTro($form, $canBo); ?>
            <div class="field"><label for="acc-mk">Mật khẩu <span>*</span></label><input id="acc-mk" name="matKhau" type="password" autocomplete="new-password" placeholder="Ít nhất 8 ký tự"></div>
            <div class="field"><label for="acc-mk2">Nhập lại mật khẩu <span>*</span></label><input id="acc-mk2" name="nhapLai" type="password" autocomplete="new-password"></div>
        </div>
        <div class="ui-actions">
            <button class="btn btn-primary" type="submit" name="action" value="them">✓ Thêm tài khoản</button>
            <a class="btn btn-outline" href="<?= e($baseUrl) ?>">Hủy bỏ</a>
        </div>
    </form>
</section>

<?php elseif ($maChon !== ''): /* ---------- Chi tiết / cập nhật ---------- */ ?>
<p class="ui-back"><a href="<?= e($baseUrl) ?>">← Danh sách tài khoản</a></p>
<?php if (!$tk): ?>
<section class="panel"><p role="alert">Không tìm thấy tài khoản <?= e($maChon) ?>.</p></section>
<?php else:
    $f = ($loiForm && ($form['action'] ?? '') === 'sua') ? $form : $tk;
    $laMinh = $tk['maTaiKhoan'] === $account['maTaiKhoan'];
    $ttHienThi = tk_trang_thai_hien_thi($tk);
    $xacNhanKhoa = isset($_GET['khoa']) && $ttHienThi !== 'Bị khóa'; ?>
<section class="panel acc-summary">
    <div class="acc-summary-main">
        <div class="acc-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$tk['tenDangNhap'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
        <div><h2><?= e($tk['hoTen']) ?></h2>
            <p><span class="code-tag"><?= e($tk['maTaiKhoan']) ?></span> <strong><?= e($tk['tenDangNhap']) ?></strong> · <?= $nhanVaiTro((string)$tk['vaiTro']) ?> · <?= $nhanTrangThai($tk) ?><?= $laMinh ? ' <span class="muted">(tài khoản của bạn)</span>' : '' ?></p></div>
    </div>
    <dl class="acc-facts">
        <div><dt>Liên kết</dt><dd><?= $tk['maCanBo'] ? 'Cán bộ ' . e($tk['maCanBo'] . ' – ' . $tk['tenCanBo']) : ($tk['maThiSinh'] ? 'Thí sinh ' . e($tk['maThiSinh'] . ' – ' . $tk['tenThiSinh']) : '—') ?></dd></div>
        <div><dt>Đăng nhập gần nhất</dt><dd><?= e(ui_fmt_time($tk['lanDangNhapCuoi'])) ?></dd></div>
        <div><dt>Ngày tạo</dt><dd><?= e(ui_fmt_time($tk['ngayTao'])) ?></dd></div>
        <div><dt>Sai mật khẩu liên tiếp</dt><dd><?= (int)$tk['soLanSai'] ?> lần<?= $ttHienThi === 'Tạm khóa' ? ' · tạm khóa đến ' . e(ui_fmt_time($tk['khoaDen'])) : '' ?></dd></div>
    </dl>
</section>

<?php if ($xacNhanKhoa): ?>
<section class="panel ui-confirm-panel acc-gap">
    <div class="panel-heading"><div><h2>Xác nhận khóa tài khoản</h2><p>Người dùng bị đăng xuất ngay và không thể đăng nhập cho đến khi được mở khóa.</p></div></div>
    <p class="ui-confirm">Bạn có chắc chắn muốn khóa tài khoản <strong><?= e($tk['tenDangNhap']) ?></strong> (<?= e($tk['hoTen']) ?>)?</p>
    <form method="post" class="ui-actions"><?= csrf_field() ?><input type="hidden" name="ma" value="<?= e($tk['maTaiKhoan']) ?>">
        <button class="btn btn-primary ui-btn-danger" type="submit" name="action" value="khoa">Xác nhận khóa</button>
        <a class="btn btn-outline" href="<?= e($baseUrl . '?ma=' . rawurlencode($tk['maTaiKhoan'])) ?>">Hủy bỏ</a>
    </form>
</section>
<?php endif; ?>

<div class="dash-panels ui-two">
<section class="panel">
    <div class="panel-heading"><div><h2>Thông tin và vai trò</h2><p>Tên đăng nhập không thay đổi được.</p></div></div>
    <form method="post" class="acc-form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="ma" value="<?= e($tk['maTaiKhoan']) ?>">
        <div class="field"><label for="acc-hoten">Họ và tên <span>*</span></label><input id="acc-hoten" name="hoTen" value="<?= e($f['hoTen'] ?? '') ?>" maxlength="100"></div>
        <?php $oVaiTro($f, $canBo); ?>
        <div class="ui-actions"><button class="btn btn-primary" type="submit" name="action" value="sua">✓ Lưu thay đổi</button></div>
    </form>
</section>
<div class="acc-side">
<section class="panel">
    <div class="panel-heading"><div><h2>Đặt lại mật khẩu</h2><p>Dùng khi người dùng quên mật khẩu. Tạm khóa do sai mật khẩu cũng được xóa.</p></div></div>
    <form method="post" class="acc-form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="ma" value="<?= e($tk['maTaiKhoan']) ?>">
        <div class="field"><label for="acc-mk">Mật khẩu mới <span>*</span></label><input id="acc-mk" name="matKhau" type="password" autocomplete="new-password" placeholder="Ít nhất 8 ký tự"></div>
        <div class="field"><label for="acc-mk2">Nhập lại mật khẩu mới <span>*</span></label><input id="acc-mk2" name="nhapLai" type="password" autocomplete="new-password"></div>
        <div class="ui-actions"><button class="btn btn-outline" type="submit" name="action" value="dat_lai_mk">Đặt lại mật khẩu</button></div>
    </form>
</section>
<section class="panel">
    <div class="panel-heading"><div><h2>Trạng thái tài khoản</h2><p><?= $ttHienThi === 'Hoạt động' ? 'Tài khoản đang đăng nhập được.' : ($ttHienThi === 'Tạm khóa' ? 'Đang tạm khóa do sai mật khẩu nhiều lần.' : 'Tài khoản đang bị khóa.') ?></p></div></div>
    <?php if ($ttHienThi !== 'Hoạt động'): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="ma" value="<?= e($tk['maTaiKhoan']) ?>"><button class="btn btn-primary" type="submit" name="action" value="mo_khoa">Mở khóa tài khoản</button></form>
    <?php elseif ($laMinh): ?>
    <p class="muted">Không thể khóa tài khoản đang đăng nhập.</p>
    <?php else: ?>
    <a class="btn btn-outline acc-btn-lock" href="<?= e($baseUrl . '?ma=' . rawurlencode($tk['maTaiKhoan']) . '&khoa=1') ?>">Khóa tài khoản</a>
    <?php endif; ?>
</section>
</div>
</div>
<?php endif; ?>

<?php else: /* ---------- Danh sách ---------- */
    $pageUrl = static fn(array $thay = []): string => $baseUrl . '?' . http_build_query(array_filter(array_merge(['q' => $q, 'vai_tro' => $locVaiTro, 'trang_thai' => $locTrangThai, 'per' => $kichThuoc === 10 ? '' : $kichThuoc], $thay), static fn($v) => $v !== '' && $v !== null)); ?>
<section class="panel table-panel">
    <div class="table-toolbar">
        <div class="table-title"><h2>Danh sách tài khoản người dùng</h2><p><?= (int)$ds['total'] ?> tài khoản phù hợp. Bấm “Chi tiết” để cập nhật, khóa hoặc đặt lại mật khẩu.</p></div>
        <div class="toolbar-right"><a class="btn btn-primary" href="<?= e($baseUrl . '?them=1') ?>">+ Thêm tài khoản</a></div>
    </div>
    <form class="acc-filter" method="get" action="<?= e($baseUrl) ?>">
        <div class="field"><label for="acc-q">Tìm kiếm</label><input id="acc-q" name="q" value="<?= e($q) ?>" placeholder="Tên đăng nhập, họ tên hoặc mã tài khoản"></div>
        <div class="field"><label for="acc-loc-vt">Vai trò</label><select id="acc-loc-vt" name="vai_tro"><option value="">Tất cả vai trò</option><?php foreach (tk_thu_tu_vai_tro() as $ma => $ten): ?><option value="<?= e($ma) ?>"<?= $locVaiTro === $ma ? ' selected' : '' ?>><?= e($ten) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="acc-loc-tt">Trạng thái</label><select id="acc-loc-tt" name="trang_thai"><option value="">Tất cả</option><option value="hoat-dong"<?= $locTrangThai === 'hoat-dong' ? ' selected' : '' ?>>Đang hoạt động</option><option value="bi-khoa"<?= $locTrangThai === 'bi-khoa' ? ' selected' : '' ?>>Bị khóa / tạm khóa</option></select></div>
        <div class="field"><label for="acc-per">Mỗi trang</label><select id="acc-per" name="per"><?php foreach (TK_KICH_THUOC_TRANG as $n): ?><option value="<?= $n ?>"<?= $kichThuoc === $n ? ' selected' : '' ?>><?= $n ?> dòng</option><?php endforeach; ?></select></div>
        <div class="acc-filter-actions"><button class="btn btn-primary" type="submit">Lọc</button><?php if ($q !== '' || $locVaiTro !== '' || $locTrangThai !== ''): ?><a class="btn btn-outline" href="<?= e($baseUrl) ?>">Bỏ lọc</a><?php endif; ?></div>
    </form>
    <?php if (!$ds['rows']): ?><p class="acc-empty">Không có tài khoản phù hợp.</p><?php else: ?>
    <div class="table-scroll"><table class="data-table acc-table">
        <thead><tr><th>Tài khoản</th><th>Họ tên &amp; liên kết</th><th>Vai trò</th><th>Đăng nhập gần nhất</th><th>Trạng thái</th><th><span class="sr-only">Thao tác</span></th></tr></thead>
        <tbody><?php foreach ($ds['rows'] as $r): ?>
            <tr>
                <td><strong><?= e($r['tenDangNhap']) ?></strong><small class="acc-sub"><?= e($r['maTaiKhoan']) ?></small></td>
                <td><?= e($r['hoTen']) ?><small class="acc-sub"><?= $r['maCanBo'] ? 'Cán bộ ' . e($r['maCanBo']) . ($r['email'] ? ' · ' . e($r['email']) : '') : ($r['maThiSinh'] ? 'Thí sinh ' . e($r['maThiSinh']) : 'Không liên kết') ?></small></td>
                <td><?= $nhanVaiTro((string)$r['vaiTro']) ?></td>
                <td><?= e(ui_fmt_time($r['lanDangNhapCuoi'])) ?></td>
                <td><?= $nhanTrangThai($r) ?></td>
                <td><a class="btn btn-outline btn-sm" href="<?= e($baseUrl . '?ma=' . rawurlencode($r['maTaiKhoan'])) ?>">Chi tiết</a></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <nav class="table-bottom acc-pager" aria-label="Phân trang">
        <span>Hiển thị <?= $ds['offset'] + 1 ?>–<?= $ds['offset'] + count($ds['rows']) ?> / <?= (int)$ds['total'] ?></span>
        <div class="acc-pages">
            <?php if ($ds['page'] > 1): ?><a href="<?= e($pageUrl(['page' => $ds['page'] - 1])) ?>" rel="prev" aria-label="Trang trước">‹</a><?php endif; ?>
            <?php for ($i = 1; $i <= $ds['pages']; $i++): ?>
                <?php if ($i === $ds['page']): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= e($pageUrl(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
            <?php if ($ds['page'] < $ds['pages']): ?><a href="<?= e($pageUrl(['page' => $ds['page'] + 1])) ?>" rel="next" aria-label="Trang sau">›</a><?php endif; ?>
        </div>
    </nav>
    <?php endif; ?>
</section>

<section class="panel table-panel acc-gap">
    <div class="table-toolbar"><div class="table-title"><h2>Phân quyền theo vai trò</h2><p>10 vai trò của hệ thống và phạm vi chức năng. Bấm số tài khoản để lọc danh sách.</p></div></div>
    <div class="table-scroll"><table class="data-table acc-roles">
        <thead><tr><th>Vai trò</th><th>Phạm vi chức năng</th><th>Tài khoản</th></tr></thead>
        <tbody><?php foreach (tk_thu_tu_vai_tro() as $ma => $ten): ?>
            <tr><td><?= $nhanVaiTro($ma) ?><small class="acc-sub"><?= e($ma) ?></small></td><td><?= e(TK_MO_TA_VAI_TRO[$ma]) ?></td>
                <td><a href="<?= e($baseUrl . '?vai_tro=' . $ma) ?>"><?= (int)($demVaiTro[$ma] ?? 0) ?></a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/footer.php';
