<?php
declare(strict_types=1);
// Tải đơn phúc khảo dạng văn bản Word (.doc) để xem / in.
require_once dirname(__DIR__) . '/includes/ui.php';
require_once dirname(__DIR__) . '/services/appeal_service.php';
$user = require_role(['HOC_SINH', 'HD_PHUC_KHAO']);
$ma = trim((string)ui_input('ma'));
try {
    if ($ma === '' || strlen($ma) > 20) throw new BusinessException('Thiếu mã đơn phúc khảo.');
    $d = appeal_request_document($user, $ma);
} catch (BusinessException $e) {
    flash_set('error', $e->getMessage());
    ui_redirect('appeals/');
}
$diem = static fn($v): string => $v === null ? '—' : number_format((float)$v, 2);
$ngay = static fn($v, string $f = 'd/m/Y'): string => $v ? date($f, strtotime((string)$v)) : '—';
$done = $d['diemSauPhucKhao'] !== null;
$nhan = strtotime((string)$d['ngayYeuCau']);
$rows = [
    ['Họ và tên thí sinh', $d['hoTen']],
    ['Ngày sinh', $ngay($d['ngaySinh'])],
    ['Số báo danh', $d['soBaoDanh'] ?? '—'],
    ['Trường THCS', $d['tenTruongTHCS'] ?? '—'],
    ['Kỳ thi', catalog_display_name($d['tenKyThi'])],
    ['Môn đề nghị phúc khảo', $d['tenMonThi']],
    ['Điểm đã công bố', $diem($done ? $d['diemTruocPhucKhao'] : $d['diemHienTai'])],
    ['Lý do đề nghị phúc khảo', $d['lyDo'] ?? ''],
];
$ketQua = $done ? [
    ['Điểm trước phúc khảo', $diem($d['diemTruocPhucKhao'])],
    ['Điểm sau phúc khảo', $diem($d['diemSauPhucKhao'])],
    ['Kết luận', $d['ketLuan']],
    ['Minh chứng đã đối chiếu', $d['minhChung'] ?? '—'],
    ['Nội dung biên bản', $d['bienBan'] ?? '—'],
    ['Ngày hoàn thành', $ngay($d['ngayHoanThanh'], 'd/m/Y H:i')],
] : [['Trạng thái', 'Hội đồng đã tiếp nhận, đang chấm phúc khảo']];
$bang = static function (array $rows): string {
    $html = '<table border="1" cellspacing="0" cellpadding="6" width="100%">';
    foreach ($rows as [$k, $v]) $html .= '<tr><th width="35%" align="left">' . e($k) . '</th><td>' . nl2br(e((string)$v)) . '</td></tr>';
    return $html . '</table>';
};
while (ob_get_level() > 0 && ob_end_clean()) {
}
header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="don-phuc-khao-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $d['maYeuCau']) . '.doc"');
header('Cache-Control: private, no-store');
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">
<head><meta charset="utf-8"><title>Đơn phúc khảo <?= e($d['maYeuCau']) ?></title>
<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml><![endif]-->
<style>
@page { size: 21cm 29.7cm; margin: 2cm 2cm 2cm 2.5cm; }
body { font-family: "Times New Roman", serif; font-size: 13pt; line-height: 1.4; }
.c { text-align: center; margin: 0; }
h1 { font-size: 15pt; text-align: center; margin: 18pt 0 4pt; }
h2 { font-size: 13pt; margin: 14pt 0 6pt; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #000; padding: 5pt 7pt; vertical-align: top; text-align: left; }
th { width: 35%; font-weight: bold; }
.ky td { border: none; text-align: center; width: 50%; }
</style></head>
<body>
<p class="c"><b>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM</b></p>
<p class="c"><b><u>Độc lập - Tự do - Hạnh phúc</u></b></p>
<h1>ĐƠN ĐỀ NGHỊ PHÚC KHẢO BÀI THI</h1>
<p class="c"><?= e(catalog_display_name($d['tenKyThi'])) ?></p>
<p class="c"><i>Mã đơn: <?= e($d['maYeuCau']) ?> · Nộp tại trường, Hội đồng phúc khảo tiếp nhận ngày <?= e(date('d/m/Y H:i', $nhan)) ?></i></p>
<p>Kính gửi: Hội đồng phúc khảo kỳ thi tuyển sinh lớp 10.</p>
<h2>I. Thông tin đơn</h2>
<?= $bang($rows) ?>
<h2>II. Kết quả phúc khảo</h2>
<?= $bang($ketQua) ?>
<p>&nbsp;</p>
<table class="ky" width="100%"><tr>
<td align="center" valign="top" width="50%"><i>Ngày <?= date('d', $nhan) ?> tháng <?= date('m', $nhan) ?> năm <?= date('Y', $nhan) ?></i><br><b>Người làm đơn</b><br><br><br><br><?= e($d['hoTen']) ?></td>
<td align="center" valign="top" width="50%"><br><b>Đại diện Hội đồng phúc khảo</b><br><i>(ký, ghi rõ họ tên)</i></td>
</tr></table>
</body></html>
