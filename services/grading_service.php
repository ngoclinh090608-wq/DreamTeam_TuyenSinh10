<?php
declare(strict_types=1);
/**
 * Nghiệp vụ chấm thi và công bố điểm (UC12 – UC15).
 * Bảng dùng: KyThi, MonThi, BaiThi, KetQuaChamThi, LichSuChinhSuaDiem.
 * Tên hàm bám theo thiết kế lớp trong báo cáo Tuần 08; câu thông báo bám nguyên văn báo cáo giữa kỳ (mục 3.4).
 *
 * Lỗi nghiệp vụ ném ra bằng GradingException: message là câu thông báo trong báo cáo,
 * details() là các gợi ý thêm (không bắt buộc) hiện bên dưới.
 */
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/business_exception.php';

/** Mặc định khi gọi từ nơi không có người đăng nhập (trang cập nhật truyền tên tài khoản đang đăng nhập). */
const GRADING_NGUOI_THUC_HIEN = 'Hội đồng chấm thi';
const GRADING_DA_CONG_BO = 'Đã công bố';
const GRADING_DA_CHAM = 'Đã chấm';
/** Bước nhảy điểm hợp lệ (UC13 – 9.1 “sai bước nhảy điểm”). */
const GRADING_BUOC_DIEM = 0.25;

// ---------- Câu thông báo theo báo cáo giữa kỳ ----------
// UC05
const TB_NHAP_DIEM_THANH_CONG = 'Nhập điểm thi thành công.';
const TB_KHONG_CO_BAI_THI = 'Không có bài thi cần nhập điểm.';
const TB_DIEM_NHAP_KHONG_HOP_LE = 'Điểm thi không hợp lệ.';
const TB_BAI_THI_CHUA_DU_DIEU_KIEN = 'Bài thi chưa đủ điều kiện nhập điểm.';
const TB_DIEM_DA_XAC_NHAN = 'Điểm bài thi đã được xác nhận chính thức.';
const TB_LOI_LUU_DIEM = 'Không thể lưu điểm thi.';

// UC12
const TB_TRA_CUU_THIEU = 'Vui lòng nhập đầy đủ điều kiện tra cứu.';
const TB_KHONG_TIM_THAY_KQ = 'Không tìm thấy kết quả chấm thi phù hợp.';
const TB_CHUA_CO_LICH_SU = 'Kết quả chấm thi này chưa có lịch sử chỉnh sửa điểm.';
const TB_LOI_TRUY_XUAT_LICH_SU = 'Không thể truy xuất lịch sử chỉnh sửa điểm. Vui lòng thử lại sau.';
// UC13
const TB_PHACH_KHONG_HOP_LE = 'Mã phách không hợp lệ. Vui lòng kiểm tra lại.';
const TB_KHONG_TIM_THAY_BAI = 'Không tìm thấy bài thi tương ứng với mã phách.';
const TB_CHUA_CO_KET_QUA = 'Bài thi chưa có kết quả chấm thi để cập nhật.';
const TB_DIEM_KHONG_HOP_LE = 'Điểm cập nhật không hợp lệ.';
const TB_DIEM_DAU_PHAY = 'Vui lòng dùng dấu chấm (.) để nhập phần thập phân, không dùng dấu phẩy (,).';
const TB_THIEU_LY_DO = 'Vui lòng nhập lý do chỉnh sửa điểm.';
const TB_CAP_NHAT_THANH_CONG = 'Cập nhật kết quả chấm thi thành công.';
const TB_LOI_CAP_NHAT = 'Không thể cập nhật kết quả chấm thi. Vui lòng thực hiện lại.';
const TB_LOI_GHI_LICH_SU = 'Không thể ghi nhận lịch sử chỉnh sửa điểm. Kết quả chấm thi chưa được cập nhật.';
// UC14
const TB_CHON_KY_MON = 'Vui lòng chọn đầy đủ Kỳ thi và Môn thi.';
const TB_CHUA_CO_DU_LIEU = 'Chưa có dữ liệu kết quả chấm thi cho Kỳ thi và Môn thi được chọn.';
const TB_LOI_THONG_KE = 'Không thể thực hiện thống kê tại thời điểm hiện tại. Vui lòng thử lại sau.';
// UC15
const TB_DA_CONG_BO = 'Kết quả chấm thi đã được công bố.';
const TB_CHUA_DU_DIEU_KIEN = 'Kết quả chấm thi chưa đủ điều kiện công bố.';
const TB_CONG_BO_THANH_CONG = 'Công bố điểm thi thành công.';
const TB_LOI_CONG_BO = 'Không thể công bố điểm thi tại thời điểm hiện tại. Vui lòng thử lại sau.';

