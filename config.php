<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Tashkent');

// OpenServer odatda MySQL root foydalanuvchisini parolsiz ishlatadi.
// Agar parol qo'ygan bo'lsangiz, DB_PASS ni o'zgartiring.
const DB_HOST = 'localhost';
const DB_NAME = 'avtoijara';
const DB_USER = 'root';
const DB_PASS = 'root';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash_set(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function flash_html(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<p class="flash ' . e($flash['type']) . '">' . e($flash['message']) . '</p>';
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function booking_statuses(): array
{
    return [
        'pending'   => 'Kutilmoqda',
        'approved'  => 'Tasdiqlangan',
        'rejected'  => 'Rad etilgan',
        'active'    => 'Ijarada',
        'completed' => 'Yakunlangan',
        'cancelled' => 'Bekor qilingan',
    ];
}

function status_label(string $status): string
{
    $labels = booking_statuses() + [
        'free' => "Bo'sh", 'busy' => 'Ijarada', 'fix' => 'Ta\'mirda',
        'ok' => 'Yaxshi', 'damaged' => 'Shikastlangan',
    ];
    return $labels[$status] ?? $status;
}

function status_class(string $status): string
{
    $classes = [
        'pending' => 'wait', 'approved' => 'ok', 'rejected' => 'no',
        'active' => 'use', 'completed' => 'ok', 'cancelled' => 'no',
        'free' => 'free', 'busy' => 'busy', 'fix' => 'fix',
    ];
    return $classes[$status] ?? '';
}

function money($amount): string
{
    return number_format((int)$amount, 0, ',', ' ');
}

function normalize_phone(string $phone): string
{
    return preg_replace('/[\s\-()]/u', '', trim($phone));
}

// Mashina rasmi: uploads/ papkaga saqlanadi, bazada faqat fayl nomi turadi.
function car_image_url(?string $image): string
{
    if ($image === null || $image === '') {
        return '';
    }
    return 'uploads/' . rawurlencode(basename($image));
}

/**
 * @return array{0: ?string, 1: ?string} [saqlangan yo'l, xato xabari]
 */
function upload_car_image($file): array
{
    if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Rasm yuklanmadi, qaytadan urinib ko\'ring.'];
    }
    if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return [null, 'Rasm hajmi 5 MB dan kichik bo\'lishi kerak.'];
    }

    $info = @getimagesize($file['tmp_name']);
    $types = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = is_array($info) ? ($info['mime'] ?? '') : '';
    if (!isset($types[$mime])) {
        return [null, 'Faqat JPG, PNG, WebP yoki GIF rasmlari qabul qilinadi.'];
    }

    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return [null, 'Rasm uchun papka yaratib bo\'lmadi.'];
    }

    $name = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return [null, 'Rasm saqlanmadi.'];
    }
    return ['uploads/' . $name, null];
}

function month_label(string $ym): string
{
    $months = [
        '01' => 'Yan', '02' => 'Fev', '03' => 'Mar', '04' => 'Apr',
        '05' => 'May', '06' => 'Iyun', '07' => 'Iyul', '08' => 'Avg',
        '09' => 'Sen', '10' => 'Okt', '11' => 'Noy', '12' => 'Dek',
    ];
    $parts = explode('-', $ym);
    return ($months[$parts[1] ?? ''] ?? $ym) . " '" . substr($parts[0] ?? '', 2);
}

// OpenServerda pdo_mysql bor — MySQL ishlatiladi.
// Mahalliy portativ PHP da pdo_mysql yo'q — avtoijara.sqlite fayli ishlatiladi.
$sqliteFile = __DIR__ . '/avtoijara.sqlite';
$isSqlite = getenv('AVTOIJARA_DB') === 'sqlite' || !extension_loaded('pdo_mysql');

try {
    if ($isSqlite) {
        $pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
} catch (PDOException $exception) {
    die('<h2>Ma\'lumotlar bazasiga ulanib bo\'lmadi</h2>'
        . '<p>Avval <a href="setup.php">setup.php</a> ni oching yoki <code>config.php</code> dagi ulanish ma\'lumotlarini tekshiring.</p>'
        . '<pre>' . e($exception->getMessage()) . '</pre>');
}

// Eski bazada cars.image ustuni bo'lmasa, qo'shamiz (rasmlar shunda ham ishlaydi).
try {
    $carsTableExists = $isSqlite
        ? $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'cars'")->fetchColumn()
        : $pdo->query("SHOW TABLES LIKE 'cars'")->fetchColumn();
    if ($carsTableExists) {
        $columns = $isSqlite
            ? $pdo->query('PRAGMA table_info(cars)')->fetchAll(PDO::FETCH_COLUMN, 1)
            : $pdo->query('SHOW COLUMNS FROM cars')->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('image', $columns, true)) {
            $pdo->exec('ALTER TABLE cars ADD COLUMN image VARCHAR(255) NULL');
        }
    }
} catch (PDOException $exception) {
    // Jadval hali yo'q bo'lsa, setup.php yaratganda image ustuni qo'shiladi.
}
