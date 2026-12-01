<?php
// ==========================================
// HALAMAN CRUD TABEL PEMBELIAN_BAHAN (PENGADAAN BAHAN)
// ==========================================

if (isset($_POST['submit_pembelian'])) {
    $id      = trim($_POST['pembelian_id']);
    $tgl     = $_POST['tgl'];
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
$daftar_pemasok = pg_fetch_all(pg_query($conn, "SELECT pemasok_id, nama_pemasok FROM pemasok ORDER BY pemasok_id")) ?: array();
$daftar_pembelian = pg_fetch_all(pg_query($conn,
    "SELECT pb.*, ps.nama_pemasok
     FROM pembelian_bahan pb JOIN pemasok ps ON ps.pemasok_id = pb.pemasok_id
     ORDER BY pb.tanggal_pembelian DESC, pb.pembelian_id DESC")) ?: array();

render_header('Pengadaan Bahan', 'pembelian');
?>

<section class="kotak">
    <h3>Buat pengadaan baru</h3>
    <form method="POST" action="?page=pembelian" class="form-baris">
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
    <form method="POST" action="?page=pembelian" class="form-baris">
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
        <a href="?page=pembelian" class="batal">Batal</a>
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
                    <a href="?page=pembelian&amp;edit_pembelian=<?= urlencode($row['pembelian_id']) ?>">Edit</a>
                    <form method="POST" action="?page=pembelian" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
