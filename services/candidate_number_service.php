<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/business_exception.php';
require_once __DIR__ . '/exam_service.php';

/**
 * Kiểm tra trạng thái thời gian đăng ký nguyện vọng (hệ thống đã chốt hay chưa).
 * Ngoại lệ 2.1: Chưa kết thúc thời gian chốt hồ sơ -> không thể cấp SBD.
 */
function candidate_number_check_registration_window(): array {
    $deadline = db()->query('SELECT MAX(thoiGianKetThuc) FROM QuyDinhNguyenVong')->fetchColumn();
    if (!$deadline) return ['is_open' => false, 'deadline' => '', 'message' => ''];
    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $date = new DateTimeImmutable((string)$deadline, $zone);
    $open = new DateTimeImmutable('now', $zone) <= $date;
    return [
        'is_open' => $open,
        'deadline' => $date->format('d/m/Y H:i'),
        'message' => $open ? 'Chưa kết thúc thời gian chốt hồ sơ. Không thể thực hiện cấp SBD lúc này.' : '',
    ];
}

/** Validate the registration and active allocation belonging to this candidate's admission year. */
function candidate_number_context(PDO $pdo, array $candidate, string $exam = ''): array {
    $id = $candidate['maThiSinh'];
    $birth = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$candidate['ngaySinh']);
    if (!$birth || $birth->format('Y-m-d') !== $candidate['ngaySinh'] || trim($candidate['hoTen']) === '') {
        throw new BusinessException('Thông tin hồ sơ chưa hợp lệ: ' . $id);
    }
    $q = $pdo->prepare('SELECT n.maNguyenVong,q.namTuyenSinh,q.thoiGianKetThuc,k.maKhuVuc
        FROM NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh=n.maQuyDinh
        JOIN ThiSinh t ON t.maThiSinh=n.maThiSinh JOIN TruongTHCS s ON s.maTruongTHCS=t.maTruongTHCS
        JOIN KhuVuc k ON k.maKhuVuc=s.maKhuVuc
        WHERE n.maThiSinh=? AND n.thuTuNguyenVong=1 FOR UPDATE');
    $q->execute([$id]); $registration = $q->fetch();
    if (!$registration) throw new BusinessException('Chưa có nguyện vọng hợp lệ hoặc thiếu khu vực tuyển sinh: ' . $id);
    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
    if (new DateTimeImmutable($registration['thoiGianKetThuc'], $zone) >= new DateTimeImmutable('now', $zone)) {
        throw new BusinessException('Chưa kết thúc thời gian chốt hồ sơ. Không thể thực hiện cấp SBD lúc này.');
    }
    $q = $pdo->prepare("SELECT pp.maPhanPhong,pp.maPhong,p.sucChua,d.maDiemThi,d.maKyThi
        FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong=pp.maPhong
        JOIN DiemThi d ON d.maDiemThi=p.maDiemThi JOIN KyThi k ON k.maKyThi=d.maKyThi
        JOIN DotTuyenSinh dot ON dot.maDot=k.maDot
        WHERE pp.maThiSinh=? AND pp.trangThai='Đã phân' AND dot.namTuyenSinh=?
          AND p.sucChua>0 AND (?='' OR d.maKyThi=?) FOR UPDATE");
    $q->execute([$id, $registration['namTuyenSinh'], $exam, $exam]); $rooms = $q->fetchAll();
    if (count($rooms) !== 1) throw new BusinessException('Thí sinh phải có đúng một phòng thi hợp lệ trong kỳ tuyển sinh: ' . $id);
    $q = $pdo->prepare("SELECT COUNT(*) FROM PhanPhongThi WHERE maPhong=? AND trangThai='Đã phân'");
    $q->execute([$rooms[0]['maPhong']]);
    if ((int)$q->fetchColumn() > (int)$rooms[0]['sucChua']) throw new BusinessException('Phòng thi vượt sức chứa: ' . $rooms[0]['maPhong']);
    return $rooms[0];
}

function candidate_number_exam_scope(string $council): string {
    if ($council === '') return '';
    $q = db()->prepare('SELECT maKyThi FROM HoiDongThi WHERE maHoiDongThi=?');
    $q->execute([$council]);
    $exam = $q->fetchColumn();
    if (!$exam) throw new BusinessException('Hội đồng thi không tồn tại.');
    return (string)$exam;
}

/**
 * Loại thí sinh khóa cũ khi làm việc trên phạm vi toàn thành phố: thí sinh đã được phân phòng
 * trong kỳ thi của năm tuyển sinh trước năm hiện hành (năm lớn nhất có kỳ thi).
 */
function candidate_number_khoa_cu_sql(string $alias = 't'): string {
    // Năm hiện hành = năm mới nhất có kỳ thi đã lập điểm thi (SBD chỉ cấp khi đã phân phòng).
    $namHienHanh = '(SELECT MAX(d0.namTuyenSinh) FROM KyThi k0 JOIN DotTuyenSinh d0 ON d0.maDot=k0.maDot WHERE EXISTS (SELECT 1 FROM DiemThi dt0 WHERE dt0.maKyThi=k0.maKyThi))';
    return "NOT EXISTS (SELECT 1 FROM BaiThi bk JOIN KyThi kk ON kk.maKyThi=bk.maKyThi JOIN DotTuyenSinh dtk ON dtk.maDot=kk.maDot
                WHERE bk.maThiSinh=$alias.maThiSinh AND dtk.namTuyenSinh < $namHienHanh)
        AND NOT EXISTS (SELECT 1 FROM PhanPhongThi ppk JOIN PhongThi pk ON pk.maPhong=ppk.maPhong
                JOIN DiemThi dk ON dk.maDiemThi=pk.maDiemThi JOIN KyThi kp ON kp.maKyThi=dk.maKyThi
                JOIN DotTuyenSinh dtp ON dtp.maDot=kp.maDot
                WHERE ppk.maThiSinh=$alias.maThiSinh AND dtp.namTuyenSinh < $namHienHanh)";
}

