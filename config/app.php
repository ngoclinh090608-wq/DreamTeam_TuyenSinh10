<?php
declare(strict_types=1);
return [
    'name' => getenv('APP_NAME') ?: 'CỔNG THÔNG TIN TUYỂN SINH VÀO LỚP 10',
    'timezone' => 'Asia/Ho_Chi_Minh',
    'base_path' => getenv('APP_BASE_PATH') ?: null,
    // Khung "Tài khoản dùng thử" ở trang đăng nhập (bấm để điền nhanh). Đặt DEMO_ACCOUNTS=0 để tắt.
    'demo_accounts' => getenv('DEMO_ACCOUNTS') !== '0',
];
