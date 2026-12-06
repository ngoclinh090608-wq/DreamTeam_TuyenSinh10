<?php
declare(strict_types=1);
/**
 * Nghiệp vụ quản lý phòng thi, phân phòng thi và phân công ra đề thi (UC06, UC07, UC08).
 * Bảng dùng: KyThi, DotTuyenSinh, NguyenVong, QuyDinhNguyenVong, MonThi, DiemThi, PhongThi, PhanPhongThi, ThiSinh, TruongTHCS, TruongTHPT, PhanCongRaDe, CanBo.
 * Tên hàm bám theo thiết kế lớp trong báo cáo Tuần 07; câu thông báo bám nguyên văn Test Case Tuần 04.
 */
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/business_exception.php';
require_once dirname(__DIR__) . '/includes/permissions.php';

// ---------- Câu thông báo theo Test Case Tuần 04 ----------
// UC06: Tạo thông tin phòng thi
const EXAM_TB_PHONG_THANH_CONG = 'Tạo thông tin phòng thi thành công.';
const EXAM_TB_PHONG_KHONG_HOP_LE = 'Thông tin phòng thi không hợp lệ.';
const EXAM_TB_PHONG_TRUNG = 'Thông tin phòng thi bị trùng.';
const EXAM_TB_LOI_LUU_PHONG = 'Không thể lưu thông tin phòng thi.';
const EXAM_TB_XOA_PHONG_THANH_CONG = 'Xóa phòng thi thành công.';
const EXAM_TB_KHONG_THE_XOA_PHONG = 'Không thể xóa phòng thi đã có thí sinh được phân phòng.';

// UC07: Phân phòng thi cho thí sinh
const EXAM_TB_PHAN_PHONG_THANH_CONG = 'Phân phòng thi thành công.';
const EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG = 'Chưa đủ điều kiện phân phòng.';
const EXAM_TB_SUC_CHUA_KHONG_DU = 'Sức chứa phòng thi không đủ.';
const EXAM_TB_DIEM_THI_KHONG_PHU_HOP = 'Điểm thi không phù hợp với trường đăng ký nguyện vọng 1.';
const EXAM_TB_LOI_LUU_PHAN_PHONG = 'Không thể lưu kết quả phân phòng.';
const EXAM_TB_CHUYEN_PHONG_THANH_CONG = 'Chuyển phòng thi cho thí sinh thành công.';
const EXAM_TB_HUY_PHAN_PHONG_THANH_CONG = 'Hủy phân phòng thi cho thí sinh thành công.';

// UC08: Xem phân công ra đề thi
const EXAM_TB_CHUA_CO_PHAN_CONG_RA_DE = 'Chưa có phân công ra đề thi.';
const EXAM_TB_KHONG_DU_QUYEN = 'Không đủ quyền truy cập.';
const EXAM_TB_LOI_TAI_PHAN_CONG = 'Không thể lấy thông tin tại thời điểm hiện tại.';

final class ExamException extends BusinessException {}

// =============================================================================
// DANH MỤC DÙNG CHUNG
// =============================================================================

function exam_ds_ky_thi(): array {
    return db()->query('SELECT maKyThi, tenKyThi, thoiGianKetThuc, maDot FROM KyThi ORDER BY maKyThi DESC')->fetchAll();
}

function exam_ds_diem_thi(string $maKyThi = '', bool $chiTruongNV1 = false): array {
    $sql = 'SELECT d.maDiemThi, d.tenDiemThi, d.maKyThi, d.maTruongTHCS, d.maTruongTHPT,
                   k.tenKyThi, p.tenTruongTHPT, CONCAT(p.tenTruongTHPT, " — ", d.tenDiemThi) AS tenTruongVaDiemThi,
                   COALESCE(c.tenTruongTHCS, p.tenTruongTHPT, "") AS tenTruongDatDiem,
                   COALESCE(c.maKhuVuc, p.maKhuVuc, "") AS maKhuVuc
            FROM DiemThi d
            JOIN KyThi k ON k.maKyThi = d.maKyThi
            LEFT JOIN TruongTHCS c ON c.maTruongTHCS = d.maTruongTHCS
            LEFT JOIN TruongTHPT p ON p.maTruongTHPT = d.maTruongTHPT';
    $where = []; $params = [];
    if ($maKyThi !== '') { $where[] = 'd.maKyThi = ?'; $params[] = $maKyThi; }
    if ($chiTruongNV1) $where[] = 'd.maTruongTHPT IS NOT NULL';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $st = db()->prepare($sql . ' ORDER BY p.tenTruongTHPT, d.maDiemThi');
    $st->execute($params);
    return $st->fetchAll();
}

