-- Xóa điểm đã nhập của môn Ngoại ngữ kỳ thi 2026 ở 10 phòng 501–510 (túi LD5P01NN … LD5P10NN)
-- để demo UC05 Nhập điểm thi. Không đụng các túi Ngoại ngữ mà báo cáo dùng (LD1P01–LD1P06, LD2P05, LD3P09).
-- Chỉ xóa kết quả chưa công bố, chưa có lịch sử chỉnh sửa và bài chưa có yêu cầu phúc khảo.
-- Lưu ý: số bài Ngoại ngữ "chưa chấm" ở UC15 (Alternative 6.2) sẽ tăng theo.

CREATE TEMPORARY TABLE tmp_xoa_diem AS
SELECT k.maKetQuaChamThi, b.maBaiThi
FROM KetQuaChamThi k
JOIN BaiThi b ON b.maBaiThi = k.maBaiThi
WHERE b.maKyThi = 'KTDEMO26'
  AND b.maMonThi = 'NN'
  AND b.maLoBaiThi IN ('LD5P01NN','LD5P02NN','LD5P03NN','LD5P04NN','LD5P05NN','LD5P06NN','LD5P07NN','LD5P08NN','LD5P09NN','LD5P10NN')
  AND k.trangThaiCongBo = 'Chưa công bố'
  AND NOT EXISTS (SELECT 1 FROM LichSuChinhSuaDiem l WHERE l.maKetQuaChamThi = k.maKetQuaChamThi)
  AND NOT EXISTS (SELECT 1 FROM YeuCauPhucKhao y WHERE y.maBaiThi = b.maBaiThi);

DELETE k FROM KetQuaChamThi k JOIN tmp_xoa_diem t ON t.maKetQuaChamThi = k.maKetQuaChamThi;
UPDATE BaiThi b JOIN tmp_xoa_diem t ON t.maBaiThi = b.maBaiThi SET b.trangThaiCham = 'Chưa chấm';
DROP TEMPORARY TABLE tmp_xoa_diem;

-- Kiểm tra: số bài đã chấm / chưa chấm theo môn của kỳ thi 2026
SELECT b.maMonThi, SUM(b.trangThaiCham = 'Đã chấm') AS daCham, SUM(b.trangThaiCham <> 'Đã chấm') AS chuaCham
FROM BaiThi b WHERE b.maKyThi = 'KTDEMO26' GROUP BY b.maMonThi;
