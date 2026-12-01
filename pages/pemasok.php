<?php
// ==========================================
// HALAMAN CRUD TABEL PEMASOK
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

$edit_pemasok   = isset($_GET['edit_pemasok']) ? ambil_satu($conn, 'pemasok', 'pemasok_id', $_GET['edit_pemasok']) : null;
$daftar_pemasok = pg_fetch_all(pg_query($conn, "SELECT * FROM pemasok ORDER BY pemasok_id")) ?: array();

render_header('Pemasok', 'pemasok');
?>

<section class="kotak">
    <h3>Tambah pemasok baru</h3>
    <form method="POST" action="?page=pemasok" class="form-baris">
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
    <form method="POST" action="?page=pemasok" class="form-baris">
        <input type="hidden" name="pemasok_id" value="<?= e($edit_pemasok['pemasok_id']) ?>">
        <input type="text" name="nama" maxlength="50" value="<?= e($edit_pemasok['nama_pemasok']) ?>" required>
        <input type="text" name="jenis" maxlength="40" value="<?= e($edit_pemasok['jenis_pasokan']) ?>" required>
        <input type="text" name="telp" maxlength="15" value="<?= e($edit_pemasok['no_telp_pemasok']) ?>" required>
        <input type="text" name="alamat" maxlength="100" value="<?= e($edit_pemasok['alamat_pemasok']) ?>" class="lebar" required>
        <button type="submit" name="update_pemasok" class="tombol">Simpan perubahan</button>
        <a href="?page=pemasok" class="batal">Batal</a>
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
                    <a href="?page=pemasok&amp;edit_pemasok=<?= urlencode($row['pemasok_id']) ?>">Edit</a>
                    <form method="POST" action="?page=pemasok" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
