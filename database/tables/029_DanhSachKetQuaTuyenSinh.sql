-- Bảng DanhSachKetQuaTuyenSinh (theo báo cáo Tuần 08)
CREATE TABLE DanhSachKetQuaTuyenSinh (
  maDanhSach VARCHAR(20) NOT NULL,
  namTuyenSinh INT NOT NULL,
  maDot VARCHAR(20) NOT NULL,
  trangThaiPheDuyet VARCHAR(30) NOT NULL DEFAULT 'Chưa phê duyệt',
  trangThaiCongBo VARCHAR(30) NOT NULL DEFAULT 'Chưa công bố',
  maTaiKhoanPheDuyet VARCHAR(20) NULL,
  tenNguoiPheDuyet VARCHAR(100) NULL,
  thoiDiemPheDuyet DATETIME NULL,
  maTaiKhoanCongBo VARCHAR(20) NULL,
  tenNguoiCongBo VARCHAR(100) NULL,
  thoiDiemCongBo DATETIME NULL,
  PRIMARY KEY (maDanhSach),
  CONSTRAINT fk_dskq_dot FOREIGN KEY (maDot) REFERENCES DotTuyenSinh(maDot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
