<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__, 2) . '/config/database.php';

$apply = ($argv[1] ?? '') === '--apply';
$pdo = db();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'dreamteam_tuyensinh10_demo') {
    throw new RuntimeException('Chỉ chạy trên database demo tuyển sinh.');
}

$pdo->beginTransaction();
try {
    $papers = $pdo->query('SELECT maBaiThi, maThiSinh, maKyThi, maMonThi, maLoBaiThi
        FROM BaiThi ORDER BY maBaiThi FOR UPDATE')->fetchAll();
    $rooms = [];
    $allocations = $pdo->query("SELECT pp.maThiSinh, d.maKyThi, pp.maPhong
        FROM PhanPhongThi pp
        JOIN PhongThi p ON p.maPhong=pp.maPhong
        JOIN DiemThi d ON d.maDiemThi=p.maDiemThi
        WHERE pp.trangThai='Đã phân' FOR UPDATE");
    foreach ($allocations as $row) {
        $rooms[$row['maKyThi']][$row['maThiSinh']][] = $row['maPhong'];
    }
    $bags = [];
    foreach ($pdo->query('SELECT maLoBaiThi, maPhong, maMonThi FROM LoBaiThi FOR UPDATE') as $row) {
        $bags[$row['maPhong']][$row['maMonThi']][] = $row['maLoBaiThi'];
    }
    $newBags = [];
    $changes = [];
    foreach ($papers as $paper) {
        $assigned = $rooms[$paper['maKyThi']][$paper['maThiSinh']] ?? [];
        if (count($assigned) !== 1) throw new RuntimeException('Không xác định được phòng duy nhất cho bài ' . $paper['maBaiThi']);
        [$room] = $assigned;
        $subject = $paper['maMonThi'];
        $options = $bags[$room][$subject] ?? [];
        if (count($options) > 1) throw new RuntimeException('Có nhiều túi bài cho phòng ' . $room . ' và môn ' . $subject);
        if (!$options) {
            $id = 'LO' . substr(hash('sha256', $room . ':' . $subject), 0, 18);
            $newBags[$id] = [$room, $subject];
            $bags[$room][$subject] = [$id];
            $options = [$id];
        }
        if ($paper['maLoBaiThi'] !== $options[0]) {
            $changes[$paper['maBaiThi']] = ['before' => $paper['maLoBaiThi'], 'after' => $options[0]];
        }
    }
    echo count($papers), ' bài thi, ', count($changes), ' liên kết cần sửa, ', count($newBags), ' túi bài cần thêm.', PHP_EOL;
    if (!$apply || (!$changes && !$newBags)) {
        $pdo->rollBack();
        exit(0);
    }
    $backup = dirname(__DIR__, 2) . '/storage/paper-bag-links-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
    $data = json_encode(['changes' => $changes, 'createdBags' => $newBags], JSON_THROW_ON_ERROR);
    if (file_put_contents($backup, $data, LOCK_EX) !== strlen($data)) throw new RuntimeException('Không ghi được bản sao lưu liên kết.');
    $insert = $pdo->prepare('INSERT INTO LoBaiThi (maLoBaiThi, thongTinLoBaiThi, maPhong, maMonThi) VALUES (?, ?, ?, ?)');
    foreach ($newBags as $id => [$room, $subject]) {
        $insert->execute([$id, 'Túi bài môn ' . $subject . ' - phòng ' . $room, $room, $subject]);
    }
    $update = $pdo->prepare('UPDATE BaiThi SET maLoBaiThi=? WHERE maBaiThi=? AND maLoBaiThi <=> ?');
    foreach ($changes as $paper => $link) {
        $update->execute([$link['after'], $paper, $link['before']]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Liên kết bài thi đã thay đổi: ' . $paper);
    }
    $pdo->commit();
    echo 'Đã lưu liên kết túi bài. Bản sao lưu: ', $backup, PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
