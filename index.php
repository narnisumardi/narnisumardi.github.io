<?php
declare(strict_types=1);

$secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secureCookie,
    'samesite' => 'Lax',
]);
session_start();

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('LMS_DB_HOST') ?: '127.0.0.1';
    $port = getenv('LMS_DB_PORT') ?: '3306';
    $name = getenv('LMS_DB_NAME') ?: 'lms_sman2pangkep';
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('Nama database LMS_DB_NAME tidak valid.');
    }
    $user = getenv('LMS_DB_USER') ?: 'root';
    $password = getenv('LMS_DB_PASSWORD') ?: '';
    $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    initializeDatabase($pdo);
    return $pdo;
}

function initializeDatabase(PDO $pdo): void
{
    $statements = [
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            username VARCHAR(60) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin','guru','siswa') NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS courses (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            subject VARCHAR(100) NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_course_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS enrollments (
            course_id INT UNSIGNED NOT NULL,
            student_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (course_id, student_id),
            CONSTRAINT fk_enrollment_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
            CONSTRAINT fk_enrollment_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS materials (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            title VARCHAR(180) NOT NULL,
            body TEXT NOT NULL,
            file_path VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_material_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS assignments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            title VARCHAR(180) NOT NULL,
            description TEXT NOT NULL,
            due_date DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_assignment_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS submissions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT UNSIGNED NOT NULL,
            student_id INT UNSIGNED NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            note VARCHAR(500) NOT NULL DEFAULT '',
            score DECIMAL(5,2) NULL,
            feedback VARCHAR(500) NOT NULL DEFAULT '',
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_submission (assignment_id, student_id),
            CONSTRAINT fk_submission_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
            CONSTRAINT fk_submission_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS attendance (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            student_id INT UNSIGNED NOT NULL,
            attendance_date DATE NOT NULL,
            status ENUM('Hadir','Izin','Sakit','Alpa') NOT NULL,
            UNIQUE KEY unique_attendance (course_id, student_id, attendance_date),
            CONSTRAINT fk_attendance_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
            CONSTRAINT fk_attendance_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
    ];
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    $seedUsers = [
        ['Administrator LMS', 'admin', 'admin123', 'admin'],
        ['Bapak/Ibu Guru', 'guru01', 'guru123', 'guru'],
        ['Siswa SMAN 2 Pangkep', 'siswa01', 'siswa123', 'siswa'],
    ];
    $findUser = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
    $insertUser = $pdo->prepare('INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)');
    foreach ($seedUsers as [$name, $username, $password, $role]) {
        $findUser->execute([$username]);
        if (!$findUser->fetchColumn()) {
            $insertUser->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() === 0) {
        $teacherId = (int) $pdo->query("SELECT id FROM users WHERE username = 'guru01'")->fetchColumn();
        $studentId = (int) $pdo->query("SELECT id FROM users WHERE username = 'siswa01'")->fetchColumn();
        $insertCourse = $pdo->prepare('INSERT INTO courses (name, subject, teacher_id) VALUES (?, ?, ?)');
        $insertCourse->execute(['Kelas X - Matematika', 'Matematika', $teacherId]);
        $courseId = (int) $pdo->lastInsertId();
        $insertEnrollment = $pdo->prepare('INSERT IGNORE INTO enrollments (course_id, student_id) VALUES (?, ?)');
        $insertEnrollment->execute([$courseId, $studentId]);
        $pdo->prepare('INSERT INTO materials (course_id, title, body) VALUES (?, ?, ?)')
            ->execute([$courseId, 'Selamat datang di LMS', 'Materi dan informasi pembelajaran akan dibagikan oleh guru di halaman ini.']);
        $pdo->prepare('INSERT INTO assignments (course_id, title, description, due_date) VALUES (?, ?, ?, ?)')
            ->execute([$courseId, 'Tugas perkenalan', 'Perkenalkan diri dan tuliskan tujuan belajar Anda semester ini.', date('Y-m-d H:i:s', strtotime('+7 days'))]);
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatTanggal(string $value, bool $withTime = false, bool $withWeekday = false): string
{
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }
    $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $weekdays = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $formatted = date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp) - 1] . ' ' . date('Y', $timestamp);
    if ($withWeekday) {
        $formatted = $weekdays[(int) date('w', $timestamp)] . ', ' . $formatted;
    }
    if ($withTime) {
        $formatted .= ', ' . date('H:i', $timestamp);
    }
    return $formatted;
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        header('Location: ?page=login');
        exit;
    }
    return $user;
}

function requireRole(array $user, array $roles): void
{
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki izin untuk membuka halaman ini.');
    }
}

function csrfField(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function go(string $page, string $message = '', string $type = 'success'): never
{
    if ($message !== '') {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    }
    header('Location: ?page=' . urlencode($page));
    exit;
}

function canAccessCourse(PDO $pdo, array $user, int $courseId): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] === 'guru') {
        $query = $pdo->prepare('SELECT 1 FROM courses WHERE id = ? AND teacher_id = ?');
        $query->execute([$courseId, $user['id']]);
    } else {
        $query = $pdo->prepare('SELECT 1 FROM enrollments WHERE course_id = ? AND student_id = ?');
        $query->execute([$courseId, $user['id']]);
    }
    return (bool) $query->fetchColumn();
}

function storeUpload(string $field, string $folder): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 8 * 1024 * 1024) {
        throw new RuntimeException('Unggahan gagal. Ukuran maksimal file adalah 8 MB.');
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png'];
    if (!in_array($extension, $allowed, true)) {
        throw new RuntimeException('Format file tidak didukung. Gunakan PDF, Word, PowerPoint, TXT, JPG, atau PNG.');
    }
    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan file tidak dapat dibuat.');
    }
    $filename = bin2hex(random_bytes(18)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('File tidak dapat disimpan. Periksa izin folder uploads.');
    }
    return 'uploads/' . $folder . '/' . $filename;
}