/** Council scope follows its existing maKyThi relation; no new council-to-room rule is inferred. */
function candidate_number_directory(string $council = '', string $state = 'pending', string $search = ''): array {
    if (!in_array($state, ['pending','issued','all'], true)) throw new BusinessException('Bộ lọc SBD không hợp lệ.');

    $exam = candidate_number_exam_scope($council);
    $where = $state === 'pending' ? "(t.soBaoDanh IS NULL OR t.soBaoDanh='') AND t.dieuKienDuThi=1 AND t.trangThaiDangKyDuThi='Đã duyệt'"
        : ($state === 'issued' ? "t.soBaoDanh IS NOT NULL AND t.soBaoDanh<>''" : '1=1');

    $sql = "SELECT t.maThiSinh, t.maHoSo, t.hoTen, t.ngaySinh, t.soBaoDanh, t.dieuKienDuThi, t.trangThaiDangKyDuThi,
        rooms.phongThi, rooms.diemThi, c.tenTruongTHCS
        FROM ThiSinh t
        JOIN TruongTHCS c ON c.maTruongTHCS=t.maTruongTHCS
        LEFT JOIN (
            SELECT pp.maThiSinh,
                GROUP_CONCAT(DISTINCT pp.maPhong ORDER BY pp.maPhong) AS phongThi,
                GROUP_CONCAT(DISTINCT d.tenDiemThi ORDER BY d.tenDiemThi SEPARATOR ', ') AS diemThi
            FROM PhanPhongThi pp
            JOIN PhongThi p ON p.maPhong=pp.maPhong
            JOIN DiemThi d ON d.maDiemThi=p.maDiemThi
            WHERE pp.trangThai='Đã phân' AND (?='' OR d.maKyThi=?)
            GROUP BY pp.maThiSinh
        ) rooms ON rooms.maThiSinh=t.maThiSinh
        WHERE $where AND (?='' OR rooms.maThiSinh IS NOT NULL)" . ($exam === '' ? ' AND ' . candidate_number_khoa_cu_sql() : '');
    $params = [$exam, $exam, $exam];

    if ($search !== '') {
        $sql .= " AND (t.maThiSinh LIKE ? OR t.hoTen LIKE ? OR t.soBaoDanh LIKE ? OR t.maHoSo LIKE ?)";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= " ORDER BY " . exam_thu_tu_ten_abc_sql();
    $q = db()->prepare($sql);
    $q->execute($params);
    return $q->fetchAll();
}

/**
 * Thu hồi số báo danh cho các thí sinh được chỉ định.
 * Quyền: BAN_TUYEN_SINH.
 */
function candidate_revoke_numbers(array $actor, array $ids, bool $confirmed): int {
    if (!in_array($actor['vaiTro'] ?? '', ['BAN_TUYEN_SINH'], true)) {
        throw new BusinessException('Chỉ Ban tuyển sinh hoặc Quản trị được thu hồi số báo danh.');
    }
    if (!$confirmed || !$ids || count($ids) > 10000) {
        throw new BusinessException('Vui lòng xác nhận danh sách SBD cần thu hồi.');
    }
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/D', $id)) {
            throw new BusinessException('Mã thí sinh không hợp lệ.');
        }
    }
    $ids = array_values(array_unique($ids)); sort($ids);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $q = $pdo->prepare("SELECT maThiSinh,soBaoDanh FROM ThiSinh WHERE maThiSinh IN ($marks) ORDER BY maThiSinh FOR UPDATE");
        $q->execute($ids); $rows = $q->fetchAll();
        if (count($rows) !== count($ids)) throw new BusinessException('Danh sách thí sinh đã thay đổi.');
        foreach ($rows as $row) {
            if (!$row['soBaoDanh']) throw new BusinessException('Thí sinh chưa có SBD: ' . $row['maThiSinh']);
        }
        $q = $pdo->prepare("UPDATE ThiSinh SET soBaoDanh=NULL WHERE maThiSinh IN ($marks)");
        $q->execute($ids);
        $count = $q->rowCount();
        $pdo->commit();
        return $count;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Hủy / Thu hồi toàn bộ SBD (Alternative Flow 7.1 - Reset).
 */