final class GradingException extends BusinessException {}

// ---------- Danh mục dùng chung ----------

function grading_ds_ky_thi(): array {
    return db()->query('SELECT maKyThi, tenKyThi FROM KyThi ORDER BY thoiGianKetThuc DESC, maKyThi')->fetchAll();
}

function grading_ds_mon_thi(): array {
    return db()->query('SELECT maMonThi, tenMonThi, thangDiem FROM MonThi ORDER BY maMonThi')->fetchAll();
}

function grading_chuan_hoa_phach(string $soPhach): string {
    return strtoupper(trim($soPhach));
}

function grading_fmt_diem(mixed $diem): string {
    if ($diem === null || $diem === '') return '—';
    return number_format((float)$diem, 2, '.', '');
}

/** 10.00 → “10”, 7.50 → “7.5”. */
function grading_fmt_gon(mixed $diem): string {
    return rtrim(rtrim(grading_fmt_diem($diem), '0'), '.');
}

// ---------- UC12: Xem lịch sử chỉnh sửa điểm ----------

/** Bước 4–6: tìm kết quả chấm thi theo kỳ thi + môn thi + mã phách. */
function timBaiThi(string $maKyThi, string $maMonThi, string $soPhach): array {
    $soPhach = grading_chuan_hoa_phach($soPhach);
    if ($maKyThi === '' || $maMonThi === '' || $soPhach === '') throw new GradingException(TB_TRA_CUU_THIEU);
    $st = db()->prepare(
        'SELECT b.maBaiThi, b.soPhach, b.trangThaiCham, kt.maKyThi, kt.tenKyThi, m.maMonThi, m.tenMonThi, m.thangDiem,
                k.maKetQuaChamThi, k.diemThi, k.nguoiNhap, k.thoiDiemNhap, k.trangThaiCongBo
         FROM BaiThi b
         JOIN KyThi kt ON kt.maKyThi = b.maKyThi
         JOIN MonThi m ON m.maMonThi = b.maMonThi
         JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.maKyThi = ? AND b.maMonThi = ? AND b.soPhach = ?'
    );
    $st->execute([$maKyThi, $maMonThi, $soPhach]);
    $row = $st->fetch();
    if (!$row) throw new GradingException(TB_KHONG_TIM_THAY_KQ);
    return $row;
}

/** Bước 9: các lần chỉnh sửa điểm của một kết quả chấm thi, mới nhất trước. */
function layLichSuChinhSua(string $maKetQuaChamThi): array {
    $st = db()->prepare(
        'SELECT maLichSu, diemTruocChinhSua, diemSauChinhSua, thoiGianChinhSua, nguoiThucHien, lyDoChinhSua
         FROM LichSuChinhSuaDiem WHERE maKetQuaChamThi = ?
         ORDER BY thoiGianChinhSua DESC, maLichSu DESC'
    );
    $st->execute([$maKetQuaChamThi]);
    return $st->fetchAll();
}

// ---------- UC13: Cập nhật kết quả chấm thi ----------

/** Bước 4: mã phách không trống, chỉ gồm chữ không dấu và số (vd P0052). */
function grading_phach_hop_le(string $soPhach): bool {
    return (bool)preg_match('/^[A-Z0-9]{2,20}$/', $soPhach);
}

