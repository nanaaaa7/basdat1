<?php
// Selama pengembangan tampilkan semua error. Ubah display_errors ke 0 saat demo.
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();   // dipakai untuk menyimpan pesan sementara (flash) setelah redirect
include 'db.php';  // koneksi ke PostgreSQL ($conn)

$daftar_status = array('Diterima', 'Proses Cuci', 'Menunggu Setrika', 'Diantar', 'Selesai');
$status_selesai_proses = array('Diantar', 'Selesai'); // cucian sudah selesai diproses -> tanggal selesai terisi

// ==========================================
// 0. FUNGSI BANTUAN
// ==========================================
// Aman dipakai di HTML dan di atribut (mencegah XSS)
function e($teks) { return htmlspecialchars((string) $teks, ENT_QUOTES); }

function rupiah($angka) { return 'Rp ' . number_format($angka, 0, ',', '.'); }

// Simpan pesan untuk ditampilkan SETELAH redirect
function flash($tipe, $teks) { $_SESSION['flash'] = array($tipe, $teks); }

// Pindah ke halaman bersih (tanpa data POST / ?edit=...) lalu hentikan skrip
function kembali($bagian) { header("Location: index.php#$bagian"); exit; }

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
        // Harga dikosongkan = pakai harga paket dari tabel layanan
        $harga = (isset($_POST['harga']) && $_POST['harga'] !== '') ? (int) $_POST['harga'] : (int) $layanan['harga'];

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
    $harga      = (int) $_POST['harga'];
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$layanan) {
        flash('gagal', 'Layanan tidak ditemukan.');
    } else {
        $jenis = $layanan['jenis_layanan'];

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
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php
// Notifikasi melayang: tampil sekali setelah aksi, hilang sendiri
if (isset($_SESSION['flash'])) {
    list($tipe, $teks) = $_SESSION['flash'];
    unset($_SESSION['flash']);
    echo "<div class='toast $tipe' role='status'>" . e($teks) . "</div>";
}
?>

<!-- ===== SIDEBAR ===== -->
<aside class="sidebar">
    <h1>RAN Laundry</h1>
    <nav>
        <a href="#pelanggan" class="menu-link aktif">Pelanggan</a>
        <a href="#pesanan" class="menu-link">Pesanan</a>
        <a href="#detail" class="menu-link">Rincian Layanan</a>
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
                <a href="index.php#pelanggan" class="batal">Batal</a>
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
                <a href="index.php#pesanan" class="batal">Batal</a>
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
                        <option value="<?= e($l['layanan_id']) ?>" data-jenis="<?= e($l['jenis_layanan']) ?>">
                            <?= e($l['jenis_layanan']) ?> - <?= e($l['nama_layanan']) ?> (<?= rupiah($l['harga']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="berat" id="input-berat" step="0.01" min="0" placeholder="Berat (kg) jika kiloan">
                <input type="number" name="jumlah" id="input-jumlah" min="0" placeholder="Jumlah item jika satuan">
                <input type="number" name="harga" min="0" placeholder="Harga satuan (kosong = harga paket)">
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
                <input type="number" name="harga" min="0" value="<?= e($edit_detail['harga_satuan']) ?>" placeholder="Harga satuan" required>
                <button type="submit" name="update_detail" class="tombol">Simpan perubahan</button>
                <a href="index.php#detail" class="batal">Batal</a>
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

    berat.disabled  = (jenis === 'Satuan');
    jumlah.disabled = (jenis === 'Kiloan');
    berat.required  = (jenis === 'Kiloan');
    jumlah.required = (jenis === 'Satuan');
    if (berat.disabled)  berat.value  = '';
    if (jumlah.disabled) jumlah.value = '';
}
aturInputLayanan();  // jalankan sekali saat halaman dimuat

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