<?php
declare(strict_types=1);
/**
 * Bảng điều khiển theo vai trò: mỗi tác nhân chỉ thấy số liệu, tiến độ và việc cần làm của nghiệp vụ mình,
 * giới hạn trong năm tuyển sinh hiện hành (năm mới nhất có kỳ thi; nếu chưa có kỳ thi thì năm mới nhất có đợt).
 *
 * Cấu trúc trả về:
 *  - metrics:  [[giá trị, nhãn, gợi ý, màu]]  (4 thẻ)
 *  - progress: ['title','desc','rows' => [[nhãn, mô tả, đã xong, tổng]]]
 *  - todo:     [[nhãn, mô tả, số lượng, trang, mã module?]]  (việc cần xử lý)
 *  - table:    ['title','desc','head' => [...], 'rows' => [[...]], 'empty', 'link' => [đường dẫn, nhãn]] | null
 */
require_once dirname(__DIR__) . '/config/database.php';

function rd_q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function rd_int(string $sql, array $params = []): int {
    return (int)rd_q($sql, $params)->fetchColumn();
}

/** Năm tuyển sinh hiện hành. */
function rd_nam_hien_hanh(): int {
    $nam = rd_int('SELECT COALESCE(MAX(d.namTuyenSinh), 0) FROM KyThi kt JOIN DotTuyenSinh d ON d.maDot = kt.maDot');
    return $nam ?: rd_int('SELECT COALESCE(MAX(namTuyenSinh), 0) FROM DotTuyenSinh');
}

/** Câu truy vấn con: các kỳ thi của năm (tham số ?). */
const RD_KY_THI = 'SELECT kt.maKyThi FROM KyThi kt JOIN DotTuyenSinh d ON d.maDot = kt.maDot WHERE d.namTuyenSinh = ?';
/** Câu truy vấn con: thí sinh thuộc khóa cũ (có bài thi ở kỳ thi năm khác) - loại khỏi số liệu năm hiện hành. */
const RD_TS_KHOA_CU = 'SELECT b.maThiSinh FROM BaiThi b JOIN KyThi kt ON kt.maKyThi = b.maKyThi
    JOIN DotTuyenSinh d ON d.maDot = kt.maDot WHERE d.namTuyenSinh <> ?';

function rd_pct(int $done, int $total): string {
    return $total > 0 ? number_format($done / $total * 100, 1, ',', '.') . '%' : '0%';
}

function rd_num(int $n): string {
    return number_format($n, 0, ',', '.');
}

function role_dashboard(array $user): ?array {
    $roles = [
        'BAN_TUYEN_SINH' => 'rd_ban_tuyen_sinh',
        'HD_TUYEN_SINH' => 'rd_hd_tuyen_sinh',
        'HD_COI_THI' => 'rd_hd_coi_thi',
        'HD_RA_DE' => 'rd_hd_ra_de',
        'CAT_PHACH' => 'rd_cat_phach',
        'HD_PHUC_KHAO' => 'rd_hd_phuc_khao',
        'GVCN' => 'rd_gvcn',
    ];
    $fn = $roles[(string)($user['vaiTro'] ?? '')] ?? null;
    if ($fn === null) return null;
    try {
        $nam = rd_nam_hien_hanh();
        $data = $fn($user, $nam);
        $data['nam'] = $nam;
        // Mỗi việc: [nhãn, mô tả, số lượng, trang, mã module (mặc định = thư mục đầu của trang)]
        $data['todo'] = array_values(array_filter($data['todo'] ?? [],
            static fn(array $t): bool => can_access_module($user, $t[4] ?? explode('/', $t[3])[0])));
        return $data;
    } catch (Throwable $e) {
        error_log('role_dashboard: ' . $e->getMessage());
        return null;
    }
}