/** Choices include existing sites and one explicit new-site option per registered school. */
function exam_ds_diem_tao_phong(string $maKyThi): array {
    $st = db()->prepare('SELECT DISTINCT
        COALESCE(d.maDiemThi, CONCAT("truong:", p.maTruongTHPT)) AS giaTri,
        CONCAT(p.tenTruongTHPT, " — ", COALESCE(d.tenDiemThi, "Tạo điểm thi mới")) AS nhan
        FROM KyThi k JOIN DotTuyenSinh dot ON dot.maDot = k.maDot
        JOIN QuyDinhNguyenVong q ON q.namTuyenSinh = dot.namTuyenSinh
        JOIN NguyenVong nv ON nv.maQuyDinh = q.maQuyDinh AND nv.thuTuNguyenVong = 1
        JOIN ThiSinh t ON t.maThiSinh = nv.maThiSinh AND t.dieuKienDuThi = 1 AND t.trangThaiDangKyDuThi = "Đã duyệt"
        JOIN TruongTHPT p ON p.maTruongTHPT = nv.maTruongTHPT
        LEFT JOIN DiemThi d ON d.maTruongTHPT = p.maTruongTHPT AND d.maKyThi = k.maKyThi
        WHERE k.maKyThi = ? ORDER BY nhan');
    $st->execute([$maKyThi]); return $st->fetchAll();
}

/** Prepare NV1 high-school sites and enough new 30-seat rooms; preserve existing data. */
function exam_tao_diem_thi_theo_nv1(string $maKyThi, string $diemDaChon): array {
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT maKyThi FROM KyThi WHERE maKyThi = ? FOR UPDATE');
        $lock->execute([$maKyThi]);
        if (!$lock->fetchColumn()) throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, ['Vui lòng chọn kỳ thi hợp lệ.']);
        if ($diemDaChon === '') throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, ['Vui lòng chọn một điểm thi cần tạo phòng.']);
        $siteChosen = null;
        if (str_starts_with($diemDaChon, 'truong:')) {
            $schoolChosen = substr($diemDaChon, 7);
        } else {
            $siteChosen = layThongTinDiemThi($diemDaChon, $maKyThi);
            exam_kiem_tra_truong_diem_thi($siteChosen);
            $schoolChosen = $siteChosen['maTruongTHPT'];
        }
        $st = $pdo->prepare('SELECT p.maTruongTHPT, p.tenTruongTHPT, COUNT(*) AS soThiSinh
            FROM KyThi k JOIN DotTuyenSinh dot ON dot.maDot = k.maDot
            JOIN QuyDinhNguyenVong q ON q.namTuyenSinh = dot.namTuyenSinh
            JOIN NguyenVong nv ON nv.maQuyDinh = q.maQuyDinh AND nv.thuTuNguyenVong = 1
            JOIN ThiSinh t ON t.maThiSinh = nv.maThiSinh AND t.dieuKienDuThi = 1 AND t.trangThaiDangKyDuThi = "Đã duyệt"
            JOIN TruongTHPT p ON p.maTruongTHPT = nv.maTruongTHPT WHERE k.maKyThi = ? AND p.maTruongTHPT = ? GROUP BY p.maTruongTHPT, p.tenTruongTHPT ORDER BY p.maTruongTHPT');
        $st->execute([$maKyThi, $schoolChosen]); $schools = $st->fetchAll();
        if (!$schools) throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, ['Kỳ thi chưa có thí sinh đủ điều kiện đăng ký nguyện vọng 1.']);
        $find = $pdo->prepare('SELECT maDiemThi FROM DiemThi WHERE maKyThi = ? AND maTruongTHPT = ? ORDER BY maDiemThi');
        $insert = $pdo->prepare('INSERT INTO DiemThi (maDiemThi, tenDiemThi, maTruongTHCS, maTruongTHPT, maKyThi) VALUES (?, ?, NULL, ?, ?)');
        $n = 0; $soPhongMoi = 0;
        $insertRoom = $pdo->prepare('INSERT INTO PhongThi (maPhong, tenPhong, sucChua, maDiemThi) VALUES (?, ?, 30, ?)');
        foreach ($schools as $school) {
            $find->execute([$maKyThi, $school['maTruongTHPT']]);
            $siteIds = $siteChosen ? [$siteChosen['maDiemThi']] : $find->fetchAll(PDO::FETCH_COLUMN);
            // Exactly one target, even when a school has several exam sites.
            $siteIds = array_slice($siteIds, 0, 1);
            if (!$siteIds) {
                $id = 'NV1_' . substr(hash('sha256', $maKyThi . ':' . $school['maTruongTHPT']), 0, 16);
                $insert->execute([$id, 'Điểm thi ' . $school['tenTruongTHPT'], $school['maTruongTHPT'], $maKyThi]);
                $siteIds = [$id]; $n++;
            }
            $freeCapacity = 0;
            foreach ($siteIds as $siteId) {
                exam_doi_ma_phong_tu_sinh($siteId);
                $lockRooms = $pdo->prepare('SELECT maPhong, sucChua FROM PhongThi WHERE maDiemThi = ? ORDER BY maPhong FOR UPDATE');
                $lockRooms->execute([$siteId]);
                $existingRooms = $lockRooms->fetchAll();
                $reserved = array_count_values(array_column(layThiSinhKhongPhuHopDiemThi($siteId), 'maPhong'));
                foreach ($existingRooms as $room) $freeCapacity += max(0, (int)$room['sucChua'] - ($reserved[$room['maPhong']] ?? 0));
            }
            $cohort = count(layDanhSachThiSinhPhuHopDiemThi($maKyThi, $siteIds[0]));
            $needed = (int)ceil(max(0, $cohort - $freeCapacity) / 30);
            for ($i = 0; $i < $needed; $i++) {
                $roomId = sinhMaPhongTuDong($siteIds[0]);
                $insertRoom->execute([$roomId, 'Phòng ' . substr($roomId, 1), $siteIds[0]]);
                $soPhongMoi++;
            }
        }
        $pdo->commit(); return ['diemThi' => $n, 'phongThi' => $soPhongMoi, 'maDiemThi' => $siteIds[0]];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function exam_ds_phong_thi(string $maDiemThi = ''): array {
    $sql = 'SELECT p.maPhong, p.tenPhong, p.sucChua, p.maDiemThi, d.tenDiemThi, d.maKyThi,
                   COALESCE(daPhan.soLuong, 0) AS soLuongThiSinh
            FROM PhongThi p
            JOIN DiemThi d ON d.maDiemThi = p.maDiemThi
            LEFT JOIN (
                SELECT maPhong, COUNT(*) AS soLuong
                FROM PhanPhongThi
                WHERE trangThai = "Đã phân"
                GROUP BY maPhong
            ) daPhan ON daPhan.maPhong = p.maPhong';
    if ($maDiemThi !== '') {
        $st = db()->prepare($sql . ' WHERE p.maDiemThi = ? ORDER BY p.maPhong');
        $st->execute([$maDiemThi]);
        return $st->fetchAll();
    }
    return db()->query($sql . ' ORDER BY d.maDiemThi, p.maPhong')->fetchAll();
}

// =============================================================================
// UC06: TẠO THÔNG TIN PHÒNG THI (Ban Tuyển sinh Sở GD&ĐT)
// =============================================================================

/**
 * Bước 5: tự động sinh mã phòng tiếp theo cho một điểm thi (vd P101, P102 -> P103).
 * Mã phòng là khóa chính toàn hệ thống nên bỏ qua mã đã dùng ở điểm thi khác (8.1: sinh lại khi trùng).
 */