function candidate_revoke_all(array $actor, string $council = '', bool $confirmed = false): int {
    if (!in_array($actor['vaiTro'] ?? '', ['BAN_TUYEN_SINH'], true)) {
        throw new BusinessException('Chỉ Ban tuyển sinh hoặc Quản trị được thu hồi toàn bộ số báo danh.');
    }
    if (!$confirmed) {
        throw new BusinessException('Vui lòng xác nhận hủy toàn bộ số báo danh.');
    }
    $exam = candidate_number_exam_scope($council);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $sql = "UPDATE ThiSinh t SET soBaoDanh=NULL WHERE t.soBaoDanh IS NOT NULL AND t.soBaoDanh<>''";
        $params = [];
        if ($exam !== '') {
            $sql .= " AND EXISTS (SELECT 1 FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong=pp.maPhong JOIN DiemThi d ON d.maDiemThi=p.maDiemThi WHERE pp.maThiSinh=t.maThiSinh AND pp.trangThai='Đã phân' AND d.maKyThi=?)";
            $params[] = $exam;
        } else {
            // Toàn thành phố = năm tuyển sinh hiện hành; không đụng SBD của khóa trước.
            $sql .= ' AND ' . candidate_number_khoa_cu_sql();
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $count = $st->rowCount();
        $pdo->commit();
        return $count;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Cấp số báo danh cho danh sách thí sinh (Basic Flow Bước 6 & Alternative Flow 3.1).
 * Đánh số theo thứ tự A-B-C, nối tiếp dải SBD hiện hành.
 */
function candidate_issue_numbers(array $actor, array $ids, string $exam = ''): array {
    if (!in_array($actor['vaiTro'] ?? '', ['BAN_TUYEN_SINH'], true)) {
        throw new BusinessException('Chỉ Ban tuyển sinh hoặc Quản trị được cấp số báo danh.');
    }
    if (!$ids || count($ids) > 10000) {
        throw new BusinessException('Vui lòng chọn từ 1 đến 10000 thí sinh.');
    }
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/D', $id)) {
            throw new BusinessException('Mã thí sinh không hợp lệ.');
        }
    }
    $ids = array_values(array_unique($ids));

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $rows = $pdo->query('SELECT t.* FROM ThiSinh t ORDER BY t.maThiSinh FOR UPDATE')->fetchAll();
        $byId = array_column($rows, null, 'maThiSinh'); $max = 0;
        // Dải SBD đánh riêng cho năm hiện hành (bỏ qua SBD của khóa cũ), nhưng không bao giờ trùng SBD đã có.
        $khoaHienHanh = array_fill_keys($pdo->query('SELECT t.maThiSinh FROM ThiSinh t WHERE ' . candidate_number_khoa_cu_sql())->fetchAll(PDO::FETCH_COLUMN), true);
        $used = [];
        foreach ($rows as $row) {
            $current = (string)$row['soBaoDanh'];
            if ($current !== '') $used[strtoupper($current)] = true;
            if (isset($khoaHienHanh[$row['maThiSinh']]) && preg_match('/\ASBD([0-9]{1,16})\z/iD', $current, $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        $errors = [];
        foreach ($ids as $id) {
            $row = $byId[$id] ?? null;
            try {
                if (!$row || (int)$row['dieuKienDuThi'] !== 1 || $row['trangThaiDangKyDuThi'] !== 'Đã duyệt') {
                    throw new BusinessException('Thí sinh chưa được duyệt hoặc chưa đủ điều kiện dự thi: ' . $id);
                }
                if ($row['soBaoDanh'] !== null && $row['soBaoDanh'] !== '') {
                    throw new BusinessException('Thí sinh đã có số báo danh: ' . $id);
                }
                candidate_number_context($pdo, $row, $exam);
            } catch (BusinessException $e) { $errors[] = $e->getMessage(); }
        }
        if ($errors) throw new BusinessException(implode(' ', $errors), $errors);

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $sorted = $pdo->prepare("SELECT t.maThiSinh FROM ThiSinh t WHERE t.maThiSinh IN ($marks) ORDER BY " . exam_thu_tu_ten_abc_sql());
        $sorted->execute($ids); $ids = $sorted->fetchAll(PDO::FETCH_COLUMN);
        $update = $pdo->prepare("UPDATE ThiSinh SET soBaoDanh=? WHERE maThiSinh=? AND (soBaoDanh IS NULL OR soBaoDanh='')");
        $issued = [];
        foreach ($ids as $id) {
            if ($max >= 9999999999999999) throw new BusinessException('Đã hết dải số báo danh.');
            do {
                $sbd = 'SBD' . str_pad((string)++$max, 8, '0', STR_PAD_LEFT);
            } while (isset($used[$sbd]));
            $used[$sbd] = true;
            $update->execute([$sbd, $id]);
            if ($update->rowCount() !== 1) throw new BusinessException('Hồ sơ đã thay đổi. Vui lòng tải lại.');
            $issued[$id] = $sbd;
        }
        $pdo->commit();
        return $issued;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
