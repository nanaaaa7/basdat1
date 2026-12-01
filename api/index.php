<?php
// Selama pengembangan tampilkan semua error. Ubah display_errors ke 0 saat demo.
error_reporting(E_ALL);
ini_set('display_errors', 0);   // jangan tampilkan error ke pengunjung
ini_set('log_errors', 1);       // tetap dicatat di log Vercel untuk debugging

include __DIR__ . '/db.php';  // koneksi ke PostgreSQL ($conn)

// Pesan sementara (flash) disimpan di cookie karena Vercel tidak menyimpan session antar request.
// Dibaca dan dihapus di sini, SEBELUM ada output HTML apa pun.
$flash = null;
if (isset($_COOKIE['flash'])) {
    $flash = json_decode($_COOKIE['flash'], true);
    setcookie('flash', '', time() - 3600, '/');
}

$daftar_status = array('Diterima', 'Proses Cuci', 'Menunggu Setrika', 'Diantar', 'Selesai');
$status_selesai_proses = array('Diantar', 'Selesai'); // cucian sudah selesai diproses -> tanggal selesai terisi

// ==========================================
// 0. FUNGSI BANTUAN
// ==========================================
// Aman dipakai di HTML dan di atribut (mencegah XSS)
function e($teks) { return htmlspecialchars((string) $teks, ENT_QUOTES); }

function rupiah($angka) { return 'Rp ' . number_format($angka, 0, ',', '.'); }

// Simpan pesan untuk ditampilkan SETELAH redirect
function flash($tipe, $teks) {
    setcookie('flash', json_encode(array($tipe, $teks)), time() + 30, '/');
}

// Pindah ke halaman bersih (tanpa data POST / ?edit=...) lalu hentikan skrip
function kembali($bagian) { header("Location: /#$bagian"); exit; }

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
    $err = pg_last_error($conn);                 // ambil pesan error SEBELUM rollback
    pg_query($conn, $ok ? 'COMMIT' : 'ROLLBACK');
    return $ok ? '' : ($err ? $err : 'error');
}

// ---- Fungsi bantuan untuk bagian tambahan (karyawan, ambil-antar, pembayaran, komplain, stok, gaji) ----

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
    $err = pg_last_error($conn);                 // ambil pesan error SEBELUM rollback
    pg_query($conn, $ok ? 'COMMIT' : 'ROLLBACK');
    return $ok ? '' : ($err ? $err : 'error');
}

