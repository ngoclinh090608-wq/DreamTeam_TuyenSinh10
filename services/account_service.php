<?php
declare(strict_types=1);
/**
 * Quản lý tài khoản người dùng (Quản trị viên hệ thống).
 * Bảng dùng: TaiKhoan (đọc/ghi), CanBo, ThiSinh (kiểm tra liên kết).
 * Không xóa tài khoản: các bảng nghiệp vụ còn lưu dấu vết người thao tác, nên ngừng sử dụng bằng cách khóa.
 */
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/permissions.php';
require_once __DIR__ . '/business_exception.php';
require_once __DIR__ . '/auth_service.php';

const TK_KICH_THUOC_TRANG = [10, 20, 50];

/** Mô tả phạm vi chức năng của từng vai trò (hiển thị ở bảng phân quyền). */
const TK_MO_TA_VAI_TRO = [
    'QUAN_TRI'       => 'Quản lý tài khoản, khóa/mở khóa, đặt lại mật khẩu; theo dõi hoạt động đăng nhập.',
    'BAN_TUYEN_SINH' => 'Thông tin tuyển sinh, trường học, hồ sơ và SBD (UC03), Hội đồng thi (UC10), công bố điểm (UC15), phê duyệt kết quả (UC22), thống kê (UC21).',
    'HD_TUYEN_SINH'  => 'Quản lý nguyện vọng, xét tuyển (UC17), nhập học (UC19–UC20), công bố kết quả tuyển sinh (UC22).',
    'HD_RA_DE'       => 'Xem kỳ thi, môn thi và phân công ra đề.',
    'HD_COI_THI'     => 'Phòng thi (UC06–UC07), phân công coi thi (UC11), xem phân công ra đề (UC08).',
    'CAT_PHACH'      => 'Tra cứu lô bài thi, mã phách (UC09).',
    'HD_CHAM_THI'    => 'Nhập điểm (UC05), lịch sử chỉnh sửa (UC12), cập nhật điểm (UC13), thống kê chấm thi (UC14).',
    'HD_PHUC_KHAO'   => 'Quản lý kết quả phúc khảo (UC16).',
    'GVCN'           => 'Hồ sơ học sinh lớp 9 của lớp chủ nhiệm.',
    'HOC_SINH'       => 'Xem thông tin tuyển sinh (UC01), đăng ký nguyện vọng (UC02), xem kết quả (UC04), gửi yêu cầu phúc khảo (UC18), xác nhận nhập học.',
];

/** Trạng thái hiển thị: Hoạt động / Tạm khóa (sai mật khẩu nhiều lần) / Bị khóa. */
function tk_trang_thai_hien_thi(array $tk): string {
    if (($tk['trangThai'] ?? '') !== 'Hoạt động') return 'Bị khóa';
    if (!empty($tk['khoaDen']) && strtotime((string)$tk['khoaDen']) > time()) return 'Tạm khóa';
    return 'Hoạt động';
}

