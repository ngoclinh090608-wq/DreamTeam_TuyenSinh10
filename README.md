# DreamTeam_TuyenSinh10

Đồ án cuối kỳ về quản lý tuyển sinh vào lớp 10. Website hỗ trợ học sinh tra cứu thông tin tuyển sinh, đăng ký nguyện vọng và theo dõi kết quả. Cán bộ sử dụng các màn hình nghiệp vụ theo quyền được cấp.

Dự án chạy bằng **PHP 8.2 và MariaDB 10.4** trong XAMPP. Bộ dữ liệu đi kèm là dữ liệu mô phỏng để trình bày và kiểm thử.

## Chức năng

| Phạm vi | Chức năng |
| --- | --- |
| Cổng công khai | Xem thông tin tuyển sinh, danh sách trường THPT, hướng dẫn và tra cứu điểm đã công bố bằng số báo danh cùng ngày sinh. |
| UC01–UC04 | Xem thông tin tuyển sinh, quản lý nguyện vọng, cấp số báo danh và tra cứu kết quả xét tuyển cá nhân. |
| UC05–UC08 | Nhập điểm bằng Excel theo túi bài, tạo phòng, phân phòng thi và xem phân công ra đề. |
| UC09–UC11 | Tra cứu lô bài thi, quản lý hội đồng thi và phân công coi thi. |
| UC12–UC15 | Xem lịch sử sửa điểm, cập nhật điểm, thống kê chấm thi và công bố điểm theo kỳ thi, môn thi. |
| UC16–UC18 | Hội đồng phúc khảo tiếp nhận đơn học sinh nộp tại trường và xử lý phúc khảo; xét tuyển theo NV1–NV3; học sinh xem kết quả phúc khảo. |
| UC19–UC22 | Xem và cập nhật tình trạng nhập học, thống kê tuyển sinh và công bố kết quả tuyển sinh. |

Sau khi đăng nhập, học sinh có thể cập nhật thông tin liên hệ, ảnh hồ sơ, thông tin gia đình và học bạ. Điểm, kết quả tuyển sinh và tình trạng nhập học chỉ hiển thị cho tài khoản gắn với hồ sơ tương ứng. Công bố điểm lưu thời điểm để xác định hạn phúc khảo theo giờ Việt Nam.

**Phạm vi hiện tại:** Xét tuyển tự động hỗ trợ hệ thường. Danh sách xét tuyển phải được phê duyệt trước khi công bố. Ban Tuyển sinh phê duyệt danh sách trên trang Duyệt kết quả tuyển sinh, sau đó Hội đồng tuyển sinh công bố; hệ thống lưu người và thời điểm thực hiện từng bước. Xem [hướng dẫn xét tuyển](docs/UC17_XET_TUYEN.md) và [tài liệu phân công 22 chức năng](docs/HUONG_DAN_NHOM.md#1-phân-công).

## Cài đặt trên XAMPP

1. Đặt dự án trong `C:\xampp\htdocs\DreamTeam_TuyenSinh10` và bật **Apache** cùng **MySQL**.
2. Cài mới thì nhập [snapshot SQL demo](database/demo/dreamteam_tuyensinh10_demo.sql) vào database demo trống bằng phpMyAdmin. File đã gồm đủ bảng, view, hàm, thủ tục và dữ liệu; không cần chạy thêm file nào.
3. Nếu cần cấu hình kết nối riêng, sao chép [tệp cấu hình mẫu](database/demo/database.local.example.php) thành `config/database.local.php`. Ứng dụng ưu tiên `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` và `DB_PASS` từ môi trường. Tên database mặc định là `dreamteam_tuyensinh10_demo`.
4. Mở [website local](http://localhost/DreamTeam_TuyenSinh10/) và đăng nhập bằng [tài khoản demo](docs/TAI_KHOAN.md).

Máy đã có dữ liệu thì không cần nhập lại khi pull code. PHP cần các extension `pdo_mysql`, `mbstring`, `Phar` và `SimpleXML`.

Có thể chạy máy chủ PHP để phát triển:

```bash
php -S 127.0.0.1:8080 router.php
```

## Đưa lên hosting

1. Tạo database MySQL/MariaDB trên host, rồi nhập `database/demo/dreamteam_tuyensinh10_demo.sql` bằng phpMyAdmin của host. Nếu host không cho tạo database tên `dreamteam_tuyensinh10_demo`, xóa hai dòng `CREATE DATABASE` và `USE` ở đầu file rồi nhập vào database host đã cấp.
2. Tải toàn bộ mã nguồn lên thư mục web (ví dụ `public_html/` hoặc `www/`), giữ cả file `.htaccess`.
3. Sao chép `database/demo/database.local.example.php` thành `config/database.local.php` và điền host, tên database, tài khoản, mật khẩu do host cấp.
4. Host cần PHP 8.1 trở lên với `pdo_mysql`, `mbstring`, `Phar`, `SimpleXML`. File `.htaccess` tự chuyển sang HTTPS và chặn truy cập trực tiếp các thư mục nội bộ (`config`, `includes`, `services`, `database`, `storage`, `tests`, `docs`) cùng các file `.sql`, `.env`.

## Dữ liệu và kiểm thử

- Snapshot demo có **1.750 học sinh, 5.250 nguyện vọng, 5.250 bài thi và 4.870 kết quả chấm** khi nhập mới. Các màn hình thống kê đọc số liệu từ database đang kết nối.
- Chạy `php database/demo/verify.php` để đối chiếu database demo bằng các truy vấn chỉ đọc.
- Chạy `php database/build.php` để tạo `database/install.sql` với bộ dữ liệu kiểm thử nhỏ. Đặt cùng `DB_NAME` dạng `qa_dt_*` cho PHP server và lệnh kiểm thử. Xem [quy trình kiểm thử](database/README.md#kiểm-thử) và [GitHub Actions](https://github.com/ngoclinh090608-wq/DreamTeam_TuyenSinh10/actions).

## Cấu trúc mã nguồn

| Thư mục | Nội dung |
| --- | --- |
| `auth/`, `admin/` và các thư mục nghiệp vụ | Các trang đăng nhập, quản trị và tuyển sinh. |
| `services/`, `includes/`, `assets/` | Xử lý nghiệp vụ, giao diện dùng chung, CSS và JavaScript. |
| `database/` | Cấu trúc CSDL, dữ liệu demo và dữ liệu kiểm thử. |
| `api/`, `tests/`, `docs/` | REST API, bộ kiểm thử và tài liệu nhóm. |

REST API v1 dùng chung nghiệp vụ với các trang PHP. Nhóm có thể xem [đặc tả OpenAPI](api/openapi.yaml), dùng [Postman Collection](api/DreamTeam_TuyenSinh10.postman_collection.json) hoặc đọc [kiến trúc dịch vụ](docs/KIEN_TRUC_HUONG_DICH_VU.md).
