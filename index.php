<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$page_title = 'Trang chủ'; $layout = 'public'; $public_active = 'home';
require __DIR__ . '/includes/header.php';
?>
<main id="main" class="portal-main">
 <div class="container">
  <div class="portal-utility"><span>Chào mừng đến với cổng thông tin tuyển sinh lớp 10</span><details class="support-menu"><summary>Thông tin & hỗ trợ <span aria-hidden="true">⌄</span></summary><nav aria-label="Thông tin và hỗ trợ"><a href="<?= e(url('#schools')) ?>"><span class="support-icon" aria-hidden="true">▤</span>Xem thông tin tuyển sinh</a><a href="<?= e(url('admission-info/huong-dan.php')) ?>"><span class="support-icon" aria-hidden="true">▦</span>Thông tin tham khảo</a><a href="<?= e(url('results/')) ?>"><span class="support-icon" aria-hidden="true">⌕</span>Tiện ích tra cứu</a><a href="<?= e(url('schools/danh-sach.php')) ?>"><span class="support-icon" aria-hidden="true">▥</span>Danh sách trường</a><a href="#faq"><span class="support-icon" aria-hidden="true">?</span>Câu hỏi thường gặp</a></nav></details></div>
  <section class="portal-section" id="schools" aria-labelledby="school-title"><span id="targets" class="anchor-target"></span><?php $admissionPath = '#schools'; require __DIR__ . '/includes/student_admission_info.php'; ?></section>
  <div class="portal-top-grid">
   <section class="portal-section notice-board" id="admission-info" aria-labelledby="notice-title">
    <div class="section-heading"><div><span class="section-overline">CẬP NHẬT THÔNG TIN</span><h2 id="notice-title">Thông báo tuyển sinh</h2></div></div>
    <a class="lead-notice" href="<?= e(url('admission-info/huong-dan.php')) ?>"><span class="notice-category">HƯỚNG DẪN CHUNG</span><h3>Những thông tin cần biết khi tìm hiểu tuyển sinh vào lớp 10</h3><p>Tìm hiểu quy trình, xem thông tin trường THPT và cách sử dụng các chức năng của hệ thống.</p><span class="text-link">Đọc hướng dẫn →</span></a>
    <ul class="notice-list"><li><a href="<?= e(url('schools/danh-sach.php')) ?>"><span>Danh sách trường THPT và chỉ tiêu trong hệ thống</span><span aria-hidden="true">↗</span></a></li><li><a href="#timeline"><span>Các giai đoạn của quy trình tuyển sinh</span><span aria-hidden="true">↗</span></a></li><li><a href="<?= e(url('results/')) ?>"><span>Hướng dẫn tra cứu và theo dõi kết quả tuyển sinh</span><span aria-hidden="true">↗</span></a></li></ul>
   </section>
   <aside class="lookup-panel" aria-labelledby="quick-lookup-title"><div class="lookup-heading"><span class="lookup-symbol" aria-hidden="true">⌕</span><div><span>TIỆN ÍCH TRỰC TUYẾN</span><h2 id="quick-lookup-title">Tra cứu điểm thi</h2></div></div><p class="lookup-help">Theo dõi thời gian và hướng dẫn công bố kết quả của kỳ tuyển sinh.</p><a class="btn btn-primary w-full" href="<?= e(url('tra-cuu-diem/')) ?>">Thông tin điểm thi <span aria-hidden="true">→</span></a><a class="lookup-secondary" href="<?= e(url('results/?view=tuyen-sinh')) ?>">Xem kết quả tuyển sinh <span aria-hidden="true">→</span></a></aside>
  </div>
  <nav class="service-strip" aria-label="Chức năng tuyển sinh"><a href="<?= e(url('#schools')) ?>"><span class="service-symbol" aria-hidden="true">▤</span><span><strong>Thông tin tuyển sinh</strong><small>Chỉ tiêu & phương thức</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('schools/danh-sach.php')) ?>"><span class="service-symbol" aria-hidden="true">▥</span><span><strong>Danh sách trường</strong><small>Thông tin & chỉ tiêu</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('aspirations/')) ?>"><span class="service-symbol" aria-hidden="true">✓</span><span><strong>Đăng ký nguyện vọng</strong><small>Truy cập bằng tài khoản</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('results/')) ?>"><span class="service-symbol" aria-hidden="true">⌕</span><span><strong>Kết quả tuyển sinh</strong><small>Thông tin công bố kết quả</small></span><span aria-hidden="true">→</span></a></nav>
  <?php $portal_guide_part = 'timeline'; require __DIR__ . '/includes/portal_guide.php'; ?>
  <?php $portal_guide_part = 'support'; require __DIR__ . '/includes/portal_guide.php'; ?>
 </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
