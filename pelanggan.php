<?php
// ==========================================
// HALAMAN CRUD TABEL PELANGGAN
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

// Ambil data edit & daftar Pelanggan
$edit_pelanggan = isset($_GET['edit_pelanggan']) ? ambil_satu($conn, 'pelanggan', 'pelanggan_id', $_GET['edit_pelanggan']) : null;
$daftar_pelanggan = pg_fetch_all(pg_query($conn, "SELECT * FROM pelanggan ORDER BY pelanggan_id")) ?: array();

render_header('Pelanggan', 'pelanggan');
?>

<section class="kotak">
    <h3>Tambah pelanggan baru</h3>
    <form method="POST" action="?page=pelanggan" class="form-baris">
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
    <form method="POST" action="?page=pelanggan" class="form-baris">
        <input type="hidden" name="pelanggan_id" value="<?= e($edit_pelanggan['pelanggan_id']) ?>">
        <input type="text" name="nama" maxlength="50" value="<?= e($edit_pelanggan['nama_pelanggan']) ?>" required>
        <input type="text" name="telp" maxlength="15" value="<?= e($edit_pelanggan['no_telp_plg']) ?>" required>
        <input type="text" name="alamat" maxlength="100" value="<?= e($edit_pelanggan['alamat']) ?>" class="lebar" required>
        <button type="submit" name="update_pelanggan" class="tombol">Simpan perubahan</button>
        <a href="?page=pelanggan" class="batal">Batal</a>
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
                    <a href="?page=pelanggan&amp;edit_pelanggan=<?= urlencode($row['pelanggan_id']) ?>">Edit</a>
                    <form method="POST" action="?page=pelanggan" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
