-- Xóa toàn bộ kết quả xét tuyển năm 2025 (DS2025) để chạy lại UC17 cho kỳ thi 2025.
-- Xóa: tình trạng nhập học, kết quả xét tuyển, danh sách DS2025, lần chạy xét tuyển; trả nguyện vọng 2025 về "Chờ xử lý".
CREATE TEMPORARY TABLE tmp_kq2025 AS
  SELECT maKetQuaXetTuyen AS maKetQua FROM KetQuaTuyenSinh WHERE maDanhSach = 'DS2025';
DELETE ls FROM LichSuCapNhatNhapHoc ls JOIN TinhTrangNhapHoc t ON t.maTinhTrang = ls.maTinhTrang JOIN tmp_kq2025 x ON x.maKetQua = t.maKetQua;
DELETE t FROM TinhTrangNhapHoc t JOIN tmp_kq2025 x ON x.maKetQua = t.maKetQua;
DELETE FROM KetQuaTuyenSinh WHERE maDanhSach = 'DS2025';
DELETE k FROM KetQuaXetTuyen k JOIN tmp_kq2025 x ON x.maKetQua = k.maKetQua;
DELETE FROM XetTuyenLanChay WHERE maDanhSach = 'DS2025';
DELETE FROM DanhSachKetQuaTuyenSinh WHERE maDanhSach = 'DS2025';
UPDATE NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh
  SET n.trangThaiNguyenVong = 'Chờ xử lý' WHERE q.namTuyenSinh = 2025;
DROP TEMPORARY TABLE tmp_kq2025;
-- Kiểm tra: DS2025 không còn, nguyện vọng 2025 đều "Chờ xử lý"
SELECT maDanhSach, namTuyenSinh, trangThaiPheDuyet, trangThaiCongBo FROM DanhSachKetQuaTuyenSinh;
SELECT n.trangThaiNguyenVong, COUNT(*) AS soNV FROM NguyenVong n JOIN QuyDinhNguyenVong q ON q.maQuyDinh = n.maQuyDinh
 WHERE q.namTuyenSinh = 2025 GROUP BY n.trangThaiNguyenVong;
