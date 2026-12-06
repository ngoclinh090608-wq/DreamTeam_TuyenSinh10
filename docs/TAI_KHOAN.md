# Bảng tài khoản dùng cho môi trường phát triển

Đây là các tài khoản mô phỏng của bộ SQL đi kèm dự án. Nếu đã đổi mật khẩu, hãy dùng mật khẩu hiện tại.

| Tài khoản | Mật khẩu khởi tạo | Vai trò |
|---|---|---|
| `quantri` | `12345678` | Quản trị hệ thống |
| `bantuyensinh` | `12345678` | Ban Tuyển sinh |
| `hdtuyensinh` | `12345678` | Hội đồng tuyển sinh |
| `hdcoithi` | `12345678` | Hội đồng coi thi |
| `hdchamthi` | `12345678` | Hội đồng chấm thi |
| `catphach` | `12345678` | Bộ phận cắt phách |
| `hdphuckhao` | `12345678` | Hội đồng phúc khảo |
| `hdrade` | `12345678` | Hội đồng ra đề |
| `gvcn` | `12345678` | Giáo viên chủ nhiệm lớp 9 |
| `SBD600001` | `12345678` | Học sinh (Lý Tường Mai, số báo danh SBD600001) |
| `SBD600002` | `12345678` | Học sinh (Phạm Thanh Thư, số báo danh SBD600002) |

Học sinh đăng nhập bằng chính số báo danh của mình trong dữ liệu tuyển sinh 2026 (`database/demo`). Bộ dữ liệu kiểm thử tự động (`database/seed`, dùng cho CI) vẫn dùng tài khoản học sinh `SBD0001`, `SBD0002` và mật khẩu `dreamteam2026` cho mọi tài khoản.

Mật khẩu khởi tạo `12345678` chỉ để chạy thử; nên đổi sang mật khẩu mạnh khi đưa lên môi trường thật.

Chức năng hiển thị theo phân quyền trong `includes/permissions.php`; tài liệu này không cấp thêm quyền. Mật khẩu được lưu dưới dạng băm trong bảng TaiKhoan. Chức năng Đổi mật khẩu, CSRF, khóa tạm và xác thực giữ nguyên. Không đưa mật khẩu cá nhân hoặc mật khẩu vận hành vào tài liệu Git.