/** Bước 4–6: tìm bài thi theo mã phách và kết quả chấm tương ứng. */
function timBaiThiTheoMaPhach(string $soPhach, ?PDO $pdo = null, bool $forUpdate = false): array {
    $soPhach = grading_chuan_hoa_phach($soPhach);
    if (!grading_phach_hop_le($soPhach)) throw new GradingException(TB_PHACH_KHONG_HOP_LE);
    $st = ($pdo ?? db())->prepare(
        'SELECT b.maBaiThi, b.soPhach, kt.maKyThi, kt.tenKyThi, m.maMonThi, m.tenMonThi, m.thangDiem,
                k.maKetQuaChamThi, k.diemThi, k.nguoiNhap, k.thoiDiemNhap, k.trangThaiCongBo
         FROM BaiThi b
         JOIN KyThi kt ON kt.maKyThi = b.maKyThi
         JOIN MonThi m ON m.maMonThi = b.maMonThi
         LEFT JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.soPhach = ?' . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $st->execute([$soPhach]);
    $row = $st->fetch();
    if (!$row) throw new GradingException(TB_KHONG_TIM_THAY_BAI);
    if ($row['maKetQuaChamThi'] === null) throw new GradingException(TB_CHUA_CO_KET_QUA);
    return $row;
}

/**
 * Bước 9: kiểm tra điểm mới (thang điểm, bước nhảy) và lý do.
 * @return array{0: ?float, 1: list<array{0:string,1:?string}>} điểm đã chuẩn hóa, danh sách [câu thông báo, gợi ý]
 */
function kiemTraKetQuaCapNhat(array $ketQua, string $diemMoiRaw, string $lyDo): array {
    $loi = [];
    $diem = null;
    $thang = (float)$ketQua['thangDiem'];
    $goiY = sprintf('Điểm phải từ 0 đến %s, bước nhảy %s điểm.', grading_fmt_gon($thang), grading_fmt_gon(GRADING_BUOC_DIEM));
    $raw = trim($diemMoiRaw);
    if (str_contains($raw, ',')) {
        // Dấu phẩy là lỗi gõ phím, không phải điểm sai: báo riêng để người dùng không hiểu nhầm.
        $loi[] = [TB_DIEM_DAU_PHAY, 'Ví dụ: nhập 7.25 thay vì 7,25.'];
    } elseif (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw)) {
        $loi[] = [TB_DIEM_KHONG_HOP_LE, $goiY];
    } else {
        $diem = round((float)$raw, 2);
        $soBuoc = $diem / GRADING_BUOC_DIEM;
        if ($diem > $thang) {
            $loi[] = [TB_DIEM_KHONG_HOP_LE, sprintf('Điểm không được lớn hơn %s.', grading_fmt_gon($thang))];
        } elseif (abs($soBuoc - round($soBuoc)) > 1e-9) {
            $loi[] = [TB_DIEM_KHONG_HOP_LE, sprintf('Điểm phải theo bước nhảy %s (ví dụ 7.25, 7.5, 7.75).', grading_fmt_gon(GRADING_BUOC_DIEM))];
        } elseif (abs($diem - (float)$ketQua['diemThi']) < 0.001) {
            $loi[] = [TB_DIEM_KHONG_HOP_LE, 'Điểm mới trùng với điểm hiện tại.'];
        }
    }
    $lyDo = trim($lyDo);
    if ($lyDo === '') $loi[] = [TB_THIEU_LY_DO, null];
    elseif (mb_strlen($lyDo, 'UTF-8') > 255) $loi[] = [TB_THIEU_LY_DO, 'Lý do chỉnh sửa tối đa 255 ký tự.'];
    return [$loi ? null : $diem, $loi];
}

