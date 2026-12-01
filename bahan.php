<?php
// ==========================================
// HALAMAN CRUD TABEL BAHAN (STOK BAHAN BAKU)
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

$edit_bahan   = isset($_GET['edit_bahan']) ? ambil_satu($conn, 'bahan', 'bahan_id', $_GET['edit_bahan']) : null;
$daftar_bahan = pg_fetch_all(pg_query($conn, "SELECT * FROM bahan ORDER BY bahan_id")) ?: array();

render_header('Stok Bahan Baku', 'bahan');
?>

<section class="kotak">
    <h3>Tambah bahan baru</h3>
    <form method="POST" action="?page=bahan" class="form-baris">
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
    <form method="POST" action="?page=bahan" class="form-baris">
        <input type="hidden" name="bahan_id" value="<?= e($edit_bahan['bahan_id']) ?>">
        <input type="text" name="nama" maxlength="50" value="<?= e($edit_bahan['nama_bahan']) ?>" required>
        <input type="text" name="satuan" maxlength="20" value="<?= e($edit_bahan['satuan']) ?>" required>
        <input type="number" name="stok" min="0" value="<?= e($edit_bahan['stok']) ?>" required>
        <button type="submit" name="update_bahan" class="tombol">Simpan perubahan</button>
        <a href="?page=bahan" class="batal">Batal</a>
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
                    <a href="?page=bahan&amp;edit_bahan=<?= urlencode($row['bahan_id']) ?>">Edit</a>
                    <form method="POST" action="?page=bahan" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
