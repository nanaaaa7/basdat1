<?php
// Connection string diambil dari environment variable DATABASE_URL (diatur di dashboard Vercel)
$conn = pg_connect(getenv('DATABASE_URL'));

if (!$conn) {
    die("Koneksi database gagal.");
}