/** Bước 12: ghi một dòng LichSuChinhSuaDiem, trả về mã lịch sử mới. Gọi bên trong transaction. */
function ghiNhanLichSu(PDO $pdo, string $maKetQuaChamThi, float $diemTruoc, float $diemSau, string $nguoiThucHien, string $lyDo): string {
    $max = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(maLichSu, 3) AS UNSIGNED)), 0) FROM LichSuChinhSuaDiem WHERE maLichSu LIKE 'LS%' FOR UPDATE")->fetchColumn();
    $maLichSu = 'LS' . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
    $pdo->prepare(
        'INSERT INTO LichSuChinhSuaDiem (maLichSu, diemTruocChinhSua, diemSauChinhSua, thoiGianChinhSua, nguoiThucHien, lyDoChinhSua, maKetQuaChamThi)
         VALUES (?, ?, ?, NOW(), ?, ?, ?)'
    )->execute([$maLichSu, $diemTruoc, $diemSau, $nguoiThucHien, $lyDo, $maKetQuaChamThi]);
    return $maLichSu;
}

/**
 * Bước 11–12: cập nhật điểm và ghi lịch sử trong cùng một transaction.
 * Lỗi khi cập nhật điểm → 11.1; lỗi khi ghi lịch sử → 12.1 (điểm được khôi phục nhờ rollback).
 * Lỗi kiểm tra: GradingException có message là câu thông báo đầu tiên, details() là toàn bộ [câu, gợi ý].
 */
function capNhatDiem(string $soPhach, string $diemMoiRaw, string $lyDo, string $nguoiThucHien, string $diemDaXem): array {
    $pdo = db();
    $buoc = 'cap_nhat';
    $pdo->beginTransaction();
    try {
        $kq = timBaiThiTheoMaPhach($soPhach, $pdo, true);
        if ($diemDaXem !== grading_fmt_diem($kq['diemThi'])) {
            throw new GradingException('Điểm lúc xác nhận không khớp với điểm hiện tại. Vui lòng kiểm tra lại trước khi lưu.');
        }
        [$diemMoi, $loi] = kiemTraKetQuaCapNhat($kq, $diemMoiRaw, $lyDo);
        if ($loi) throw new GradingException($loi[0][0], $loi);
        $diemCu = (float)$kq['diemThi'];
        $pdo->prepare('UPDATE KetQuaChamThi SET diemThi = ? WHERE maKetQuaChamThi = ?')->execute([$diemMoi, $kq['maKetQuaChamThi']]);
        $buoc = 'ghi_lich_su';
        $maLichSu = ghiNhanLichSu($pdo, $kq['maKetQuaChamThi'], $diemCu, $diemMoi, $nguoiThucHien, trim($lyDo));
        $pdo->commit();
        return ['soPhach' => $kq['soPhach'], 'diemTruoc' => $diemCu, 'diemSau' => $diemMoi, 'maLichSu' => $maLichSu];
    } catch (GradingException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("UC13 {$buoc}: " . $e->getMessage());
        throw new GradingException($buoc === 'ghi_lich_su' ? TB_LOI_GHI_LICH_SU : TB_LOI_CAP_NHAT);
    }
}

// ---------- UC14: Thống kê kết quả chấm thi ----------

/** Bước 4–6: tổng số bài đã có kết quả, điểm trung bình, cao nhất, thấp nhất. */
function thongKeKetQuaChamThi(string $maKyThi, string $maMonThi): array {
    if ($maKyThi === '' || $maMonThi === '') throw new GradingException(TB_CHON_KY_MON);
    $st = db()->prepare(
        'SELECT COUNT(b.maBaiThi) AS tongBai, COUNT(k.maKetQuaChamThi) AS soBaiDaCham,
                AVG(k.diemThi) AS diemTrungBinh, MAX(k.diemThi) AS diemCaoNhat, MIN(k.diemThi) AS diemThapNhat
         FROM BaiThi b LEFT JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.maKyThi = ? AND b.maMonThi = ?'
    );
    $st->execute([$maKyThi, $maMonThi]);
    $tk = $st->fetch();
    if (!$tk || (int)$tk['soBaiDaCham'] === 0) throw new GradingException(TB_CHUA_CO_DU_LIEU);
    return $tk;
}

/**
 * Phân bố điểm của các bài đã chấm thành 5 khoảng đều nhau trên thang điểm của môn
 * (thang 10: 0–<2, 2–<4, 4–<6, 6–<8, 8–10). Điểm bằng thang điểm thuộc khoảng cuối.
 */
