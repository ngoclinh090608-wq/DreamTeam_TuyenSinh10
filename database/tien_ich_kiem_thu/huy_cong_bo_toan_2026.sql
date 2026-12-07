-- Đưa điểm môn Toán kỳ thi 2026 (KTDEMO26) về trạng thái "Chưa công bố" để test lại UC15.
-- Chạy trong phpMyAdmin > database dreamteam-tuyensinh10_db > tab SQL.
UPDATE KetQuaChamThi k
JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
SET k.trangThaiCongBo = 'Chưa công bố', k.thoiDiemCongBo = NULL
WHERE b.maKyThi = 'KTDEMO26' AND b.maMonThi = 'TOAN';

-- Kiểm tra lại: môn TOAN phải còn 1750 dòng "Chưa công bố"
SELECT b.maMonThi, k.trangThaiCongBo, COUNT(*) AS soBai
FROM KetQuaChamThi k JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
WHERE b.maKyThi = 'KTDEMO26'
GROUP BY b.maMonThi, k.trangThaiCongBo;
