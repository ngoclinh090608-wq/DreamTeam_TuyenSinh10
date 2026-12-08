<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $localPath = __DIR__ . '/database.local.php';
    $local = is_file($localPath) ? require $localPath : [];
    if (!is_array($local)) throw new RuntimeException('database.local.php must return array');

    $host = getenv('DB_HOST') ?: ($local['host'] ?? '127.0.0.1');
    $port = getenv('DB_PORT') ?: ($local['port'] ?? '3306');
    $name = getenv('DB_NAME') ?: ($local['name'] ?? 'dreamteam_tuyensinh10_demo');
    $user = getenv('DB_USER') ?: ($local['user'] ?? 'root');
    $passEnv = getenv('DB_PASS');
    $pass = $passEnv !== false ? $passEnv : ($local['pass'] ?? '');

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $caPath = __DIR__ . '/../ca.pem';
    if (is_file($caPath)) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
    }

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $pass,
        $options
    );
    // Đồng bộ múi giờ MySQL với PHP để NOW()/CURRENT_TIMESTAMP lưu đúng giờ Việt Nam
    $tz = (require __DIR__ . '/app.php')['timezone'] ?? 'Asia/Ho_Chi_Minh';
    $pdo->exec("SET time_zone = '" . (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('P') . "'");
    return $pdo;
}