function phanBoDiemChamThi(string $maKyThi, string $maMonThi, float $thangDiem, int $soKhoang = 5): array {
    if ($thangDiem <= 0) $thangDiem = 10.0;
    $buoc = $thangDiem / $soKhoang;
    $st = db()->prepare(
        'SELECT LEAST(FLOOR(k.diemThi / ?), ?) AS khoang, COUNT(*) AS soBai
         FROM BaiThi b JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.maKyThi = ? AND b.maMonThi = ? AND k.diemThi IS NOT NULL
         GROUP BY khoang'
    );
    $st->execute([$buoc, $soKhoang - 1, $maKyThi, $maMonThi]);
    $dem = array_fill(0, $soKhoang, 0);
    foreach ($st->fetchAll() as $r) $dem[max(0, (int)$r['khoang'])] += (int)$r['soBai'];
    $tong = array_sum($dem);
    $kq = [];
    for ($i = 0; $i < $soKhoang; $i++) {
        $tu = $i * $buoc; $den = ($i + 1) * $buoc;
        $kq[] = [
            'nhan' => grading_fmt_khoang($tu) . ($i === $soKhoang - 1 ? '–' . grading_fmt_khoang($den) : ' – dưới ' . grading_fmt_khoang($den)),
            'soBai' => $dem[$i],
            'tiLe' => $tong > 0 ? $dem[$i] / $tong * 100 : 0.0,
        ];
    }
    return $kq;
}

/**
 * Phổ điểm: số bài đã chấm tại từng mức điểm 0, 0.25, ..., thang điểm (giống phổ điểm Bộ GD&ĐT công bố).
 * Trả về mọi mức điểm, kể cả mức không có bài (soBai = 0), để trục ngang liên tục.
 */
function phoDiemChamThi(string $maKyThi, string $maMonThi, float $thangDiem, float $buoc = 0.25): array {
    if ($thangDiem <= 0) $thangDiem = 10.0;
    $soMuc = (int)round($thangDiem / $buoc);
    $st = db()->prepare(
        'SELECT ROUND(k.diemThi / ?) AS muc, COUNT(*) AS soBai
         FROM BaiThi b JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.maKyThi = ? AND b.maMonThi = ? AND k.diemThi IS NOT NULL
         GROUP BY muc'
    );
    $st->execute([$buoc, $maKyThi, $maMonThi]);
    $dem = array_fill(0, $soMuc + 1, 0);
    foreach ($st->fetchAll() as $r) $dem[min($soMuc, max(0, (int)$r['muc']))] += (int)$r['soBai'];
    $kq = [];
    foreach ($dem as $i => $soBai) $kq[] = ['diem' => $i * $buoc, 'soBai' => $soBai];
    return $kq;
}

/** Làm tròn lên mốc trục tung dễ đọc (1, 2, 5 × 10^n). */
function grading_moc_truc(int $max): int {
    if ($max <= 0) return 1;
    $mu = 10 ** (int)floor(log10($max));
    foreach ([1, 2, 5, 10] as $h) if ($h * $mu >= $max) return (int)($h * $mu);
    return (int)(10 * $mu);
}

function grading_fmt_khoang(float $v): string {
    return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
}

// ---------- UC15: Công bố điểm thi ----------