/** Danh sách có lọc + phân trang. */
function tk_danh_sach(string $q, string $vaiTro, string $trangThai, int $trang, int $kichThuoc): array {
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(t.tenDangNhap LIKE ? OR t.hoTen LIKE ? OR t.maTaiKhoan LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
    }
    if ($vaiTro !== '' && isset(VAI_TRO[$vaiTro])) { $where[] = 't.vaiTro = ?'; $params[] = $vaiTro; }
    if ($trangThai === 'hoat-dong') $where[] = "t.trangThai = 'Hoạt động' AND (t.khoaDen IS NULL OR t.khoaDen <= NOW())";
    elseif ($trangThai === 'bi-khoa') $where[] = "(t.trangThai <> 'Hoạt động' OR t.khoaDen > NOW())";
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $st = db()->prepare('SELECT COUNT(*) FROM TaiKhoan t' . $w);
    $st->execute($params);
    $tong = (int)$st->fetchColumn();
    $soTrang = max(1, (int)ceil($tong / $kichThuoc));
    $trang = min(max(1, $trang), $soTrang);
    $offset = ($trang - 1) * $kichThuoc;
    $st = db()->prepare('SELECT t.maTaiKhoan, t.tenDangNhap, t.hoTen, t.vaiTro, t.maCanBo, t.maThiSinh, t.trangThai, t.khoaDen, t.lanDangNhapCuoi,
            cb.email, cb.soDienThoai
        FROM TaiKhoan t LEFT JOIN CanBo cb ON cb.maCanBo = t.maCanBo' . $w . '
        ORDER BY FIELD(t.vaiTro, ' . implode(',', array_fill(0, count(VAI_TRO), '?')) . '), t.tenDangNhap
        LIMIT ' . $kichThuoc . ' OFFSET ' . $offset);
    $st->execute(array_merge($params, array_keys(tk_thu_tu_vai_tro())));
    return ['rows' => $st->fetchAll(), 'total' => $tong, 'page' => $trang, 'pages' => $soTrang, 'offset' => $offset];
}

/** Thứ tự vai trò khi hiển thị (quản trị trước, học sinh cuối). */
function tk_thu_tu_vai_tro(): array {
    $thuTu = ['QUAN_TRI', 'BAN_TUYEN_SINH', 'HD_TUYEN_SINH', 'HD_RA_DE', 'HD_COI_THI', 'CAT_PHACH', 'HD_CHAM_THI', 'HD_PHUC_KHAO', 'GVCN', 'HOC_SINH'];
    $kq = [];
    foreach ($thuTu as $ma) $kq[$ma] = VAI_TRO[$ma];
    return $kq;
}

/** Số tài khoản theo vai trò. */
function tk_dem_theo_vai_tro(): array {
    return db()->query('SELECT vaiTro, COUNT(*) n FROM TaiKhoan GROUP BY vaiTro')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function tk_lay(string $ma): ?array {
    $st = db()->prepare('SELECT t.maTaiKhoan, t.tenDangNhap, t.hoTen, t.vaiTro, t.maCanBo, t.maThiSinh, t.trangThai, t.soLanSai, t.khoaDen, t.lanDangNhapCuoi, t.ngayTao,
            cb.hoTen tenCanBo, ts.hoTen tenThiSinh
        FROM TaiKhoan t LEFT JOIN CanBo cb ON cb.maCanBo = t.maCanBo LEFT JOIN ThiSinh ts ON ts.maThiSinh = t.maThiSinh
        WHERE t.maTaiKhoan = ?');
    $st->execute([$ma]);
    return $st->fetch() ?: null;
}

/** Cán bộ để chọn liên kết (kèm tài khoản đang gắn, nếu có). */
function tk_ds_can_bo(): array {
    return db()->query('SELECT cb.maCanBo, cb.hoTen, cb.chucVu, t.tenDangNhap FROM CanBo cb LEFT JOIN TaiKhoan t ON t.maCanBo = cb.maCanBo ORDER BY cb.maCanBo')->fetchAll();
}

/** Số tài khoản Quản trị còn hoạt động, trừ tài khoản $tru. */
function tk_so_quan_tri_khac(string $tru): int {
    $st = db()->prepare("SELECT COUNT(*) FROM TaiKhoan WHERE vaiTro = 'QUAN_TRI' AND trangThai = 'Hoạt động' AND maTaiKhoan <> ?");
    $st->execute([$tru]);
    return (int)$st->fetchColumn();
}

/** Kiểm tra dữ liệu chung khi thêm/sửa; trả về [hoTen, vaiTro, maCanBo, maThiSinh] đã chuẩn hóa. */
function tk_kiem_tra(array $in, ?string $maHienTai, array &$loi): array {
    $hoTen = trim((string)($in['hoTen'] ?? ''));
    $vaiTro = (string)($in['vaiTro'] ?? '');
    $maCanBo = trim((string)($in['maCanBo'] ?? ''));
    $maThiSinh = strtoupper(trim((string)($in['maThiSinh'] ?? '')));
    if ($hoTen === '') $loi[] = 'Vui lòng nhập họ và tên.';
    elseif (mb_strlen($hoTen, 'UTF-8') > 100) $loi[] = 'Họ và tên tối đa 100 ký tự.';
    if (!isset(VAI_TRO[$vaiTro])) $loi[] = 'Vui lòng chọn vai trò hợp lệ.';
    if ($vaiTro === 'HOC_SINH') {
        $maCanBo = '';
        if ($maThiSinh === '') $loi[] = 'Tài khoản học sinh phải gắn với một mã thí sinh.';
        else {
            $st = db()->prepare('SELECT ts.maThiSinh, t.maTaiKhoan FROM ThiSinh ts LEFT JOIN TaiKhoan t ON t.maThiSinh = ts.maThiSinh AND t.maTaiKhoan <> ? WHERE ts.maThiSinh = ?');
            $st->execute([(string)$maHienTai, $maThiSinh]);
            $r = $st->fetch();
            if (!$r) $loi[] = 'Không tìm thấy thí sinh có mã ' . $maThiSinh . '.';
            elseif ($r['maTaiKhoan'] !== null) $loi[] = 'Thí sinh ' . $maThiSinh . ' đã có tài khoản khác.';
        }
    } else {
        $maThiSinh = '';
        if ($maCanBo !== '') {
            $st = db()->prepare('SELECT cb.maCanBo, t.maTaiKhoan FROM CanBo cb LEFT JOIN TaiKhoan t ON t.maCanBo = cb.maCanBo AND t.maTaiKhoan <> ? WHERE cb.maCanBo = ?');
            $st->execute([(string)$maHienTai, $maCanBo]);
            $r = $st->fetch();
            if (!$r) $loi[] = 'Không tìm thấy cán bộ có mã ' . $maCanBo . '.';
            elseif ($r['maTaiKhoan'] !== null) $loi[] = 'Cán bộ ' . $maCanBo . ' đã gắn với tài khoản khác.';
        }
    }
    return [$hoTen, $vaiTro, $maCanBo !== '' ? $maCanBo : null, $maThiSinh !== '' ? $maThiSinh : null];
}

function tk_kiem_tra_mat_khau(string $mk, string $nhapLai, array &$loi): void {
    if (mb_strlen($mk, 'UTF-8') < DN_MAT_KHAU_TOI_THIEU) $loi[] = 'Mật khẩu phải có ít nhất ' . DN_MAT_KHAU_TOI_THIEU . ' ký tự.';
    if ($mk !== $nhapLai) $loi[] = 'Nhập lại mật khẩu không khớp.';
}

/** Mã tài khoản mới dạng TKnn (tiếp theo số lớn nhất đang có). */
function tk_ma_moi(): string {
    $max = (int)db()->query("SELECT COALESCE(MAX(CAST(SUBSTRING(maTaiKhoan, 3) AS UNSIGNED)), 0) FROM TaiKhoan WHERE maTaiKhoan REGEXP '^TK[0-9]+$'")->fetchColumn();
    return 'TK' . str_pad((string)($max + 1), 2, '0', STR_PAD_LEFT);
}

/** Thêm tài khoản; trả về mã tài khoản mới. */
function tk_tao(array $in): string {
    $loi = [];
    $ten = trim((string)($in['tenDangNhap'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $ten)) $loi[] = 'Tên đăng nhập gồm 3–50 ký tự: chữ không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.';
    else {
        $st = db()->prepare('SELECT 1 FROM TaiKhoan WHERE tenDangNhap = ?');
        $st->execute([$ten]);
        if ($st->fetchColumn()) $loi[] = 'Tên đăng nhập "' . $ten . '" đã tồn tại.';
    }
    [$hoTen, $vaiTro, $maCanBo, $maThiSinh] = tk_kiem_tra($in, null, $loi);
    tk_kiem_tra_mat_khau((string)($in['matKhau'] ?? ''), (string)($in['nhapLai'] ?? ''), $loi);
    if ($loi) throw new BusinessException('Không thể thêm tài khoản. Vui lòng kiểm tra lại thông tin.', $loi);
    $ma = tk_ma_moi();
    db()->prepare("INSERT INTO TaiKhoan (maTaiKhoan, tenDangNhap, matKhau, hoTen, vaiTro, maCanBo, maThiSinh, trangThai) VALUES (?, ?, ?, ?, ?, ?, ?, 'Hoạt động')")
        ->execute([$ma, $ten, password_hash((string)$in['matKhau'], PASSWORD_DEFAULT), $hoTen, $vaiTro, $maCanBo, $maThiSinh]);
    return $ma;
}

/** Cập nhật họ tên, vai trò, liên kết. Không tự bỏ quyền quản trị của chính mình. */
function tk_cap_nhat(string $ma, array $in, array $nguoiThucHien): void {
    $tk = tk_lay($ma);
    if (!$tk) throw new BusinessException('Không tìm thấy tài khoản.');
    $loi = [];
    [$hoTen, $vaiTro, $maCanBo, $maThiSinh] = tk_kiem_tra($in, $ma, $loi);
    if ($tk['vaiTro'] === 'QUAN_TRI' && $vaiTro !== 'QUAN_TRI') {
        if ($ma === $nguoiThucHien['maTaiKhoan']) $loi[] = 'Không thể tự bỏ vai trò Quản trị của tài khoản đang đăng nhập.';
        elseif (tk_so_quan_tri_khac($ma) === 0) $loi[] = 'Hệ thống phải còn ít nhất một tài khoản Quản trị đang hoạt động.';
    }
    if ($loi) throw new BusinessException('Không thể cập nhật tài khoản. Vui lòng kiểm tra lại thông tin.', $loi);
    db()->prepare('UPDATE TaiKhoan SET hoTen = ?, vaiTro = ?, maCanBo = ?, maThiSinh = ? WHERE maTaiKhoan = ?')
        ->execute([$hoTen, $vaiTro, $maCanBo, $maThiSinh, $ma]);
}

/** Khóa tài khoản (không khóa chính mình, không khóa Quản trị cuối cùng). */
function tk_khoa(string $ma, array $nguoiThucHien): void {
    $tk = tk_lay($ma);
    if (!$tk) throw new BusinessException('Không tìm thấy tài khoản.');
    if ($ma === $nguoiThucHien['maTaiKhoan']) throw new BusinessException('Không thể khóa tài khoản đang đăng nhập.');
    if ($tk['trangThai'] !== 'Hoạt động') throw new BusinessException('Tài khoản ' . $tk['tenDangNhap'] . ' đã bị khóa trước đó.');
    if ($tk['vaiTro'] === 'QUAN_TRI' && tk_so_quan_tri_khac($ma) === 0) throw new BusinessException('Hệ thống phải còn ít nhất một tài khoản Quản trị đang hoạt động.');
    db()->prepare("UPDATE TaiKhoan SET trangThai = 'Bị khóa' WHERE maTaiKhoan = ?")->execute([$ma]);
}

/** Mở khóa: kích hoạt lại và xóa tạm khóa do sai mật khẩu. */
function tk_mo_khoa(string $ma): void {
    $tk = tk_lay($ma);
    if (!$tk) throw new BusinessException('Không tìm thấy tài khoản.');
    if (tk_trang_thai_hien_thi($tk) === 'Hoạt động') throw new BusinessException('Tài khoản ' . $tk['tenDangNhap'] . ' đang hoạt động, không cần mở khóa.');
    db()->prepare("UPDATE TaiKhoan SET trangThai = 'Hoạt động', soLanSai = 0, khoaDen = NULL WHERE maTaiKhoan = ?")->execute([$ma]);
}

/** Đặt lại mật khẩu (quản trị đặt mật khẩu mới, không cần mật khẩu cũ); đồng thời xóa tạm khóa. */
function tk_dat_lai_mat_khau(string $ma, string $mk, string $nhapLai): void {
    if (!tk_lay($ma)) throw new BusinessException('Không tìm thấy tài khoản.');
    $loi = [];
    tk_kiem_tra_mat_khau($mk, $nhapLai, $loi);
    if ($loi) throw new BusinessException('Không thể đặt lại mật khẩu.', $loi);
    db()->prepare('UPDATE TaiKhoan SET matKhau = ?, soLanSai = 0, khoaDen = NULL WHERE maTaiKhoan = ?')
        ->execute([password_hash($mk, PASSWORD_DEFAULT), $ma]);
}