/** Ban Tuyển sinh Sở: hồ sơ, tổ chức thi (phòng, SBD), chấm và công bố điểm, phê duyệt kết quả. */
function rd_ban_tuyen_sinh(array $user, int $nam): array {
    $kt = RD_KY_THI; $cu = RD_TS_KHOA_CU;
    $hs = rd_q("SELECT COUNT(*) tong, SUM(trangThaiDangKyDuThi = 'Đã duyệt') duyet, SUM(trangThaiDangKyDuThi = 'Chưa duyệt') cho,
                       SUM(trangThaiDangKyDuThi = 'Đã duyệt' AND soBaoDanh IS NOT NULL) sbd
                FROM ThiSinh WHERE maThiSinh NOT IN ($cu)", [$nam])->fetch();
    $tong = (int)$hs['tong']; $duyet = (int)$hs['duyet']; $sbd = (int)$hs['sbd'];
    $phong = rd_q("SELECT COUNT(*) soPhong, COALESCE(SUM(p.sucChua), 0) sucChua, COUNT(DISTINCT dt.maDiemThi) diemThi
                   FROM PhongThi p JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE dt.maKyThi IN ($kt)", [$nam])->fetch();
    $daPhan = rd_int("SELECT COUNT(DISTINCT pp.maThiSinh) FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong = pp.maPhong
                      JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE pp.trangThai <> 'Đã hủy' AND dt.maKyThi IN ($kt)", [$nam]);
    $cham = rd_q("SELECT COUNT(b.maBaiThi) tong, SUM(k.maKetQuaChamThi IS NOT NULL) daCham, SUM(k.trangThaiCongBo = 'Đã công bố') congBo
                  FROM BaiThi b LEFT JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi WHERE b.maKyThi IN ($kt)", [$nam])->fetch();
    $baiThi = (int)$cham['tong']; $daCham = (int)$cham['daCham']; $congBo = (int)$cham['congBo'];
    $monChuaCongBo = rd_int("SELECT COUNT(*) FROM (SELECT b.maMonThi FROM BaiThi b JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
                             WHERE b.maKyThi IN ($kt) GROUP BY b.maMonThi HAVING SUM(k.trangThaiCongBo = 'Đã công bố') < COUNT(*)) x", [$nam]);
    $dsChoDuyet = rd_int("SELECT COUNT(*) FROM DanhSachKetQuaTuyenSinh WHERE namTuyenSinh = ? AND trangThaiPheDuyet <> 'Đã phê duyệt'", [$nam]);

    return [
        'title' => 'Bảng điều khiển Ban Tuyển sinh',
        'eyebrow' => 'Tổng quan tuyển sinh năm ' . $nam,
        'desc' => 'Theo dõi hồ sơ dự thi, tổ chức phòng thi, cấp số báo danh, chấm và công bố điểm.',
        'metrics' => [
            [rd_num($tong), 'Hồ sơ thí sinh', rd_num($duyet) . ' hồ sơ đã duyệt', 'sky'],
            [rd_num((int)$phong['soPhong']), 'Phòng thi', rd_num((int)$phong['diemThi']) . ' điểm thi · ' . rd_num((int)$phong['sucChua']) . ' chỗ', 'purple'],
            [rd_num($sbd), 'Đã cấp số báo danh', 'trên ' . rd_num($duyet) . ' hồ sơ đã duyệt', 'mint'],
            [rd_pct($congBo, $baiThi), 'Điểm đã công bố', rd_num($congBo) . ' / ' . rd_num($baiThi) . ' bài thi', 'orange'],
        ],
        'progress' => [
            'title' => 'Tiến độ tổ chức kỳ thi',
            'desc' => 'Các bước từ duyệt hồ sơ đến công bố điểm của năm ' . $nam,
            'rows' => [
                ['Duyệt hồ sơ dự thi', 'Hồ sơ đã duyệt / tổng hồ sơ', $duyet, $tong],
                ['Phân phòng thi', 'Thí sinh đã xếp phòng / hồ sơ đã duyệt', $daPhan, $duyet],
                ['Cấp số báo danh', 'Thí sinh có SBD / hồ sơ đã duyệt', $sbd, $duyet],
                ['Chấm thi', 'Bài đã chấm / tổng bài thi', $daCham, $baiThi],
                ['Công bố điểm', 'Bài đã công bố / tổng bài thi', $congBo, $baiThi],
            ],
        ],
        'todo' => [
            ['Hồ sơ chờ duyệt', 'Hồ sơ dự thi chưa được duyệt', (int)$hs['cho'], 'candidates/'],
            ['Thí sinh chưa xếp phòng', 'Đã duyệt nhưng chưa có phòng thi', max(0, $duyet - $daPhan), 'exam/phan-phong.php'],
            ['Thí sinh chưa có SBD', 'Đã duyệt nhưng chưa cấp số báo danh', max(0, $duyet - $sbd), 'candidates/cap-so-bao-danh.php'],
            ['Môn chưa công bố điểm', 'Môn còn bài đã chấm chưa công bố', $monChuaCongBo, 'publication/diem-thi.php'],
            ['Danh sách tuyển sinh chờ duyệt', 'Danh sách kết quả chưa phê duyệt', $dsChoDuyet, 'publication/tuyen-sinh.php', 'publication-approval'],
        ],
        'table' => null,
    ];
}

/** Hội đồng tuyển sinh: nguyện vọng, xét tuyển, công bố kết quả và nhập học. */
function rd_hd_tuyen_sinh(array $user, int $nam): array {
    $nv = rd_q("SELECT COUNT(*) tong, COUNT(DISTINCT n.maThiSinh) thiSinh FROM NguyenVong n
                JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh WHERE q.namTuyenSinh = ?", [$nam])->fetch();
    // Nguyện vọng chưa xét: chưa có kết quả xét tuyển hoặc kết quả còn 'Chưa xét'.
    $xt = rd_q("SELECT COALESCE(SUM(x.trangThaiXetTuyen = 'Trúng tuyển'), 0) trung,
                       COALESCE(SUM(x.maKetQua IS NULL OR x.trangThaiXetTuyen = 'Chưa xét'), 0) chuaXet
                FROM NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh
                LEFT JOIN KetQuaXetTuyen x ON x.maNguyenVong = n.maNguyenVong WHERE q.namTuyenSinh = ?", [$nam])->fetch();
    $nh = rd_q("SELECT SUM(h.trangThaiNhapHoc = 'Đã xác nhận') xacNhan, SUM(h.trangThaiNhapHoc = 'Chưa xác nhận') chua
                FROM TinhTrangNhapHoc h JOIN KetQuaXetTuyen x ON x.maKetQua = h.maKetQua
                JOIN NguyenVong n ON n.maNguyenVong = x.maNguyenVong
                JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh WHERE q.namTuyenSinh = ?", [$nam])->fetch();
    $trung = (int)$xt['trung'];
    $truong = rd_q("SELECT p.tenTruongTHPT,
                COALESCE((SELECT SUM(i.chiTieuTuyenSinh) FROM ThongTinTuyenSinh i JOIN DotTuyenSinh d ON d.maDot = i.maDot
                          WHERE i.maTruongTHPT = p.maTruongTHPT AND d.namTuyenSinh = ?), 0) chiTieu,
                (SELECT COUNT(*) FROM NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh
                  WHERE n.maTruongTHPT = p.maTruongTHPT AND n.thuTuNguyenVong = 1 AND q.namTuyenSinh = ?) nv1,
                (SELECT COUNT(*) FROM KetQuaXetTuyen x JOIN NguyenVong n ON n.maNguyenVong = x.maNguyenVong
                   JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh
                  WHERE x.maTruongTHPT = p.maTruongTHPT AND x.trangThaiXetTuyen = 'Trúng tuyển' AND q.namTuyenSinh = ?) trung
            FROM TruongTHPT p ORDER BY p.maTruongTHPT", [$nam, $nam, $nam])->fetchAll();
    $rows = [];
    foreach ($truong as $t) {
        if ((int)$t['chiTieu'] === 0 && (int)$t['nv1'] === 0) continue; // trường không tham gia năm này
        $rows[] = [$t['tenTruongTHPT'], 'Chỉ tiêu ' . rd_num((int)$t['chiTieu']) . ' · NV1 ' . rd_num((int)$t['nv1']), (int)$t['trung'], (int)$t['chiTieu']];
    }
    $dsChuaCongBo = rd_int("SELECT COUNT(*) FROM DanhSachKetQuaTuyenSinh WHERE namTuyenSinh = ? AND trangThaiCongBo <> 'Đã công bố'", [$nam]);

    return [
        'title' => 'Bảng điều khiển Hội đồng tuyển sinh',
        'eyebrow' => 'Xét tuyển lớp 10 năm ' . $nam,
        'desc' => 'Theo dõi nguyện vọng, kết quả xét tuyển so với chỉ tiêu, công bố kết quả và xác nhận nhập học.',
        'metrics' => [
            [rd_num((int)$nv['thiSinh']), 'Thí sinh đăng ký NV', rd_num((int)$nv['tong']) . ' nguyện vọng', 'sky'],
            [rd_num($trung), 'Trúng tuyển', rd_num((int)$xt['chuaXet']) . ' nguyện vọng chưa xét', 'mint'],
            [rd_num((int)$nh['xacNhan']), 'Đã xác nhận nhập học', 'trên ' . rd_num($trung) . ' thí sinh trúng tuyển', 'purple'],
            [rd_num($dsChuaCongBo), 'Danh sách chưa công bố', 'Danh sách kết quả năm ' . $nam, 'orange'],
        ],
        'progress' => [
            'title' => 'Trúng tuyển so với chỉ tiêu',
            'desc' => 'Số thí sinh trúng tuyển / chỉ tiêu từng trường THPT',
            'rows' => $rows,
        ],
        'todo' => [
            ['Nguyện vọng chưa xét', 'Chạy xét tuyển cho các nguyện vọng còn lại', (int)$xt['chuaXet'], 'admission/'],
            ['Danh sách chưa công bố', 'Công bố kết quả tuyển sinh sau khi được phê duyệt', $dsChuaCongBo, 'publication/tuyen-sinh.php'],
            ['Chưa xác nhận nhập học', 'Thí sinh trúng tuyển chưa xác nhận', (int)$nh['chua'], 'enrollment/'],
        ],
        'table' => null,
    ];
}

/** Hội đồng coi thi: điểm thi, phòng thi và phân công cán bộ coi thi. */
function rd_hd_coi_thi(array $user, int $nam): array {
    $kt = RD_KY_THI;
    $phong = rd_q("SELECT COUNT(*) soPhong, COUNT(DISTINCT dt.maDiemThi) diemThi FROM PhongThi p
                   JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE dt.maKyThi IN ($kt)", [$nam])->fetch();
    $soPhong = (int)$phong['soPhong'];
    $thiSinh = rd_int("SELECT COUNT(DISTINCT pp.maThiSinh) FROM PhanPhongThi pp JOIN PhongThi p ON p.maPhong = pp.maPhong
                       JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE pp.trangThai <> 'Đã hủy' AND dt.maKyThi IN ($kt)", [$nam]);
    $pc = rd_q("SELECT COUNT(*) tong, COUNT(DISTINCT pc.maCanBo) canBo FROM PhanCongCoiThi pc JOIN PhongThi p ON p.maPhong = pc.maPhong
                JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE dt.maKyThi IN ($kt)", [$nam])->fetch();
    $theoMon = rd_q("SELECT m.tenMonThi,
                (SELECT COUNT(DISTINCT pc.maPhong) FROM PhanCongCoiThi pc JOIN PhongThi p ON p.maPhong = pc.maPhong
                   JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi WHERE pc.maMonThi = m.maMonThi AND dt.maKyThi IN ($kt)) daPhanCong
            FROM MonThi m ORDER BY m.maMonThi", [$nam])->fetchAll();
    $rows = []; $thieu = 0;
    foreach ($theoMon as $m) {
        $rows[] = [$m['tenMonThi'], 'Phòng đã có cán bộ coi thi / tổng phòng', (int)$m['daPhanCong'], $soPhong];
        $thieu += max(0, $soPhong - (int)$m['daPhanCong']);
    }
    $cuaToi = rd_q("SELECT p.tenPhong, dt.tenDiemThi, m.tenMonThi, pc.vaiTro FROM PhanCongCoiThi pc
                    JOIN PhongThi p ON p.maPhong = pc.maPhong JOIN DiemThi dt ON dt.maDiemThi = p.maDiemThi
                    JOIN MonThi m ON m.maMonThi = pc.maMonThi
                    WHERE pc.maCanBo = ? AND dt.maKyThi IN ($kt) ORDER BY dt.tenDiemThi, p.tenPhong, m.maMonThi LIMIT 8",
                    [(string)($user['maCanBo'] ?? ''), $nam])->fetchAll(PDO::FETCH_NUM);

    return [
        'title' => 'Bảng điều khiển Hội đồng coi thi',
        'eyebrow' => 'Kỳ thi năm ' . $nam,
        'desc' => 'Theo dõi điểm thi, phòng thi và tình hình phân công cán bộ coi thi theo môn.',
        'metrics' => [
            [rd_num((int)$phong['diemThi']), 'Điểm thi', 'Kỳ thi năm ' . $nam, 'sky'],
            [rd_num($soPhong), 'Phòng thi', rd_num($thiSinh) . ' thí sinh đã xếp phòng', 'purple'],
            [rd_num((int)$pc['tong']), 'Lượt phân công coi thi', rd_num((int)$pc['canBo']) . ' cán bộ tham gia', 'mint'],
            [rd_num($thieu), 'Phòng · môn chưa có cán bộ', 'Cần bổ sung phân công', 'orange'],
        ],
        'progress' => [
            'title' => 'Phân công coi thi theo môn',
            'desc' => 'Số phòng đã có cán bộ coi thi trên tổng số phòng',
            'rows' => $rows,
        ],
        'todo' => [
            ['Phòng · môn chưa phân công', 'Bổ sung cán bộ coi thi', $thieu, 'assignments/'],
        ],
        'table' => [
            'title' => 'Nhiệm vụ coi thi của tôi',
            'desc' => 'Các phòng thi bạn được phân công',
            'head' => ['Phòng thi', 'Điểm thi', 'Môn thi', 'Vai trò'],
            'rows' => $cuaToi,
            'empty' => 'Bạn chưa được phân công coi thi trong kỳ thi này.',
            'link' => ['assignments/', 'Xem phân công →'],
        ],
    ];
}

/** Hội đồng ra đề: phân công ra đề theo môn. */
function rd_hd_ra_de(array $user, int $nam): array {
    $kt = RD_KY_THI;
    $pc = rd_q("SELECT COUNT(*) tong, COUNT(DISTINCT maCanBo) canBo, COUNT(DISTINCT maMonThi) mon,
                       SUM(thoiGianThucHien IS NOT NULL) coLich
                FROM PhanCongRaDe WHERE maKyThi IN ($kt)", [$nam])->fetch();
    $soMon = rd_int('SELECT COUNT(*) FROM MonThi');
    $theoMon = rd_q("SELECT m.tenMonThi, COUNT(r.maPhanCong) tong, SUM(r.thoiGianThucHien IS NOT NULL) coLich
            FROM MonThi m LEFT JOIN PhanCongRaDe r ON r.maMonThi = m.maMonThi AND r.maKyThi IN ($kt)
            GROUP BY m.maMonThi, m.tenMonThi ORDER BY m.maMonThi", [$nam])->fetchAll();
    $rows = [];
    foreach ($theoMon as $m) $rows[] = [$m['tenMonThi'], rd_num((int)$m['tong']) . ' cán bộ được phân công', (int)$m['coLich'], (int)$m['tong']];
    $maCanBo = (string)($user['maCanBo'] ?? '');
    $cuaToi = rd_q("SELECT m.tenMonThi, r.thongTinNhiemVu,
                    COALESCE(DATE_FORMAT(r.thoiGianThucHien, '%d/%m/%Y %H:%i'), 'Chưa xếp lịch')
                    FROM PhanCongRaDe r JOIN MonThi m ON m.maMonThi = r.maMonThi
                    WHERE r.maCanBo = ? AND r.maKyThi IN ($kt) ORDER BY r.thoiGianThucHien, m.maMonThi LIMIT 8", [$maCanBo, $nam])->fetchAll(PDO::FETCH_NUM);

    return [
        'title' => 'Bảng điều khiển Hội đồng ra đề',
        'eyebrow' => 'Kỳ thi năm ' . $nam,
        'desc' => 'Theo dõi phân công ra đề theo môn và lịch thực hiện nhiệm vụ của bạn.',
        'metrics' => [
            [rd_num((int)$pc['mon']) . '/' . rd_num($soMon), 'Môn đã phân công', 'Môn thi có cán bộ ra đề', 'sky'],
            [rd_num((int)$pc['tong']), 'Phân công ra đề', rd_num((int)$pc['canBo']) . ' cán bộ tham gia', 'purple'],
            [rd_num((int)$pc['coLich']), 'Đã xếp lịch thực hiện', 'trên ' . rd_num((int)$pc['tong']) . ' phân công', 'mint'],
            [rd_num(count($cuaToi)), 'Nhiệm vụ của tôi', 'Trong kỳ thi năm ' . $nam, 'orange'],
        ],
        'progress' => [
            'title' => 'Lịch ra đề theo môn',
            'desc' => 'Phân công đã xếp thời gian thực hiện / tổng phân công',
            'rows' => $rows,
        ],
        'todo' => [
            ['Môn chưa có cán bộ ra đề', 'Liên hệ Ban Tuyển sinh để phân công', max(0, $soMon - (int)$pc['mon']), 'exam/phan-cong-ra-de.php'],
            ['Phân công chưa xếp lịch', 'Chưa có thời gian thực hiện', (int)$pc['tong'] - (int)$pc['coLich'], 'exam/phan-cong-ra-de.php'],
        ],
        'table' => [
            'title' => 'Nhiệm vụ ra đề của tôi',
            'desc' => 'Môn thi và thời gian thực hiện được giao',
            'head' => ['Môn thi', 'Nhiệm vụ', 'Thời gian thực hiện'],
            'rows' => $cuaToi,
            'empty' => 'Bạn chưa được phân công ra đề trong kỳ thi này.',
            'link' => ['exam/phan-cong-ra-de.php', 'Xem phân công →'],
        ],
    ];
}

/** Bộ phận cắt phách: lô bài thi và số phách. */
function rd_cat_phach(array $user, int $nam): array {
    $kt = RD_KY_THI;
    $bt = rd_q("SELECT COUNT(*) tong, SUM(soPhach IS NOT NULL) phach, SUM(maLoBaiThi IS NOT NULL) coLo, COUNT(DISTINCT maLoBaiThi) lo
                FROM BaiThi WHERE maKyThi IN ($kt)", [$nam])->fetch();
    $tong = (int)$bt['tong']; $phach = (int)$bt['phach'];
    $theoMon = rd_q("SELECT m.tenMonThi, COUNT(b.maBaiThi) tong, SUM(b.soPhach IS NOT NULL) phach, COUNT(DISTINCT b.maLoBaiThi) lo
            FROM BaiThi b JOIN MonThi m ON m.maMonThi = b.maMonThi WHERE b.maKyThi IN ($kt)
            GROUP BY m.maMonThi, m.tenMonThi ORDER BY m.maMonThi", [$nam])->fetchAll();
    $rows = [];
    foreach ($theoMon as $m) $rows[] = [$m['tenMonThi'], rd_num((int)$m['lo']) . ' lô bài thi', (int)$m['phach'], (int)$m['tong']];

    return [
        'title' => 'Bảng điều khiển cắt phách',
        'eyebrow' => 'Kỳ thi năm ' . $nam,
        'desc' => 'Theo dõi lô bài thi và tiến độ đánh số phách theo môn.',
        'metrics' => [
            [rd_num((int)$bt['lo']), 'Lô bài thi', 'Kỳ thi năm ' . $nam, 'sky'],
            [rd_num($tong), 'Bài thi', rd_num((int)$bt['coLo']) . ' bài đã vào lô', 'purple'],
            [rd_num($phach), 'Đã có số phách', rd_pct($phach, $tong) . ' tổng số bài', 'mint'],
            [rd_num($tong - $phach), 'Chưa có số phách', 'Cần tiếp tục xử lý', 'orange'],
        ],
        'progress' => [
            'title' => 'Tiến độ đánh số phách theo môn',
            'desc' => 'Bài đã có số phách / tổng số bài thi',
            'rows' => $rows,
        ],
        'todo' => [
            ['Bài chưa có số phách', 'Đánh số phách trước khi chuyển chấm', $tong - $phach, 'papers/'],
            ['Bài chưa vào lô', 'Bài thi chưa gắn lô bài thi', $tong - (int)$bt['coLo'], 'papers/'],
        ],
        'table' => null,
    ];
}

/** Hội đồng phúc khảo: yêu cầu phúc khảo và kết quả. */
function rd_hd_phuc_khao(array $user, int $nam): array {
    $kt = RD_KY_THI;
    $yc = rd_q("SELECT COUNT(*) tong, SUM(y.trangThai = 'Chờ xử lý') cho, SUM(r.maKetQua IS NOT NULL) xong,
                       SUM(r.maKetQua IS NOT NULL AND r.diemSauPhucKhao <> r.diemTruocPhucKhao) doiDiem
                FROM YeuCauPhucKhao y JOIN BaiThi b ON b.maBaiThi = y.maBaiThi
                LEFT JOIN KetQuaPhucKhao r ON r.maYeuCau = y.maYeuCau WHERE b.maKyThi IN ($kt)", [$nam])->fetch();
    $theoMon = rd_q("SELECT m.tenMonThi, COUNT(*) tong, SUM(r.maKetQua IS NOT NULL) xong
            FROM YeuCauPhucKhao y JOIN BaiThi b ON b.maBaiThi = y.maBaiThi JOIN MonThi m ON m.maMonThi = b.maMonThi
            LEFT JOIN KetQuaPhucKhao r ON r.maYeuCau = y.maYeuCau WHERE b.maKyThi IN ($kt)
            GROUP BY m.maMonThi, m.tenMonThi ORDER BY m.maMonThi", [$nam])->fetchAll();
    $rows = [];
    foreach ($theoMon as $m) $rows[] = [$m['tenMonThi'], 'Yêu cầu đã có kết quả / tổng yêu cầu', (int)$m['xong'], (int)$m['tong']];
    $ganDay = rd_q("SELECT y.maYeuCau, m.tenMonThi, DATE_FORMAT(y.ngayYeuCau, '%d/%m/%Y'), y.trangThai
                    FROM YeuCauPhucKhao y JOIN BaiThi b ON b.maBaiThi = y.maBaiThi JOIN MonThi m ON m.maMonThi = b.maMonThi
                    WHERE b.maKyThi IN ($kt) ORDER BY (y.trangThai = 'Chờ xử lý') DESC, y.ngayYeuCau DESC LIMIT 6", [$nam])->fetchAll(PDO::FETCH_NUM);

    return [
        'title' => 'Bảng điều khiển Hội đồng phúc khảo',
        'eyebrow' => 'Phúc khảo kỳ thi năm ' . $nam,
        'desc' => 'Theo dõi yêu cầu phúc khảo, tiến độ xử lý theo môn và các bài thay đổi điểm.',
        'metrics' => [
            [rd_num((int)$yc['tong']), 'Yêu cầu phúc khảo', 'Kỳ thi năm ' . $nam, 'sky'],
            [rd_num((int)$yc['cho']), 'Chờ xử lý', 'Cần chấm phúc khảo', 'orange'],
            [rd_num((int)$yc['xong']), 'Đã có kết quả', rd_pct((int)$yc['xong'], (int)$yc['tong']) . ' số yêu cầu', 'mint'],
            [rd_num((int)$yc['doiDiem']), 'Bài thay đổi điểm', 'Sau phúc khảo', 'purple'],
        ],
        'progress' => [
            'title' => 'Tiến độ phúc khảo theo môn',
            'desc' => 'Yêu cầu đã có kết quả / tổng yêu cầu',
            'rows' => $rows,
        ],
        'todo' => [
            ['Yêu cầu chờ xử lý', 'Chấm phúc khảo và ghi kết luận', (int)$yc['cho'], 'appeals/'],
        ],
        'table' => [
            'title' => 'Yêu cầu gần nhất',
            'desc' => 'Ưu tiên yêu cầu đang chờ xử lý',
            'head' => ['Mã yêu cầu', 'Môn thi', 'Ngày yêu cầu', 'Trạng thái'],
            'rows' => $ganDay,
            'empty' => 'Chưa có yêu cầu phúc khảo trong kỳ thi này.',
            'link' => ['appeals/', 'Xem tất cả →'],
        ],
    ];
}

/** GVCN lớp 9: hồ sơ học sinh của trường THCS mình phụ trách. */
function rd_gvcn(array $user, int $nam): array {
    $cu = RD_TS_KHOA_CU;
    $thcs = (string)rd_q('SELECT COALESCE(maTruongTHCS, \'\') FROM CanBo WHERE maCanBo = ?', [(string)($user['maCanBo'] ?? '')])->fetchColumn();
    $tenThcs = $thcs !== '' ? (string)rd_q('SELECT tenTruongTHCS FROM TruongTHCS WHERE maTruongTHCS = ?', [$thcs])->fetchColumn() : '';
    $loc = $thcs !== '' ? ' AND t.maTruongTHCS = ?' : '';
    $p = $thcs !== '' ? [$nam, $thcs] : [$nam];
    $hs = rd_q("SELECT COUNT(*) tong, SUM(t.trangThaiDangKyDuThi = 'Đã duyệt') duyet, SUM(t.trangThaiDangKyDuThi = 'Chưa duyệt') cho,
                       SUM(t.trangThaiDangKyDuThi = 'Từ chối') tuChoi, SUM(t.soBaoDanh IS NOT NULL) sbd,
                       SUM(EXISTS(SELECT 1 FROM NguyenVong n WHERE n.maThiSinh = t.maThiSinh)) coNV
                FROM ThiSinh t WHERE t.maThiSinh NOT IN ($cu)$loc", $p)->fetch();
    $tong = (int)$hs['tong'];

    return [
        'title' => 'Bảng điều khiển giáo viên chủ nhiệm',
        'eyebrow' => ($tenThcs !== '' ? $tenThcs . ' · ' : '') . 'Tuyển sinh năm ' . $nam,
        'desc' => 'Theo dõi hồ sơ dự thi, nguyện vọng và số báo danh của học sinh lớp 9' . ($tenThcs !== '' ? ' trường ' . $tenThcs : '') . '.',
        'metrics' => [
            [rd_num($tong), 'Học sinh lớp 9', $tenThcs !== '' ? $tenThcs : 'Tất cả trường THCS', 'sky'],
            [rd_num((int)$hs['duyet']), 'Hồ sơ đã duyệt', rd_num((int)$hs['cho']) . ' hồ sơ chờ duyệt', 'mint'],
            [rd_num((int)$hs['coNV']), 'Đã đăng ký nguyện vọng', 'trên ' . rd_num($tong) . ' học sinh', 'purple'],
            [rd_num((int)$hs['tuChoi']), 'Hồ sơ bị từ chối', 'Cần hướng dẫn bổ sung', 'orange'],
        ],
        'progress' => [
            'title' => 'Tiến độ hồ sơ học sinh',
            'desc' => 'Số học sinh đã hoàn thành từng bước',
            'rows' => [
                ['Hồ sơ dự thi được duyệt', 'Đã duyệt / tổng học sinh', (int)$hs['duyet'], $tong],
                ['Đăng ký nguyện vọng', 'Có ít nhất 1 nguyện vọng / tổng học sinh', (int)$hs['coNV'], $tong],
                ['Có số báo danh', 'Đã được cấp SBD / tổng học sinh', (int)$hs['sbd'], $tong],
            ],
        ],
        'todo' => [
            ['Hồ sơ chờ duyệt', 'Kiểm tra và hoàn thiện hồ sơ', (int)$hs['cho'], 'candidates/'],
            ['Hồ sơ bị từ chối', 'Liên hệ học sinh bổ sung thông tin', (int)$hs['tuChoi'], 'candidates/'],
            ['Chưa đăng ký nguyện vọng', 'Nhắc học sinh đăng ký trước hạn', $tong - (int)$hs['coNV'], 'candidates/'],
        ],
        'table' => null,
    ];
}