/** Tổng quan từng phạm vi công bố (kỳ thi × môn thi). */
function layTongQuanCongBo(): array {
    $rows = db()->query(
        "SELECT kt.maKyThi, kt.tenKyThi, YEAR(kt.thoiGianKetThuc) AS nam, m.maMonThi, m.tenMonThi,
                COUNT(b.maBaiThi) AS tong,
                SUM(k.maKetQuaChamThi IS NOT NULL AND b.trangThaiCham = 'Đã chấm') AS daCham,
                SUM(k.maKetQuaChamThi IS NULL OR b.trangThaiCham <> 'Đã chấm') AS chuaCham,
                SUM(k.trangThaiCongBo = 'Đã công bố') AS daCongBo,
                SUM(k.maKetQuaChamThi IS NOT NULL AND k.trangThaiCongBo <> 'Đã công bố') AS chuaCongBo
         FROM BaiThi b
         JOIN KyThi kt ON kt.maKyThi = b.maKyThi
         JOIN MonThi m ON m.maMonThi = b.maMonThi
         LEFT JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         GROUP BY kt.maKyThi, kt.tenKyThi, nam, m.maMonThi, m.tenMonThi
         ORDER BY nam DESC, kt.maKyThi, m.maMonThi"
    )->fetchAll();
    foreach ($rows as &$r) {
        foreach (['tong', 'daCham', 'chuaCham', 'daCongBo', 'chuaCongBo'] as $c) $r[$c] = (int)$r[$c];
        $r['trangThai'] = $r['daCongBo'] > 0 && $r['daCongBo'] === $r['tong'] ? 'Đã công bố'
            : ($r['daCongBo'] > 0 ? 'Đã công bố một phần' : 'Chưa công bố');
    }
    return $rows;
}

/** Bước 3–4: danh sách kết quả của một kỳ thi + môn thi kèm số liệu trạng thái. */
function layKetQuaTheoPhamVi(string $maKyThi, string $maMonThi, ?PDO $pdo = null, bool $forUpdate = false): array {
    if ($maKyThi === '' || $maMonThi === '') throw new GradingException(TB_CHON_KY_MON);
    $st = ($pdo ?? db())->prepare(
        'SELECT b.maBaiThi, b.soPhach, b.maThiSinh, b.trangThaiCham, k.maKetQuaChamThi, k.diemThi, k.trangThaiCongBo
         FROM BaiThi b LEFT JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
         WHERE b.maKyThi = ? AND b.maMonThi = ?
         ORDER BY b.soPhach' . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $st->execute([$maKyThi, $maMonThi]);
    $rows = $st->fetchAll();
    $tk = ['tong' => count($rows), 'daCham' => 0, 'chuaCham' => 0, 'daCongBo' => 0, 'chuaCongBo' => 0];
    foreach ($rows as $r) {
        $daCham = $r['maKetQuaChamThi'] !== null && $r['trangThaiCham'] === GRADING_DA_CHAM;
        $tk[$daCham ? 'daCham' : 'chuaCham']++;
        if ($r['maKetQuaChamThi'] !== null) $tk[$r['trangThaiCongBo'] === GRADING_DA_CONG_BO ? 'daCongBo' : 'chuaCongBo']++;
    }
    return ['rows' => $rows, 'thongKe' => $tk, 'loiCongBo' => kiemTraCongBo($tk)];
}

/**
 * Bước 6: kiểm tra điều kiện công bố. Trả về null nếu được công bố,
 * ngược lại [câu thông báo (6.1 hoặc 6.2), gợi ý].
 */
function kiemTraCongBo(array $tk): ?array {
    if ($tk['daCham'] === 0) return [TB_CHUA_DU_DIEU_KIEN, 'Chưa có bài thi nào có kết quả chấm.'];
    if ($tk['chuaCham'] > 0) return [TB_CHUA_DU_DIEU_KIEN, "Còn {$tk['chuaCham']} bài thi chưa chấm."];
    if ($tk['chuaCongBo'] === 0) return [TB_DA_CONG_BO, null];
    return null;
}

/** Bước 8: chuyển các kết quả của phạm vi sang “Đã công bố”. Trả về số bài được cập nhật. */
function capNhatTrangThaiCongBo(string $maKyThi, string $maMonThi): int {
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM KetQuaChamThi LIKE 'thoiDiemCongBo'")->fetch()) {
        throw new GradingException('Chưa thể công bố điểm. Vui lòng liên hệ quản trị hệ thống để cập nhật chức năng thời hạn phúc khảo.');
    }
    $pdo->beginTransaction();
    try {
        $pv = layKetQuaTheoPhamVi($maKyThi, $maMonThi, $pdo, true);
        if ($pv['loiCongBo'] !== null) throw new GradingException($pv['loiCongBo'][0], array_filter([$pv['loiCongBo'][1]]));
        $st = $pdo->prepare(
            'UPDATE KetQuaChamThi k JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
             SET k.trangThaiCongBo = ?, k.thoiDiemCongBo = COALESCE(k.thoiDiemCongBo, ?)
             WHERE b.maKyThi = ? AND b.maMonThi = ? AND k.trangThaiCongBo <> ?'
        );
        $publishedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d H:i:s');
        $st->execute([GRADING_DA_CONG_BO, $publishedAt, $maKyThi, $maMonThi, GRADING_DA_CONG_BO]);
        $n = $st->rowCount();
        $pdo->commit();
        return $n;
    } catch (GradingException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('UC15 cong bo: ' . $e->getMessage());
        throw new GradingException(TB_LOI_CONG_BO);
    }
}


