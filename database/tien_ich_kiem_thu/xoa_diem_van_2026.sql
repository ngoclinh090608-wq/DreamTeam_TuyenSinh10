-- Xóa điểm đã nhập của môn Ngữ văn kỳ thi 2026 ở các lô thuộc điểm thi LD4, LD5
-- để còn nhiều bài "Chưa chấm" khi demo UC05 Nhập điểm thi.
-- Không đụng môn Toán, Ngoại ngữ (các ca test UC05, UC12–UC15 trong báo cáo dùng hai môn này).
-- Chỉ xóa kết quả chưa công bố, chưa có lịch sử chỉnh sửa và bài chưa có yêu cầu phúc khảo.

CREATE TEMPORARY TABLE tmp_xoa_diem AS
SELECT k.maKetQuaChamThi, b.maBaiThi
FROM KetQuaChamThi k
JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
WHERE b.maKyThi = 'KTDEMO26'
  AND b.maMonThi = 'VAN'
  AND (b.maLoBaiThi LIKE 'LD4%' OR b.maLoBaiThi LIKE 'LD5%')
  AND k.trangThaiCongBo = 'Chưa công bố'
  AND NOT EXISTS (SELECT 1 FROM LichSuChinhSuaDiem l WHERE l.maKetQuaChamThi = k.maKetQuaChamThi)
  AND NOT EXISTS (SELECT 1 FROM YeuCauPhucKhao y WHERE y.maBaiThi = b.maBaiThi);

DELETE k FROM KetQuaChamThi k JOIN tmp_xoa_diem t ON t.maKetQuaChamThi = k.maKetQuaChamThi;
UPDATE BaiThi b JOIN tmp_xoa_diem t ON t.maBaiThi = b.maBaiThi SET b.trangThaiCham = 'Chưa chấm';
DROP TEMPORARY TABLE tmp_xoa_diem;

-- Kiểm tra: số bài đã chấm / chưa chấm theo môn của kỳ thi 2026
SELECT b.maMonThi, SUM(b.trangThaiCham = 'Đã chấm') AS daCham, SUM(b.trangThaiCham <> 'Đã chấm') AS chuaCham
FROM BaiThi b WHERE b.maKyThi = 'KTDEMO26' GROUP BY b.maMonThi;
