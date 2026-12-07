-- Xóa hồ sơ nhập học tự sinh lúc công bố DS2025 (chỉ hồ sơ "Chưa xác nhận", chưa có lịch sử cập nhật).
DELETE t FROM TinhTrangNhapHoc t
JOIN KetQuaTuyenSinh k ON k.maKetQuaXetTuyen = t.maKetQua
WHERE k.maDanhSach = 'DS2025' AND t.trangThaiNhapHoc = 'Chưa xác nhận'
  AND NOT EXISTS (SELECT 1 FROM LichSuCapNhatNhapHoc l WHERE l.maTinhTrang = t.maTinhTrang);
SELECT COUNT(*) AS hoSoNhapHocConLai FROM TinhTrangNhapHoc t JOIN KetQuaTuyenSinh k ON k.maKetQuaXetTuyen = t.maKetQua WHERE k.maDanhSach = 'DS2025';