// =============================================================================
// UC05: NHẬP ĐIỂM THI (Hội đồng chấm thi)
// =============================================================================

/** Câu chi tiết khi bài thi chưa đủ điều kiện nhập điểm (exception 8.2). */
const TB_CT_BAI_CHUA_DANH_PHACH = 'Bài thi chưa được đánh số phách (chưa hoàn tất khâu cắt phách và chấm thi), chưa thể nhập điểm.';

/** Bài thi còn cần nhập điểm: chưa có dòng KetQuaChamThi. */
function baiThiCanNhapDiem(array $bai): bool {
    return $bai['maKetQuaChamThi'] === null;
}

/**
 * Bước 8: kiểm tra điểm hợp lệ theo thang điểm môn thi, bài thi đủ điều kiện và điểm chưa xác nhận chính thức.
 * Trả về điểm đã chuẩn hóa; sai thì ném GradingException với câu thông báo theo đặc tả UC05.
 */
function kiemTraNhapDiem(array $bai, string $diemRaw): float {
    $thang = (float)$bai['thangDiem'];
    $goiY = sprintf('Điểm phải từ 0 đến %s, bước nhảy %s điểm (vd: 7.5 hoặc 7.75).', grading_fmt_gon($thang), grading_fmt_gon(GRADING_BUOC_DIEM));

    // 8.3: điểm đã được xác nhận chính thức (đã có kết quả chấm thi) -> không nhập đè
    if ($bai['maKetQuaChamThi'] !== null) {
        throw new GradingException(TB_DIEM_DA_XAC_NHAN, [
            $bai['trangThaiCongBo'] === GRADING_DA_CONG_BO
                ? 'Điểm bài thi này đã được công bố, không thể thay đổi bằng chức năng nhập điểm.'
                : 'Bài thi đã có kết quả chấm thi. Muốn điều chỉnh điểm, dùng chức năng Cập nhật kết quả chấm thi.',
        ]);
    }
    // 8.2: bài thi chưa đủ điều kiện nhập điểm
    if ($bai['soPhach'] === null || trim((string)$bai['soPhach']) === '') {
        throw new GradingException(TB_BAI_THI_CHUA_DU_DIEU_KIEN, [TB_CT_BAI_CHUA_DANH_PHACH]);
    }
    // 8.1: điểm thiếu, sai định dạng hoặc ngoài thang điểm
    $raw = str_replace(',', '.', trim($diemRaw));
    if ($raw === '') {
        throw new GradingException(TB_DIEM_NHAP_KHONG_HOP_LE, ['Chưa nhập điểm. ' . $goiY]);
    }
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw)) {
        throw new GradingException(TB_DIEM_NHAP_KHONG_HOP_LE, ['Điểm không đúng định dạng số. ' . $goiY]);
    }
    $diem = round((float)$raw, 2);
    $soBuoc = $diem / GRADING_BUOC_DIEM;
    if ($diem > $thang || abs($soBuoc - round($soBuoc)) > 1e-9) {
        throw new GradingException(TB_DIEM_NHAP_KHONG_HOP_LE, ['Điểm nằm ngoài thang điểm hoặc sai bước nhảy. ' . $goiY]);
    }
    return $diem;
}

