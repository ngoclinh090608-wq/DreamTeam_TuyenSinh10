# Bảng tài khoản dùng cho môi trường phát triển

Đây là các tài khoản mô phỏng của bộ SQL đi kèm dự án. Trang đăng nhập trên localhost có nút điền nhanh cho các tài khoản này. Nếu đã đổi mật khẩu, hãy dùng mật khẩu hiện tại.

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
| `SBD0001` | `dreamteam2026` | Học sinh |
| `SBD0002` | `dreamteam2026` | Học sinh |

Chức năng hiển thị theo phân quyền trong `includes/permissions.php`; tài liệu này không cấp thêm quyền. Mật khẩu được lưu dưới dạng băm trong bảng TaiKhoan. Chức năng Đổi mật khẩu, CSRF, khóa tạm và xác thực giữ nguyên. Không đưa mật khẩu cá nhân hoặc mật khẩu vận hành vào tài liệu Git.
