<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/config/database.php';
require_once __DIR__.'/business_exception.php';

function student_profile_ready(): bool {
    // Thử truy vấn trực tiếp đúng tên bảng code dùng (host Linux phân biệt chữ hoa/thường; một số host giới hạn information_schema).
    foreach (['HoSoBoSung','GiaDinhThiSinh','HocTapTHCS'] as $table) {
        try { db()->query('SELECT 1 FROM '.$table.' LIMIT 0'); }
        catch (PDOException $e) { error_log('student profile table missing: '.$table.' '.$e->getCode()); return false; }
    }
    return true;
}
function student_profile_read(string $owner): array {
    if (!student_profile_ready()) return ['ready'=>false,'extra'=>[],'family'=>[],'schoolYears'=>[]];
    $st=db()->prepare('SELECT * FROM HoSoBoSung WHERE maThiSinh=?');$st->execute([$owner]);$extra=$st->fetch() ?: [];
    $st=db()->prepare('SELECT * FROM GiaDinhThiSinh WHERE maThiSinh=?');$st->execute([$owner]);$family=[];
    foreach($st->fetchAll() as $row)$family[$row['quanHe']]=$row;
    $st=db()->prepare('SELECT * FROM HocTapTHCS WHERE maThiSinh=? ORDER BY lop');$st->execute([$owner]);$schoolYears=[];
    foreach($st->fetchAll() as $row)$schoolYears[$row['lop']]=$row;
    return ['ready'=>true,'extra'=>$extra,'family'=>$family,'schoolYears'=>$schoolYears];
}
function student_profile_text(array $input,string $key,int $max): string {
    $value=$input[$key] ?? '';
    if(!is_string($value) || mb_strlen(trim($value))>$max)throw new BusinessException('Thông tin nhập không hợp lệ hoặc quá dài: '.$key);
    return trim($value);
}
function student_profile_phone(string $value): void {
    if($value!=='' && !preg_match('/^\+?[0-9]{9,15}$/D',$value))throw new BusinessException('Số điện thoại cần có từ 9 đến 15 chữ số.');
}
function student_profile_save(array $account,array $input): void {
    if(($account['vaiTro'] ?? '')!=='HOC_SINH' || empty($account['maThiSinh']))throw new BusinessException('Tài khoản không được phép cập nhật hồ sơ học sinh.');
    if(array_key_exists('soDinhDanh',$input))throw new BusinessException('Số định danh/CCCD do nhà trường quản lý và học sinh không được phép chỉnh sửa.');
    if(!student_profile_ready())throw new BusinessException('Chưa có cấu trúc lưu hồ sơ bổ sung. Vui lòng liên hệ quản trị hệ thống.');
    $owner=(string)$account['maThiSinh'];$fields=['gioiTinh'=>10,'noiSinh'=>150,'danToc'=>50,'quocTich'=>50,'tonGiao'=>50,'dienThoai'=>20,'email'=>150,'lop'=>20,'diaChiThuongTru'=>500,'choOHienNay'=>500,'doiTuongUuTien'=>250];$values=[];
    foreach($fields as $key=>$max)$values[$key]=student_profile_text($input,$key,$max);
    if(!in_array($values['gioiTinh'],['','Nam','Nữ','Khác'],true))throw new BusinessException('Giới tính không hợp lệ.');
    student_profile_phone($values['dienThoai']);
    if($values['email']!=='' && !filter_var($values['email'],FILTER_VALIDATE_EMAIL))throw new BusinessException('Email không hợp lệ.');
    $families=[];$years=[];
    foreach(['Me','Cha','GiamHo'] as $relation){
        $row=$input['family'][$relation] ?? [];if(!is_array($row))throw new BusinessException('Thông tin gia đình không hợp lệ.');
        $name=student_profile_text($row,'hoTen',100);$year=student_profile_text($row,'namSinh',4);$phone=student_profile_text($row,'dienThoai',20);student_profile_phone($phone);
        if($year!=='' && (!ctype_digit($year) || (int)$year<1900 || (int)$year>(int)date('Y')))throw new BusinessException('Năm sinh người thân không hợp lệ.');
        $families[]=[$owner,$relation,$name,$year===''?null:(int)$year,$phone];
    }
    foreach(range(6,9) as $grade){
        $row=$input['years'][$grade] ?? [];if(!is_array($row))throw new BusinessException('Thông tin học tập không hợp lệ.');
        $average=student_profile_text($row,'diemTrungBinh',5);$study=student_profile_text($row,'hocLuc',30);$conduct=student_profile_text($row,'hanhKiem',30);
        if($average!=='' && (!preg_match('/^(?:[0-9](?:\.[0-9]{1,2})?|10(?:\.0{1,2})?)$/D',$average)))throw new BusinessException('Điểm trung bình cần từ 0 đến 10, tối đa hai chữ số thập phân.');
        if(!in_array($study,['','Tốt','Khá','Đạt','Chưa đạt','Giỏi','Trung bình','Yếu','Kém'],true) || !in_array($conduct,['','Tốt','Khá','Đạt','Chưa đạt','Trung bình','Yếu'],true))throw new BusinessException('Xếp loại học tập/rèn luyện không hợp lệ.');
        $years[]=[$owner,$grade,$average===''?null:$average,$study,$conduct];
    }
    $pdo=db();$pdo->beginTransaction();
    try {
        $st=$pdo->prepare("SELECT maThiSinh FROM TaiKhoan WHERE maTaiKhoan=? AND maThiSinh=? AND vaiTro='HOC_SINH' AND trangThai='Hoạt động' FOR UPDATE");$st->execute([$account['maTaiKhoan'],$owner]);
        if(!$st->fetchColumn())throw new BusinessException('Tài khoản không có quyền ghi hồ sơ này.');
        $columns=array_keys($fields);$args=array_values($values);
        $st=$pdo->prepare('INSERT INTO HoSoBoSung (maThiSinh,'.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns)+1,'?')).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($c)=>"$c=VALUES($c)",$columns)));$st->execute(array_merge([$owner],$args));
        $st=$pdo->prepare('INSERT INTO GiaDinhThiSinh (maThiSinh,quanHe,hoTen,namSinh,dienThoai) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE hoTen=VALUES(hoTen),namSinh=VALUES(namSinh),dienThoai=VALUES(dienThoai)');foreach($families as $row)$st->execute($row);
        $st=$pdo->prepare('INSERT INTO HocTapTHCS (maThiSinh,lop,diemTrungBinh,hocLuc,hanhKiem) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE diemTrungBinh=VALUES(diemTrungBinh),hocLuc=VALUES(hocLuc),hanhKiem=VALUES(hanhKiem)');foreach($years as $row)$st->execute($row);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
