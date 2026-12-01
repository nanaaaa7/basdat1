<?php
// ==========================================
// HALAMAN CRUD TABEL DETAIL_PEMBELIAN (RINCIAN PENGADAAN)
// (kunci = pembelian_id + bahan_id)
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
    kembali('dpembelian', $pembelian ? array('pembelian_id' => $pembelian) : array());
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
        "SELECT d.*, b.nama_bahan, b.satuan FROM detail_pembelian d JOIN bahan b ON b.bahan_id = d.bahan_id
         WHERE d.pembelian_id = $1 AND d.bahan_id = $2",
        array($_GET['edit_dbeli'], $_GET['bahan']));
    $edit_dbeli = pg_fetch_assoc($res) ?: null;
}

$filter_pembelian_id = isset($_GET['pembelian_id']) ? trim($_GET['pembelian_id']) : '';
$prefill_bahan_id    = isset($_GET['bahan_id']) ? trim($_GET['bahan_id']) : '';

$daftar_pembelian = pg_fetch_all(pg_query($conn,
    "SELECT pb.pembelian_id, ps.nama_pemasok
     FROM pembelian_bahan pb JOIN pemasok ps ON ps.pemasok_id = pb.pemasok_id
     ORDER BY pb.tanggal_pembelian DESC, pb.pembelian_id DESC")) ?: array();

$daftar_bahan = pg_fetch_all(pg_query($conn, "SELECT bahan_id, nama_bahan, satuan, stok FROM bahan ORDER BY nama_bahan")) ?: array();

$sql_dbeli =
    "SELECT d.*, pb.tanggal_pembelian, ps.nama_pemasok, b.nama_bahan, b.satuan
     FROM detail_pembelian d
     JOIN pembelian_bahan pb ON pb.pembelian_id = d.pembelian_id
     JOIN pemasok ps         ON ps.pemasok_id = pb.pemasok_id
     JOIN bahan b            ON b.bahan_id = d.bahan_id";

if ($filter_pembelian_id !== '') {
    $daftar_dbeli = pg_fetch_all(pg_query_params($conn,
        $sql_dbeli . " WHERE d.pembelian_id = $1 ORDER BY b.nama_bahan",
        array($filter_pembelian_id))) ?: array();
} else {
    $daftar_dbeli = pg_fetch_all(pg_query($conn,
        $sql_dbeli . " ORDER BY pb.tanggal_pembelian DESC, d.pembelian_id DESC")) ?: array();
}

$total_unit = 0;
$total_nilai = 0;
foreach ($daftar_dbeli as $d) {
    $total_unit += (int) $d['jumlah'];
    $total_nilai += (int) $d['subtotal'];
}

$buka_tambah = !$edit_dbeli && panel_tambah_terbuka(array('pembelian_id', 'bahan_id'));
$aksi_header = $edit_dbeli
    ? '<a href="?page=dpembelian" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Bahan Pengadaan</button>';

render_header('Rincian Pengadaan', 'dpembelian', array(
    'subjudul'    => 'Tambahkan bahan yang dibeli ke transaksi pengadaan; stok bahan dan total harga diperbarui otomatis.',
    'aksi_header' => $aksi_header,
));
?>

<?php if ($filter_pembelian_id !== ''): ?>
<div class="info-banner" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <span>Menampilkan rincian pengadaan <span class="kode"><?= e($filter_pembelian_id) ?></span></span>
    <a href="?page=dpembelian" class="tombol-kecil">Tampilkan Semua Pengadaan</a>
</div>
<?php endif; ?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Baris Rincian</span>
        <b><?= count($daftar_dbeli) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Unit Masuk</span>
        <b><?= $total_unit ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Total Nilai Rincian</span>
        <b><?= rupiah($total_nilai) ?></b>
    </div>
</div>

<?php if ($edit_dbeli): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Rincian <span class="kode"><?= e($edit_dbeli['pembelian_id']) ?></span> &mdash; <?= e($edit_dbeli['nama_bahan']) ?></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=dpembelian">
        <input type="hidden" name="pembelian_id" value="<?= e($edit_dbeli['pembelian_id']) ?>">
        <input type="hidden" name="bahan_id" value="<?= e($edit_dbeli['bahan_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-db-jml">Jumlah (<?= e($edit_dbeli['satuan']) ?>)</label>
                <input id="edit-db-jml" type="number" name="jumlah" min="1" value="<?= e($edit_dbeli['jumlah']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-db-harga">Harga Satuan (Rp)</label>
                <input id="edit-db-harga" type="number" name="harga" min="0" value="<?= e($edit_dbeli['harga_satuan']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_dbeli" class="tombol">Simpan Perubahan</button>
            <a href="?page=dpembelian" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Bahan ke Pengadaan (Stok Bertambah Otomatis)</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=dpembelian">
        <div class="form-grid">
            <div class="field">
                <label for="add-db-pb">ID Pengadaan</label>
                <select id="add-db-pb" name="pembelian_id" required>
                    <option value="">Pilih pengadaan...</option>
                    <?php foreach ($daftar_pembelian as $p): ?>
                        <option value="<?= e($p['pembelian_id']) ?>" <?= ($filter_pembelian_id === $p['pembelian_id']) ? 'selected' : '' ?>>
                            <?= e($p['pembelian_id']) ?> - <?= e($p['nama_pemasok']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-db-bhn">Bahan Baku</label>
                <select id="add-db-bhn" name="bahan_id" required>
                    <option value="">Pilih bahan...</option>
                    <?php foreach ($daftar_bahan as $b): ?>
                        <option value="<?= e($b['bahan_id']) ?>" <?= ($prefill_bahan_id === $b['bahan_id']) ? 'selected' : '' ?>>
                            <?= e($b['nama_bahan']) ?> (<?= e($b['satuan']) ?> &middot; stok: <?= e($b['stok']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="db-jumlah">Jumlah</label>
                <input type="number" name="jumlah" id="db-jumlah" min="1" placeholder="Mis. 10" oninput="hitungSubtotalBeli()" required>
            </div>
            <div class="field">
                <label for="db-harga">Harga Satuan (Rp)</label>
                <input type="number" name="harga" id="db-harga" min="0" placeholder="Mis. 45000" oninput="hitungSubtotalBeli()" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_dbeli" class="tombol">Tambah Bahan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
            <div class="pratinjau-hitung" id="pratinjau-dbeli">Estimasi Subtotal: <strong>Rp 0</strong></div>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Rincian per Pengadaan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-dbeli"><?= count($daftar_dbeli) ?> data</span>
        </div>
        <div class="cari-wrap">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input class="cari cari-ikon" data-tabel="tabel-dbeli" placeholder="Cari pengadaan, pemasok, bahan..." aria-label="Cari rincian pengadaan">
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-dbeli">
            <tr><th>Pengadaan &amp; Pemasok</th><th>Tanggal</th><th>Bahan</th><th class="angka">Jumlah</th><th class="angka">Harga</th><th class="angka">Subtotal</th><th>Aksi</th></tr>
            <?php if (!$daftar_dbeli): ?>
                <tr><td colspan="7" class="kosong">Belum ada rincian pengadaan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_dbeli as $row): ?>
            <tr data-row="1">
                <td>
                    <a href="?page=dpembelian&amp;pembelian_id=<?= urlencode($row['pembelian_id']) ?>" class="tautan-halus"><?= e($row['pembelian_id']) ?></a>
                    <span class="sub-sel"><?= e($row['nama_pemasok']) ?></span>
                </td>
                <td><?= e($row['tanggal_pembelian']) ?></td>
                <td><strong><?= e($row['nama_bahan']) ?></strong></td>
                <td class="angka"><?= e($row['jumlah']) ?> <?= e($row['satuan']) ?></td>
                <td class="angka"><?= rupiah($row['harga_satuan']) ?></td>
                <td class="angka"><strong><?= rupiah($row['subtotal']) ?></strong></td>
                <td class="aksi">
                    <a href="?page=dpembelian&amp;edit_dbeli=<?= urlencode($row['pembelian_id']) ?>&amp;bahan=<?= urlencode($row['bahan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=dpembelian" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus ' . $row['nama_bahan'] . ' dari pengadaan ' . $row['pembelian_id'] . '? Stok bahan akan dikurangi.') ?>">
                        <input type="hidden" name="pembelian_id" value="<?= e($row['pembelian_id']) ?>">
                        <input type="hidden" name="bahan_id" value="<?= e($row['bahan_id']) ?>">
                        <input type="hidden" name="delete_dbeli" value="1">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada rincian pengadaan yang cocok dengan pencarian.</td></tr>
        </table>
    </div>
</section>

<?php
$skrip_dbeli = '<script>
function hitungSubtotalBeli() {
    var jmlEl = document.getElementById("db-jumlah");
    var hrgEl = document.getElementById("db-harga");
    var box   = document.getElementById("pratinjau-dbeli");
    if (!jmlEl || !hrgEl || !box) return;
    var jml = Math.max(0, parseInt(jmlEl.value || "0", 10));
    var hrg = Math.max(0, parseInt(hrgEl.value || "0", 10));
    box.innerHTML = "Estimasi Subtotal: <strong>Rp " + (jml * hrg).toLocaleString("id-ID") + "</strong>";
}
</script>';

render_footer($skrip_dbeli);
?>
