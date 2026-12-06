<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$page_title = 'Trang chủ'; $layout = 'public'; $public_active = 'home';
require __DIR__ . '/includes/header.php';
?>
<main id="main" class="portal-main">
 <div class="container">
  <div class="portal-utility"><span>Chào mừng đến với cổng thông tin tuyển sinh lớp 10</span><details class="support-menu"><summary>Thông tin & hỗ trợ <span aria-hidden="true">⌄</span></summary><nav aria-label="Thông tin và hỗ trợ"><a href="<?= e(url('#schools')) ?>"><span class="support-icon" aria-hidden="true">▤</span>Xem thông tin tuyển sinh</a><a href="#news"><span class="support-icon" aria-hidden="true">▦</span>Thông tin tham khảo</a><a href="<?= e(url('results/')) ?>"><span class="support-icon" aria-hidden="true">⌕</span>Tiện ích tra cứu</a><a href="<?= e(url('schools/danh-sach.php')) ?>"><span class="support-icon" aria-hidden="true">▥</span>Danh sách trường</a><a href="#faq"><span class="support-icon" aria-hidden="true">?</span>Câu hỏi thường gặp</a></nav></details></div>
  <section class="portal-section" id="schools" aria-labelledby="school-title"><span id="targets" class="anchor-target"></span><?php $admissionPath = '#schools'; require __DIR__ . '/includes/student_admission_info.php'; ?></section>
  <div class="learning-notice"><span aria-hidden="true">ⓘ</span><p>Theo dõi thông tin tuyển sinh, chỉ tiêu và các thông báo cập nhật trên hệ thống.</p></div>
  <div class="portal-top-grid">
   <section class="portal-section notice-board" id="admission-info" aria-labelledby="notice-title">
    <div class="section-heading"><div><span class="section-overline">CẬP NHẬT THÔNG TIN</span><h2 id="notice-title">Thông báo tuyển sinh</h2></div><span class="subtle-label">Tham khảo</span></div>
    <a class="lead-notice" href="<?= e(url('admission-info/huong-dan.php')) ?>"><span class="notice-category">HƯỚNG DẪN CHUNG</span><h3>Những thông tin cần biết khi tìm hiểu tuyển sinh vào lớp 10</h3><p>Tìm hiểu quy trình, xem thông tin trường THPT và cách sử dụng các chức năng của hệ thống.</p><span class="text-link">Đọc hướng dẫn →</span></a>
    <ul class="notice-list"><li><a href="<?= e(url('schools/danh-sach.php')) ?>"><span>Danh sách trường THPT và chỉ tiêu trong hệ thống</span><span aria-hidden="true">↗</span></a></li><li><a href="#timeline"><span>Các giai đoạn của quy trình tuyển sinh</span><span aria-hidden="true">↗</span></a></li><li><a href="<?= e(url('results/')) ?>"><span>Hướng dẫn tra cứu và theo dõi kết quả tuyển sinh</span><span aria-hidden="true">↗</span></a></li></ul>
   </section>
   <aside class="lookup-panel" aria-labelledby="quick-lookup-title"><div class="lookup-heading"><span class="lookup-symbol" aria-hidden="true">⌕</span><div><span>TIỆN ÍCH TRỰC TUYẾN</span><h2 id="quick-lookup-title">Tra cứu điểm thi</h2></div></div><p class="lookup-help">Theo dõi thời gian và hướng dẫn công bố kết quả của kỳ tuyển sinh.</p><a class="btn btn-primary w-full" href="<?= e(url('tra-cuu-diem/')) ?>">Thông tin điểm thi <span aria-hidden="true">→</span></a><a class="lookup-secondary" href="<?= e(url('results/?view=tuyen-sinh')) ?>">Xem kết quả tuyển sinh <span aria-hidden="true">→</span></a></aside>
  </div>
  <nav class="service-strip" aria-label="Chức năng tuyển sinh"><a href="<?= e(url('#schools')) ?>"><span class="service-symbol" aria-hidden="true">▤</span><span><strong>Thông tin tuyển sinh</strong><small>Chỉ tiêu & phương thức</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('schools/danh-sach.php')) ?>"><span class="service-symbol" aria-hidden="true">▥</span><span><strong>Danh sách trường</strong><small>Thông tin & chỉ tiêu</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('aspirations/')) ?>"><span class="service-symbol" aria-hidden="true">✓</span><span><strong>Đăng ký nguyện vọng</strong><small>Truy cập bằng tài khoản</small></span><span aria-hidden="true">→</span></a><a href="<?= e(url('results/')) ?>"><span class="service-symbol" aria-hidden="true">⌕</span><span><strong>Kết quả tuyển sinh</strong><small>Thông tin công bố kết quả</small></span><span aria-hidden="true">→</span></a></nav>
  <?php $portal_guide_part = 'timeline'; require __DIR__ . '/includes/portal_guide.php'; ?>
  <section class="portal-section" id="news" aria-labelledby="news-title"><div class="section-heading"><div><span class="section-overline">GÓC THÔNG TIN</span><h2 id="news-title">Đồng hành cùng kỳ tuyển sinh</h2></div><span class="subtle-label">Nội dung hướng dẫn</span></div><div class="news-grid">
   <?php foreach ([['school-life.jpg', 'Không gian học đường', 'Tìm hiểu ngôi trường phù hợp', 'Tham khảo danh sách trường và chỉ tiêu trước khi sắp xếp nguyện vọng.', 'schools/danh-sach.php'], ['classroom.jpg', 'Hoạt động học tập trong lớp', 'Chuẩn bị cho hành trình vào lớp 10', 'Nắm rõ từng giai đoạn, chủ động theo dõi thông tin và hướng dẫn.', 'admission-info/huong-dan.php'], ['students.jpg', 'Học sinh và hoạt động giáo dục', 'Sử dụng cổng thông tin tuyển sinh', 'Tìm hiểu cách đăng nhập, truy cập nguyện vọng và theo dõi kết quả tuyển sinh.', 'admission-info/huong-dan.php#guides']] as [$photo, $alt, $title, $description, $path]): ?>
   <article class="news-item"><a href="<?= e(url($path)) ?>"><?php if (is_file(__DIR__ . '/assets/images/' . $photo)): ?><img src="<?= e(url('assets/images/' . $photo)) ?>" alt="<?= e($alt) ?>" width="640" height="400" loading="lazy"><?php endif; ?><div class="news-copy"><span class="news-category">HƯỚNG DẪN TUYỂN SINH</span><h3><?= e($title) ?></h3><p><?= e($description) ?></p><span class="text-link">Xem thêm →</span></div></a></article>
   <?php endforeach; ?>
  </div><p class="section-note">Theo dõi các hướng dẫn để chuẩn bị hồ sơ và sử dụng hệ thống đúng quy trình.</p></section>
  <?php $portal_guide_part = 'support'; require __DIR__ . '/includes/portal_guide.php'; ?>
 </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
