<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Kiểm tra quyền truy cập module aspirations theo QUYEN_MODULE (HOC_SINH, HD_TUYEN_SINH)
$user = require_module('aspirations');

try {
    if (($_GET['view'] ?? '') === 'student') {
        require __DIR__ . '/student_aspirations.php';
    } elseif (has_role($user, ['HOC_SINH'])) {
        require __DIR__ . '/hoc_sinh_dang_ky.php';
    } else {
        $directoryModule = 'aspirations';
        require dirname(__DIR__) . '/includes/candidate_directory.php';
    }
} catch (PDOException $e) {
    error_log('aspirations: ' . $e->getMessage());
    http_response_code(503);
    require_once dirname(__DIR__) . '/includes/ui.php';
    ui_page_start('aspirations', 'Nguyện vọng', 'Hồ sơ tuyển sinh', '');
    ui_notice('error', 'Tạm thời không tải được dữ liệu nguyện vọng. Vui lòng thử lại sau.');
    ui_page_end();
}
