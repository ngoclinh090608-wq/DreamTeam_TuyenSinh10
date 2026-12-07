-- Đưa DS2025 về "Chưa phê duyệt" + "Chưa công bố" để test lại UC22 từ bước phê duyệt.
UPDATE DanhSachKetQuaTuyenSinh
SET trangThaiPheDuyet = 'Chưa phê duyệt', maTaiKhoanPheDuyet = NULL, tenNguoiPheDuyet = NULL, thoiDiemPheDuyet = NULL,
    trangThaiCongBo = 'Chưa công bố', maTaiKhoanCongBo = NULL, tenNguoiCongBo = NULL, thoiDiemCongBo = NULL
WHERE maDanhSach = 'DS2025';
SELECT maDanhSach, trangThaiPheDuyet, trangThaiCongBo FROM DanhSachKetQuaTuyenSinh;