function sinhMaPhongTuDong(string $maDiemThi): string {
    $dt = layThongTinDiemThi($maDiemThi);
    exam_kiem_tra_truong_diem_thi($dt);
    $school = (string)$dt['maTruongTHPT'];
    if (preg_match('/^[0-9]{2}([0-9]{2})$/', $school, $m)) {
        // Mã trường dạng năm + số thứ tự (vd 2604): phòng theo số thứ tự trường -> P401, P402
        $number = (string)(int)$m[1];
    } elseif (preg_match('/([0-9]{1,8})$/', $school, $m)) {
        $number = (string)(int)$m[1];
    } else {
        $schools = db()->query('SELECT maTruongTHPT FROM TruongTHPT ORDER BY maTruongTHPT')->fetchAll(PDO::FETCH_COLUMN);
        $number = (string)(array_search($school, $schools, true) + 1);
    }
    $st = db()->prepare('SELECT 1 FROM PhongThi WHERE maPhong = ? OR (maDiemThi = ? AND tenPhong = ?) LIMIT 1');
    for ($index = 1; $index <= 9999; $index++) {
        $code = 'P' . $number . sprintf('%02d', $index);
        $st->execute([$code, $maDiemThi, 'Phòng ' . substr($code, 1)]);
        if (!$st->fetchColumn()) return $code;
    }
    throw new ExamException(EXAM_TB_LOI_LUU_PHONG, ['Không còn mã phòng trống cho trường đã chọn.']);
}

/** Rename only our old hashed codes, preserving foreign keys without disabling constraints.
 * The setup action owns the transaction; a failure rolls back all room/link changes.
 */
function exam_doi_ma_phong_tu_sinh(string $maDiemThi): void {
    $pdo = db();
    if (!$pdo->inTransaction()) throw new LogicException('Room code conversion requires a transaction.');
    $st = $pdo->prepare('SELECT * FROM PhongThi WHERE maDiemThi = ? ORDER BY maPhong FOR UPDATE');
    $st->execute([$maDiemThi]);
    foreach ($st->fetchAll() as $room) {
        if (!preg_match('/^R[a-f0-9]{10}_[0-9]+$/', $room['maPhong'])) continue;
        $newCode = sinhMaPhongTuDong($maDiemThi);
        $insert = $pdo->prepare('INSERT INTO PhongThi (maPhong, tenPhong, sucChua, maDiemThi) VALUES (?, ?, ?, ?)');
        $insert->execute([$newCode, 'Phòng ' . substr($newCode, 1), $room['sucChua'], $maDiemThi]);
        foreach (['PhanPhongThi', 'LoBaiThi', 'PhanCongCoiThi'] as $table) {
            $update = $pdo->prepare('UPDATE ' . $table . ' SET maPhong = ? WHERE maPhong = ?');
            $update->execute([$newCode, $room['maPhong']]);
        }
        $delete = $pdo->prepare('DELETE FROM PhongThi WHERE maPhong = ?');
        $delete->execute([$room['maPhong']]);
    }
}

/**
 * Kiểm tra tính hợp lệ và trùng lặp thông tin phòng thi.
 */
function kiemTraPhongThi(string $maDiemThi, string $maPhong, string $tenPhong, int $sucChua, ?string $maPhongCu = null): void {
    $maDiemThi = trim($maDiemThi);
    $maPhong = trim($maPhong);
    $tenPhong = trim($tenPhong);

    if ($maDiemThi === '' || $maPhong === '' || $tenPhong === '' || $sucChua <= 0) {
        throw new ExamException(EXAM_TB_PHONG_KHONG_HOP_LE, [
            'Mã điểm thi, mã phòng và tên phòng không được để trống.',
            'Sức chứa tối đa của phòng thi phải là số nguyên dương lớn hơn 0.',
        ]);
    }

    if (mb_strlen($maPhong, 'UTF-8') > 20 || mb_strlen($tenPhong, 'UTF-8') > 100) {
        throw new ExamException(EXAM_TB_PHONG_KHONG_HOP_LE, [
            'Mã phòng không vượt quá 20 ký tự, tên phòng không vượt quá 100 ký tự.',
        ]);
    }

    // Kiểm tra điểm thi tồn tại
    $st = db()->prepare('SELECT COUNT(*) FROM DiemThi WHERE maDiemThi = ?');
    $st->execute([$maDiemThi]);
    if ((int)$st->fetchColumn() === 0) {
        throw new ExamException(EXAM_TB_PHONG_KHONG_HOP_LE, ['Địa điểm thi không tồn tại trong hệ thống.']);
    }

    exam_kiem_tra_truong_diem_thi(layThongTinDiemThi($maDiemThi));

    // Kiểm tra trùng mã phòng trên toàn hệ thống (nếu thêm mới hoặc đổi mã)
    if ($maPhongCu === null || $maPhong !== $maPhongCu) {
        $st = db()->prepare('SELECT COUNT(*) FROM PhongThi WHERE maPhong = ?');
        $st->execute([$maPhong]);
        if ((int)$st->fetchColumn() > 0) {
            throw new ExamException(EXAM_TB_PHONG_TRUNG, ["Mã phòng thi '{$maPhong}' đã tồn tại trong hệ thống."]);
        }
    }

    // Kiểm tra trùng tên phòng trong cùng một điểm thi
    $sql = 'SELECT COUNT(*) FROM PhongThi WHERE maDiemThi = ? AND tenPhong = ?';
    $params = [$maDiemThi, $tenPhong];
    if ($maPhongCu !== null) {
        $sql .= ' AND maPhong <> ?';
        $params[] = $maPhongCu;
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    if ((int)$st->fetchColumn() > 0) {
        throw new ExamException(EXAM_TB_PHONG_TRUNG, ["Tên phòng '{$tenPhong}' đã tồn tại tại điểm thi này."]);
    }
}

/**
 * Lưu phòng thi mới vào CSDL (UC06).
 */
function luuPhongThi(string $maDiemThi, string $maPhong, string $tenPhong, int $sucChua): array {
    $maDiemThi = trim($maDiemThi);
    $maPhong = trim($maPhong);
    $tenPhong = trim($tenPhong);

    kiemTraPhongThi($maDiemThi, $maPhong, $tenPhong, $sucChua);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('INSERT INTO PhongThi (maPhong, tenPhong, sucChua, maDiemThi) VALUES (?, ?, ?, ?)');
        $st->execute([$maPhong, $tenPhong, $sucChua, $maDiemThi]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('luuPhongThi: ' . $e->getMessage());
        throw new ExamException(EXAM_TB_LOI_LUU_PHONG, ['Tạo phòng thi không thành công. Phòng thi mới không được ghi nhận.']);
    }

    return [
        'maPhong' => $maPhong,
        'tenPhong' => $tenPhong,
        'sucChua' => $sucChua,
        'maDiemThi' => $maDiemThi,
    ];
}

/**
 * Xóa phòng thi (chỉ cho phép xóa khi phòng chưa có thí sinh phân vào).
 */
function xoaPhongThi(string $maPhong): void {
    $maPhong = trim($maPhong);
    $st = db()->prepare('SELECT COUNT(*) FROM PhanPhongThi WHERE maPhong = ?');
    $st->execute([$maPhong]);
    if ((int)$st->fetchColumn() > 0) {
        throw new ExamException(EXAM_TB_KHONG_THE_XOA_PHONG, [
            "Phòng thi {$maPhong} đã có thí sinh được phân phòng, không thể xóa.",
        ]);
    }

    $st = db()->prepare('DELETE FROM PhongThi WHERE maPhong = ?');
    $st->execute([$maPhong]);
}

// =============================================================================
// UC07: PHÂN PHÒNG THI CHO THÍ SINH (Ban Tuyển sinh Sở GD&ĐT)
// =============================================================================

/**
 * Thông tin điểm thi kèm khu vực của trường đặt điểm thi. Kiểm tra điểm thi thuộc kỳ thi (nếu truyền kỳ thi).
 */
function layThongTinDiemThi(string $maDiemThi, string $maKyThi = ''): array {
    $st = db()->prepare('SELECT d.maDiemThi, d.tenDiemThi, d.maKyThi, d.maTruongTHPT, p.tenTruongTHPT, dot.namTuyenSinh,
                                COALESCE(c.maKhuVuc, p.maKhuVuc, "") AS maKhuVuc,
                                kv.tenKhuVuc
                         FROM DiemThi d
                         JOIN KyThi k ON k.maKyThi = d.maKyThi
                         JOIN DotTuyenSinh dot ON dot.maDot = k.maDot
                         LEFT JOIN TruongTHCS c ON c.maTruongTHCS = d.maTruongTHCS
                         LEFT JOIN TruongTHPT p ON p.maTruongTHPT = d.maTruongTHPT
                         LEFT JOIN KhuVuc kv ON kv.maKhuVuc = COALESCE(c.maKhuVuc, p.maKhuVuc)
                         WHERE d.maDiemThi = ?');
    $st->execute([$maDiemThi]);
    $dt = $st->fetch();
    if (!$dt) {
        throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, ['Điểm thi không tồn tại trong hệ thống.']);
    }
    if ($maKyThi !== '' && $dt['maKyThi'] !== $maKyThi) {
        throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, ['Điểm thi được chọn không thuộc kỳ thi đã chọn.']);
    }
    return $dt;
}

