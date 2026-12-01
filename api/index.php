<?php
// Selama pengembangan tampilkan semua error. Ubah display_errors ke 0 saat demo.
error_reporting(E_ALL);
ini_set('display_errors', 0); // jangan tampilkan error ke pengunjung
ini_set('log_errors', 1);     // tetap dicatat di log Vercel untuk debugging

include __DIR__ . '/../api/db.php'; // koneksi ke PostgreSQL ($conn)
include __DIR__ . '/../includes/helpers.php';
include __DIR__ . '/../includes/layout.php';

// Pesan sementara (flash) disimpan di cookie karena Vercel tidak menyimpan session antar request.
// Dibaca dan dihapus di sini, SEBELUM ada output HTML apa pun.
$flash = null;
if (isset($_COOKIE['flash'])) {
    $flash = json_decode($_COOKIE['flash'], true);
    setcookie('flash', '', time() - 3600, '/');
}

// Tentukan halaman aktif dari ?page=... atau path URL (mis. /pesanan)
$halaman = isset($_GET['page']) ? trim($_GET['page']) : '';
if ($halaman === '') {
    $path = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    $base = base_path();
    if ($base !== '' && strpos($path, $base) === 0) {
        $path = substr($path, strlen($base));
    }
    $path = trim($path, '/');
    if ($path !== '' && $path !== 'index.php' && $path !== 'api/index.php') {
        $halaman = $path;
    } else {
        $halaman = 'dashboard';
    }
}

if (!array_key_exists($halaman, $daftar_halaman)) {
    http_response_code(404);
    $halaman = 'dashboard';
}

include __DIR__ . '/../pages/' . $halaman . '.php';
