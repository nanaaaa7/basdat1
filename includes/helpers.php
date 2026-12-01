<?php
// ==========================================
// KONFIGURASI, KONSTANTA, DAN FUNGSI BANTUAN
// ==========================================

$daftar_status          = array('Diterima', 'Proses Cuci', 'Menunggu Setrika', 'Diantar', 'Selesai');
$status_selesai_proses  = array('Diantar', 'Selesai'); // cucian sudah selesai diproses -> tanggal selesai terisi
$daftar_status_antar    = array('Menunggu Dijemput', 'Sudah Dijemput', 'Sedang Diantar', 'Terkirim');
$daftar_metode          = array('QRIS', 'Cash', 'Transfer Bank', 'E-Wallet');
$daftar_status_komplain = array('Diterima', 'Diproses', 'Selesai');
$daftar_bulan           = array('Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
$batas_stok_menipis     = 10; // stok di bawah angka ini diberi tanda "Menipis"

// Daftar menu & halaman yang valid (key => label sidebar)
$daftar_halaman = array(
    'dashboard'  => 'Dashboard',
    'pelanggan'  => 'Pelanggan',
    'pesanan'    => 'Pesanan',
    'detail'     => 'Rincian Layanan',
    'antar'      => 'Ambil & Antar',
    'bayar'      => 'Pembayaran',
    'komplain'   => 'Komplain',
    'bahan'      => 'Stok Bahan',
    'pemasok'    => 'Pemasok',
    'pembelian'  => 'Pengadaan',
    'dpembelian' => 'Rincian Pengadaan',
    'karyawan'   => 'Karyawan',
    'gaji'       => 'Penggajian',
);

// Aman dipakai di HTML dan di atribut (mencegah XSS)
function e($teks) { return htmlspecialchars((string) $teks, ENT_QUOTES); }

function rupiah($angka) { return 'Rp ' . number_format((float) $angka, 0, ',', '.'); }

// Base path aplikasi (mendukung Vercel root "/" maupun subfolder lokal seperti "/laundry")
function base_path() {
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/index.php';
    $dir = rtrim(dirname($script), '/');
    if ($dir === '/api') $dir = '';
    return $dir;
}

// URL halaman dengan query string (?page=...)
function url_halaman($halaman, $params = array()) {
    $query = http_build_query(array_merge(array('page' => $halaman), $params));
    return base_path() . '/?' . $query;
}

// Simpan pesan untuk ditampilkan SETELAH redirect
function flash($tipe, $teks) {
    setcookie('flash', json_encode(array($tipe, $teks)), time() + 30, '/');
}

// Pindah ke halaman bersih (tanpa data POST / ?edit=...) lalu hentikan skrip
function kembali($halaman, $params = array()) {
    header('Location: ' . url_halaman($halaman, $params));
    exit;
}

// Ubah error mentah PostgreSQL menjadi kalimat yang ramah
function pesan_error($err, $pesan_duplikat) {
    if (strpos($err, 'duplicate') !== false)   return $pesan_duplikat;
    if (strpos($err, 'foreign key') !== false) return 'Data ini masih dipakai di tabel lain.';
    return 'Terjadi kesalahan pada database.';
}

// No. telepon: angka saja (boleh diawali +), 8-15 karakter
function telp_valid($telp) { return preg_match('/^\+?[0-9]{8,15}$/', $telp) === 1; }

// ID berikutnya: ambil ID terbesar, naikkan angka di belakangnya.
// $tabel dan $kolom ditulis sendiri di kode (bukan input pengguna), jadi aman.
function id_berikutnya($conn, $tabel, $kolom, $awalan, $panjang) {
    $res   = pg_query_params($conn, "SELECT MAX($kolom) FROM $tabel WHERE $kolom LIKE $1", array($awalan . '%'));
    $maks  = pg_fetch_result($res, 0, 0);
    $angka = $maks ? (int) substr($maks, strlen($awalan)) + 1 : 1;
    return $awalan . str_pad($angka, $panjang, '0', STR_PAD_LEFT);
}

// Ambil satu layanan: jenis, nama, dan harga (gabungan item_kiloan & item_satuan)
function ambil_layanan($conn, $layanan_id) {
    $res = pg_query_params($conn,
        "SELECT l.layanan_id, l.jenis_layanan,
                COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
                COALESCE(k.harga_per_kg, s.harga_tetap) AS harga
         FROM layanan l
         LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
         LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
         WHERE l.layanan_id = $1", array($layanan_id));
    return pg_fetch_assoc($res);
}

// Hitung ulang total tagihan pesanan dari jumlah subtotal rinciannya
function hitung_total($conn, $pesanan_id) {
    return pg_query_params($conn,
        "UPDATE pesanan SET total_tagihan =
            (SELECT COALESCE(SUM(subtotal), 0) FROM detail_pesanan WHERE pesanan_id = $1)
         WHERE pesanan_id = $1", array($pesanan_id));
}

// Jalankan satu query pada detail_pesanan, lalu hitung ulang total, dalam SATU transaksi.
// Kalau salah satu gagal, semuanya dibatalkan. Mengembalikan teks error ('' = berhasil).
function ubah_detail($conn, $pesanan_id, $query, $params) {
    pg_query($conn, 'BEGIN');
    $ok = pg_query_params($conn, $query, $params);
    if ($ok) $ok = hitung_total($conn, $pesanan_id);
    $err = pg_last_error($conn); // ambil pesan error SEBELUM rollback
    pg_query($conn, $ok ? 'COMMIT' : 'ROLLBACK');
    return $ok ? '' : ($err ? $err : 'error');
}

// Isi <option> dari array sederhana
function opsi($daftar, $dipilih = '') {
    foreach ($daftar as $d) {
        echo '<option' . ($d === $dipilih ? ' selected' : '') . '>' . e($d) . '</option>';
    }
}

// Tampilan waktu (timestamp) di tabel: 2026-11-01 09:00
function waktu($t) { return $t ? e(substr($t, 0, 16)) : '-'; }

// Nilai waktu untuk <input type="datetime-local">: 2026-11-01T09:00
function nilai_waktu($t) { return $t ? str_replace(' ', 'T', substr($t, 0, 16)) : ''; }

// Ambil satu baris dari satu tabel (untuk mengisi form edit).
// $tabel dan $kolom ditulis sendiri di kode (bukan input pengguna), jadi aman.
function ambil_satu($conn, $tabel, $kolom, $id) {
    $res = pg_query_params($conn, "SELECT * FROM $tabel WHERE $kolom = $1", array($id));
    $row = pg_fetch_assoc($res);
    return $row ? $row : null;
}

// Hapus satu baris lalu kirim pesan hasilnya
function hapus_baris($conn, $tabel, $kolom, $id, $nama) {
    $ok = pg_query_params($conn, "DELETE FROM $tabel WHERE $kolom = $1", array($id));
    if ($ok) flash('sukses', "$nama berhasil dihapus.");
    else     flash('gagal', "$nama tidak bisa dihapus. " . pesan_error(pg_last_error($conn), ''));
}

// Jalankan beberapa query dalam SATU transaksi. $daftar = array(array($query, $params), ...)
// Kalau salah satu gagal, semuanya dibatalkan. Mengembalikan teks error ('' = berhasil).
function transaksi($conn, $daftar) {
    pg_query($conn, 'BEGIN');
    $ok = true;
    foreach ($daftar as $q) {
        $ok = pg_query_params($conn, $q[0], $q[1]);
        if (!$ok) break;
    }
    $err = pg_last_error($conn); // ambil pesan error SEBELUM rollback
    pg_query($conn, $ok ? 'COMMIT' : 'ROLLBACK');
    return $ok ? '' : ($err ? $err : 'error');
}

// Query untuk menghitung ulang total_harga pengadaan dari jumlah subtotal rinciannya
function q_total_pembelian($pembelian_id) {
    return array(
        "UPDATE pembelian_bahan SET total_harga =
            (SELECT COALESCE(SUM(subtotal), 0) FROM detail_pembelian WHERE pembelian_id = $1)
         WHERE pembelian_id = $1",
        array($pembelian_id)
    );
}

// Kelas badge semantik untuk berbagai status di seluruh aplikasi
function kelas_badge_status($status) {
    switch ($status) {
        case 'Selesai':
        case 'Lunas':
        case 'Aman':
        case 'Terkirim':
            return 'badge-sukses';
        case 'Proses Cuci':
        case 'Sudah Dijemput':
        case 'Satuan':
            return 'badge-info';
        case 'Menunggu Setrika':
        case 'Kurang Bayar':
        case 'Diproses':
        case 'Menunggu Dijemput':
            return 'badge-peringatan';
        case 'Diantar':
        case 'Sedang Diantar':
        case 'Kiloan':
            return 'badge-ungu';
        case 'Belum Bayar':
        case 'Menipis':
            return 'badge-bahaya';
        default:
            return 'badge-netral';
    }
}

// Cek apakah form tambah perlu langsung dibuka (mis. dari link ?tambah=1 atau pre-fill parameter)
function panel_tambah_terbuka($params = array()) {
    if (isset($_GET['tambah']) && $_GET['tambah'] !== '0') return true;
    foreach ($params as $p) {
        if (isset($_GET[$p]) && trim((string) $_GET[$p]) !== '') return true;
    }
    return false;
}