/** Thứ tự tiếng Việt: tên gọi → họ và tên đệm; không ưu tiên trường THCS.
 * Chỉ trả về SQL cố định, không nhận đầu vào từ người dùng.
 */
function exam_thu_tu_ten_abc_sql(): string {
    $hoTen = "TRIM(REGEXP_REPLACE(t.hoTen, '[[:space:]]+', ' '))";
    $ten = "SUBSTRING_INDEX($hoTen, ' ', -1)";
    $hoDem = "TRIM(LEFT($hoTen, CHAR_LENGTH($hoTen) - CHAR_LENGTH($ten)))";
    return "$ten COLLATE utf8mb4_vietnamese_ci, $hoDem COLLATE utf8mb4_vietnamese_ci, t.maThiSinh";
}

/** UC07 requires an explicit link between the exam site and the registered high school. */
function exam_kiem_tra_truong_diem_thi(array $dt): void {
    if (empty($dt['maTruongTHPT'])) {
        throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, [
            'Điểm thi chưa được gắn với trường THPT. Vui lòng cấu hình trường THPT tổ chức thi trước khi phân phòng theo nguyện vọng 1.',
        ]);
    }
}

/** Eligible candidates follow NV1 in the examination year, regardless of their middle-school area. */
function layDanhSachThiSinhPhuHopDiemThi(string $maKyThi, string $maDiemThi): array {
    $dt = layThongTinDiemThi($maDiemThi, $maKyThi);
    exam_kiem_tra_truong_diem_thi($dt);
    $sql = 'SELECT t.maThiSinh, t.maHoSo, t.hoTen, t.ngaySinh, t.soBaoDanh,
                   t.dieuKienDuThi, t.trangThaiDangKyDuThi,
                   c.maTruongTHCS, c.tenTruongTHCS, c.maKhuVuc, kv.tenKhuVuc,
                   nv.maTruongTHPT AS maTruongDangKy, thpt.tenTruongTHPT AS truongDangKy,
                   hp.maPhanPhong, hp.maPhong, hp.tenPhong, hp.maDiemThi AS diemThiHienTai, hp.tenDiemThi AS tenDiemThiHienTai
            FROM ThiSinh t
            JOIN TruongTHCS c ON c.maTruongTHCS = t.maTruongTHCS
            JOIN KhuVuc kv ON kv.maKhuVuc = c.maKhuVuc
            JOIN NguyenVong nv ON nv.maThiSinh = t.maThiSinh AND nv.thuTuNguyenVong = 1
            JOIN QuyDinhNguyenVong q ON q.maQuyDinh = nv.maQuyDinh AND q.namTuyenSinh = ?
            JOIN TruongTHPT thpt ON thpt.maTruongTHPT = nv.maTruongTHPT
            LEFT JOIN (
                SELECT pp.maPhanPhong, pp.maThiSinh, pp.maPhong, pt.tenPhong, d.maDiemThi, d.tenDiemThi, d.maTruongTHPT
                FROM PhanPhongThi pp JOIN PhongThi pt ON pt.maPhong = pp.maPhong
                JOIN DiemThi d ON d.maDiemThi = pt.maDiemThi
                WHERE pp.trangThai = "Đã phân" AND d.maKyThi = ?
            ) hp ON hp.maThiSinh = t.maThiSinh
            WHERE t.dieuKienDuThi = 1 AND t.trangThaiDangKyDuThi = "Đã duyệt" AND nv.maTruongTHPT = ?
              AND (hp.maDiemThi IS NULL OR hp.maDiemThi = ? OR hp.maTruongTHPT IS NULL OR hp.maTruongTHPT <> nv.maTruongTHPT)';
    $st = db()->prepare($sql . ' ORDER BY ' . exam_thu_tu_ten_abc_sql());
    $st->execute([$dt['namTuyenSinh'], $dt['maKyThi'], $dt['maTruongTHPT'], $maDiemThi]);
    return $st->fetchAll();
}

