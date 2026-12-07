-- Dữ liệu để demo UC18 Gửi yêu cầu phúc khảo (học sinh) và UC16 Quản lý kết quả phúc khảo (Hội đồng phúc khảo).
-- Điều kiện của hệ thống: bài thi đã công bố điểm, đang trong hạn phúc khảo (7 ngày, tính từ 0 giờ ngày sau công bố),
-- kỳ thi đã kết thúc và danh sách tuyển sinh của đợt đó CHƯA phê duyệt / công bố.
-- Chạy lại file này được nhiều lần (không tạo trùng). Thời hạn phúc khảo mở từ hôm nay đến hết 6 ngày sau.

SET @congBo = DATE_SUB(CURDATE(), INTERVAL 1 DAY) + INTERVAL 8 HOUR;  -- coi như công bố lúc 8 giờ hôm qua

-- ===== Năm 2026: chỉ môn Toán (môn duy nhất đã chấm xong) =====
-- Ngữ văn, Ngoại ngữ 2026 chưa chấm xong nên chưa công bố, không phúc khảo được.
-- Sau khi demo UC15 (công bố điểm Toán), chạy lại file này: giờ công bố Toán của SBD600001, SBD600002
-- được lùi về hôm qua để học sinh gửi phúc khảo được ngay (hệ thống chỉ nhận từ ngày sau công bố).
UPDATE KetQuaChamThi k
JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
JOIN ThiSinh t ON t.maThiSinh = b.maThiSinh
SET k.thoiDiemCongBo = @congBo
WHERE b.maKyThi = 'KTDEMO26' AND b.maMonThi = 'TOAN' AND k.trangThaiCongBo = 'Đã công bố'
  AND t.soBaoDanh IN ('SBD600001', 'SBD600002');

-- ===== Năm 2025: SBD250001 =====
-- Mở lại hạn phúc khảo cho các bài đã công bố của thí sinh.
UPDATE KetQuaChamThi k
JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
JOIN ThiSinh t ON t.maThiSinh = b.maThiSinh
SET k.thoiDiemCongBo = @congBo
WHERE b.maKyThi = 'UT25_EXAM_2025' AND k.trangThaiCongBo = 'Đã công bố' AND t.soBaoDanh = 'SBD250001';

-- Hội đồng phúc khảo kỳ thi 2025 + cán bộ + tài khoản hdphuckhao2025 (mật khẩu giống tài khoản hdphuckhao).
INSERT IGNORE INTO HoiDongThi (maHoiDongThi, tenHoiDongThi, thongTinHoiDong, loaiHoiDong, maKyThi)
VALUES ('UT25_HD_PK', 'Hội đồng phúc khảo 2025', 'Phúc khảo kỳ thi tuyển sinh lớp 10 năm 2025', 'Phúc khảo', 'UT25_EXAM_2025');
INSERT IGNORE INTO CanBo (maCanBo, hoTen, chucVu, maHoiDongThi)
VALUES ('UT25_CB_PK', 'Cán bộ phúc khảo 2025', 'Thành viên Hội đồng phúc khảo', 'UT25_HD_PK');
INSERT IGNORE INTO TaiKhoan (maTaiKhoan, tenDangNhap, matKhau, hoTen, vaiTro, maCanBo, trangThai)
SELECT 'TK_PK2025', 'hdphuckhao2025', matKhau, 'Cán bộ phúc khảo 2025', 'HD_PHUC_KHAO', 'UT25_CB_PK', 'Hoạt động'
FROM TaiKhoan WHERE tenDangNhap = 'hdphuckhao';

-- ===== Kiểm tra =====
SELECT t.soBaoDanh, b.maKyThi, b.maMonThi, k.diemThi, k.trangThaiCongBo, k.thoiDiemCongBo
FROM ThiSinh t JOIN BaiThi b ON b.maThiSinh = t.maThiSinh JOIN KetQuaChamThi k ON k.maBaiThi = b.maBaiThi
WHERE t.soBaoDanh IN ('SBD600001', 'SBD600002', 'SBD250001') ORDER BY t.soBaoDanh, b.maMonThi;
SELECT d.maDanhSach, d.trangThaiPheDuyet, d.trangThaiCongBo FROM DanhSachKetQuaTuyenSinh d;
