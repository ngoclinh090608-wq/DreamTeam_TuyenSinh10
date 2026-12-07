# Tiện ích đặt lại dữ liệu khi kiểm thử

Các lệnh SQL dùng để đưa dữ liệu demo về trạng thái trước khi test lại một use case. **Chỉ dùng trên môi trường thử nghiệm**, không chạy trên dữ liệu thật.

Cách chạy: trong phpMyAdmin bấm tên database ở cột trái **trước**, rồi mở tab **SQL**, dán nội dung file và bấm **Go**. Mỗi file kết thúc bằng một câu `SELECT` để kiểm tra kết quả.

| File | Tác dụng | Dùng để test |
|---|---|---|
| `huy_cong_bo_toan_2026.sql` | Đưa điểm môn Toán kỳ thi 2026 về "Chưa công bố" | UC15 Công bố điểm thi |
| `huy_cong_bo_ds2025.sql` | Đưa DS2025 về "Chưa công bố" (giữ "Đã phê duyệt") | UC22 bước công bố |
| `huy_phe_duyet_ds2025.sql` | Đưa DS2025 về "Chưa phê duyệt" + "Chưa công bố" | UC22 phê duyệt → công bố |
| `xoa_hoso_nhaphoc_2025.sql` | Xóa hồ sơ nhập học "Chưa xác nhận" tự sinh khi công bố DS2025 | Cho phép lưu lại UC17 năm 2025 |
| `xoa_diem_van_2026.sql` | Xóa điểm Ngữ văn kỳ thi 2026 ở các phòng 4xx, 5xx (còn 804 bài chưa chấm) | UC05 Nhập điểm thi |
| `xoa_diem_nn_2026.sql` | Xóa điểm Ngoại ngữ kỳ thi 2026 ở 10 phòng 501–510 (thêm 260 bài chưa chấm) | UC05 Nhập điểm thi |
| `du_lieu_phuc_khao.sql` | Mở hạn phúc khảo cho SBD250001 (2025) và Toán 2026 sau UC15; tạo tài khoản `hdphuckhao2025` | UC18, UC16 Phúc khảo |
| `xoa_xet_tuyen_2025.sql` | Xóa toàn bộ kết quả xét tuyển 2025, trả nguyện vọng 2025 về "Chờ xử lý" | Chạy lại UC17 năm 2025 từ đầu |

Ghi chú: hủy phê duyệt/công bố không tự xóa hồ sơ nhập học đã sinh ra; nếu cần xét lại năm đó thì chạy thêm `xoa_hoso_nhaphoc_2025.sql`.
