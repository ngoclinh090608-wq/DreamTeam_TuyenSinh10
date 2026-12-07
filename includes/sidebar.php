<?php
$sidebarUser = function_exists('current_user') ? current_user() : null;
$nav_sections = [
  'TỔNG QUAN' => [ ['admin', has_role($sidebarUser, ['HOC_SINH']) ? 'Trang cá nhân' : 'Bảng điều khiển','▦'] ],
  'TUYỂN SINH' => [ ['candidates','Thí sinh','♙'],['schools','Trường học','▤'],['admission-info','Thông tin tuyển sinh','▧'],['aspirations','Nguyện vọng','✧'],['results','Tra cứu kết quả','⌕'] ],
  'TỔ CHỨC THI' => [ ['exam','Kỳ thi & phòng thi','▣'],['councils','Hội đồng thi','♧'],['staff','Cán bộ','♙'],['assignments','Phân công nhiệm vụ','⇆'],['papers','Bài thi & số phách','▥'],['grading','Chấm thi & điểm','✓'] ],
  'KẾT QUẢ' => [ ['appeals','Phúc khảo','↺'],['admission','Xét tuyển','◇'],['enrollment','Nhập học','☑'],['publication','Công bố kết quả','◉'],['statistics','Thống kê','▥'] ],
];
if (has_role($sidebarUser, ['BAN_TUYEN_SINH'])) {
    unset($nav_sections['TUYỂN SINH']);
    $nav_sections['KẾT QUẢ'][] = ['publication-approval', 'Duyệt tuyển sinh', '✓'];
    $nav_sections['TỔ CHỨC THI'] = [
        ['exam', 'Kỳ thi & phòng thi', '▣'],
        ['councils', 'Hội đồng thi', '♧'],
    ];
}
$examAuthor = has_role($sidebarUser, ['HD_RA_DE']);
if ($examAuthor) {
    $nav_sections['TỔ CHỨC THI'] = [['exam', 'Phân công ra đề', '▧']];
}
if (has_role($sidebarUser, ['HD_COI_THI'])) {
    $nav_sections['TỔ CHỨC THI'] = [['assignments', 'Phân công coi thi', '⇆']];
}
if (has_role($sidebarUser, ['HD_PHUC_KHAO'])) {
    $nav_sections['KẾT QUẢ'] = [['appeals', 'Tiếp nhận đơn phúc khảo', '↺'], ['appeals-result', 'Nhập kết quả phúc khảo', '✓']];
}
$isAdmissionsOffice = has_role($sidebarUser, ['BAN_TUYEN_SINH']);
?>
<aside class="sidebar" id="sidebar">
 <a class="sidebar-brand" href="<?= e(url('admin/')) ?>"><img src="<?= e(url('assets/images/logo.svg')) ?>" alt=""><span><strong>TUYỂN SINH LỚP 10</strong><small>Cổng quản lý tuyển sinh</small></span></a>
 <div class="sidebar-group-list">
 <?php $__nu = function_exists('current_user') ? current_user() : null; foreach($nav_sections as $group => $items): $items = array_values(array_filter($items, fn($it) => $__nu && can_access_module($__nu, $it[0]))); if (!$items) continue; ?>
  <section class="sidebar-section"><h2><?= e($group) ?></h2>
  <?php foreach($items as [$navKey,$label,$symbol]): ?>
   <?php
   $navPath = match ($navKey) {
       'exam' => $examAuthor ? 'exam/phan-cong-ra-de.php' : 'exam/',
       'publication' => $isAdmissionsOffice ? 'publication/diem-thi.php' : 'publication/tuyen-sinh.php',
       'publication-approval' => 'publication/tuyen-sinh.php',
       'appeals-result' => 'appeals/ket-qua.php',
       default => $navKey . '/',
   };
   if ($navKey === 'publication') {
       $label = $isAdmissionsOffice ? 'Công bố điểm thi' : 'Công bố kết quả tuyển sinh';
   }
   ?>
   <?php $isActive = ($active ?? '') === $navKey; ?>
   <a class="side-link<?= $isActive ? ' is-active' : '' ?>" href="<?= e(url($navPath)) ?>"><span class="side-symbol"><?= e($symbol) ?></span><span><?= e($label) ?></span><?= $isActive ? '<span class="side-active-dot"></span>' : '' ?></a>
  <?php endforeach; ?>
  </section>
 <?php endforeach; ?>
 </div>
 <div class="sidebar-bottom"><a class="site-back" href="<?= e(url()) ?>">← Về trang chủ</a></div>
</aside>