function courseQuery(PDO $pdo, array $user): array
{
    if ($user['role'] === 'admin') {
        return $pdo->query('SELECT c.*, u.name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id ORDER BY c.name')->fetchAll();
    }
    if ($user['role'] === 'guru') {
        $query = $pdo->prepare('SELECT c.*, u.name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id WHERE c.teacher_id = ? ORDER BY c.name');
        $query->execute([$user['id']]);
        return $query->fetchAll();
    }
    $query = $pdo->prepare('SELECT c.*, u.name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id JOIN enrollments en ON en.course_id = c.id WHERE en.student_id = ? ORDER BY c.name');
    $query->execute([$user['id']]);
    return $query->fetchAll();
}

$page = $_GET['page'] ?? 'dashboard';
$pdo = null;
try {
    $pdo = db();
} catch (Throwable $exception) {
    http_response_code(503);
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>LMS belum siap</title><body style="font:16px Arial;max-width:680px;margin:12vh auto;padding:24px;color:#243247"><h1>LMS belum dapat terhubung ke database</h1><p>Pastikan MySQL sudah aktif di XAMPP. Aplikasi akan membuat database <b>lms_sman2pangkep</b> secara otomatis dengan konfigurasi standar XAMPP (user <b>root</b>, tanpa password).</p><p>Jika konfigurasi database Anda berbeda, atur variabel lingkungan LMS_DB_HOST, LMS_DB_PORT, LMS_DB_NAME, LMS_DB_USER, dan LMS_DB_PASSWORD.</p><details><summary>Detail teknis</summary><pre>' . e($exception->getMessage()) . '</pre></details></body></html>';
    exit;
}

