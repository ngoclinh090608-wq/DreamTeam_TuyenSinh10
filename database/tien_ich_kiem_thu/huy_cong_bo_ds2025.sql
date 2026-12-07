-- Đưa danh sách kết quả tuyển sinh DS2025 về "Chưa công bố" (giữ "Đã phê duyệt") để test lại UC22 Công bố.
UPDATE DanhSachKetQuaTuyenSinh
SET trangThaiCongBo = 'Chưa công bố', maTaiKhoanCongBo = NULL, tenNguoiCongBo = NULL, thoiDiemCongBo = NULL
WHERE maDanhSach = 'DS2025';
SELECT maDanhSach, trangThaiPheDuyet, trangThaiCongBo, tenNguoiPheDuyet, tenNguoiCongBo FROM DanhSachKetQuaTuyenSinh;
