# Bảng tài khoản dùng cho môi trường phát triển

Đây là các tài khoản mô phỏng của bộ SQL đi kèm dự án. Nếu đã đổi mật khẩu, hãy dùng mật khẩu hiện tại.

| Tài khoản | Mật khẩu khởi tạo | Vai trò |
|---|---|---|
| `quantri` | `dreamteam2026` | Quản trị hệ thống |
| `bantuyensinh` | `dreamteam2026` | Ban Tuyển sinh |
| `hdtuyensinh` | `dreamteam2026` | Hội đồng tuyển sinh |
| `hdcoithi` | `dreamteam2026` | Hội đồng coi thi |
| `hdchamthi` | `dreamteam2026` | Hội đồng chấm thi |
| `catphach` | `dreamteam2026` | Bộ phận cắt phách |
| `hdphuckhao` | `dreamteam2026` | Hội đồng phúc khảo |
| `hdrade` | `dreamteam2026` | Hội đồng ra đề |
| `gvcn` | `dreamteam2026` | Giáo viên chủ nhiệm lớp 9 |
| `SBD600001` | `dreamteam2026` | Học sinh (Lý Tường Mai, số báo danh SBD600001) |
| `SBD600002` | `dreamteam2026` | Học sinh (Phạm Thanh Thư, số báo danh SBD600002) |

Học sinh đăng nhập bằng chính số báo danh của mình trong dữ liệu tuyển sinh 2026 (`database/demo`). Bộ dữ liệu kiểm thử tự động (`database/seed`, dùng cho CI) vẫn dùng tài khoản học sinh `SBD0001`, `SBD0002`.

Chức năng hiển thị theo phân quyền trong `includes/permissions.php`; tài liệu này không cấp thêm quyền. Mật khẩu được lưu dưới dạng băm trong bảng TaiKhoan. Chức năng Đổi mật khẩu, CSRF, khóa tạm và xác thực giữ nguyên. Không đưa mật khẩu cá nhân hoặc mật khẩu vận hành vào tài liệu Git.
