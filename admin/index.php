<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth.php';
$account = require_module('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once dirname(__DIR__) . '/services/student_profile.php';
    if (!has_role($account, ['HOC_SINH']) || !csrf_verify()) {
        http_response_code(403);
        flash_set('error', 'Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.');
    } else {
        try {
            student_profile_save($account, $_POST, isset($_FILES['anhHoSo']) && is_array($_FILES['anhHoSo']) ? $_FILES['anhHoSo'] : null);
            flash_set('success', 'Đã lưu thông tin hồ sơ bổ sung.');
        } catch (BusinessException $e) {
            flash_set('error', $e->getMessage());
        } catch (PDOException $e) {
            error_log('student profile save: '.$e->getCode());
            flash_set('error', $e->getCode() === '23000' ? 'Số định danh đã được sử dụng hoặc dữ liệu liên kết không hợp lệ.' : 'Không thể lưu hồ sơ lúc này. Dữ liệu trước đó được giữ nguyên.');
        } catch (Throwable $e) {
            error_log('student profile save failed: '.get_class($e));
            flash_set('error', 'Không thể lưu hồ sơ lúc này. Vui lòng thử lại.');
        }
    }
    header('Location: '.url('admin/'), true, 303);
    exit;
}
if (has_role($account, ['QUAN_TRI'])) {
    require_once dirname(__DIR__) . '/config/database.php';
    $activity = ($_GET['muc'] ?? '') === 'hoat-dong';
    $rows = [];
    $loadError = false;
    try {
        $sql = $activity
            ? 'SELECT tenDangNhap, hoTen, lanDangNhapCuoi FROM TaiKhoan WHERE lanDangNhapCuoi IS NOT NULL ORDER BY lanDangNhapCuoi DESC, tenDangNhap'
            : 'SELECT tenDangNhap, hoTen, vaiTro, trangThai FROM TaiKhoan ORDER BY vaiTro, tenDangNhap';
        $rows = db()->query($sql)->fetchAll();
    } catch (PDOException $exception) {
        error_log('admin account list: ' . $exception->getMessage());
        $loadError = true;
    }
    $page_title = 'Quản trị hệ thống';
    $layout = 'dashboard';
    $active = 'admin';
    require dirname(__DIR__) . '/includes/header.php';
    ?>
    <div class="page-head"><h1>Quản trị hệ thống</h1></div>
    <nav class="ui-tabs" aria-label="Chức năng quản trị">
        <a href="<?= e(url('admin/')) ?>"<?= $activity ? '' : ' class="is-active" aria-current="page"' ?>>Quản lý tài khoản người dùng</a>
        <a href="<?= e(url('admin/?muc=hoat-dong')) ?>"<?= $activity ? ' class="is-active" aria-current="page"' : '' ?>>Theo dõi hoạt động hệ thống</a>
    </nav>
    <section class="panel table-panel">
        <div class="panel-heading"><h2><?= $activity ? 'Đăng nhập gần nhất theo tài khoản' : 'Danh sách tài khoản người dùng' ?></h2></div>
        <?php if ($loadError): ?>
            <p role="alert">Không tải được dữ liệu. Vui lòng thử lại sau.</p>
        <?php elseif (!$rows): ?>
            <p><?= $activity ? 'Chưa ghi nhận đăng nhập.' : 'Chưa có tài khoản.' ?></p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead><tr><th>Tên đăng nhập</th><th>Họ và tên</th>
                        <?php if ($activity): ?><th>Lần đăng nhập gần nhất</th>
                        <?php else: ?><th>Vai trò</th><th>Trạng thái</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['tenDangNhap']) ?></td>
                                <td><?= e($row['hoTen']) ?></td>
                                <?php if ($activity): ?>
                                    <td><?= e($row['lanDangNhapCuoi']) ?></td>
                                <?php else: ?>
                                    <td><?= e(ten_vai_tro($row['vaiTro'])) ?></td>
                                    <td><?= e((string)$row['trangThai']) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php
    require dirname(__DIR__) . '/includes/footer.php';
    return;
}

render_module('admin');