/** Existing occupants outside this school's eligible NV1 cohort still consume seats. */
function layThiSinhKhongPhuHopDiemThi(string $maDiemThi): array {
    $dt = layThongTinDiemThi($maDiemThi);
    exam_kiem_tra_truong_diem_thi($dt);
    $st = db()->prepare('SELECT pp.maPhanPhong, pp.maPhong, t.maThiSinh, t.hoTen, c.tenTruongTHCS,
        c.maKhuVuc, kv.tenKhuVuc, thpt.tenTruongTHPT AS truongDangKy
        FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong = pp.maPhong
        JOIN ThiSinh t ON t.maThiSinh = pp.maThiSinh
        JOIN TruongTHCS c ON c.maTruongTHCS = t.maTruongTHCS
        JOIN KhuVuc kv ON kv.maKhuVuc = c.maKhuVuc
        LEFT JOIN NguyenVong nv ON nv.maThiSinh = t.maThiSinh AND nv.thuTuNguyenVong = 1
        LEFT JOIN QuyDinhNguyenVong q ON q.maQuyDinh = nv.maQuyDinh AND q.namTuyenSinh = ?
        LEFT JOIN TruongTHPT thpt ON thpt.maTruongTHPT = nv.maTruongTHPT
        WHERE p.maDiemThi = ? AND pp.trangThai = "Đã phân"
          AND (nv.maTruongTHPT IS NULL OR nv.maTruongTHPT <> ? OR q.maQuyDinh IS NULL
               OR t.dieuKienDuThi <> 1 OR t.trangThaiDangKyDuThi <> "Đã duyệt")
        ORDER BY pp.maPhong, ' . exam_thu_tu_ten_abc_sql());
    $st->execute([$dt['namTuyenSinh'], $maDiemThi, $dt['maTruongTHPT']]);
    return $st->fetchAll();
}

/**
 * Bước 6–8: kiểm tra điều kiện phân phòng và tính kết quả phân phòng dự kiến (chưa lưu).
 * Thí sinh được xếp lần lượt vào từng phòng theo ABC của tên gọi, rồi họ và tên đệm, không vượt sức chứa còn trống của phòng.
 */
function kiemTraVaTinhToanPhanPhong(string $maKyThi, string $maDiemThi): array {
    $maKyThi = trim($maKyThi);
    $maDiemThi = trim($maDiemThi);

    if ($maKyThi === '' || $maDiemThi === '') {
        throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, [
            'Vui lòng chọn đầy đủ Kỳ thi và Điểm thi cần phân phòng.',
        ]);
    }
    $dt = layThongTinDiemThi($maDiemThi, $maKyThi);

    // 6.1: điểm thi chưa có phòng thi
    $dsPhong = exam_ds_phong_thi($maDiemThi);
    if (empty($dsPhong)) {
        throw new ExamException(EXAM_TB_CHUA_DU_DIEU_KIEN_PHAN_PHONG, [
            'Điểm thi được chọn chưa có phòng thi nào. Vui lòng thực hiện chức năng Tạo thông tin phòng thi trước khi phân phòng.',
        ]);
    }

    // Không có thí sinh NV1 hợp lệ của trường cần phân tại điểm thi này.
    $dsThiSinh = layDanhSachThiSinhPhuHopDiemThi($maKyThi, $maDiemThi);
    $tongThiSinh = count($dsThiSinh);
    if ($tongThiSinh === 0) {
        throw new ExamException(EXAM_TB_DIEM_THI_KHONG_PHU_HOP, [
            'Không có thí sinh đủ điều kiện đăng ký nguyện vọng 1 tại ' . $dt['tenTruongTHPT'] . ' cần phân phòng tại điểm thi này.',
            'Vui lòng chọn điểm thi phù hợp khác.',
        ]);
    }

    // Chỗ đang bị chiếm bởi thí sinh không thuộc danh sách cần phân (vd thí sinh đăng ký NV1 ở trường khác)
    $maCanPhan = array_flip(array_column($dsThiSinh, 'maThiSinh'));
    $chiemCho = [];
    foreach (layThiSinhKhongPhuHopDiemThi($maDiemThi) as $r) {
        if (!isset($maCanPhan[$r['maThiSinh']])) $chiemCho[$r['maPhong']] = ($chiemCho[$r['maPhong']] ?? 0) + 1;
    }

    // 6.2: tổng sức chứa còn trống không đủ
    $tongSucChua = 0;
    foreach ($dsPhong as $p) $tongSucChua += max(0, (int)$p['sucChua'] - ($chiemCho[$p['maPhong']] ?? 0));
    if ($tongSucChua < $tongThiSinh) {
        $thieu = $tongThiSinh - $tongSucChua;
        throw new ExamException(EXAM_TB_SUC_CHUA_KHONG_DU, [
            "Tổng sức chứa còn trống của các phòng thi tại điểm thi ({$tongSucChua} chỗ) không đủ cho {$tongThiSinh} thí sinh.",
            "Số lượng chỗ còn thiếu: {$thieu} chỗ. Vui lòng tạo thêm phòng thi hoặc tăng sức chứa.",
        ]);
    }

    // Bước 7: lấp đầy lần lượt từng phòng theo sức chứa còn trống
    $phanBo = [];
    $tsIndex = 0;
    foreach ($dsPhong as $p) {
        $conTrong = max(0, (int)$p['sucChua'] - ($chiemCho[$p['maPhong']] ?? 0));
        $tsPhong = [];
        for ($i = 0; $i < $conTrong && $tsIndex < $tongThiSinh; $i++) {
            $ts = $dsThiSinh[$tsIndex++];
            $ts['phongDuKien'] = $p['maPhong'];
            $ts['tenPhongDuKien'] = $p['tenPhong'];
            $tsPhong[] = $ts;
        }
        $phanBo[$p['maPhong']] = [
            'phong' => $p,
            'soLuong' => count($tsPhong),
            'sucChua' => (int)$p['sucChua'],
            'chiemCho' => $chiemCho[$p['maPhong']] ?? 0,
            'thiSinh' => $tsPhong,
        ];
    }

    return [
        'maKyThi' => $maKyThi,
        'maDiemThi' => $maDiemThi,
        'tongThiSinh' => $tongThiSinh,
        'tongSucChua' => $tongSucChua,
        'dsPhong' => $dsPhong,
        'phanBo' => $phanBo,
    ];
}