/**
 * Bước 10–11: lưu kết quả chấm thi, cập nhật trạng thái bài thi, ghi người nhập và thời điểm nhập (1 transaction).
 * Kiểm tra lại toàn bộ điều kiện bên trong transaction (khóa dòng bài thi) để tránh hai người nhập cùng lúc.
 */
function nhapDiemThi(string $maBaiThi, string $diemRaw, string $nguoiNhap = GRADING_NGUOI_THUC_HIEN, string $maKyThi = '', string $maMonThi = ''): array {
    $maBaiThi = trim($maBaiThi);
    $nguoiNhap = trim($nguoiNhap) ?: GRADING_NGUOI_THUC_HIEN;

    if ($maBaiThi === '') {
        throw new GradingException(TB_KHONG_TIM_THAY_BAI, ['Vui lòng chọn bài thi cần nhập điểm.']);
    }

    $pdo = db();
    $quanLyGiaoDich = !$pdo->inTransaction();
    try {
        if ($quanLyGiaoDich) $pdo->beginTransaction();

        $sql = 'SELECT b.maBaiThi, b.soPhach, b.trangThaiCham, m.thangDiem, m.tenMonThi,
                       kq.maKetQuaChamThi, kq.trangThaiCongBo, kq.diemThi
                FROM BaiThi b
                JOIN MonThi m ON m.maMonThi = b.maMonThi
                LEFT JOIN KetQuaChamThi kq ON kq.maBaiThi = b.maBaiThi
                WHERE (b.maBaiThi = ? OR b.soPhach = ?)';
        $params = [$maBaiThi, $maBaiThi];
        if ($maKyThi !== '') { $sql .= ' AND b.maKyThi = ?'; $params[] = $maKyThi; }
        if ($maMonThi !== '') { $sql .= ' AND b.maMonThi = ?'; $params[] = $maMonThi; }
        $st = $pdo->prepare($sql . ' FOR UPDATE');
        $st->execute($params);
        $bt = $st->fetch();
        if (!$bt) {
            throw new GradingException(TB_KHONG_TIM_THAY_BAI);
        }

        $diem = kiemTraNhapDiem($bt, $diemRaw);
        $thucTeMaBai = (string)$bt['maBaiThi'];

        // Sinh mã kết quả chấm thi mới dạng KQCxxx (khóa bảng đọc max trong transaction)
        $stMax = $pdo->query('SELECT MAX(CAST(SUBSTRING(maKetQuaChamThi, 4) AS UNSIGNED)) FROM KetQuaChamThi WHERE maKetQuaChamThi LIKE "KQC%" FOR UPDATE');
        $maKQ = sprintf('KQC%03d', (int)$stMax->fetchColumn() + 1);

        $stIns = $pdo->prepare(
            'INSERT INTO KetQuaChamThi (maKetQuaChamThi, diemThi, nguoiNhap, thoiDiemNhap, trangThaiCongBo, maBaiThi)
             VALUES (?, ?, ?, NOW(), "Chưa công bố", ?)'
        );
        $stIns->execute([$maKQ, $diem, $nguoiNhap, $thucTeMaBai]);

        $stUpd = $pdo->prepare('UPDATE BaiThi SET trangThaiCham = ? WHERE maBaiThi = ?');
        $stUpd->execute([GRADING_DA_CHAM, $thucTeMaBai]);

        if ($quanLyGiaoDich) $pdo->commit();

        return [
            'maKetQuaChamThi' => $maKQ,
            'maBaiThi' => $thucTeMaBai,
            'soPhach' => (string)$bt['soPhach'],
            'diemThi' => $diem,
            'nguoiNhap' => $nguoiNhap,
            'tenMonThi' => (string)$bt['tenMonThi'],
        ];
    } catch (Throwable $e) {
        if ($quanLyGiaoDich && $pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof BusinessException) throw $e;
        error_log('nhapDiemThi: ' . $e->getMessage());
        // 10.1: không lưu được -> dữ liệu điểm trước đó không đổi (đã rollback)
        throw new GradingException(TB_LOI_LUU_DIEM, ['Điểm chưa được ghi nhận. Dữ liệu điểm trước đó không bị thay đổi.']);
    }
}