if ($page === 'download') {
    $user = requireLogin();
    $kind = $_GET['kind'] ?? '';
    $id = (int) ($_GET['id'] ?? 0);
    if ($kind === 'material') {
        $query = $pdo->prepare('SELECT m.file_path, m.title, m.course_id FROM materials m WHERE m.id = ?');
        $query->execute([$id]);
    } elseif ($kind === 'submission') {
        $query = $pdo->prepare('SELECT s.file_path, a.course_id, s.student_id, s.id FROM submissions s JOIN assignments a ON a.id = s.assignment_id WHERE s.id = ?');
        $query->execute([$id]);
    } else {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }
    $file = $query->fetch();
    if (!$file || !canAccessCourse($pdo, $user, (int) $file['course_id']) || ($kind === 'submission' && $user['role'] === 'siswa' && (int) $file['student_id'] !== (int) $user['id'])) {
        http_response_code(403);
        exit('Anda tidak memiliki izin untuk mengunduh file ini.');
    }
    if (empty($file['file_path'])) {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }
    $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file['file_path']);
    if (!is_file($path)) {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }
    $downloadName = basename($path);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Sesi formulir tidak valid. Muat ulang halaman, lalu coba kembali.');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $query = $pdo->prepare('SELECT id, name, username, password, role FROM users WHERE username = ?');
        $query->execute([trim((string) ($_POST['username'] ?? ''))]);
        $account = $query->fetch();
        if ($account && password_verify((string) ($_POST['password'] ?? ''), $account['password'])) {
            session_regenerate_id(true);
            unset($account['password']);
            $_SESSION['user'] = $account;
            go('dashboard', 'Selamat datang, ' . $account['name'] . '!');
        }
        go('login', 'Username atau password salah.', 'error');
    }

    $user = requireLogin();
    try {
        switch ($action) {
            case 'logout':
                $_SESSION = [];
                session_destroy();
                header('Location: ?page=login');
                exit;

            case 'change_password':
                $currentPassword = (string) ($_POST['current_password'] ?? '');
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
                $passwordQuery = $pdo->prepare('SELECT password FROM users WHERE id = ?');
                $passwordQuery->execute([$user['id']]);
                $storedPassword = $passwordQuery->fetchColumn();
                if (!$storedPassword || !password_verify($currentPassword, $storedPassword)) {
                    throw new RuntimeException('Password saat ini tidak sesuai.');
                }
                if (strlen($newPassword) < 8 || $newPassword !== $confirmPassword) {
                    throw new RuntimeException('Password baru minimal 8 karakter dan konfirmasinya harus sama.');
                }
                $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                    ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
                session_regenerate_id(true);
                go('dashboard', 'Password berhasil diperbarui.');

            case 'create_user':
                requireRole($user, ['admin']);
                $name = trim((string) ($_POST['name'] ?? ''));
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $role = (string) ($_POST['role'] ?? '');
                if ($name === '' || !preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $username) || strlen($password) < 8 || !in_array($role, ['admin', 'guru', 'siswa'], true)) {
                    throw new RuntimeException('Lengkapi nama, username (3-60 karakter), password (minimal 8 karakter), dan peran yang valid.');
                }
                $statement = $pdo->prepare('INSERT INTO users (name, username, password, role) VALUES (?, ?, ?, ?)');
                $statement->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                go('users', 'Akun berhasil ditambahkan.');

            case 'create_course':
                requireRole($user, ['admin']);
                $name = trim((string) ($_POST['name'] ?? ''));
                $subject = trim((string) ($_POST['subject'] ?? ''));
                $teacherId = (int) ($_POST['teacher_id'] ?? 0);
                $teacher = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'guru'");
                $teacher->execute([$teacherId]);
                if ($name === '' || $subject === '' || !$teacher->fetchColumn()) {
                    throw new RuntimeException('Nama kelas, mata pelajaran, dan guru pengampu wajib diisi.');
                }
                $pdo->prepare('INSERT INTO courses (name, subject, teacher_id) VALUES (?, ?, ?)')->execute([$name, $subject, $teacherId]);
                go('courses', 'Kelas berhasil dibuat.');

            case 'enroll_student':
                requireRole($user, ['admin']);
                $courseId = (int) ($_POST['course_id'] ?? 0);
                $studentId = (int) ($_POST['student_id'] ?? 0);
                $check = $pdo->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'siswa'");
                $check->execute([$studentId]);
                $courseCheck = $pdo->prepare('SELECT id FROM courses WHERE id = ?');
                $courseCheck->execute([$courseId]);
                if (!$check->fetchColumn() || !$courseCheck->fetchColumn()) {
                    throw new RuntimeException('Pilih kelas dan siswa yang valid.');
                }
                $pdo->prepare('INSERT IGNORE INTO enrollments (course_id, student_id) VALUES (?, ?)')->execute([$courseId, $studentId]);
                go('courses', 'Siswa berhasil ditambahkan ke kelas.');

            case 'create_material':
                requireRole($user, ['admin', 'guru']);
                $courseId = (int) ($_POST['course_id'] ?? 0);
                if (!canAccessCourse($pdo, $user, $courseId)) {
                    throw new RuntimeException('Kelas tidak ditemukan atau bukan kelas binaan Anda.');
                }
                $title = trim((string) ($_POST['title'] ?? ''));
                $body = trim((string) ($_POST['body'] ?? ''));
                if ($title === '' || $body === '') {
                    throw new RuntimeException('Judul dan isi materi wajib diisi.');
                }
                $filePath = storeUpload('file', 'materials');
                $pdo->prepare('INSERT INTO materials (course_id, title, body, file_path) VALUES (?, ?, ?, ?)')
                    ->execute([$courseId, $title, $body, $filePath]);
                go('materials', 'Materi berhasil diterbitkan.');

            case 'create_assignment':
                requireRole($user, ['admin', 'guru']);
                $courseId = (int) ($_POST['course_id'] ?? 0);
                if (!canAccessCourse($pdo, $user, $courseId)) {
                    throw new RuntimeException('Kelas tidak ditemukan atau bukan kelas binaan Anda.');
                }
                $title = trim((string) ($_POST['title'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                $dueDate = trim((string) ($_POST['due_date'] ?? ''));
                if ($title === '' || $description === '') {
                    throw new RuntimeException('Judul dan instruksi tugas wajib diisi.');
                }
                $parsedDueDate = $dueDate === '' ? null : DateTime::createFromFormat('Y-m-d\TH:i', $dueDate);
                if ($dueDate !== '' && (!$parsedDueDate || $parsedDueDate->format('Y-m-d\TH:i') !== $dueDate)) {
                    throw new RuntimeException('Format batas pengumpulan tidak valid.');
                }
                $pdo->prepare('INSERT INTO assignments (course_id, title, description, due_date) VALUES (?, ?, ?, ?)')
                    ->execute([$courseId, $title, $description, $parsedDueDate?->format('Y-m-d H:i:s')]);
                go('assignments', 'Tugas berhasil diterbitkan.');

            case 'submit_assignment':
                requireRole($user, ['siswa']);
                $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
                $query = $pdo->prepare('SELECT a.id, a.course_id FROM assignments a WHERE a.id = ?');
                $query->execute([$assignmentId]);
                $assignment = $query->fetch();
                if (!$assignment || !canAccessCourse($pdo, $user, (int) $assignment['course_id'])) {
                    throw new RuntimeException('Tugas tidak ditemukan atau bukan tugas kelas Anda.');
                }
                $filePath = storeUpload('file', 'submissions');
                if ($filePath === null) {
                    throw new RuntimeException('Pilih file tugas terlebih dahulu.');
                }
                $pdo->prepare('INSERT INTO submissions (assignment_id, student_id, file_path, note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), note = VALUES(note), score = NULL, feedback = \'\', submitted_at = CURRENT_TIMESTAMP')
                    ->execute([$assignmentId, $user['id'], $filePath, trim((string) ($_POST['note'] ?? ''))]);
                go('assignments', 'Tugas berhasil dikirim.');

            case 'grade_submission':
                requireRole($user, ['admin', 'guru']);
                $submissionId = (int) ($_POST['submission_id'] ?? 0);
                $score = trim((string) ($_POST['score'] ?? ''));
                $feedback = trim((string) ($_POST['feedback'] ?? ''));
                $query = $pdo->prepare('SELECT a.course_id FROM submissions s JOIN assignments a ON a.id = s.assignment_id WHERE s.id = ?');
                $query->execute([$submissionId]);
                $submissionCourse = $query->fetchColumn();
                if (!$submissionCourse || !canAccessCourse($pdo, $user, (int) $submissionCourse) || !is_numeric($score) || (float) $score < 0 || (float) $score > 100) {
                    throw new RuntimeException('Nilai harus antara 0-100 dan tugas harus berasal dari kelas Anda.');
                }
                $pdo->prepare('UPDATE submissions SET score = ?, feedback = ? WHERE id = ?')->execute([(float) $score, $feedback, $submissionId]);
                go('assignments', 'Nilai dan umpan balik berhasil disimpan.');

            case 'save_attendance':
                requireRole($user, ['admin', 'guru']);
                $courseId = (int) ($_POST['course_id'] ?? 0);
                $date = (string) ($_POST['attendance_date'] ?? '');
                $parsedDate = DateTime::createFromFormat('Y-m-d', $date);
                if (!canAccessCourse($pdo, $user, $courseId) || !$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
                    throw new RuntimeException('Pilih kelas binaan dan tanggal absensi yang valid.');
                }
                $statuses = $_POST['attendance'] ?? [];
                $upsert = $pdo->prepare('INSERT INTO attendance (course_id, student_id, attendance_date, status) SELECT ?, e.student_id, ?, ? FROM enrollments e WHERE e.course_id = ? AND e.student_id = ? ON DUPLICATE KEY UPDATE status = VALUES(status)');
                foreach ($statuses as $studentId => $status) {
                    if (!in_array($status, ['Hadir', 'Izin', 'Sakit', 'Alpa'], true)) {
                        continue;
                    }
                    $upsert->execute([$courseId, $date, $status, $courseId, (int) $studentId]);
                }
                go('attendance', 'Absensi berhasil disimpan.');

            default:
                throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (PDOException $exception) {
        $message = $exception->getCode() === '23000'
            ? 'Username tersebut sudah digunakan atau data masih terhubung dengan kelas.'
            : 'Data tidak dapat disimpan. Silakan periksa kembali formulir.';
        go($page, $message, 'error');
    } catch (RuntimeException $exception) {
        go($page, $exception->getMessage(), 'error');
    }
}

$user = currentUser();
if (!$user) {
    $page = 'login';
}
$pageTitles = [
    'dashboard' => 'Dashboard', 'users' => 'Kelola Pengguna', 'courses' => 'Kelas & Siswa',
    'materials' => 'Materi Ajar', 'assignments' => 'Tugas', 'attendance' => 'Kehadiran',
    'login' => 'Masuk',
];
if (!isset($pageTitles[$page])) {
    $page = 'dashboard';
}
if ($page === 'login' && $user) {
    header('Location: ?page=dashboard');
    exit;
}
$roleLabels = ['admin' => 'Administrator', 'guru' => 'Guru', 'siswa' => 'Siswa'];
$navigation = [
    ['dashboard', 'Ringkasan', '◫', ['admin', 'guru', 'siswa']],
    ['courses', 'Kelas', '▤', ['admin']],
    ['users', 'Pengguna', '♙', ['admin']],
    ['materials', 'Materi ajar', '▧', ['admin', 'guru', 'siswa']],
    ['assignments', 'Tugas', '✎', ['admin', 'guru', 'siswa']],
    ['attendance', 'Kehadiran', '◷', ['admin', 'guru', 'siswa']],
];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitles[$page]) ?> · LMS SMAN 2 Pangkep</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php if ($page === 'login'): ?>
    <main class="login-layout">
        <section class="login-brand">
            <div class="brand-mark">S2</div>
            <span class="eyebrow">LEARNING MANAGEMENT SYSTEM</span>
            <h1>Belajar lebih terarah, kapan saja.</h1>
            <p>Platform pembelajaran digital SMAN 2 Pangkep untuk guru dan siswa.</p>
            <div class="login-decoration"><span>01</span><span>Belajar · Bertumbuh · Berprestasi</span></div>
        </section>
        <section class="login-panel">
            <div class="login-form-wrap">
                <div class="mobile-brand"><span class="brand-mark small">S2</span> SMAN 2 Pangkep</div>
                <span class="eyebrow">SELAMAT DATANG</span>
                <h2>Masuk ke LMS</h2>
                <p class="muted">Gunakan akun sekolah Anda untuk melanjutkan.</p>
                <?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
                <form method="post" class="form-stack">
                    <?= csrfField() ?><input type="hidden" name="action" value="login">
                    <label>Username<input name="username" required autocomplete="username" placeholder="Masukkan username"></label>
                    <label>Password<input type="password" name="password" required autocomplete="current-password" placeholder="Masukkan password"></label>
                    <button class="button primary wide" type="submit">Masuk ke akun <span>→</span></button>
                </form>
                <p class="login-foot">SMAN 2 Pangkep <span>·</span> Pembelajaran digital</p>
            </div>
        </section>
    </main>
<?php else: ?>
    <?php
    $courses = courseQuery($pdo, $user);
    $courseIds = array_map(static fn($course) => (int) $course['id'], $courses);
    $placeholders = $courseIds ? implode(',', array_fill(0, count($courseIds), '?')) : '0';
    ?>
    <div class="app-shell">
        <aside class="sidebar">
            <a href="?page=dashboard" class="brand"><span class="brand-mark">S2</span><span><b>SMAN 2 Pangkep</b><small>Learning Management</small></span></a>
            <div class="nav-caption">MENU UTAMA</div>
            <nav class="main-nav">
                <?php foreach ($navigation as [$slug, $label, $icon, $roles]): if (in_array($user['role'], $roles, true)): ?>
                    <a class="<?= $page === $slug ? 'active' : '' ?>" href="?page=<?= e($slug) ?>"><span class="nav-icon"><?= e($icon) ?></span><?= e($label) ?><?= $page === $slug ? '<span class="nav-indicator"></span>' : '' ?></a>
                <?php endif; endforeach; ?>
            </nav>
            <div class="sidebar-bottom"><div class="school-note"><span class="online-dot"></span><span><b>Semester berjalan</b><small>SMAN 2 Pangkep</small></span></div><div class="sidebar-footer">LMS v1.0 <span>•</span> Tahun ajaran 2026/2027</div></div>
        </aside>
        <main class="main-area">
            <header class="topbar"><div class="mobile-school">SMAN 2 Pangkep <span>· LMS</span></div><div class="breadcrumb">LMS <span>/</span> <?= e($pageTitles[$page]) ?></div><div class="topbar-user"><div class="user-meta"><b><?= e($user['name']) ?></b><span><?= e($roleLabels[$user['role']]) ?></span></div><div class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="logout"><button class="logout-button" title="Keluar" aria-label="Keluar">↗</button></form></div></header>
            <div class="page-content">
                <?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
                <?php if ($page === 'dashboard'): ?>
                    <?php
                    $countQuery = static function (string $sql, array $params = []) use ($pdo): int {
                        $statement = $pdo->prepare($sql);
                        $statement->execute($params);
                        return (int) $statement->fetchColumn();
                    };
                    if ($user['role'] === 'admin') {
                        $stats = [['Total pengguna', $countQuery('SELECT COUNT(*) FROM users'), 'Akun terdaftar'], ['Kelas aktif', $countQuery('SELECT COUNT(*) FROM courses'), 'Kelas pembelajaran'], ['Materi ajar', $countQuery('SELECT COUNT(*) FROM materials'), 'Materi dibagikan'], ['Tugas masuk', $countQuery('SELECT COUNT(*) FROM submissions'), 'Pengumpulan siswa']];
                    } elseif ($user['role'] === 'guru') {
                        $stats = [['Kelas binaan', count($courses), 'Kelas yang Anda ampu'], ['Materi ajar', $countQuery("SELECT COUNT(*) FROM materials WHERE course_id IN ($placeholders)", $courseIds), 'Materi dibagikan'], ['Tugas masuk', $countQuery("SELECT COUNT(*) FROM submissions s JOIN assignments a ON a.id=s.assignment_id WHERE a.course_id IN ($placeholders)", $courseIds), 'Pengumpulan siswa'], ['Belum dinilai', $countQuery("SELECT COUNT(*) FROM submissions s JOIN assignments a ON a.id=s.assignment_id WHERE a.course_id IN ($placeholders) AND s.score IS NULL", $courseIds), 'Perlu diperiksa']];
                    } else {
                        $stats = [['Kelas saya', count($courses), 'Kelas terdaftar'], ['Materi ajar', $countQuery("SELECT COUNT(*) FROM materials WHERE course_id IN ($placeholders)", $courseIds), 'Materi tersedia'], ['Tugas aktif', $countQuery("SELECT COUNT(*) FROM assignments WHERE course_id IN ($placeholders) AND (due_date IS NULL OR due_date >= NOW())", $courseIds), 'Menunggu dikerjakan'], ['Kehadiran', $countQuery('SELECT COUNT(*) FROM attendance WHERE student_id = ? AND status = ?', [$user['id'], 'Hadir']), 'Catatan hadir']];
                    }
                    $latestSql = "SELECT a.title, c.name AS course_name, a.due_date FROM assignments a JOIN courses c ON c.id=a.course_id WHERE a.course_id IN ($placeholders) ORDER BY a.created_at DESC LIMIT 5";
                    $latestQuery = $pdo->prepare($latestSql);
                    $latestQuery->execute($courseIds);
                    $latestAssignments = $latestQuery->fetchAll();
                    ?>
                    <div class="welcome-row"><div><span class="eyebrow">RUANG BELAJAR DIGITAL</span><h1>Halo, <?= e(explode(' ', $user['name'])[0]) ?> <span class="wave">✦</span></h1><p class="muted">Berikut ringkasan aktivitas pembelajaran Anda hari ini.</p></div><div class="date-chip"><?= e(formatTanggal('now', false, true)) ?></div></div>
                    <div class="stats-grid"><?php foreach ($stats as $index => [$label, $value, $caption]): ?><article class="stat-card"><div class="stat-top"><span><?= e($label) ?></span><span class="stat-icon tone-<?= $index + 1 ?>"><?= ['◫', '▤', '▧', '✎'][$index] ?></span></div><strong><?= e($value) ?></strong><small><?= e($caption) ?></small></article><?php endforeach; ?></div>
                    <div class="content-grid"><section class="panel"><div class="panel-heading"><div><h2>Tugas terbaru</h2><p>Aktivitas tugas di kelas Anda</p></div><a class="text-link" href="?page=assignments">Lihat semua <span>→</span></a></div>
                        <?php if ($latestAssignments): ?><div class="table-wrap"><table><thead><tr><th>Nama tugas</th><th>Kelas</th><th>Batas pengumpulan</th></tr></thead><tbody><?php foreach ($latestAssignments as $item): ?><tr><td class="strong"><?= e($item['title']) ?></td><td><?= e($item['course_name']) ?></td><td><?= $item['due_date'] ? e(formatTanggal($item['due_date'])) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state"><span>✦</span><b>Belum ada tugas</b><p>Tugas dari kelas Anda akan muncul di sini.</p></div><?php endif; ?>
                    </section><aside class="panel side-panel"><div class="panel-heading"><div><h2>Kelas saya</h2><p><?= count($courses) ?> kelas pembelajaran</p></div></div><?php if ($courses): ?><div class="course-list"><?php foreach (array_slice($courses, 0, 5) as $course): ?><div class="course-item"><span class="course-mark"><?= e(strtoupper(substr($course['subject'], 0, 1))) ?></span><span><b><?= e($course['name']) ?></b><small><?= e($course['subject']) ?><?= $user['role'] === 'siswa' ? ' · ' . e($course['teacher_name']) : '' ?></small></span><span class="course-arrow">→</span></div><?php endforeach; ?></div><?php else: ?><div class="empty-state"><b>Belum ada kelas</b><p>Hubungi administrator untuk informasi kelas.</p></div><?php endif; ?></aside></div>
                    <section class="panel password-panel"><div class="panel-heading"><div><h2>Ganti password</h2><p>Gunakan password yang hanya Anda ketahui.</p></div></div><form method="post" class="password-form"><?= csrfField() ?><input type="hidden" name="action" value="change_password"><label>Password saat ini<input type="password" name="current_password" required autocomplete="current-password"></label><label>Password baru<input type="password" name="new_password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter"></label><label>Ulangi password baru<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label><button class="button secondary" type="submit">Perbarui password</button></form></section>
                <?php elseif ($page === 'users'): ?>
                    <?php requireRole($user, ['admin']); $accounts = $pdo->query('SELECT id, name, username, role, created_at FROM users ORDER BY FIELD(role, "admin", "guru", "siswa"), name')->fetchAll(); ?>
                    <div class="page-heading"><div><span class="eyebrow">ADMINISTRASI</span><h1>Kelola pengguna</h1><p class="muted">Buat dan pantau akun admin, guru, serta siswa.</p></div><span class="heading-count"><?= count($accounts) ?> akun</span></div>
                    <div class="two-column"><section class="panel"><div class="panel-heading"><div><h2>Tambah akun baru</h2><p>Informasi akun untuk pengguna LMS</p></div></div><form method="post" class="form-stack"><?= csrfField() ?><input type="hidden" name="action" value="create_user"><label>Nama lengkap<input name="name" required maxlength="120" placeholder="Contoh: Andi Saputra"></label><label>Username<input name="username" required minlength="3" maxlength="60" pattern="[a-zA-Z0-9._-]+" placeholder="Contoh: andi.siswa"></label><label>Password sementara<input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"></label><label>Peran<select name="role" required><option value="siswa">Siswa</option><option value="guru">Guru</option><option value="admin">Admin</option></select></label><button class="button primary" type="submit">+ Tambah pengguna</button></form></section><section class="panel"><div class="panel-heading"><div><h2>Direktori pengguna</h2><p>Daftar akun yang terdaftar</p></div></div><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Peran</th></tr></thead><tbody><?php foreach ($accounts as $account): ?><tr><td class="strong"><?= e($account['name']) ?></td><td><?= e($account['username']) ?></td><td><span class="role-badge <?= e($account['role']) ?>"><?= e($roleLabels[$account['role']]) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section></div>
                <?php elseif ($page === 'courses'): ?>
                    <?php requireRole($user, ['admin']); $teachers = $pdo->query("SELECT id, name FROM users WHERE role='guru' ORDER BY name")->fetchAll(); $students = $pdo->query("SELECT id, name FROM users WHERE role='siswa' ORDER BY name")->fetchAll(); ?>
                    <div class="page-heading"><div><span class="eyebrow">PENGELOLAAN AKADEMIK</span><h1>Kelas & siswa</h1><p class="muted">Atur mata pelajaran, guru pengampu, dan daftar siswa.</p></div></div>
                    <div class="two-column"><section class="panel"><div class="panel-heading"><div><h2>Buat kelas baru</h2><p>Tentukan guru pengampu untuk setiap kelas.</p></div></div><?php if (!$teachers): ?><div class="alert error">Tambahkan akun guru terlebih dahulu sebelum membuat kelas.</div><?php else: ?><form method="post" class="form-stack"><?= csrfField() ?><input type="hidden" name="action" value="create_course"><label>Nama kelas<input name="name" required placeholder="Contoh: Kelas X IPA 1"></label><label>Mata pelajaran<input name="subject" required placeholder="Contoh: Matematika"></label><label>Guru pengampu<select name="teacher_id" required><?php foreach ($teachers as $teacher): ?><option value="<?= e($teacher['id']) ?>"><?= e($teacher['name']) ?></option><?php endforeach; ?></select></label><button class="button primary" type="submit">+ Buat kelas</button></form><?php endif; ?></section><section class="panel"><div class="panel-heading"><div><h2>Daftar kelas</h2><p>Kelola peserta di setiap kelas.</p></div></div><?php if ($courses): ?><div class="manage-courses"><?php foreach ($courses as $course): $enrolledQuery = $pdo->prepare('SELECT u.name FROM enrollments e JOIN users u ON u.id=e.student_id WHERE e.course_id=? ORDER BY u.name'); $enrolledQuery->execute([$course['id']]); $enrolled = $enrolledQuery->fetchAll(); ?><article class="manage-course"><div class="course-item"><span class="course-mark"><?= e(strtoupper(substr($course['subject'], 0, 1))) ?></span><span><b><?= e($course['name']) ?></b><small><?= e($course['subject']) ?> · <?= e($course['teacher_name']) ?></small></span></div><div class="enrolled-label">Siswa terdaftar (<?= count($enrolled) ?>)</div><p class="student-names"><?= $enrolled ? e(implode(', ', array_column($enrolled, 'name'))) : 'Belum ada siswa di kelas ini.' ?></p><?php if ($students): ?><form method="post" class="inline-enroll"><?= csrfField() ?><input type="hidden" name="action" value="enroll_student"><input type="hidden" name="course_id" value="<?= e($course['id']) ?>"><select name="student_id" aria-label="Pilih siswa"><?php foreach ($students as $student): ?><option value="<?= e($student['id']) ?>"><?= e($student['name']) ?></option><?php endforeach; ?></select><button class="button secondary small" type="submit">Tambah siswa</button></form><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><div class="empty-state"><span>▤</span><b>Belum ada kelas</b><p>Buat kelas pertama menggunakan formulir di sebelah kiri.</p></div><?php endif; ?></section></div>
                <?php elseif ($page === 'materials'): ?>
                    <?php
                    $materialQuery = $pdo->prepare("SELECT m.*, c.name AS course_name FROM materials m JOIN courses c ON c.id=m.course_id WHERE m.course_id IN ($placeholders) ORDER BY m.created_at DESC");
                    $materialQuery->execute($courseIds);
                    $materials = $materialQuery->fetchAll();
                    ?>
                    <div class="page-heading"><div><span class="eyebrow">SUMBER PEMBELAJARAN</span><h1>Materi ajar</h1><p class="muted"><?= $user['role'] === 'siswa' ? 'Baca dan unduh materi yang dibagikan guru.' : 'Bagikan materi pembelajaran untuk siswa di kelas Anda.' ?></p></div><?php if (in_array($user['role'], ['admin', 'guru'], true) && $courses): ?><a href="#buat-materi" class="button primary">+ Bagikan materi</a><?php endif; ?></div>
                    <?php if (in_array($user['role'], ['admin', 'guru'], true) && $courses): ?><section class="panel create-panel" id="buat-materi"><div class="panel-heading"><div><h2>Bagikan materi baru</h2><p>File opsional, maksimal 8 MB.</p></div></div><form method="post" enctype="multipart/form-data" class="form-grid"><?= csrfField() ?><input type="hidden" name="action" value="create_material"><label>Kelas<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['name']) ?></option><?php endforeach; ?></select></label><label>Judul materi<input name="title" required maxlength="180" placeholder="Contoh: Persamaan kuadrat"></label><label class="span-two">Deskripsi / isi materi<textarea name="body" required rows="3" placeholder="Tuliskan penjelasan atau petunjuk materi..."></textarea></label><label class="span-two">Lampiran materi<input type="file" name="file" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"></label><div class="span-two"><button class="button primary" type="submit">Terbitkan materi</button></div></form></section><?php endif; ?>
                    <div class="material-grid"><?php foreach ($materials as $material): ?><article class="panel material-card"><div class="material-top"><span class="material-icon">▧</span><span class="material-date"><?= e(formatTanggal($material['created_at'])) ?></span></div><span class="course-tag"><?= e($material['course_name']) ?></span><h2><?= e($material['title']) ?></h2><p><?= nl2br(e($material['body'])) ?></p><?php if ($material['file_path']): ?><a class="download-link" href="?page=download&amp;kind=material&amp;id=<?= e($material['id']) ?>">Unduh lampiran <span>↓</span></a><?php endif; ?></article><?php endforeach; ?></div><?php if (!$materials): ?><section class="panel"><div class="empty-state"><span>▧</span><b>Belum ada materi ajar</b><p>Materi dari kelas Anda akan ditampilkan di sini.</p></div></section><?php endif; ?>
                <?php elseif ($page === 'assignments'): ?>
                    <?php
                    $assignmentQuery = $pdo->prepare("SELECT a.*, c.name AS course_name FROM assignments a JOIN courses c ON c.id=a.course_id WHERE a.course_id IN ($placeholders) ORDER BY a.due_date IS NULL, a.due_date ASC, a.created_at DESC");
                    $assignmentQuery->execute($courseIds);
                    $assignments = $assignmentQuery->fetchAll();
                    ?>
                    <div class="page-heading"><div><span class="eyebrow">AKTIVITAS BELAJAR</span><h1>Tugas</h1><p class="muted"><?= $user['role'] === 'siswa' ? 'Kumpulkan tugas dan pantau nilai dari guru.' : 'Terbitkan tugas, periksa pengumpulan, dan berikan nilai.' ?></p></div><?php if (in_array($user['role'], ['admin', 'guru'], true) && $courses): ?><a href="#buat-tugas" class="button primary">+ Buat tugas</a><?php endif; ?></div>
                    <?php if (in_array($user['role'], ['admin', 'guru'], true) && $courses): ?><section class="panel create-panel" id="buat-tugas"><div class="panel-heading"><div><h2>Buat tugas baru</h2><p>Tugas akan muncul untuk siswa yang terdaftar pada kelas.</p></div></div><form method="post" class="form-grid"><?= csrfField() ?><input type="hidden" name="action" value="create_assignment"><label>Kelas<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['name']) ?></option><?php endforeach; ?></select></label><label>Judul tugas<input name="title" required maxlength="180" placeholder="Contoh: Latihan bab 1"></label><label class="span-two">Instruksi tugas<textarea name="description" rows="3" required placeholder="Jelaskan tugas yang harus dikerjakan siswa..."></textarea></label><label>Batas pengumpulan<input type="datetime-local" name="due_date"></label><div class="align-end"><button class="button primary" type="submit">Terbitkan tugas</button></div></form></section><?php endif; ?>
                    <div class="assignment-list"><?php foreach ($assignments as $assignment): ?><article class="panel assignment-card"><div class="assignment-header"><div><span class="course-tag"><?= e($assignment['course_name']) ?></span><h2><?= e($assignment['title']) ?></h2></div><span class="due-chip"><?= $assignment['due_date'] ? 'Batas ' . e(formatTanggal($assignment['due_date'], true)) : 'Tanpa batas waktu' ?></span></div><p class="assignment-description"><?= nl2br(e($assignment['description'])) ?></p>
                        <?php if ($user['role'] === 'siswa'): $subQuery = $pdo->prepare('SELECT * FROM submissions WHERE assignment_id=? AND student_id=?'); $subQuery->execute([$assignment['id'], $user['id']]); $submission = $subQuery->fetch(); ?>
                            <?php if ($submission): ?><div class="submission-result"><span class="submission-status">✓ Terkirim <?= e(formatTanggal($submission['submitted_at'], true)) ?></span><a class="download-link" href="?page=download&amp;kind=submission&amp;id=<?= e($submission['id']) ?>">Lihat file</a><?php if ($submission['score'] !== null): ?><span class="grade-chip">Nilai: <?= e($submission['score']) ?>/100</span><?php endif; ?><?php if ($submission['feedback'] !== ''): ?><p class="feedback-note"><b>Umpan balik guru:</b> <?= e($submission['feedback']) ?></p><?php endif; ?></div><?php endif; ?>
                            <form method="post" enctype="multipart/form-data" class="submit-form"><?= csrfField() ?><input type="hidden" name="action" value="submit_assignment"><input type="hidden" name="assignment_id" value="<?= e($assignment['id']) ?>"><label><?= $submission ? 'Unggah ulang tugas' : 'Unggah jawaban' ?><input type="file" name="file" required accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"></label><label>Catatan (opsional)<input name="note" maxlength="500" placeholder="Pesan untuk guru"></label><button class="button secondary" type="submit"><?= $submission ? 'Perbarui pengumpulan' : 'Kirim tugas' ?></button></form>
                        <?php else: $submissionsQuery = $pdo->prepare('SELECT s.*, u.name AS student_name FROM submissions s JOIN users u ON u.id=s.student_id WHERE s.assignment_id=? ORDER BY s.submitted_at DESC'); $submissionsQuery->execute([$assignment['id']]); $submissions = $submissionsQuery->fetchAll(); ?>
                            <details class="submission-details"><summary>Lihat pengumpulan siswa (<?= count($submissions) ?>)</summary><?php if ($submissions): ?><div class="table-wrap"><table><thead><tr><th>Siswa</th><th>File & waktu</th><th>Nilai / umpan balik</th></tr></thead><tbody><?php foreach ($submissions as $submission): ?><tr><td class="strong"><?= e($submission['student_name']) ?><small class="table-note"><?= e($submission['note']) ?></small></td><td><a class="download-link" href="?page=download&amp;kind=submission&amp;id=<?= e($submission['id']) ?>">Unduh jawaban ↗</a><small class="table-note"><?= e(formatTanggal($submission['submitted_at'], true)) ?></small></td><td><form method="post" class="grade-form"><?= csrfField() ?><input type="hidden" name="action" value="grade_submission"><input type="hidden" name="submission_id" value="<?= e($submission['id']) ?>"><input type="number" name="score" min="0" max="100" step="0.01" value="<?= e($submission['score'] ?? '') ?>" required placeholder="0-100"><input name="feedback" maxlength="500" value="<?= e($submission['feedback']) ?>" placeholder="Umpan balik"><button class="button secondary small" type="submit">Simpan</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="muted">Belum ada siswa yang mengumpulkan tugas ini.</p><?php endif; ?></details>
                        <?php endif; ?>
                    </article><?php endforeach; ?></div><?php if (!$assignments): ?><section class="panel"><div class="empty-state"><span>✎</span><b>Belum ada tugas</b><p>Tugas untuk kelas Anda akan muncul di sini.</p></div></section><?php endif; ?>
                <?php elseif ($page === 'attendance'): ?>
                    <?php
                    $selectedCourse = (int) ($_GET['course_id'] ?? ($courses[0]['id'] ?? 0));
                    if ($selectedCourse && !canAccessCourse($pdo, $user, $selectedCourse)) {
                        http_response_code(403);
                        exit('Anda tidak memiliki izin untuk membuka kelas ini.');
                    }
                    $selectedDate = (string) ($_GET['date'] ?? date('Y-m-d'));
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
                        $selectedDate = date('Y-m-d');
                    }
                    $roster = [];
                    $attendanceRows = [];
                    $attendanceRecap = [];
                    if ($selectedCourse) {
                        $rosterQuery = $pdo->prepare("SELECT u.id, u.name, a.status FROM enrollments e JOIN users u ON u.id=e.student_id LEFT JOIN attendance a ON a.student_id=u.id AND a.course_id=e.course_id AND a.attendance_date=? WHERE e.course_id=? ORDER BY u.name");
                        $rosterQuery->execute([$selectedDate, $selectedCourse]);
                        $roster = $rosterQuery->fetchAll();
                        if ($user['role'] === 'siswa') {
                            $recordsQuery = $pdo->prepare('SELECT a.*, u.name AS student_name FROM attendance a JOIN users u ON u.id=a.student_id WHERE a.course_id=? AND a.attendance_date=? AND a.student_id=? ORDER BY u.name');
                            $recordsQuery->execute([$selectedCourse, $selectedDate, $user['id']]);
                        } else {
                            $recordsQuery = $pdo->prepare('SELECT a.*, u.name AS student_name FROM attendance a JOIN users u ON u.id=a.student_id WHERE a.course_id=? AND a.attendance_date=? ORDER BY u.name');
                            $recordsQuery->execute([$selectedCourse, $selectedDate]);
                        }
                        $attendanceRows = $recordsQuery->fetchAll();
                        if ($user['role'] !== 'siswa') {
                            $recapQuery = $pdo->prepare("SELECT u.name, SUM(CASE WHEN a.status = 'Hadir' THEN 1 ELSE 0 END) AS hadir, SUM(CASE WHEN a.status = 'Izin' THEN 1 ELSE 0 END) AS izin, SUM(CASE WHEN a.status = 'Sakit' THEN 1 ELSE 0 END) AS sakit, SUM(CASE WHEN a.status = 'Alpa' THEN 1 ELSE 0 END) AS alpa FROM enrollments e JOIN users u ON u.id = e.student_id LEFT JOIN attendance a ON a.course_id = e.course_id AND a.student_id = e.student_id WHERE e.course_id = ? GROUP BY u.id, u.name ORDER BY u.name");
                            $recapQuery->execute([$selectedCourse]);
                            $attendanceRecap = $recapQuery->fetchAll();
                        }
                    }
                    ?>
                    <div class="page-heading"><div><span class="eyebrow">MONITORING KEHADIRAN</span><h1>Kehadiran</h1><p class="muted"><?= $user['role'] === 'siswa' ? 'Pantau catatan kehadiran Anda di kelas.' : 'Catat kehadiran siswa dan pantau rekap per kelas.' ?></p></div></div>
                    <section class="panel filter-panel"><form method="get" class="filter-form"><input type="hidden" name="page" value="attendance"><label>Kelas<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>" <?= $selectedCourse === (int) $course['id'] ? 'selected' : '' ?>><?= e($course['name']) ?></option><?php endforeach; ?></select></label><label>Tanggal<input type="date" name="date" value="<?= e($selectedDate) ?>"></label><button class="button secondary" type="submit">Tampilkan</button></form></section>
                    <?php if (!$courses): ?><section class="panel"><div class="empty-state"><span>◷</span><b>Belum ada kelas</b><p>Kehadiran akan tersedia setelah Anda terdaftar di kelas.</p></div></section><?php elseif ($user['role'] !== 'siswa'): ?>
                        <section class="panel"><div class="panel-heading"><div><h2>Absensi siswa</h2><p><?= e(formatTanggal($selectedDate)) ?> · <?= count($roster) ?> siswa terdaftar</p></div><span class="heading-count"><?= count($attendanceRows) ?> tercatat</span></div><?php if ($roster): ?><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="save_attendance"><input type="hidden" name="course_id" value="<?= e($selectedCourse) ?>"><input type="hidden" name="attendance_date" value="<?= e($selectedDate) ?>"><div class="table-wrap"><table><thead><tr><th>Nama siswa</th><th>Status kehadiran</th></tr></thead><tbody><?php foreach ($roster as $student): ?><tr><td class="strong"><?= e($student['name']) ?></td><td><select class="attendance-select" name="attendance[<?= e($student['id']) ?>]"><?php foreach (['Hadir', 'Izin', 'Sakit', 'Alpa'] as $status): ?><option value="<?= e($status) ?>" <?= ($student['status'] ?? 'Hadir') === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></td></tr><?php endforeach; ?></tbody></table></div><div class="panel-actions"><button class="button primary" type="submit">Simpan absensi</button></div></form><?php else: ?><div class="empty-state"><b>Belum ada siswa di kelas ini</b><p>Admin dapat menambahkan siswa melalui menu Kelas.</p></div><?php endif; ?></section>
                        <?php if ($attendanceRecap): ?><section class="panel recap-panel"><div class="panel-heading"><div><h2>Rekap kehadiran kelas</h2><p>Akumulasi catatan kehadiran per siswa.</p></div></div><div class="table-wrap"><table><thead><tr><th>Nama siswa</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpa</th></tr></thead><tbody><?php foreach ($attendanceRecap as $summary): ?><tr><td class="strong"><?= e($summary['name']) ?></td><td><?= e($summary['hadir']) ?></td><td><?= e($summary['izin']) ?></td><td><?= e($summary['sakit']) ?></td><td><?= e($summary['alpa']) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
                    <?php else: ?><section class="panel"><div class="panel-heading"><div><h2>Riwayat kehadiran saya</h2><p><?= e($courses[array_search($selectedCourse, $courseIds, true)]['name'] ?? '') ?></p></div></div><?php if ($attendanceRows): ?><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Status</th></tr></thead><tbody><?php foreach ($attendanceRows as $record): ?><tr><td><?= e(formatTanggal($record['attendance_date'])) ?></td><td><span class="attendance-badge <?= e(strtolower($record['status'])) ?>"><?= e($record['status']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state"><span>◷</span><b>Belum ada catatan kehadiran</b><p>Catatan akan terlihat setelah guru mengisi absensi.</p></div><?php endif; ?></section><?php endif; ?>
                <?php endif; ?>
                <footer class="page-footer">© <?= e(date('Y')) ?> SMAN 2 Pangkep <span>·</span> LMS Pembelajaran Digital</footer>
            </div>
        </main>
    </div>
<?php endif; ?>
</body>
</html>