/**
 * Bước 10: lưu kết quả phân phòng thi (1 transaction). Dữ liệu gửi lên được kiểm tra lại toàn bộ:
 * thí sinh phải thuộc danh sách cần phân của điểm thi, phòng phải thuộc điểm thi, không vượt sức chứa.
 * @param array<string,string> $phanBoMap [maThiSinh => maPhong]
 */
function luuKetQuaPhanPhong(string $maKyThi, string $maDiemThi, array $phanBoMap): array {
    $phanBoMap = array_filter($phanBoMap, fn($v, $k) => is_string($v) && trim($v) !== '' && is_string($k) && $k !== '', ARRAY_FILTER_USE_BOTH);
    if (empty($phanBoMap)) {
        throw new ExamException(EXAM_TB_LOI_LUU_PHAN_PHONG, ['Dữ liệu phân phòng thi trống.']);
    }

    $pdo = db();
    $soLuongLuu = 0;
    try {
        $pdo->beginTransaction();
        // Lock the site's school and submitted candidates' NV1 before validating the automatic allocation.
        $stLock = $pdo->prepare('SELECT p.maPhong FROM PhongThi p JOIN DiemThi d ON d.maDiemThi = p.maDiemThi
            WHERE p.maDiemThi = ? ORDER BY p.maPhong FOR UPDATE');
        $stLock->execute([$maDiemThi]); $stLock->fetchAll();
        $marks = implode(',', array_fill(0, count($phanBoMap), '?'));
        $stLockNv = $pdo->prepare('SELECT t.maThiSinh FROM ThiSinh t LEFT JOIN NguyenVong nv
            ON nv.maThiSinh = t.maThiSinh AND nv.thuTuNguyenVong = 1
            WHERE t.maThiSinh IN (' . $marks . ') ORDER BY t.maThiSinh FOR UPDATE');
        $stLockNv->execute(array_keys($phanBoMap)); $stLockNv->fetchAll();
        // Chỉ phân thí sinh đăng ký NV1 đúng trường THPT của điểm thi.
        $maCanPhan = array_flip(array_column(layDanhSachThiSinhPhuHopDiemThi($maKyThi, $maDiemThi), 'maThiSinh'));
        $khongPhuHop = array_values(array_diff(array_map('strval', array_keys($phanBoMap)), array_keys($maCanPhan)));
        if ($khongPhuHop) {
            throw new ExamException(EXAM_TB_DIEM_THI_KHONG_PHU_HOP, [
                'Thí sinh ' . implode(', ', array_slice($khongPhuHop, 0, 10)) . ' không đăng ký nguyện vọng 1 tại trường THPT của điểm thi hoặc không thuộc danh sách cần phân.',
            ]);
        }

        // Kiểm tra phòng thuộc điểm thi và sức chứa (tính cả thí sinh đang ở phòng mà không nằm trong lần phân này)
        $stPhong = $pdo->prepare('SELECT sucChua, maDiemThi FROM PhongThi WHERE maPhong = ? FOR UPDATE');
        $stDangO = $pdo->prepare('SELECT maThiSinh FROM PhanPhongThi WHERE maPhong = ? AND trangThai = "Đã phân" FOR UPDATE');
        foreach (array_count_values($phanBoMap) as $maPhong => $count) {
            $stPhong->execute([$maPhong]);
            $ph = $stPhong->fetch();
            if (!$ph || $ph['maDiemThi'] !== $maDiemThi) {
                throw new ExamException(EXAM_TB_LOI_LUU_PHAN_PHONG, ["Phòng {$maPhong} không thuộc điểm thi đã chọn."]);
            }
            $stDangO->execute([$maPhong]);
            $khac = count(array_filter($stDangO->fetchAll(PDO::FETCH_COLUMN), fn($ma) => !isset($phanBoMap[$ma])));
            if ($count + $khac > (int)$ph['sucChua']) {
                throw new ExamException(EXAM_TB_SUC_CHUA_KHONG_DU, [
                    "Phòng {$maPhong} sẽ có " . ($count + $khac) . " thí sinh, vượt quá sức chứa ({$ph['sucChua']} chỗ).",
                ]);
            }
        }

        // Recompute on the server: the first room must fill before the next room is used.
        $auto = kiemTraVaTinhToanPhanPhong($maKyThi, $maDiemThi);
        $expected = [];
        foreach ($auto['phanBo'] as $maPhong => $room) {
            foreach ($room['thiSinh'] as $ts) $expected[$ts['maThiSinh']] = $maPhong;
        }
        ksort($expected); ksort($phanBoMap);
        if ($expected !== $phanBoMap) {
            throw new ExamException(EXAM_TB_LOI_LUU_PHAN_PHONG, [
                'Kết quả không khớp phân phòng tự động theo NV1, ABC và sức chứa. Vui lòng xem trước lại; không tự đổi phòng trong kết quả tự động.',
            ]);
        }

        $stMax = $pdo->query('SELECT MAX(CAST(SUBSTRING(maPhanPhong, 3) AS UNSIGNED)) FROM PhanPhongThi WHERE maPhanPhong LIKE "PP%" FOR UPDATE');
        $maxNum = (int)$stMax->fetchColumn();

        $stCheck = $pdo->prepare('SELECT pp.maPhanPhong, pp.maPhong FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong = pp.maPhong JOIN DiemThi d ON d.maDiemThi = p.maDiemThi WHERE pp.maThiSinh = ? AND d.maKyThi = ? AND pp.trangThai = "Đã phân" FOR UPDATE');
        $stUpdate = $pdo->prepare('UPDATE PhanPhongThi SET maPhong = ?, ngayPhan = NOW() WHERE maPhanPhong = ?');
        $stInsert = $pdo->prepare('INSERT INTO PhanPhongThi (maPhanPhong, maThiSinh, maPhong, ngayPhan, trangThai) VALUES (?, ?, ?, NOW(), "Đã phân")');

        foreach ($phanBoMap as $maThiSinh => $maPhong) {
            $stCheck->execute([$maThiSinh, $maKyThi]);
            $cur = $stCheck->fetch();
            if ($cur) {
                if ($cur['maPhong'] !== $maPhong) $stUpdate->execute([$maPhong, $cur['maPhanPhong']]);
            } else {
                $stInsert->execute([sprintf('PP%03d', ++$maxNum), $maThiSinh, $maPhong]);
            }
            $soLuongLuu++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof BusinessException) throw $e;
        error_log('luuKetQuaPhanPhong: ' . $e->getMessage());
        // 10.1: dữ liệu phân phòng chính thức không bị thay đổi (đã rollback)
        throw new ExamException(EXAM_TB_LOI_LUU_PHAN_PHONG, ['Kết quả chưa được ghi nhận. Dữ liệu phân phòng chính thức không bị thay đổi.']);
    }

    return [
        'soLuong' => $soLuongLuu,
        'maDiemThi' => $maDiemThi,
    ];
}

/**
 * Alternative 9.1: chuyển một thí sinh sang phòng khác còn chỗ.
 * Ưu tiên phòng thuộc trường NV1. Chỉ cho phép điều phối sang trường THPT khác
 * trong cùng kỳ thi khi toàn bộ phòng tại trường NV1 đã hết chỗ.
 */
function chuyenPhongThiSinh(string $maPhanPhong, string $maPhongMoi): void {
    $maPhanPhong = trim($maPhanPhong);
    $maPhongMoi = trim($maPhongMoi);

    $pdo = db();
    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT pp.maThiSinh, pp.maPhong AS maPhongCu, p.maDiemThi, d.maKyThi,
                                    d.maTruongTHPT AS maTruongHienTai, c.maKhuVuc AS khuVucThiSinh
                             FROM PhanPhongThi pp
                             JOIN PhongThi p ON p.maPhong = pp.maPhong
                             JOIN DiemThi d ON d.maDiemThi = p.maDiemThi
                             JOIN ThiSinh t ON t.maThiSinh = pp.maThiSinh
                             JOIN TruongTHCS c ON c.maTruongTHCS = t.maTruongTHCS
                             WHERE pp.maPhanPhong = ? AND pp.trangThai = "Đã phân"
                             FOR UPDATE');
        $st->execute([$maPhanPhong]);
        $pp = $st->fetch();
        if (!$pp) {
            throw new ExamException('Không tìm thấy thông tin phân phòng của thí sinh.');
        }
        if ($pp['maPhongCu'] === $maPhongMoi) {
            throw new ExamException('Phòng thi mới trùng với phòng thi hiện tại của thí sinh.');
        }

        $st = $pdo->prepare('SELECT p.sucChua, p.maDiemThi, d.maKyThi, d.maTruongTHPT, COALESCE(c.maKhuVuc, t.maKhuVuc, "") AS maKhuVuc
                             FROM PhongThi p
                             JOIN DiemThi d ON d.maDiemThi = p.maDiemThi
                             LEFT JOIN TruongTHCS c ON c.maTruongTHCS = d.maTruongTHCS
                             LEFT JOIN TruongTHPT t ON t.maTruongTHPT = d.maTruongTHPT
                             WHERE p.maPhong = ? FOR UPDATE');
        $st->execute([$maPhongMoi]);
        $pm = $st->fetch();
        if (!$pm) {
            throw new ExamException('Phòng thi mới không tồn tại.');
        }
        $stNv = $pdo->prepare('SELECT nv.maTruongTHPT FROM NguyenVong nv
            JOIN QuyDinhNguyenVong q ON q.maQuyDinh = nv.maQuyDinh
            JOIN KyThi k ON k.maKyThi = ? JOIN DotTuyenSinh dot ON dot.maDot = k.maDot AND dot.namTuyenSinh = q.namTuyenSinh
            WHERE nv.maThiSinh = ? AND nv.thuTuNguyenVong = 1 FOR UPDATE');
        $stNv->execute([$pp['maKyThi'], $pp['maThiSinh']]);
        $truongDangKy = $stNv->fetchColumn();
        if ($pm['maKyThi'] !== $pp['maKyThi'] || !$truongDangKy || !$pm['maTruongTHPT']) {
            throw new ExamException(EXAM_TB_DIEM_THI_KHONG_PHU_HOP, [
                "Phòng {$maPhongMoi} phải thuộc một điểm thi THPT trong cùng kỳ thi.",
            ]);
        }

        if ($pm['maTruongTHPT'] !== $truongDangKy) {
            $stTrongNv1 = $pdo->prepare('SELECT p.sucChua, COALESCE(x.soLuong, 0) AS soLuong
                FROM PhongThi p
                JOIN DiemThi d ON d.maDiemThi = p.maDiemThi
                LEFT JOIN (
                    SELECT maPhong, COUNT(*) AS soLuong FROM PhanPhongThi
                    WHERE trangThai = "Đã phân" GROUP BY maPhong
                ) x ON x.maPhong = p.maPhong
                WHERE d.maKyThi = ? AND d.maTruongTHPT = ? ORDER BY p.maPhong FOR UPDATE');
            $stTrongNv1->execute([$pp['maKyThi'], $truongDangKy]);
            $choTrongNv1 = 0;
            foreach ($stTrongNv1->fetchAll() as $phongNv1) {
                $choTrongNv1 += max(0, (int)$phongNv1['sucChua'] - (int)$phongNv1['soLuong']);
            }
            if ($choTrongNv1 > 0) {
                throw new ExamException(EXAM_TB_DIEM_THI_KHONG_PHU_HOP, [
                    "Trường nguyện vọng 1 vẫn còn {$choTrongNv1} chỗ. Chỉ được điều phối sang trường khác khi trường NV1 đã hết chỗ.",
                ]);
            }
        }

        $st = $pdo->prepare('SELECT COUNT(*) FROM PhanPhongThi WHERE maPhong = ? AND trangThai = "Đã phân"');
        $st->execute([$maPhongMoi]);
        if ((int)$st->fetchColumn() >= (int)$pm['sucChua']) {
            throw new ExamException(EXAM_TB_SUC_CHUA_KHONG_DU, [
                "Phòng thi {$maPhongMoi} đã đủ {$pm['sucChua']} thí sinh, không thể chuyển thêm vào phòng này.",
            ]);
        }

        $st = $pdo->prepare('UPDATE PhanPhongThi SET maPhong = ?, ngayPhan = NOW() WHERE maPhanPhong = ?');
        $st->execute([$maPhongMoi, $maPhanPhong]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof BusinessException) throw $e;
        error_log('chuyenPhongThiSinh: ' . $e->getMessage());
        throw new ExamException('Không thể chuyển phòng thi cho thí sinh. Vui lòng thử lại.');
    }
}

/**
 * Hủy phân phòng cho một thí sinh.
 */
function huyPhanPhongThiSinh(string $maPhanPhong): void {
    $st = db()->prepare('UPDATE PhanPhongThi SET trangThai = "Đã hủy" WHERE maPhanPhong = ?');
    $st->execute([$maPhanPhong]);
}

// =============================================================================
// UC08: XEM PHÂN CÔNG RA ĐỀ THI (Hội đồng ra đề thi)
// =============================================================================

/**
 * Kỳ thi mà tài khoản được xem phân công ra đề (bước 2, 4).
 * - Ban Tuyển sinh, Quản trị: mọi kỳ thi.
 * - Hội đồng ra đề: kỳ thi của Hội đồng ra đề mà cán bộ gắn với tài khoản là thành viên.
 * @return list<string>|null null = không giới hạn
 */
function layPhamViKyThiRaDe(array $user): ?array {
    if (has_role($user, ['BAN_TUYEN_SINH'])) return null;
    $maCanBo = (string)($user['maCanBo'] ?? '');
    if ($maCanBo === '') return [];
    $st = db()->prepare('SELECT DISTINCT h.maKyThi
                         FROM CanBo c
                         JOIN HoiDongThi h ON h.maHoiDongThi = c.maHoiDongThi
                         WHERE c.maCanBo = ? AND h.loaiHoiDong = "Ra đề"');
    $st->execute([$maCanBo]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/** Bước 2: các kỳ thi có phân công ra đề thuộc phạm vi tài khoản. */
function timKyThiDuocPhanCong(?array $phamVi): array {
    if ($phamVi === []) return [];
    $sql = 'SELECT k.maKyThi, k.tenKyThi, k.thoiGianKetThuc, COUNT(*) AS soPhanCong
            FROM PhanCongRaDe pc JOIN KyThi k ON k.maKyThi = pc.maKyThi';
    $params = [];
    if ($phamVi !== null) {
        $sql .= ' WHERE pc.maKyThi IN (' . implode(',', array_fill(0, count($phamVi), '?')) . ')';
        $params = $phamVi;
    }
    $st = db()->prepare($sql . ' GROUP BY k.maKyThi, k.tenKyThi, k.thoiGianKetThuc ORDER BY k.maKyThi DESC');
    $st->execute($params);
    return $st->fetchAll();
}

/** Bước 4 / exception 4.1: kiểm tra quyền xem phân công của kỳ thi đã chọn. */
function kiemTraQuyenXemPhanCong(?array $phamVi, string $maKyThi): void {
    if ($phamVi !== null && !in_array($maKyThi, $phamVi, true)) {
        throw new ExamException(EXAM_TB_KHONG_DU_QUYEN, ['Tài khoản không thuộc Hội đồng ra đề thi của kỳ thi đã chọn nên không được cung cấp thông tin phân công.']);
    }
}

/**
 * Bước 5, 7: danh sách phân công ra đề (chỉ đọc). Lọc theo kỳ thi, cán bộ, môn thi.
 */
function layDanhSachPhanCongRaDe(string $maKyThi = '', ?string $maCanBo = null, ?string $maMonThi = null): array {
    $sql = 'SELECT pc.maPhanCong, pc.maKyThi, k.tenKyThi, pc.maMonThi, m.tenMonThi, m.thangDiem,
                   pc.maCanBo, c.hoTen AS tenCanBo, c.chucVu,
                   COALESCE(t.tenTruongTHCS, p.tenTruongTHPT, "") AS donViCongTac,
                   pc.thoiGianThucHien, pc.thongTinNhiemVu
            FROM PhanCongRaDe pc
            JOIN KyThi k ON k.maKyThi = pc.maKyThi
            JOIN MonThi m ON m.maMonThi = pc.maMonThi
            JOIN CanBo c ON c.maCanBo = pc.maCanBo
            LEFT JOIN TruongTHCS t ON t.maTruongTHCS = c.maTruongTHCS
            LEFT JOIN TruongTHPT p ON p.maTruongTHPT = c.maTruongTHPT
            WHERE 1=1';

    $params = [];
    if ($maKyThi !== '') {
        $sql .= ' AND pc.maKyThi = ?';
        $params[] = $maKyThi;
    }
    if ($maCanBo !== null && $maCanBo !== '') {
        $sql .= ' AND pc.maCanBo = ?';
        $params[] = $maCanBo;
    }
    if ($maMonThi !== null && $maMonThi !== '') {
        $sql .= ' AND pc.maMonThi = ?';
        $params[] = $maMonThi;
    }

    $sql .= ' ORDER BY k.maKyThi DESC, m.maMonThi, pc.maPhanCong';

    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Bước 5: gom phân công theo môn thi để hiển thị danh sách môn được phân công ra đề. */
function nhomPhanCongTheoMon(array $dsPhanCong): array {
    $mon = [];
    foreach ($dsPhanCong as $pc) {
        $k = $pc['maMonThi'];
        $mon[$k] ??= ['maMonThi' => $k, 'tenMonThi' => $pc['tenMonThi'], 'thangDiem' => $pc['thangDiem'], 'soNhiemVu' => 0, 'canBo' => []];
        $mon[$k]['soNhiemVu']++;
        $mon[$k]['canBo'][$pc['maCanBo']] = $pc['tenCanBo'];
    }
    return array_values($mon);
}
