-- Add approval/publication audit fields for UC22. Existing records remain unknown; do not infer actors.
-- Select and back up the intended application database before running this migration.
ALTER TABLE DanhSachKetQuaTuyenSinh
  ADD COLUMN IF NOT EXISTS maTaiKhoanPheDuyet VARCHAR(20) NULL AFTER trangThaiCongBo,
  ADD COLUMN IF NOT EXISTS tenNguoiPheDuyet VARCHAR(100) NULL AFTER maTaiKhoanPheDuyet,
  ADD COLUMN IF NOT EXISTS thoiDiemPheDuyet DATETIME NULL AFTER tenNguoiPheDuyet,
  ADD COLUMN IF NOT EXISTS maTaiKhoanCongBo VARCHAR(20) NULL AFTER thoiDiemPheDuyet,
  ADD COLUMN IF NOT EXISTS tenNguoiCongBo VARCHAR(100) NULL AFTER maTaiKhoanCongBo,
  ADD COLUMN IF NOT EXISTS thoiDiemCongBo DATETIME NULL AFTER tenNguoiCongBo;
