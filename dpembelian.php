<?php
// ==========================================
// HALAMAN CRUD TABEL DETAIL_PEMBELIAN (RINCIAN PENGADAAN)
// (kunci = pembelian_id + bahan_id)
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
    $edit_dbeli = pg_fetch_assoc($res) ?: null;
}

$daftar_pembelian = pg_fetch_all(pg_query($conn,
    "SELECT pb.pembelian_id, ps.nama_pemasok
     FROM pembelian_bahan pb JOIN pemasok ps ON ps.pemasok_id = pb.pemasok_id
     ORDER BY pb.tanggal_pembelian DESC, pb.pembelian_id DESC")) ?: array();

$daftar_bahan = pg_fetch_all(pg_query($conn, "SELECT bahan_id, nama_bahan, satuan FROM bahan ORDER BY bahan_id")) ?: array();

$daftar_dbeli = pg_fetch_all(pg_query($conn,
    "SELECT d.*, pb.tanggal_pembelian, ps.nama_pemasok, b.nama_bahan, b.satuan
     FROM detail_pembelian d
     JOIN pembelian_bahan pb ON pb.pembelian_id = d.pembelian_id
     JOIN pemasok ps         ON ps.pemasok_id = pb.pemasok_id
     JOIN bahan b            ON b.bahan_id = d.bahan_id
     ORDER BY pb.tanggal_pembelian DESC, d.pembelian_id DESC")) ?: array();

render_header('Rincian Pengadaan', 'dpembelian');
?>

<section class="kotak">
    <h3>Tambah bahan ke pengadaan (stok bertambah otomatis)</h3>
    <form method="POST" action="?page=dpembelian" class="form-baris">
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
    <form method="POST" action="?page=dpembelian" class="form-baris">
        <input type="hidden" name="pembelian_id" value="<?= e($edit_dbeli['pembelian_id']) ?>">
        <input type="hidden" name="bahan_id" value="<?= e($edit_dbeli['bahan_id']) ?>">
        <input type="number" name="jumlah" min="1" value="<?= e($edit_dbeli['jumlah']) ?>" required>
        <input type="number" name="harga" min="0" value="<?= e($edit_dbeli['harga_satuan']) ?>" required>
        <button type="submit" name="update_dbeli" class="tombol">Simpan perubahan</button>
        <a href="?page=dpembelian" class="batal">Batal</a>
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
                    <a href="?page=dpembelian&amp;edit_dbeli=<?= urlencode($row['pembelian_id']) ?>&amp;bahan=<?= urlencode($row['bahan_id']) ?>">Edit</a>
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
        </table>
    </div>
</section>

<?php render_footer(); ?>