// Query untuk menghitung ulang total_harga pengadaan dari jumlah subtotal rinciannya
function q_total_pembelian($pembelian_id) {
    return array("UPDATE pembelian_bahan SET total_harga =
                    (SELECT COALESCE(SUM(subtotal), 0) FROM detail_pembelian WHERE pembelian_id = $1)
                  WHERE pembelian_id = $1", array($pembelian_id));
}

// Daftar pilihan yang dipakai di beberapa tempat
$daftar_status_antar    = array('Menunggu Dijemput', 'Sudah Dijemput', 'Sedang Diantar', 'Terkirim');
$daftar_metode          = array('QRIS', 'Cash', 'Transfer Bank', 'E-Wallet');
$daftar_status_komplain = array('Diterima', 'Diproses', 'Selesai');
$daftar_bulan           = array('Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
$batas_stok_menipis     = 10;   // stok di bawah angka ini diberi tanda "Menipis"

// ==========================================
// 1. LOGIKA CRUD TABEL PELANGGAN
// ==========================================
// Create Pelanggan
if (isset($_POST['submit_pelanggan'])) {
    $id     = trim($_POST['pelanggan_id']);
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $alamat = trim($_POST['alamat']);

    if (!($id && $nama && $telp && $alamat)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO pelanggan (pelanggan_id, nama_pelanggan, no_telp_plg, alamat) VALUES ($1, $2, $3, $4)",
            array($id, $nama, $telp, $alamat));

        if ($result) flash('sukses', 'Pelanggan berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Pelanggan '$id' sudah terdaftar. Gunakan ID lain."));
    }
    kembali('pelanggan');
}

// Update Pelanggan
if (isset($_POST['update_pelanggan'])) {
    $id     = $_POST['pelanggan_id'];
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $alamat = trim($_POST['alamat']);

    if (!($id && $nama && $telp && $alamat)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pelanggan SET nama_pelanggan = $1, no_telp_plg = $2, alamat = $3 WHERE pelanggan_id = $4",
            array($nama, $telp, $alamat, $id));

        if ($result) flash('sukses', 'Data pelanggan berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data pelanggan.');
    }
    kembali('pelanggan');
}

// Delete Pelanggan (gagal kalau pelanggan masih punya pesanan)
if (isset($_POST['delete_pelanggan'])) {
    $result = pg_query_params($conn, "DELETE FROM pelanggan WHERE pelanggan_id = $1", array($_POST['delete_pelanggan']));

    if ($result) flash('sukses', 'Pelanggan berhasil dihapus.');
    else         flash('gagal', 'Pelanggan tidak bisa dihapus karena masih punya riwayat pesanan. Hapus dulu pesanannya.');
    kembali('pelanggan');
}

// Ambil data edit Pelanggan
$edit_pelanggan = null;
if (isset($_GET['edit_pelanggan'])) {
    $res = pg_query_params($conn, "SELECT * FROM pelanggan WHERE pelanggan_id = $1", array($_GET['edit_pelanggan']));
    $edit_pelanggan = pg_fetch_assoc($res);
}

// ==========================================
// 2. LOGIKA CRUD TABEL PESANAN
// ==========================================
// Create Pesanan
if (isset($_POST['submit_pesanan'])) {
    $id        = trim($_POST['pesanan_id']);
    $nota      = trim($_POST['nota']);
    $pelanggan = $_POST['pelanggan_id'];
    $tgl       = $_POST['tgl'];
    $status    = $_POST['status'];

    if (!($id && $nota && $pelanggan && $tgl && in_array($status, $daftar_status))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $tgl_selesai = in_array($status, $status_selesai_proses) ? $tgl : null;
        $result = pg_query_params($conn,
            "INSERT INTO pesanan (pesanan_id, nomor_nota, pelanggan_id, tanggal_terima, tanggal_selesai, status_pesanan, total_tagihan)
             VALUES ($1, $2, $3, $4, $5, $6, 0)",
            array($id, $nota, $pelanggan, $tgl, $tgl_selesai, $status));

        if ($result) flash('sukses', 'Pesanan baru berhasil dibuat!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Pesanan '$id' atau Nomor Nota '$nota' sudah dipakai. Gunakan nomor lain."));
    }
    kembali('pesanan');
}

// Update data Pesanan (nomor nota, pelanggan, tanggal terima)
if (isset($_POST['update_pesanan'])) {
    $id        = $_POST['pesanan_id'];
    $nota      = trim($_POST['nota']);
    $pelanggan = $_POST['pelanggan_id'];
    $tgl       = $_POST['tgl'];

    if (!($id && $nota && $pelanggan && $tgl)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pesanan SET nomor_nota = $1, pelanggan_id = $2, tanggal_terima = $3 WHERE pesanan_id = $4",
            array($nota, $pelanggan, $tgl, $id));

        if ($result) flash('sukses', 'Data pesanan berhasil diperbarui!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "Nomor Nota '$nota' sudah dipakai pesanan lain."));
    }
    kembali('pesanan');
}

// Update Status Pesanan (langsung dari dropdown di tabel)
if (isset($_POST['update_status'])) {
    $id     = $_POST['pesanan_id'];
    $status = $_POST['status'];

    if (!($id && in_array($status, $daftar_status))) {
        flash('gagal', 'Status tidak valid.');
    } else {
        // Tanggal selesai terisi sejak status Diantar / Selesai dan tidak ditimpa kalau sudah ada
        if (in_array($status, $status_selesai_proses)) {
            $query = "UPDATE pesanan SET status_pesanan = $1, tanggal_selesai = COALESCE(tanggal_selesai, CURRENT_DATE) WHERE pesanan_id = $2";
        } else {
            $query = "UPDATE pesanan SET status_pesanan = $1, tanggal_selesai = NULL WHERE pesanan_id = $2";
        }
        $result = pg_query_params($conn, $query, array($status, $id));

        if ($result) flash('sukses', 'Status pesanan diubah menjadi ' . $status . '.');
        else         flash('gagal', 'Gagal memperbarui status pesanan.');
    }
    kembali('pesanan');
}

// Delete Pesanan (rincian, pembayaran, komplain, ambil_antar ikut terhapus via ON DELETE CASCADE)
if (isset($_POST['delete_pesanan'])) {
    $result = pg_query_params($conn, "DELETE FROM pesanan WHERE pesanan_id = $1", array($_POST['delete_pesanan']));

    if ($result) flash('sukses', 'Pesanan berhasil dihapus.');
    else         flash('gagal', 'Gagal menghapus pesanan.');
    kembali('pesanan');
}

// Ambil data edit Pesanan
$edit_pesanan = null;
if (isset($_GET['edit_pesanan'])) {
    $res = pg_query_params($conn, "SELECT * FROM pesanan WHERE pesanan_id = $1", array($_GET['edit_pesanan']));
    $edit_pesanan = pg_fetch_assoc($res);
}

// ==========================================
// 3. LOGIKA CRUD TABEL DETAIL_PESANAN
// (kunci tabel ini = pesanan_id + layanan_id)
// ==========================================
// Create Detail
if (isset($_POST['submit_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];
    $berat      = isset($_POST['berat'])  ? (float) $_POST['berat']  : 0;  // input yang terkunci tidak terkirim
    $jumlah     = isset($_POST['jumlah']) ? (int) $_POST['jumlah']   : 0;
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$pesanan_id || !$layanan) {
        flash('gagal', 'Pilih nomor nota dan layanan terlebih dahulu.');
    } else {
        $jenis = $layanan['jenis_layanan'];
        // Kiloan: harga SELALU harga paket (tidak bisa diubah). Satuan: boleh diubah, kosong = harga paket
        if ($jenis == 'Kiloan' || !isset($_POST['harga']) || $_POST['harga'] === '') $harga = (int) $layanan['harga'];
        else                                                                       $harga = (int) $_POST['harga'];

        if ($jenis == 'Kiloan' && $berat <= 0) {
            flash('gagal', 'Layanan kiloan: isi berat (kg) lebih dari 0.');
        } elseif ($jenis == 'Satuan' && $jumlah <= 0) {
            flash('gagal', 'Layanan satuan: isi jumlah item lebih dari 0.');
        } elseif ($harga < 0) {
            flash('gagal', 'Harga satuan tidak boleh negatif.');
        } else {
            if ($jenis == 'Kiloan') { $jumlah = 0; $subtotal = round($berat * $harga); }
            else                    { $berat  = 0; $subtotal = $jumlah * $harga; }

            $err = ubah_detail($conn, $pesanan_id,
                "INSERT INTO detail_pesanan (pesanan_id, layanan_id, berat_kg, jumlah_item, harga_satuan, subtotal)
                 VALUES ($1, $2, $3, $4, $5, $6)",
                array($pesanan_id, $layanan_id, $berat, $jumlah, $harga, $subtotal));

            if ($err === '') flash('sukses', 'Rincian layanan berhasil ditambahkan!');
            else             flash('gagal', pesan_error($err, 'Layanan ini sudah ada di nota tersebut. Gunakan tombol Edit pada tabel rincian.'));
        }
    }
    kembali('detail');
}

// Update Detail
if (isset($_POST['update_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];
    $berat      = (float) $_POST['berat'];
    $jumlah     = (int) $_POST['jumlah'];
    $harga      = isset($_POST['harga']) ? (int) $_POST['harga'] : 0;
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$layanan) {
        flash('gagal', 'Layanan tidak ditemukan.');
    } else {
        $jenis = $layanan['jenis_layanan'];

        // Kiloan: harga tidak boleh diubah, pakai harga yang sudah tersimpan di rincian ini
        if ($jenis == 'Kiloan') {
            $res_lama = pg_query_params($conn, "SELECT harga_satuan FROM detail_pesanan WHERE pesanan_id = $1 AND layanan_id = $2", array($pesanan_id, $layanan_id));
            $lama = pg_fetch_assoc($res_lama);
            if ($lama) $harga = (int) $lama['harga_satuan'];
        }

        if ($jenis == 'Kiloan' && $berat <= 0) {
            flash('gagal', 'Berat harus lebih dari 0.');
        } elseif ($jenis == 'Satuan' && $jumlah <= 0) {
            flash('gagal', 'Jumlah item harus lebih dari 0.');
        } elseif ($harga < 0) {
            flash('gagal', 'Harga satuan tidak boleh negatif.');
        } else {
            if ($jenis == 'Kiloan') { $jumlah = 0; $subtotal = round($berat * $harga); }
            else                    { $berat  = 0; $subtotal = $jumlah * $harga; }

            $err = ubah_detail($conn, $pesanan_id,
                "UPDATE detail_pesanan SET berat_kg = $1, jumlah_item = $2, harga_satuan = $3, subtotal = $4
                 WHERE pesanan_id = $5 AND layanan_id = $6",
                array($berat, $jumlah, $harga, $subtotal, $pesanan_id, $layanan_id));

            if ($err === '') flash('sukses', 'Rincian layanan berhasil diperbarui!');
            else             flash('gagal', 'Gagal memperbarui rincian layanan.');
        }
    }
    kembali('detail');
}

// Delete Detail
if (isset($_POST['delete_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];

    $err = ubah_detail($conn, $pesanan_id,
        "DELETE FROM detail_pesanan WHERE pesanan_id = $1 AND layanan_id = $2",
        array($pesanan_id, $layanan_id));

    if ($err === '') flash('sukses', 'Rincian layanan berhasil dihapus.');
    else             flash('gagal', 'Gagal menghapus rincian layanan.');
    kembali('detail');
}

// Ambil data edit Detail
$edit_detail = null;
if (isset($_GET['edit_detail']) && isset($_GET['layanan'])) {
    $res = pg_query_params($conn,
        "SELECT d.*, l.jenis_layanan, COALESCE(k.nama_paket, s.nama_item) AS nama_layanan
         FROM detail_pesanan d
         JOIN layanan l ON l.layanan_id = d.layanan_id
         LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
         LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
         WHERE d.pesanan_id = $1 AND d.layanan_id = $2",
        array($_GET['edit_detail'], $_GET['layanan']));
    $edit_detail = pg_fetch_assoc($res);
}

// ==========================================
// LOGIKA CRUD TABEL KARYAWAN
// ==========================================
if (isset($_POST['submit_karyawan'])) {
    $id     = trim($_POST['karyawan_id']);
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $peran  = trim($_POST['peran']);
    $cabang = trim($_POST['cabang']);
    $gaji   = trim($_POST['gaji']);

    if (!($id && $nama && $telp && $peran && $cabang && $gaji !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } elseif ((int) $gaji < 0) {
        flash('gagal', 'Gaji pokok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO karyawan (karyawan_id, nama_karyawan, no_telp_kary, peran, cabang, gaji_pokok) VALUES ($1, $2, $3, $4, $5, $6)",
            array($id, $nama, $telp, $peran, $cabang, (int) $gaji));

        if ($result) flash('sukses', 'Karyawan berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Karyawan '$id' sudah terdaftar. Gunakan ID lain."));
    }
    kembali('karyawan');
}

if (isset($_POST['update_karyawan'])) {
    $id     = $_POST['karyawan_id'];
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $peran  = trim($_POST['peran']);
    $cabang = trim($_POST['cabang']);
    $gaji   = trim($_POST['gaji']);

    if (!($id && $nama && $telp && $peran && $cabang && $gaji !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } elseif ((int) $gaji < 0) {
        flash('gagal', 'Gaji pokok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE karyawan SET nama_karyawan = $1, no_telp_kary = $2, peran = $3, cabang = $4, gaji_pokok = $5 WHERE karyawan_id = $6",
            array($nama, $telp, $peran, $cabang, (int) $gaji, $id));

        if ($result) flash('sukses', 'Data karyawan berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data karyawan.');
    }
    kembali('karyawan');
}

if (isset($_POST['delete_karyawan'])) {
    hapus_baris($conn, 'karyawan', 'karyawan_id', $_POST['delete_karyawan'], 'Karyawan');
    kembali('karyawan');
}

$edit_karyawan = isset($_GET['edit_karyawan']) ? ambil_satu($conn, 'karyawan', 'karyawan_id', $_GET['edit_karyawan']) : null;

// ==========================================
// LOGIKA CRUD TABEL AMBIL_ANTAR (jadwal jemput/antar + penugasan kurir)
// ==========================================
if (isset($_POST['submit_antar'])) {
    $id      = trim($_POST['ambil_antar_id']);
    $pesanan = $_POST['pesanan_id'];
    $kurir   = $_POST['karyawan_id'];
    $jemput  = $_POST['jemput'];
    $antar   = $_POST['antar'];
    $status  = $_POST['status'];

    if (!($id && $pesanan && $kurir && $jemput && in_array($status, $daftar_status_antar))) {
        flash('gagal', 'Input tidak valid. Pastikan nota, kurir, dan waktu jemput terisi.');
    } elseif ($antar && $antar < $jemput) {
        flash('gagal', 'Waktu pengantaran tidak boleh lebih awal dari waktu penjemputan.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO ambil_antar (ambil_antar_id, waktu_penjemputan, waktu_pengantaran, status_pengiriman, pesanan_id, karyawan_id)
             VALUES ($1, $2, $3, $4, $5, $6)",
            array($id, $jemput, ($antar ? $antar : null), $status, $pesanan, $kurir));

        if ($result) flash('sukses', 'Jadwal ambil-antar berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID '$id' sudah dipakai, atau pesanan ini sudah punya jadwal ambil-antar."));
    }
    kembali('antar');
}

if (isset($_POST['update_antar'])) {
    $id     = $_POST['ambil_antar_id'];
    $kurir  = $_POST['karyawan_id'];
    $jemput = $_POST['jemput'];
    $antar  = $_POST['antar'];
    $status = $_POST['status'];

    if (!($id && $kurir && $jemput && in_array($status, $daftar_status_antar))) {
        flash('gagal', 'Input tidak valid. Pastikan kurir dan waktu jemput terisi.');
    } elseif ($antar && $antar < $jemput) {
        flash('gagal', 'Waktu pengantaran tidak boleh lebih awal dari waktu penjemputan.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE ambil_antar SET waktu_penjemputan = $1, waktu_pengantaran = $2, status_pengiriman = $3, karyawan_id = $4
             WHERE ambil_antar_id = $5",
            array($jemput, ($antar ? $antar : null), $status, $kurir, $id));

        if ($result) flash('sukses', 'Jadwal ambil-antar berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui jadwal ambil-antar.');
    }
    kembali('antar');
}

if (isset($_POST['delete_antar'])) {
    hapus_baris($conn, 'ambil_antar', 'ambil_antar_id', $_POST['delete_antar'], 'Jadwal ambil-antar');
    kembali('antar');
}

$edit_antar = isset($_GET['edit_antar']) ? ambil_satu($conn, 'ambil_antar', 'ambil_antar_id', $_GET['edit_antar']) : null;

// ==========================================
// LOGIKA CRUD TABEL PEMBAYARAN
// (satu pesanan = satu pembayaran; status Lunas/Kurang/Belum Bayar dihitung saat ditampilkan)
// ==========================================
if (isset($_POST['submit_bayar'])) {
    $id      = trim($_POST['pembayaran_id']);
    $pesanan = $_POST['pesanan_id'];
    $tgl     = $_POST['tgl'];
    $jumlah  = trim($_POST['jumlah']);
    $metode  = $_POST['metode'];

    if (!($id && $pesanan && $tgl && $jumlah !== '' && in_array($metode, $daftar_metode))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $jumlah < 0) {
        flash('gagal', 'Jumlah bayar tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO pembayaran (pembayaran_id, pesanan_id, tanggal_bayar, jumlah_bayar, metode_bayar) VALUES ($1, $2, $3, $4, $5)",
            array($id, $pesanan, $tgl, (int) $jumlah, $metode));

        if ($result) flash('sukses', 'Pembayaran berhasil dicatat!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID '$id' sudah dipakai, atau pesanan ini sudah punya pembayaran. Gunakan tombol Edit."));
    }
    kembali('bayar');
}

if (isset($_POST['update_bayar'])) {
    $id     = $_POST['pembayaran_id'];
    $tgl    = $_POST['tgl'];
    $jumlah = trim($_POST['jumlah']);
    $metode = $_POST['metode'];

    if (!($id && $tgl && $jumlah !== '' && in_array($metode, $daftar_metode))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $jumlah < 0) {
        flash('gagal', 'Jumlah bayar tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pembayaran SET tanggal_bayar = $1, jumlah_bayar = $2, metode_bayar = $3 WHERE pembayaran_id = $4",
            array($tgl, (int) $jumlah, $metode, $id));

        if ($result) flash('sukses', 'Pembayaran berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui pembayaran.');
    }
    kembali('bayar');
}

if (isset($_POST['delete_bayar'])) {
    hapus_baris($conn, 'pembayaran', 'pembayaran_id', $_POST['delete_bayar'], 'Pembayaran');
    kembali('bayar');
}

$edit_bayar = isset($_GET['edit_bayar']) ? ambil_satu($conn, 'pembayaran', 'pembayaran_id', $_GET['edit_bayar']) : null;

// ==========================================
// LOGIKA CRUD TABEL KOMPLAIN
// ==========================================
if (isset($_POST['submit_komplain'])) {
    $id        = trim($_POST['komplain_id']);
    $pesanan   = $_POST['pesanan_id'];
    $tgl       = $_POST['tgl'];
    $deskripsi = trim($_POST['deskripsi']);
    $kompensasi = trim($_POST['kompensasi']);
    $status    = $_POST['status'];

    if (!($id && $pesanan && $tgl && $deskripsi && in_array($status, $daftar_status_komplain))) {
        flash('gagal', 'Input tidak valid. Pastikan nota, tanggal, dan deskripsi terisi.');
    } elseif ((int) $kompensasi < 0) {
        flash('gagal', 'Nilai kompensasi tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO komplain (komplain_id, pesanan_id, tanggal_komplain, deskripsi, nilai_kompensasi, status_komplain)
             VALUES ($1, $2, $3, $4, $5, $6)",
            array($id, $pesanan, $tgl, $deskripsi, (int) $kompensasi, $status));

        if ($result) flash('sukses', 'Komplain berhasil dicatat!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Komplain '$id' sudah dipakai. Gunakan ID lain."));
    }
    kembali('komplain');
}

if (isset($_POST['update_komplain'])) {
    $id        = $_POST['komplain_id'];
    $tgl       = $_POST['tgl'];
    $deskripsi = trim($_POST['deskripsi']);
    $kompensasi = trim($_POST['kompensasi']);
    $status    = $_POST['status'];

    if (!($id && $tgl && $deskripsi && in_array($status, $daftar_status_komplain))) {
        flash('gagal', 'Input tidak valid. Pastikan tanggal dan deskripsi terisi.');
    } elseif ((int) $kompensasi < 0) {
        flash('gagal', 'Nilai kompensasi tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE komplain SET tanggal_komplain = $1, deskripsi = $2, nilai_kompensasi = $3, status_komplain = $4 WHERE komplain_id = $5",
            array($tgl, $deskripsi, (int) $kompensasi, $status, $id));

        if ($result) flash('sukses', 'Komplain berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui komplain.');
    }
    kembali('komplain');
}

if (isset($_POST['delete_komplain'])) {
    hapus_baris($conn, 'komplain', 'komplain_id', $_POST['delete_komplain'], 'Komplain');
    kembali('komplain');
}

$edit_komplain = isset($_GET['edit_komplain']) ? ambil_satu($conn, 'komplain', 'komplain_id', $_GET['edit_komplain']) : null;

// ==========================================
// LOGIKA CRUD TABEL BAHAN (stok bahan baku)
// ==========================================
if (isset($_POST['submit_bahan'])) {
    $id     = trim($_POST['bahan_id']);
    $nama   = trim($_POST['nama']);
    $satuan = trim($_POST['satuan']);
    $stok   = trim($_POST['stok']);

    if (!($id && $nama && $satuan && $stok !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $stok < 0) {
        flash('gagal', 'Stok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO bahan (bahan_id, nama_bahan, satuan, stok) VALUES ($1, $2, $3, $4)",
            array($id, $nama, $satuan, (int) $stok));

        if ($result) flash('sukses', 'Bahan berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Bahan '$id' sudah terdaftar. Gunakan ID lain."));
    }
    kembali('bahan');
}

if (isset($_POST['update_bahan'])) {
    $id     = $_POST['bahan_id'];
    $nama   = trim($_POST['nama']);
    $satuan = trim($_POST['satuan']);
    $stok   = trim($_POST['stok']);

    if (!($id && $nama && $satuan && $stok !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $stok < 0) {
        flash('gagal', 'Stok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE bahan SET nama_bahan = $1, satuan = $2, stok = $3 WHERE bahan_id = $4",
            array($nama, $satuan, (int) $stok, $id));

        if ($result) flash('sukses', 'Data bahan berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data bahan.');
    }
    kembali('bahan');
}

if (isset($_POST['delete_bahan'])) {
    hapus_baris($conn, 'bahan', 'bahan_id', $_POST['delete_bahan'], 'Bahan');
    kembali('bahan');
}

$edit_bahan = isset($_GET['edit_bahan']) ? ambil_satu($conn, 'bahan', 'bahan_id', $_GET['edit_bahan']) : null;

// ==========================================
// LOGIKA CRUD TABEL PEMASOK
// ==========================================
if (isset($_POST['submit_pemasok'])) {
    $id     = trim($_POST['pemasok_id']);
    $nama   = trim($_POST['nama']);
    $jenis  = trim($_POST['jenis']);
    $telp   = trim($_POST['telp']);
    $alamat = trim($_POST['alamat']);

    if (!($id && $nama && $jenis && $telp && $alamat)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO pemasok (pemasok_id, nama_pemasok, jenis_pasokan, no_telp_pemasok, alamat_pemasok) VALUES ($1, $2, $3, $4, $5)",
            array($id, $nama, $jenis, $telp, $alamat));

        if ($result) flash('sukses', 'Pemasok berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Pemasok '$id' sudah terdaftar. Gunakan ID lain."));
    }
    kembali('pemasok');
}

if (isset($_POST['update_pemasok'])) {
    $id     = $_POST['pemasok_id'];
    $nama   = trim($_POST['nama']);
    $jenis  = trim($_POST['jenis']);
    $telp   = trim($_POST['telp']);
    $alamat = trim($_POST['alamat']);

    if (!($id && $nama && $jenis && $telp && $alamat)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pemasok SET nama_pemasok = $1, jenis_pasokan = $2, no_telp_pemasok = $3, alamat_pemasok = $4 WHERE pemasok_id = $5",
            array($nama, $jenis, $telp, $alamat, $id));

        if ($result) flash('sukses', 'Data pemasok berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data pemasok.');
    }
    kembali('pemasok');
}

if (isset($_POST['delete_pemasok'])) {
    hapus_baris($conn, 'pemasok', 'pemasok_id', $_POST['delete_pemasok'], 'Pemasok');
    kembali('pemasok');
}

$edit_pemasok = isset($_GET['edit_pemasok']) ? ambil_satu($conn, 'pemasok', 'pemasok_id', $_GET['edit_pemasok']) : null;

// ==========================================
// LOGIKA CRUD TABEL PEMBELIAN_BAHAN (pengadaan bahan dari pemasok)
// ==========================================
if (isset($_POST['submit_pembelian'])) {
    $id     = trim($_POST['pembelian_id']);
    $tgl    = $_POST['tgl'];
    $pemasok = $_POST['pemasok_id'];

    if (!($id && $tgl && $pemasok)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO pembelian_bahan (pembelian_id, tanggal_pembelian, total_harga, pemasok_id) VALUES ($1, $2, 0, $3)",
            array($id, $tgl, $pemasok));

        if ($result) flash('sukses', 'Pengadaan baru berhasil dibuat! Tambahkan bahan lewat Rincian Pengadaan.');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Pengadaan '$id' sudah dipakai. Gunakan ID lain."));
    }
    kembali('pembelian');
}

if (isset($_POST['update_pembelian'])) {
    $id      = $_POST['pembelian_id'];
    $tgl     = $_POST['tgl'];
    $pemasok = $_POST['pemasok_id'];

    if (!($id && $tgl && $pemasok)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pembelian_bahan SET tanggal_pembelian = $1, pemasok_id = $2 WHERE pembelian_id = $3",
            array($tgl, $pemasok, $id));

        if ($result) flash('sukses', 'Data pengadaan berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data pengadaan.');
    }
    kembali('pembelian');
}

// Hapus pengadaan: stok bahan dikurangi dulu sebesar rinciannya, lalu pengadaan dihapus (rincian ikut terhapus via CASCADE)
if (isset($_POST['delete_pembelian'])) {
    $id  = $_POST['delete_pembelian'];
    $err = transaksi($conn, array(
        array("UPDATE bahan b SET stok = b.stok - d.jumlah
               FROM detail_pembelian d WHERE d.bahan_id = b.bahan_id AND d.pembelian_id = $1", array($id)),
        array("DELETE FROM pembelian_bahan WHERE pembelian_id = $1", array($id))
    ));

    if ($err === '') flash('sukses', 'Pengadaan berhasil dihapus dan stok bahan disesuaikan.');
    elseif (strpos($err, 'bahan_stok_check') !== false) flash('gagal', 'Pengadaan tidak bisa dihapus karena stok bahan sudah terpakai (stok akan menjadi negatif).');
    else flash('gagal', 'Gagal menghapus pengadaan.');
    kembali('pembelian');
}

$edit_pembelian = isset($_GET['edit_pembelian']) ? ambil_satu($conn, 'pembelian_bahan', 'pembelian_id', $_GET['edit_pembelian']) : null;

// ==========================================
// LOGIKA CRUD TABEL DETAIL_PEMBELIAN (kunci = pembelian_id + bahan_id)
// Setiap perubahan rincian ikut mengubah stok bahan dan total pengadaan, dalam SATU transaksi
// ==========================================
if (isset($_POST['submit_dbeli'])) {
    $pembelian = $_POST['pembelian_id'];
    $bahan     = $_POST['bahan_id'];
    $jumlah    = (int) $_POST['jumlah'];
    $harga     = trim($_POST['harga']);

    if (!($pembelian && $bahan && $harga !== '')) {
        flash('gagal', 'Pilih pengadaan dan bahan, lalu isi harga satuan.');
    } elseif ($jumlah <= 0) {
        flash('gagal', 'Jumlah harus lebih dari 0.');
    } elseif ((int) $harga < 0) {
        flash('gagal', 'Harga satuan tidak boleh negatif.');
    } else {
        $harga = (int) $harga;
        $err = transaksi($conn, array(
            array("INSERT INTO detail_pembelian (pembelian_id, bahan_id, jumlah, harga_satuan, subtotal) VALUES ($1, $2, $3, $4, $5)",
                  array($pembelian, $bahan, $jumlah, $harga, $jumlah * $harga)),
            array("UPDATE bahan SET stok = stok + $1 WHERE bahan_id = $2", array($jumlah, $bahan)),
            q_total_pembelian($pembelian)
        ));

        if ($err === '') flash('sukses', 'Rincian pengadaan ditambahkan dan stok bahan bertambah!');
        else             flash('gagal', pesan_error($err, 'Bahan ini sudah ada di pengadaan tersebut. Gunakan tombol Edit pada tabel rincian.'));
    }
    kembali('dpembelian');
}

if (isset($_POST['update_dbeli'])) {
    $pembelian = $_POST['pembelian_id'];
    $bahan     = $_POST['bahan_id'];
    $jumlah    = (int) $_POST['jumlah'];
    $harga     = trim($_POST['harga']);

    if ($jumlah <= 0) {
        flash('gagal', 'Jumlah harus lebih dari 0.');
    } elseif ($harga === '' || (int) $harga < 0) {
        flash('gagal', 'Harga satuan harus diisi dan tidak boleh negatif.');
    } else {
        $harga = (int) $harga;
        $err = transaksi($conn, array(
            // stok disesuaikan dengan selisih jumlah baru dan jumlah lama (dibaca SEBELUM rincian diubah)
            array("UPDATE bahan SET stok = stok + $1 - (SELECT jumlah FROM detail_pembelian WHERE pembelian_id = $2 AND bahan_id = $3)
                   WHERE bahan_id = $3", array($jumlah, $pembelian, $bahan)),
            array("UPDATE detail_pembelian SET jumlah = $1, harga_satuan = $2, subtotal = $3 WHERE pembelian_id = $4 AND bahan_id = $5",
                  array($jumlah, $harga, $jumlah * $harga, $pembelian, $bahan)),
            q_total_pembelian($pembelian)
        ));

        if ($err === '') flash('sukses', 'Rincian pengadaan diperbarui dan stok disesuaikan!');
        elseif (strpos($err, 'bahan_stok_check') !== false) flash('gagal', 'Jumlah tidak bisa dikurangi sebanyak itu karena stok bahan akan menjadi negatif.');
        else flash('gagal', 'Gagal memperbarui rincian pengadaan.');
    }
    kembali('dpembelian');
}

if (isset($_POST['delete_dbeli'])) {
    $pembelian = $_POST['pembelian_id'];
    $bahan     = $_POST['bahan_id'];
    $err = transaksi($conn, array(
        array("UPDATE bahan SET stok = stok - (SELECT jumlah FROM detail_pembelian WHERE pembelian_id = $1 AND bahan_id = $2)
               WHERE bahan_id = $2", array($pembelian, $bahan)),
        array("DELETE FROM detail_pembelian WHERE pembelian_id = $1 AND bahan_id = $2", array($pembelian, $bahan)),
        q_total_pembelian($pembelian)
    ));

    if ($err === '') flash('sukses', 'Rincian pengadaan dihapus dan stok bahan disesuaikan.');
    elseif (strpos($err, 'bahan_stok_check') !== false) flash('gagal', 'Rincian tidak bisa dihapus karena stok bahan sudah terpakai (stok akan menjadi negatif).');
    else flash('gagal', 'Gagal menghapus rincian pengadaan.');
    kembali('dpembelian');
}

$edit_dbeli = null;
if (isset($_GET['edit_dbeli']) && isset($_GET['bahan'])) {
    $res = pg_query_params($conn,
        "SELECT d.*, b.nama_bahan FROM detail_pembelian d JOIN bahan b ON b.bahan_id = d.bahan_id
         WHERE d.pembelian_id = $1 AND d.bahan_id = $2",
        array($_GET['edit_dbeli'], $_GET['bahan']));
    $row = pg_fetch_assoc($res);
    $edit_dbeli = $row ? $row : null;
}

// ==========================================
// LOGIKA CRUD TABEL PENGGAJIAN
// total_gaji = gaji pokok karyawan + bonus
// ==========================================
if (isset($_POST['submit_gaji'])) {
    $karyawan = $_POST['karyawan_id'];
    $bulan    = $_POST['bulan'];
    $tahun    = (int) $_POST['tahun'];
    $bonus    = trim($_POST['bonus']) === '' ? 0 : (int) $_POST['bonus'];
    $tgl      = $_POST['tgl'];

    $kary     = ambil_satu($conn, 'karyawan', 'karyawan_id', $karyawan);
    $no_bulan = array_search($bulan, $daftar_bulan);   // 0 = Januari ... 11 = Desember, false kalau tidak ada

    if (!$kary || $no_bulan === false || $tahun < 2000 || !$tgl) {
        flash('gagal', 'Input tidak valid. Pilih karyawan, bulan, tahun, dan tanggal bayar.');
    } elseif ($bonus < 0) {
        flash('gagal', 'Bonus tidak boleh negatif.');
    } else {
        $periode = $bulan . ' ' . $tahun;
        $cek = pg_query_params($conn, "SELECT 1 FROM penggajian WHERE karyawan_id = $1 AND periode = $2", array($karyawan, $periode));

        if (pg_num_rows($cek) > 0) {
            flash('gagal', 'Gaji ' . $kary['nama_karyawan'] . ' untuk periode ' . $periode . ' sudah tercatat. Gunakan tombol Edit.');
        } else {
            $id    = id_berikutnya($conn, 'penggajian', 'penggajian_id', 'GJ-' . $tahun . str_pad($no_bulan + 1, 2, '0', STR_PAD_LEFT) . '-', 2);
            $total = (int) $kary['gaji_pokok'] + $bonus;
            $result = pg_query_params($conn,
                "INSERT INTO penggajian (penggajian_id, karyawan_id, periode, bonus, total_gaji, tanggal_bayar) VALUES ($1, $2, $3, $4, $5, $6)",
                array($id, $karyawan, $periode, $bonus, $total, $tgl));

            if ($result) flash('sukses', 'Gaji ' . $kary['nama_karyawan'] . ' periode ' . $periode . ' berhasil dicatat!');
            else         flash('gagal', 'Gagal mencatat penggajian.');
        }
    }
    kembali('gaji');
}

// Update: total_gaji dihitung ulang dari gaji pokok saat itu (total lama dikurangi bonus lama) ditambah bonus baru
if (isset($_POST['update_gaji'])) {
    $id    = $_POST['penggajian_id'];
    $bonus = trim($_POST['bonus']) === '' ? 0 : (int) $_POST['bonus'];
    $tgl   = $_POST['tgl'];

    if (!($id && $tgl)) {
        flash('gagal', 'Input tidak valid. Pastikan tanggal bayar terisi.');
    } elseif ($bonus < 0) {
        flash('gagal', 'Bonus tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE penggajian SET total_gaji = (total_gaji - COALESCE(bonus, 0)) + $1, bonus = $1, tanggal_bayar = $2
             WHERE penggajian_id = $3",
            array($bonus, $tgl, $id));

        if ($result) flash('sukses', 'Data penggajian berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data penggajian.');
    }
    kembali('gaji');
}

if (isset($_POST['delete_gaji'])) {
    hapus_baris($conn, 'penggajian', 'penggajian_id', $_POST['delete_gaji'], 'Data penggajian');
    kembali('gaji');
}

$edit_gaji = null;
if (isset($_GET['edit_gaji'])) {
    $res = pg_query_params($conn,
        "SELECT g.*, k.nama_karyawan FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id WHERE g.penggajian_id = $1",
        array($_GET['edit_gaji']));
    $row = pg_fetch_assoc($res);
    $edit_gaji = $row ? $row : null;
}

// ==========================================
// 4. AMBIL DATA UNTUK DITAMPILKAN
// (sekali saja di sini, lalu dipakai ulang oleh dropdown dan tabel)
// ==========================================
$daftar_pelanggan = pg_fetch_all(pg_query($conn, "SELECT * FROM pelanggan ORDER BY pelanggan_id")) ?: array();

$daftar_layanan = pg_fetch_all(pg_query($conn,
    "SELECT l.layanan_id, l.jenis_layanan,
            COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
            COALESCE(k.harga_per_kg, s.harga_tetap) AS harga
     FROM layanan l
     LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
     LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
     ORDER BY l.jenis_layanan, nama_layanan")) ?: array();

$daftar_pesanan = pg_fetch_all(pg_query($conn,
    "SELECT p.*, pl.nama_pelanggan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC")) ?: array();

$daftar_detail = pg_fetch_all(pg_query($conn,
    "SELECT d.pesanan_id, d.layanan_id, p.nomor_nota, pl.nama_pelanggan, l.jenis_layanan,
            COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
            d.berat_kg, d.jumlah_item, d.harga_satuan, d.subtotal
     FROM detail_pesanan d
     JOIN pesanan p ON p.pesanan_id = d.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN layanan l ON l.layanan_id = d.layanan_id
     LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
     LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
     ORDER BY p.nomor_nota")) ?: array();

// ----- Data untuk bagian tambahan -----
$daftar_karyawan = pg_fetch_all(pg_query($conn, "SELECT * FROM karyawan ORDER BY karyawan_id")) ?: array();
$daftar_kurir = array();
foreach ($daftar_karyawan as $k) {
    if ($k['peran'] == 'Kurir') $daftar_kurir[] = $k;
}

$daftar_antar = pg_fetch_all(pg_query($conn,
    "SELECT a.*, p.nomor_nota, pl.nama_pelanggan, k.nama_karyawan
     FROM ambil_antar a
     JOIN pesanan p    ON p.pesanan_id = a.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN karyawan k   ON k.karyawan_id = a.karyawan_id
     ORDER BY a.waktu_penjemputan DESC, a.ambil_antar_id DESC")) ?: array();

// Pesanan yang belum punya jadwal ambil-antar (satu pesanan hanya boleh satu jadwal)
$pesanan_belum_antar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan
     FROM pesanan p JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     WHERE NOT EXISTS (SELECT 1 FROM ambil_antar a WHERE a.pesanan_id = p.pesanan_id)
     ORDER BY p.nomor_nota")) ?: array();

// Semua pesanan beserta pembayarannya (kalau ada), untuk menentukan status bayar
$daftar_bayar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, p.total_tagihan, pl.nama_pelanggan,
            b.pembayaran_id, b.tanggal_bayar, b.jumlah_bayar, b.metode_bayar
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     LEFT JOIN pembayaran b ON b.pesanan_id = p.pesanan_id
     ORDER BY p.nomor_nota")) ?: array();

$pesanan_belum_bayar = array();
foreach ($daftar_bayar as $b) {
    if (!$b['pembayaran_id']) $pesanan_belum_bayar[] = $b;
}

$rekap_bayar = pg_fetch_all(pg_query($conn,
    "SELECT metode_bayar, COUNT(*) AS jumlah_transaksi, SUM(jumlah_bayar) AS total
     FROM pembayaran GROUP BY metode_bayar ORDER BY total DESC")) ?: array();
$total_semua_bayar = 0;
foreach ($rekap_bayar as $r) { $total_semua_bayar += $r['total']; }

$daftar_komplain = pg_fetch_all(pg_query($conn,
    "SELECT c.*, p.nomor_nota, pl.nama_pelanggan
     FROM komplain c
     JOIN pesanan p    ON p.pesanan_id = c.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY c.tanggal_komplain DESC, c.komplain_id DESC")) ?: array();
$total_kompensasi = 0;
foreach ($daftar_komplain as $c) { $total_kompensasi += $c['nilai_kompensasi']; }

$daftar_bahan   = pg_fetch_all(pg_query($conn, "SELECT * FROM bahan ORDER BY bahan_id")) ?: array();
$daftar_pemasok = pg_fetch_all(pg_query($conn, "SELECT * FROM pemasok ORDER BY pemasok_id")) ?: array();

$daftar_pembelian = pg_fetch_all(pg_query($conn,
    "SELECT pb.*, ps.nama_pemasok
     FROM pembelian_bahan pb JOIN pemasok ps ON ps.pemasok_id = pb.pemasok_id
     ORDER BY pb.tanggal_pembelian DESC, pb.pembelian_id DESC")) ?: array();

$daftar_dbeli = pg_fetch_all(pg_query($conn,
    "SELECT d.*, pb.tanggal_pembelian, ps.nama_pemasok, b.nama_bahan, b.satuan
     FROM detail_pembelian d
     JOIN pembelian_bahan pb ON pb.pembelian_id = d.pembelian_id
     JOIN pemasok ps         ON ps.pemasok_id = pb.pemasok_id
     JOIN bahan b            ON b.bahan_id = d.bahan_id
     ORDER BY pb.tanggal_pembelian DESC, d.pembelian_id DESC")) ?: array();

$daftar_gaji = pg_fetch_all(pg_query($conn,
    "SELECT g.*, k.nama_karyawan, k.peran, (g.total_gaji - COALESCE(g.bonus, 0)) AS gaji_pokok
     FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id
     ORDER BY g.tanggal_bayar DESC, g.penggajian_id DESC")) ?: array();

// Angka untuk kartu ringkasan
$jml_aktif = 0; $jml_selesai = 0; $pendapatan = 0;
foreach ($daftar_pesanan as $p) {
    if ($p['status_pesanan'] == 'Selesai') { $jml_selesai++; $pendapatan += $p['total_tagihan']; }
    else                                   { $jml_aktif++; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RAN Laundry Admin</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>

<?php
// Notifikasi melayang: tampil sekali setelah aksi, hilang sendiri
if ($flash) {
    $tipe = ($flash[0] == 'sukses') ? 'sukses' : 'gagal';
    echo "<div class='toast $tipe' role='status'>" . e($flash[1]) . "</div>";
}
?>

<!-- ===== SIDEBAR ===== -->
<aside class="sidebar">
    <h1>RAN Laundry</h1>
    <nav>
        <a href="#pelanggan" class="menu-link aktif">Pelanggan</a>
        <a href="#pesanan" class="menu-link">Pesanan</a>
        <a href="#detail" class="menu-link">Rincian Layanan</a>
        <a href="#antar" class="menu-link">Ambil &amp; Antar</a>
        <a href="#bayar" class="menu-link">Pembayaran</a>
        <a href="#komplain" class="menu-link">Komplain</a>
        <a href="#bahan" class="menu-link">Stok Bahan</a>
        <a href="#pemasok" class="menu-link">Pemasok</a>
        <a href="#pembelian" class="menu-link">Pengadaan</a>
        <a href="#dpembelian" class="menu-link">Rincian Pengadaan</a>
        <a href="#karyawan" class="menu-link">Karyawan</a>
        <a href="#gaji" class="menu-link">Penggajian</a>
    </nav>
</aside>

<main class="isi">

    <div class="kartu-ringkas">
        <button type="button" class="kartu kartu-klik" onclick="filterPesanan('aktif')" title="Lihat pesanan yang masih berjalan">
            <span>Pesanan aktif</span><b><?= $jml_aktif ?></b>
        </button>
        <button type="button" class="kartu kartu-klik" onclick="filterPesanan('selesai')" title="Lihat pesanan yang sudah selesai">
            <span>Pesanan selesai</span><b><?= $jml_selesai ?></b>
        </button>
        <div class="kartu">
            <span>Pendapatan (pesanan selesai)</span><b><?= rupiah($pendapatan) ?></b>
        </div>
    </div>

    <!-- ================= PELANGGAN ================= -->
    <div class="bagian" id="pelanggan">
        <h2>Pelanggan</h2>

        <section class="kotak">
            <h3>Tambah pelanggan baru</h3>
            <form method="POST" action="#pelanggan" class="form-baris">
                <input type="text" name="pelanggan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pelanggan', 'pelanggan_id', 'PLG-', 3)) ?>" required>
                <input type="text" name="nama" maxlength="50" placeholder="Nama pelanggan" required>
                <input type="text" name="telp" maxlength="15" placeholder="No. telepon" required>
                <input type="text" name="alamat" maxlength="100" placeholder="Alamat lengkap" class="lebar" required>
                <button type="submit" name="submit_pelanggan" class="tombol">Simpan pelanggan</button>
            </form>
        </section>

        <?php if ($edit_pelanggan): ?>
        <section class="kotak kotak-edit">
            <h3>Edit pelanggan <?= e($edit_pelanggan['pelanggan_id']) ?></h3>
            <form method="POST" action="#pelanggan" class="form-baris">
                <input type="hidden" name="pelanggan_id" value="<?= e($edit_pelanggan['pelanggan_id']) ?>">
                <input type="text" name="nama" maxlength="50" value="<?= e($edit_pelanggan['nama_pelanggan']) ?>" required>
                <input type="text" name="telp" maxlength="15" value="<?= e($edit_pelanggan['no_telp_plg']) ?>" required>
                <input type="text" name="alamat" maxlength="100" value="<?= e($edit_pelanggan['alamat']) ?>" class="lebar" required>
                <button type="submit" name="update_pelanggan" class="tombol">Simpan perubahan</button>
                <a href="/#pelanggan" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar pelanggan</h3>
                <input class="cari" data-tabel="tabel-pelanggan" placeholder="Cari pelanggan..." aria-label="Cari pelanggan">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-pelanggan">
                    <tr><th>ID</th><th>Nama</th><th>No. Telepon</th><th>Alamat</th><th>Aksi</th></tr>
                    <?php if (!$daftar_pelanggan): ?>
                        <tr><td colspan="5" class="kosong">Belum ada pelanggan. Tambahkan lewat form di atas.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_pelanggan as $row): ?>
                    <tr>
                        <td><?= e($row['pelanggan_id']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><?= e($row['no_telp_plg']) ?></td>
                        <td><?= e($row['alamat']) ?></td>
                        <td class="aksi">
                            <a href="?edit_pelanggan=<?= urlencode($row['pelanggan_id']) ?>#pelanggan">Edit</a>
                            <form method="POST" action="#pelanggan" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus pelanggan ' . $row['nama_pelanggan'] . '?') ?>">
                                <input type="hidden" name="delete_pelanggan" value="<?= e($row['pelanggan_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= PESANAN ================= -->
    <div class="bagian" id="pesanan">
        <h2>Pesanan</h2>

        <section class="kotak">
            <h3>Buat pesanan baru</h3>
            <form method="POST" action="#pesanan" class="form-baris">
                <input type="text" name="pesanan_id" maxlength="20" value="<?= e(id_berikutnya($conn, 'pesanan', 'pesanan_id', 'PSN-', 8)) ?>" required>
                <input type="text" name="nota" maxlength="25" value="<?= e(id_berikutnya($conn, 'pesanan', 'nomor_nota', 'NOTA-' . date('Y') . '-', 4)) ?>" required>
                <select name="pelanggan_id" required>
                    <option value="">Pilih pelanggan</option>
                    <?php foreach ($daftar_pelanggan as $p): ?>
                        <option value="<?= e($p['pelanggan_id']) ?>"><?= e($p['nama_pelanggan']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
                <select name="status">
                    <?php foreach ($daftar_status as $s): ?>
                        <option><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" name="submit_pesanan" class="tombol">Buat pesanan</button>
            </form>
        </section>

        <?php if ($edit_pesanan): ?>
        <section class="kotak kotak-edit">
            <h3>Edit data pesanan <?= e($edit_pesanan['pesanan_id']) ?></h3>
            <form method="POST" action="#pesanan" class="form-baris">
                <input type="hidden" name="pesanan_id" value="<?= e($edit_pesanan['pesanan_id']) ?>">
                <input type="text" name="nota" maxlength="25" value="<?= e($edit_pesanan['nomor_nota']) ?>" required>
                <select name="pelanggan_id" required>
                    <?php foreach ($daftar_pelanggan as $p): ?>
                        <option value="<?= e($p['pelanggan_id']) ?>" <?= ($p['pelanggan_id'] == $edit_pesanan['pelanggan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= e($edit_pesanan['tanggal_terima']) ?>" required>
                <button type="submit" name="update_pesanan" class="tombol">Simpan perubahan</button>
                <a href="/#pesanan" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar pesanan</h3>
                <div class="filter-grup">
                    <button type="button" class="btn-filter aktif" id="flt-semua" onclick="filterPesanan('semua')">Semua</button>
                    <button type="button" class="btn-filter" id="flt-aktif" onclick="filterPesanan('aktif')">Aktif</button>
                    <button type="button" class="btn-filter" id="flt-selesai" onclick="filterPesanan('selesai')">Selesai</button>
                    <input class="cari" data-tabel="tabel-pesanan" placeholder="Cari nota atau nama..." aria-label="Cari pesanan">
                </div>
            </div>
            <div class="tabel-wrap">
                <table id="tabel-pesanan">
                    <tr><th>ID</th><th>Nota</th><th>Pelanggan</th><th>Tgl Terima</th><th>Tgl Selesai</th><th>Status</th><th>Total</th><th>Aksi</th></tr>
                    <?php if (!$daftar_pesanan): ?>
                        <tr><td colspan="8" class="kosong">Belum ada pesanan. Buat pesanan pertama lewat form di atas.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_pesanan as $row):
                        $grup  = ($row['status_pesanan'] == 'Selesai') ? 'selesai' : 'aktif';
                        $kelas = 's-' . str_replace(' ', '', $row['status_pesanan']);
                    ?>
                    <tr data-grup="<?= $grup ?>">
                        <td><?= e($row['pesanan_id']) ?></td>
                        <td><?= e($row['nomor_nota']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><?= e($row['tanggal_terima']) ?></td>
                        <td><?= $row['tanggal_selesai'] ? e($row['tanggal_selesai']) : '-' ?></td>
                        <td>
                            <!-- Dropdown status: begitu dipilih, form langsung terkirim -->
                            <form method="POST" action="#pesanan">
                                <input type="hidden" name="pesanan_id" value="<?= e($row['pesanan_id']) ?>">
                                <input type="hidden" name="update_status" value="1">
                                <select name="status" class="status <?= $kelas ?>" onchange="this.form.submit()" aria-label="Status pesanan <?= e($row['nomor_nota']) ?>">
                                    <?php foreach ($daftar_status as $s): ?>
                                        <option <?= ($s == $row['status_pesanan']) ? 'selected' : '' ?>><?= e($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td><?= rupiah($row['total_tagihan']) ?></td>
                        <td class="aksi">
                            <a href="?edit_pesanan=<?= urlencode($row['pesanan_id']) ?>#pesanan">Edit</a>
                            <form method="POST" action="#pesanan" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Hapus pesanan ' . $row['nomor_nota'] . '? Rincian, pembayaran, komplain, dan data ambil-antarnya ikut terhapus.') ?>">
                                <input type="hidden" name="delete_pesanan" value="<?= e($row['pesanan_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= RINCIAN LAYANAN (DETAIL PESANAN) ================= -->
    <div class="bagian" id="detail">
        <h2>Rincian Layanan</h2>

        <section class="kotak">
            <h3>Tambah rincian ke pesanan</h3>
            <form method="POST" action="#detail" class="form-baris">
                <select name="pesanan_id" required>
                    <option value="">Pilih nomor nota</option>
                    <?php foreach ($daftar_pesanan as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>"><?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="layanan_id" id="pilih-layanan" onchange="aturInputLayanan()" required>
                    <option value="" data-jenis="">Pilih paket / item layanan</option>
                    <?php foreach ($daftar_layanan as $l): ?>
                        <option value="<?= e($l['layanan_id']) ?>" data-jenis="<?= e($l['jenis_layanan']) ?>" data-harga="<?= e($l['harga']) ?>">
                            <?= e($l['jenis_layanan']) ?> - <?= e($l['nama_layanan']) ?> (<?= rupiah($l['harga']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="berat" id="input-berat" step="0.01" min="0" placeholder="Berat (kg) jika kiloan">
                <input type="number" name="jumlah" id="input-jumlah" min="0" placeholder="Jumlah item jika satuan">
                <input type="number" name="harga" id="input-harga" min="0" placeholder="Harga satuan (kosong = harga paket)">
                <button type="submit" name="submit_detail" class="tombol">Tambah item</button>
            </form>
        </section>

        <?php if ($edit_detail): ?>
        <section class="kotak kotak-edit">
            <h3>Edit rincian: <?= e($edit_detail['pesanan_id']) ?> - <?= e($edit_detail['nama_layanan']) ?></h3>
            <form method="POST" action="#detail" class="form-baris">
                <input type="hidden" name="pesanan_id" value="<?= e($edit_detail['pesanan_id']) ?>">
                <input type="hidden" name="layanan_id" value="<?= e($edit_detail['layanan_id']) ?>">
                <?php if ($edit_detail['jenis_layanan'] == 'Kiloan'): ?>
                    <input type="number" name="berat" step="0.01" min="0" value="<?= e($edit_detail['berat_kg']) ?>" placeholder="Berat (kg)" required>
                    <input type="hidden" name="jumlah" value="0">
                <?php else: ?>
                    <input type="hidden" name="berat" value="0">
                    <input type="number" name="jumlah" min="1" value="<?= e($edit_detail['jumlah_item']) ?>" placeholder="Jumlah item" required>
                <?php endif; ?>
                <input type="number" name="harga" min="0" value="<?= e($edit_detail['harga_satuan']) ?>" placeholder="Harga satuan" <?= ($edit_detail['jenis_layanan'] == 'Kiloan') ? 'disabled' : 'required' ?>>
                <button type="submit" name="update_detail" class="tombol">Simpan perubahan</button>
                <a href="/#detail" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Rincian per pesanan</h3>
                <input class="cari" data-tabel="tabel-detail" placeholder="Cari nota atau layanan..." aria-label="Cari rincian">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-detail">
                    <tr><th>Nota</th><th>Pelanggan</th><th>Jenis</th><th>Paket / Item</th><th>Berat</th><th>Jumlah</th><th>Harga</th><th>Subtotal</th><th>Aksi</th></tr>
                    <?php if (!$daftar_detail): ?>
                        <tr><td colspan="9" class="kosong">Belum ada rincian layanan. Tambahkan lewat form di atas.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_detail as $row):
                        $kiloan = ($row['jenis_layanan'] == 'Kiloan');
                    ?>
                    <tr>
                        <td><?= e($row['nomor_nota']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><span class="badge-jenis <?= $kiloan ? 'badge-kiloan' : 'badge-satuan' ?>"><?= e($row['jenis_layanan']) ?></span></td>
                        <td><?= e($row['nama_layanan']) ?></td>
                        <td><?= $kiloan ? e($row['berat_kg']) . ' kg' : '-' ?></td>
                        <td><?= !$kiloan ? e($row['jumlah_item']) : '-' ?></td>
                        <td><?= rupiah($row['harga_satuan']) ?></td>
                        <td><?= rupiah($row['subtotal']) ?></td>
                        <td class="aksi">
                            <a href="?edit_detail=<?= urlencode($row['pesanan_id']) ?>&layanan=<?= urlencode($row['layanan_id']) ?>#detail">Edit</a>
                            <form method="POST" action="#detail" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus ' . $row['nama_layanan'] . ' dari nota ' . $row['nomor_nota'] . '?') ?>">
                                <input type="hidden" name="pesanan_id" value="<?= e($row['pesanan_id']) ?>">
                                <input type="hidden" name="layanan_id" value="<?= e($row['layanan_id']) ?>">
                                <input type="hidden" name="delete_detail" value="1">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <datalist id="daftar-peran">
        <option value="Kasir"><option value="Operator Cuci"><option value="Setrika &amp; Packing"><option value="Kurir">
    </datalist>

    <!-- ================= AMBIL & ANTAR ================= -->
    <div class="bagian" id="antar">
        <h2>Jadwal Ambil &amp; Antar</h2>

        <section class="kotak">
            <h3>Jadwalkan penjemputan / pengantaran</h3>
            <form method="POST" action="#antar" class="form-baris">
                <input type="text" name="ambil_antar_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'ambil_antar', 'ambil_antar_id', 'AA-', 3)) ?>" required>
                <select name="pesanan_id" required>
                    <option value="">Pilih nota (belum dijadwalkan)</option>
                    <?php foreach ($pesanan_belum_antar as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>"><?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="karyawan_id" required>
                    <option value="">Pilih kurir</option>
                    <?php foreach ($daftar_kurir as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>"><?= e($k['nama_karyawan']) ?> (<?= e($k['cabang']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label>Jemput <input type="datetime-local" name="jemput" required></label>
                <label>Antar <input type="datetime-local" name="antar"></label>
                <select name="status"><?php opsi($daftar_status_antar); ?></select>
                <button type="submit" name="submit_antar" class="tombol">Simpan jadwal</button>
            </form>
        </section>

        <?php if ($edit_antar): ?>
        <section class="kotak kotak-edit">
            <h3>Edit jadwal <?= e($edit_antar['ambil_antar_id']) ?></h3>
            <form method="POST" action="#antar" class="form-baris">
                <input type="hidden" name="ambil_antar_id" value="<?= e($edit_antar['ambil_antar_id']) ?>">
                <select name="karyawan_id" required>
                    <?php foreach ($daftar_kurir as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>" <?= ($k['karyawan_id'] == $edit_antar['karyawan_id']) ? 'selected' : '' ?>>
                            <?= e($k['nama_karyawan']) ?> (<?= e($k['cabang']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <label>Jemput <input type="datetime-local" name="jemput" value="<?= e(nilai_waktu($edit_antar['waktu_penjemputan'])) ?>" required></label>
                <label>Antar <input type="datetime-local" name="antar" value="<?= e(nilai_waktu($edit_antar['waktu_pengantaran'])) ?>"></label>
                <select name="status"><?php opsi($daftar_status_antar, $edit_antar['status_pengiriman']); ?></select>
                <button type="submit" name="update_antar" class="tombol">Simpan perubahan</button>
                <a href="/#antar" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar jadwal ambil-antar</h3>
                <input class="cari" data-tabel="tabel-antar" placeholder="Cari nota, pelanggan, kurir..." aria-label="Cari jadwal">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-antar">
                    <tr><th>ID</th><th>Nota</th><th>Pelanggan</th><th>Kurir</th><th>Jemput</th><th>Antar</th><th>Status</th><th>Aksi</th></tr>
                    <?php if (!$daftar_antar): ?>
                        <tr><td colspan="8" class="kosong">Belum ada jadwal ambil-antar.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_antar as $row): ?>
                    <tr>
                        <td><?= e($row['ambil_antar_id']) ?></td>
                        <td><?= e($row['nomor_nota']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><?= e($row['nama_karyawan']) ?></td>
                        <td><?= waktu($row['waktu_penjemputan']) ?></td>
                        <td><?= waktu($row['waktu_pengantaran']) ?></td>
                        <td><?= e($row['status_pengiriman']) ?></td>
                        <td class="aksi">
                            <a href="?edit_antar=<?= urlencode($row['ambil_antar_id']) ?>#antar">Edit</a>
                            <form method="POST" action="#antar" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus jadwal ' . $row['ambil_antar_id'] . ' (nota ' . $row['nomor_nota'] . ')?') ?>">
                                <input type="hidden" name="delete_antar" value="<?= e($row['ambil_antar_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= PEMBAYARAN ================= -->
    <div class="bagian" id="bayar">
        <h2>Pembayaran</h2>

        <section class="kotak">
            <h3>Catat pembayaran</h3>
            <form method="POST" action="#bayar" class="form-baris">
                <input type="text" name="pembayaran_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pembayaran', 'pembayaran_id', 'BYR-', 3)) ?>" required>
                <select name="pesanan_id" id="pilih-bayar" required>
                    <option value="">Pilih nota (belum dibayar)</option>
                    <?php foreach ($pesanan_belum_bayar as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>" data-total="<?= e($p['total_tagihan']) ?>">
                            <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?> (<?= rupiah($p['total_tagihan']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
                <input type="number" name="jumlah" id="input-bayar" min="0" placeholder="Jumlah bayar" required>
                <select name="metode"><?php opsi($daftar_metode); ?></select>
                <button type="submit" name="submit_bayar" class="tombol">Simpan pembayaran</button>
            </form>
        </section>

        <?php if ($edit_bayar): ?>
        <section class="kotak kotak-edit">
            <h3>Edit pembayaran <?= e($edit_bayar['pembayaran_id']) ?></h3>
            <form method="POST" action="#bayar" class="form-baris">
                <input type="hidden" name="pembayaran_id" value="<?= e($edit_bayar['pembayaran_id']) ?>">
                <input type="date" name="tgl" value="<?= e($edit_bayar['tanggal_bayar']) ?>" required>
                <input type="number" name="jumlah" min="0" value="<?= e($edit_bayar['jumlah_bayar']) ?>" required>
                <select name="metode"><?php opsi($daftar_metode, $edit_bayar['metode_bayar']); ?></select>
                <button type="submit" name="update_bayar" class="tombol">Simpan perubahan</button>
                <a href="/#bayar" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <h3>Rekap pembayaran per metode</h3>
            <div class="tabel-wrap">
                <table>
                    <tr><th>Metode bayar</th><th>Jumlah transaksi</th><th>Total pembayaran</th></tr>
                    <?php if (!$rekap_bayar): ?>
                        <tr><td colspan="3" class="kosong">Belum ada pembayaran.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rekap_bayar as $r): ?>
                    <tr>
                        <td><?= e($r['metode_bayar']) ?></td>
                        <td><?= e($r['jumlah_transaksi']) ?></td>
                        <td><?= rupiah($r['total']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr><th>Total</th><th></th><th><?= rupiah($total_semua_bayar) ?></th></tr>
                </table>
            </div>
        </section>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Status pembayaran per pesanan</h3>
                <input class="cari" data-tabel="tabel-bayar" placeholder="Cari nota, pelanggan, metode..." aria-label="Cari pembayaran">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-bayar">
                    <tr><th>Nota</th><th>Pelanggan</th><th>Tagihan</th><th>Dibayar</th><th>Metode</th><th>Tgl Bayar</th><th>Status</th><th>Aksi</th></tr>
                    <?php foreach ($daftar_bayar as $row):
                        if (!$row['pembayaran_id'])                                 $status_bayar = 'Belum Bayar';
                        elseif ($row['jumlah_bayar'] >= $row['total_tagihan'])      $status_bayar = 'Lunas';
                        else                                                        $status_bayar = 'Kurang Bayar';
                    ?>
                    <tr>
                        <td><?= e($row['nomor_nota']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><?= rupiah($row['total_tagihan']) ?></td>
                        <td><?= $row['pembayaran_id'] ? rupiah($row['jumlah_bayar']) : '-' ?></td>
                        <td><?= $row['pembayaran_id'] ? e($row['metode_bayar']) : '-' ?></td>
                        <td><?= $row['pembayaran_id'] ? e($row['tanggal_bayar']) : '-' ?></td>
                        <td><span class="badge-jenis <?= ($status_bayar == 'Lunas') ? 'badge-satuan' : 'badge-kiloan' ?>"><?= e($status_bayar) ?></span></td>
                        <td class="aksi">
                            <?php if ($row['pembayaran_id']): ?>
                                <a href="?edit_bayar=<?= urlencode($row['pembayaran_id']) ?>#bayar">Edit</a>
                                <form method="POST" action="#bayar" onsubmit="return konfirmasiHapus(this)"
                                      data-pesan="<?= e('Yakin ingin menghapus pembayaran nota ' . $row['nomor_nota'] . '?') ?>">
                                    <input type="hidden" name="delete_bayar" value="<?= e($row['pembayaran_id']) ?>">
                                    <button type="submit" class="tombol-hapus">Hapus</button>
                                </form>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= KOMPLAIN ================= -->
    <div class="bagian" id="komplain">
        <h2>Komplain Pelanggan</h2>

        <section class="kotak">
            <h3>Catat komplain baru</h3>
            <form method="POST" action="#komplain" class="form-baris">
                <input type="text" name="komplain_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'komplain', 'komplain_id', 'KMP-', 3)) ?>" required>
                <select name="pesanan_id" required>
                    <option value="">Pilih nota</option>
                    <?php foreach ($daftar_pesanan as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>"><?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
                <input type="number" name="kompensasi" min="0" value="0" placeholder="Nilai kompensasi (Rp)">
                <select name="status"><?php opsi($daftar_status_komplain); ?></select>
                <input type="text" name="deskripsi" maxlength="255" placeholder="Deskripsi komplain" class="lebar" required>
                <button type="submit" name="submit_komplain" class="tombol">Simpan komplain</button>
            </form>
        </section>

        <?php if ($edit_komplain): ?>
        <section class="kotak kotak-edit">
            <h3>Edit komplain <?= e($edit_komplain['komplain_id']) ?></h3>
            <form method="POST" action="#komplain" class="form-baris">
                <input type="hidden" name="komplain_id" value="<?= e($edit_komplain['komplain_id']) ?>">
                <input type="date" name="tgl" value="<?= e($edit_komplain['tanggal_komplain']) ?>" required>
                <input type="number" name="kompensasi" min="0" value="<?= e($edit_komplain['nilai_kompensasi']) ?>" placeholder="Nilai kompensasi (Rp)">
                <select name="status"><?php opsi($daftar_status_komplain, $edit_komplain['status_komplain']); ?></select>
                <input type="text" name="deskripsi" maxlength="255" value="<?= e($edit_komplain['deskripsi']) ?>" class="lebar" required>
                <button type="submit" name="update_komplain" class="tombol">Simpan perubahan</button>
                <a href="/#komplain" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar komplain (total kompensasi <?= rupiah($total_kompensasi) ?>)</h3>
                <input class="cari" data-tabel="tabel-komplain" placeholder="Cari nota, pelanggan, status..." aria-label="Cari komplain">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-komplain">
                    <tr><th>ID</th><th>Nota</th><th>Pelanggan</th><th>Tanggal</th><th>Deskripsi</th><th>Kompensasi</th><th>Status</th><th>Aksi</th></tr>
                    <?php if (!$daftar_komplain): ?>
                        <tr><td colspan="8" class="kosong">Belum ada komplain.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_komplain as $row): ?>
                    <tr>
                        <td><?= e($row['komplain_id']) ?></td>
                        <td><?= e($row['nomor_nota']) ?></td>
                        <td><?= e($row['nama_pelanggan']) ?></td>
                        <td><?= e($row['tanggal_komplain']) ?></td>
                        <td><?= e($row['deskripsi']) ?></td>
                        <td><?= rupiah($row['nilai_kompensasi']) ?></td>
                        <td><?= e($row['status_komplain']) ?></td>
                        <td class="aksi">
                            <a href="?edit_komplain=<?= urlencode($row['komplain_id']) ?>#komplain">Edit</a>
                            <form method="POST" action="#komplain" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus komplain ' . $row['komplain_id'] . '?') ?>">
                                <input type="hidden" name="delete_komplain" value="<?= e($row['komplain_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= STOK BAHAN ================= -->
    <div class="bagian" id="bahan">
        <h2>Stok Bahan Baku</h2>

        <section class="kotak">
            <h3>Tambah bahan baru</h3>
            <form method="POST" action="#bahan" class="form-baris">
                <input type="text" name="bahan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'bahan', 'bahan_id', 'BHN-', 3)) ?>" required>
                <input type="text" name="nama" maxlength="50" placeholder="Nama bahan" required>
                <input type="text" name="satuan" maxlength="20" placeholder="Satuan (mis. Jerigen 5L)" required>
                <input type="number" name="stok" min="0" placeholder="Stok awal" required>
                <button type="submit" name="submit_bahan" class="tombol">Simpan bahan</button>
            </form>
        </section>

        <?php if ($edit_bahan): ?>
        <section class="kotak kotak-edit">
            <h3>Edit bahan <?= e($edit_bahan['bahan_id']) ?></h3>
            <form method="POST" action="#bahan" class="form-baris">
                <input type="hidden" name="bahan_id" value="<?= e($edit_bahan['bahan_id']) ?>">
                <input type="text" name="nama" maxlength="50" value="<?= e($edit_bahan['nama_bahan']) ?>" required>
                <input type="text" name="satuan" maxlength="20" value="<?= e($edit_bahan['satuan']) ?>" required>
                <input type="number" name="stok" min="0" value="<?= e($edit_bahan['stok']) ?>" required>
                <button type="submit" name="update_bahan" class="tombol">Simpan perubahan</button>
                <a href="/#bahan" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar stok bahan</h3>
                <input class="cari" data-tabel="tabel-bahan" placeholder="Cari bahan..." aria-label="Cari bahan">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-bahan">
                    <tr><th>ID</th><th>Nama Bahan</th><th>Satuan</th><th>Stok</th><th>Keterangan</th><th>Aksi</th></tr>
                    <?php if (!$daftar_bahan): ?>
                        <tr><td colspan="6" class="kosong">Belum ada data bahan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_bahan as $row): ?>
                    <tr>
                        <td><?= e($row['bahan_id']) ?></td>
                        <td><?= e($row['nama_bahan']) ?></td>
                        <td><?= e($row['satuan']) ?></td>
                        <td><?= e($row['stok']) ?></td>
                        <td><?= ($row['stok'] < $batas_stok_menipis) ? 'Menipis' : 'Aman' ?></td>
                        <td class="aksi">
                            <a href="?edit_bahan=<?= urlencode($row['bahan_id']) ?>#bahan">Edit</a>
                            <form method="POST" action="#bahan" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus bahan ' . $row['nama_bahan'] . '?') ?>">
                                <input type="hidden" name="delete_bahan" value="<?= e($row['bahan_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= PEMASOK ================= -->
    <div class="bagian" id="pemasok">
        <h2>Pemasok</h2>

        <section class="kotak">
            <h3>Tambah pemasok baru</h3>
            <form method="POST" action="#pemasok" class="form-baris">
                <input type="text" name="pemasok_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pemasok', 'pemasok_id', 'PMS-', 3)) ?>" required>
                <input type="text" name="nama" maxlength="50" placeholder="Nama pemasok" required>
                <input type="text" name="jenis" maxlength="40" placeholder="Jenis pasokan" required>
                <input type="text" name="telp" maxlength="15" placeholder="No. telepon" required>
                <input type="text" name="alamat" maxlength="100" placeholder="Alamat pemasok" class="lebar" required>
                <button type="submit" name="submit_pemasok" class="tombol">Simpan pemasok</button>
            </form>
        </section>

        <?php if ($edit_pemasok): ?>
        <section class="kotak kotak-edit">
            <h3>Edit pemasok <?= e($edit_pemasok['pemasok_id']) ?></h3>
            <form method="POST" action="#pemasok" class="form-baris">
                <input type="hidden" name="pemasok_id" value="<?= e($edit_pemasok['pemasok_id']) ?>">
                <input type="text" name="nama" maxlength="50" value="<?= e($edit_pemasok['nama_pemasok']) ?>" required>
                <input type="text" name="jenis" maxlength="40" value="<?= e($edit_pemasok['jenis_pasokan']) ?>" required>
                <input type="text" name="telp" maxlength="15" value="<?= e($edit_pemasok['no_telp_pemasok']) ?>" required>
                <input type="text" name="alamat" maxlength="100" value="<?= e($edit_pemasok['alamat_pemasok']) ?>" class="lebar" required>
                <button type="submit" name="update_pemasok" class="tombol">Simpan perubahan</button>
                <a href="/#pemasok" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar pemasok</h3>
                <input class="cari" data-tabel="tabel-pemasok" placeholder="Cari pemasok..." aria-label="Cari pemasok">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-pemasok">
                    <tr><th>ID</th><th>Nama</th><th>Jenis Pasokan</th><th>No. Telepon</th><th>Alamat</th><th>Aksi</th></tr>
                    <?php if (!$daftar_pemasok): ?>
                        <tr><td colspan="6" class="kosong">Belum ada pemasok.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_pemasok as $row): ?>
                    <tr>
                        <td><?= e($row['pemasok_id']) ?></td>
                        <td><?= e($row['nama_pemasok']) ?></td>
                        <td><?= e($row['jenis_pasokan']) ?></td>
                        <td><?= e($row['no_telp_pemasok']) ?></td>
                        <td><?= e($row['alamat_pemasok']) ?></td>
                        <td class="aksi">
                            <a href="?edit_pemasok=<?= urlencode($row['pemasok_id']) ?>#pemasok">Edit</a>
                            <form method="POST" action="#pemasok" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus pemasok ' . $row['nama_pemasok'] . '?') ?>">
                                <input type="hidden" name="delete_pemasok" value="<?= e($row['pemasok_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= PENGADAAN BAHAN (PEMBELIAN) ================= -->
    <div class="bagian" id="pembelian">
        <h2>Pengadaan Bahan</h2>

        <section class="kotak">
            <h3>Buat pengadaan baru</h3>
            <form method="POST" action="#pembelian" class="form-baris">
                <input type="text" name="pembelian_id" maxlength="20" value="<?= e(id_berikutnya($conn, 'pembelian_bahan', 'pembelian_id', 'PB-' . date('Ym'), 2)) ?>" required>
                <select name="pemasok_id" required>
                    <option value="">Pilih pemasok</option>
                    <?php foreach ($daftar_pemasok as $p): ?>
                        <option value="<?= e($p['pemasok_id']) ?>"><?= e($p['nama_pemasok']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
                <button type="submit" name="submit_pembelian" class="tombol">Buat pengadaan</button>
            </form>
        </section>

        <?php if ($edit_pembelian): ?>
        <section class="kotak kotak-edit">
            <h3>Edit pengadaan <?= e($edit_pembelian['pembelian_id']) ?></h3>
            <form method="POST" action="#pembelian" class="form-baris">
                <input type="hidden" name="pembelian_id" value="<?= e($edit_pembelian['pembelian_id']) ?>">
                <select name="pemasok_id" required>
                    <?php foreach ($daftar_pemasok as $p): ?>
                        <option value="<?= e($p['pemasok_id']) ?>" <?= ($p['pemasok_id'] == $edit_pembelian['pemasok_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pemasok']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tgl" value="<?= e($edit_pembelian['tanggal_pembelian']) ?>" required>
                <button type="submit" name="update_pembelian" class="tombol">Simpan perubahan</button>
                <a href="/#pembelian" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar pengadaan</h3>
                <input class="cari" data-tabel="tabel-pembelian" placeholder="Cari pengadaan atau pemasok..." aria-label="Cari pengadaan">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-pembelian">
                    <tr><th>ID</th><th>Tanggal</th><th>Pemasok</th><th>Total Harga</th><th>Aksi</th></tr>
                    <?php if (!$daftar_pembelian): ?>
                        <tr><td colspan="5" class="kosong">Belum ada pengadaan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_pembelian as $row): ?>
                    <tr>
                        <td><?= e($row['pembelian_id']) ?></td>
                        <td><?= e($row['tanggal_pembelian']) ?></td>
                        <td><?= e($row['nama_pemasok']) ?></td>
                        <td><?= rupiah($row['total_harga']) ?></td>
                        <td class="aksi">
                            <a href="?edit_pembelian=<?= urlencode($row['pembelian_id']) ?>#pembelian">Edit</a>
                            <form method="POST" action="#pembelian" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Hapus pengadaan ' . $row['pembelian_id'] . '? Rinciannya ikut terhapus dan stok bahan akan dikurangi.') ?>">
                                <input type="hidden" name="delete_pembelian" value="<?= e($row['pembelian_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= RINCIAN PENGADAAN (DETAIL PEMBELIAN) ================= -->
    <div class="bagian" id="dpembelian">
        <h2>Rincian Pengadaan</h2>

        <section class="kotak">
            <h3>Tambah bahan ke pengadaan (stok bertambah otomatis)</h3>
            <form method="POST" action="#dpembelian" class="form-baris">
                <select name="pembelian_id" required>
                    <option value="">Pilih pengadaan</option>
                    <?php foreach ($daftar_pembelian as $p): ?>
                        <option value="<?= e($p['pembelian_id']) ?>"><?= e($p['pembelian_id']) ?> - <?= e($p['nama_pemasok']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="bahan_id" required>
                    <option value="">Pilih bahan</option>
                    <?php foreach ($daftar_bahan as $b): ?>
                        <option value="<?= e($b['bahan_id']) ?>"><?= e($b['nama_bahan']) ?> (<?= e($b['satuan']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="jumlah" min="1" placeholder="Jumlah" required>
                <input type="number" name="harga" min="0" placeholder="Harga satuan (Rp)" required>
                <button type="submit" name="submit_dbeli" class="tombol">Tambah bahan</button>
            </form>
        </section>

        <?php if ($edit_dbeli): ?>
        <section class="kotak kotak-edit">
            <h3>Edit rincian: <?= e($edit_dbeli['pembelian_id']) ?> - <?= e($edit_dbeli['nama_bahan']) ?></h3>
            <form method="POST" action="#dpembelian" class="form-baris">
                <input type="hidden" name="pembelian_id" value="<?= e($edit_dbeli['pembelian_id']) ?>">
                <input type="hidden" name="bahan_id" value="<?= e($edit_dbeli['bahan_id']) ?>">
                <input type="number" name="jumlah" min="1" value="<?= e($edit_dbeli['jumlah']) ?>" required>
                <input type="number" name="harga" min="0" value="<?= e($edit_dbeli['harga_satuan']) ?>" required>
                <button type="submit" name="update_dbeli" class="tombol">Simpan perubahan</button>
                <a href="/#dpembelian" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Rincian per pengadaan</h3>
                <input class="cari" data-tabel="tabel-dbeli" placeholder="Cari pengadaan atau bahan..." aria-label="Cari rincian pengadaan">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-dbeli">
                    <tr><th>Pengadaan</th><th>Tanggal</th><th>Pemasok</th><th>Bahan</th><th>Jumlah</th><th>Harga</th><th>Subtotal</th><th>Aksi</th></tr>
                    <?php if (!$daftar_dbeli): ?>
                        <tr><td colspan="8" class="kosong">Belum ada rincian pengadaan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_dbeli as $row): ?>
                    <tr>
                        <td><?= e($row['pembelian_id']) ?></td>
                        <td><?= e($row['tanggal_pembelian']) ?></td>
                        <td><?= e($row['nama_pemasok']) ?></td>
                        <td><?= e($row['nama_bahan']) ?></td>
                        <td><?= e($row['jumlah']) ?> <?= e($row['satuan']) ?></td>
                        <td><?= rupiah($row['harga_satuan']) ?></td>
                        <td><?= rupiah($row['subtotal']) ?></td>
                        <td class="aksi">
                            <a href="?edit_dbeli=<?= urlencode($row['pembelian_id']) ?>&bahan=<?= urlencode($row['bahan_id']) ?>#dpembelian">Edit</a>
                            <form method="POST" action="#dpembelian" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus ' . $row['nama_bahan'] . ' dari pengadaan ' . $row['pembelian_id'] . '? Stok bahan akan dikurangi.') ?>">
                                <input type="hidden" name="pembelian_id" value="<?= e($row['pembelian_id']) ?>">
                                <input type="hidden" name="bahan_id" value="<?= e($row['bahan_id']) ?>">
                                <input type="hidden" name="delete_dbeli" value="1">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= KARYAWAN ================= -->
    <div class="bagian" id="karyawan">
        <h2>Karyawan</h2>

        <section class="kotak">
            <h3>Tambah karyawan baru</h3>
            <form method="POST" action="#karyawan" class="form-baris">
                <input type="text" name="karyawan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'karyawan', 'karyawan_id', 'KRY-', 3)) ?>" required>
                <input type="text" name="nama" maxlength="50" placeholder="Nama karyawan" required>
                <input type="text" name="telp" maxlength="15" placeholder="No. telepon" required>
                <input type="text" name="peran" maxlength="30" list="daftar-peran" placeholder="Peran (mis. Kurir)" required>
                <input type="text" name="cabang" maxlength="30" placeholder="Cabang" required>
                <input type="number" name="gaji" min="0" placeholder="Gaji pokok (Rp)" required>
                <button type="submit" name="submit_karyawan" class="tombol">Simpan karyawan</button>
            </form>
        </section>

        <?php if ($edit_karyawan): ?>
        <section class="kotak kotak-edit">
            <h3>Edit karyawan <?= e($edit_karyawan['karyawan_id']) ?></h3>
            <form method="POST" action="#karyawan" class="form-baris">
                <input type="hidden" name="karyawan_id" value="<?= e($edit_karyawan['karyawan_id']) ?>">
                <input type="text" name="nama" maxlength="50" value="<?= e($edit_karyawan['nama_karyawan']) ?>" required>
                <input type="text" name="telp" maxlength="15" value="<?= e($edit_karyawan['no_telp_kary']) ?>" required>
                <input type="text" name="peran" maxlength="30" list="daftar-peran" value="<?= e($edit_karyawan['peran']) ?>" required>
                <input type="text" name="cabang" maxlength="30" value="<?= e($edit_karyawan['cabang']) ?>" required>
                <input type="number" name="gaji" min="0" value="<?= e($edit_karyawan['gaji_pokok']) ?>" required>
                <button type="submit" name="update_karyawan" class="tombol">Simpan perubahan</button>
                <a href="/#karyawan" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Daftar karyawan</h3>
                <input class="cari" data-tabel="tabel-karyawan" placeholder="Cari karyawan, peran, cabang..." aria-label="Cari karyawan">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-karyawan">
                    <tr><th>ID</th><th>Nama</th><th>No. Telepon</th><th>Peran</th><th>Cabang</th><th>Gaji Pokok</th><th>Aksi</th></tr>
                    <?php if (!$daftar_karyawan): ?>
                        <tr><td colspan="7" class="kosong">Belum ada karyawan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_karyawan as $row): ?>
                    <tr>
                        <td><?= e($row['karyawan_id']) ?></td>
                        <td><?= e($row['nama_karyawan']) ?></td>
                        <td><?= e($row['no_telp_kary']) ?></td>
                        <td><?= e($row['peran']) ?></td>
                        <td><?= e($row['cabang']) ?></td>
                        <td><?= rupiah($row['gaji_pokok']) ?></td>
                        <td class="aksi">
                            <a href="?edit_karyawan=<?= urlencode($row['karyawan_id']) ?>#karyawan">Edit</a>
                            <form method="POST" action="#karyawan" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus karyawan ' . $row['nama_karyawan'] . '?') ?>">
                                <input type="hidden" name="delete_karyawan" value="<?= e($row['karyawan_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

    <!-- ================= PENGGAJIAN ================= -->
    <div class="bagian" id="gaji">
        <h2>Penggajian &amp; Bonus</h2>

        <section class="kotak">
            <h3>Catat gaji bulanan (total = gaji pokok + bonus)</h3>
            <form method="POST" action="#gaji" class="form-baris">
                <select name="karyawan_id" required>
                    <option value="">Pilih karyawan</option>
                    <?php foreach ($daftar_karyawan as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>"><?= e($k['nama_karyawan']) ?> - <?= e($k['peran']) ?> (<?= rupiah($k['gaji_pokok']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <select name="bulan"><?php opsi($daftar_bulan, $daftar_bulan[(int) date('n') - 1]); ?></select>
                <input type="number" name="tahun" min="2000" max="2100" value="<?= date('Y') ?>" required>
                <input type="number" name="bonus" min="0" placeholder="Bonus (Rp)">
                <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
                <button type="submit" name="submit_gaji" class="tombol">Simpan gaji</button>
            </form>
        </section>

        <?php if ($edit_gaji): ?>
        <section class="kotak kotak-edit">
            <h3>Edit gaji: <?= e($edit_gaji['nama_karyawan']) ?> - <?= e($edit_gaji['periode']) ?></h3>
            <form method="POST" action="#gaji" class="form-baris">
                <input type="hidden" name="penggajian_id" value="<?= e($edit_gaji['penggajian_id']) ?>">
                <input type="number" name="bonus" min="0" value="<?= e($edit_gaji['bonus']) ?>" placeholder="Bonus (Rp)">
                <input type="date" name="tgl" value="<?= e($edit_gaji['tanggal_bayar']) ?>" required>
                <button type="submit" name="update_gaji" class="tombol">Simpan perubahan</button>
                <a href="/#gaji" class="batal">Batal</a>
            </form>
        </section>
        <?php endif; ?>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Riwayat penggajian</h3>
                <input class="cari" data-tabel="tabel-gaji" placeholder="Cari karyawan atau periode..." aria-label="Cari penggajian">
            </div>
            <div class="tabel-wrap">
                <table id="tabel-gaji">
                    <tr><th>ID</th><th>Karyawan</th><th>Periode</th><th>Gaji Pokok</th><th>Bonus</th><th>Total Gaji</th><th>Tgl Bayar</th><th>Aksi</th></tr>
                    <?php if (!$daftar_gaji): ?>
                        <tr><td colspan="8" class="kosong">Belum ada data penggajian.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daftar_gaji as $row): ?>
                    <tr>
                        <td><?= e($row['penggajian_id']) ?></td>
                        <td><?= e($row['nama_karyawan']) ?></td>
                        <td><?= e($row['periode']) ?></td>
                        <td><?= rupiah($row['gaji_pokok']) ?></td>
                        <td><?= rupiah($row['bonus']) ?></td>
                        <td><?= rupiah($row['total_gaji']) ?></td>
                        <td><?= e($row['tanggal_bayar']) ?></td>
                        <td class="aksi">
                            <a href="?edit_gaji=<?= urlencode($row['penggajian_id']) ?>#gaji">Edit</a>
                            <form method="POST" action="#gaji" onsubmit="return konfirmasiHapus(this)"
                                  data-pesan="<?= e('Yakin ingin menghapus gaji ' . $row['nama_karyawan'] . ' periode ' . $row['periode'] . '?') ?>">
                                <input type="hidden" name="delete_gaji" value="<?= e($row['penggajian_id']) ?>">
                                <button type="submit" class="tombol-hapus">Hapus</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>

</main>

<script>
// 1. Konfirmasi hapus: teks diambil dari atribut data-pesan (dibaca sebagai teks biasa, bukan kode)
function konfirmasiHapus(form) {
    return confirm(form.dataset.pesan);
}

// 2. Pencarian tabel (tabel pesanan ditangani terpisah supaya jalan bersama filter status)
document.querySelectorAll('.cari').forEach(function (kotak) {
    kotak.addEventListener('input', function () {
        if (kotak.dataset.tabel === 'tabel-pesanan') {
            terapkanFilterPesanan();
            return;
        }
        var kata = kotak.value.toLowerCase();
        document.querySelectorAll('#' + kotak.dataset.tabel + ' tr').forEach(function (tr, i) {
            if (i === 0) return;  // baris judul jangan disembunyikan
            tr.style.display = tr.textContent.toLowerCase().includes(kata) ? '' : 'none';
        });
    });
});

// 3. Filter status + pencarian pada tabel pesanan: satu fungsi yang mengecek keduanya
var kategoriAktif = 'semua';

function terapkanFilterPesanan() {
    var kata = document.querySelector('[data-tabel="tabel-pesanan"]').value.toLowerCase();
    document.querySelectorAll('#tabel-pesanan tr').forEach(function (tr, i) {
        if (i === 0) return;
        var cocokGrup = (kategoriAktif === 'semua' || tr.dataset.grup === kategoriAktif);
        var cocokKata = tr.textContent.toLowerCase().includes(kata);
        tr.style.display = (cocokGrup && cocokKata) ? '' : 'none';
    });
}

function filterPesanan(kategori) {
    kategoriAktif = kategori;
    document.querySelectorAll('.btn-filter').forEach(function (b) { b.classList.remove('aktif'); });
    document.getElementById('flt-' + kategori).classList.add('aktif');
    terapkanFilterPesanan();
    document.getElementById('pesanan').scrollIntoView();
}

// 4. Kunci input Berat atau Jumlah sesuai jenis layanan (Kiloan vs Satuan)
function aturInputLayanan() {
    var pilihan = document.getElementById('pilih-layanan');
    var jenis   = pilihan.options[pilihan.selectedIndex].getAttribute('data-jenis');
    var berat   = document.getElementById('input-berat');
    var jumlah  = document.getElementById('input-jumlah');
    var harga   = document.getElementById('input-harga');

    // Kiloan: harga dikunci dan diisi otomatis dengan harga paket. Satuan: harga boleh diubah.
    harga.disabled = (jenis === 'Kiloan');
    harga.value    = (jenis === 'Kiloan') ? parseInt(pilihan.options[pilihan.selectedIndex].getAttribute('data-harga')) : '';

    berat.disabled  = (jenis === 'Satuan');
    jumlah.disabled = (jenis === 'Kiloan');
    berat.required  = (jenis === 'Kiloan');
    jumlah.required = (jenis === 'Satuan');
    if (berat.disabled)  berat.value  = '';
    if (jumlah.disabled) jumlah.value = '';
}
aturInputLayanan();  // jalankan sekali saat halaman dimuat

// 6. Form pembayaran: jumlah bayar otomatis terisi total tagihan pesanan yang dipilih
document.getElementById('pilih-bayar').addEventListener('change', function () {
    var total = this.options[this.selectedIndex].getAttribute('data-total');
    document.getElementById('input-bayar').value = total ? total : '';
});

// 5. Menu sidebar aktif mengikuti bagian yang sedang dilihat
var menu = document.querySelectorAll('.menu-link');
var pengamat = new IntersectionObserver(function (daftar) {
    daftar.forEach(function (item) {
        if (item.isIntersecting) {
            menu.forEach(function (l) {
                l.classList.toggle('aktif', l.getAttribute('href') === '#' + item.target.id);
            });
        }
    });
}, { rootMargin: '-30% 0px -60% 0px' });
document.querySelectorAll('.bagian').forEach(function (b) { pengamat.observe(b); });
</script>
</body>
</html>
