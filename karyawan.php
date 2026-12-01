<?php
// ==========================================
// HALAMAN CRUD TABEL KARYAWAN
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

$edit_karyawan   = isset($_GET['edit_karyawan']) ? ambil_satu($conn, 'karyawan', 'karyawan_id', $_GET['edit_karyawan']) : null;
$daftar_karyawan = pg_fetch_all(pg_query($conn, "SELECT * FROM karyawan ORDER BY karyawan_id")) ?: array();

render_header('Karyawan', 'karyawan');
?>

<datalist id="daftar-peran">
    <option value="Kasir"><option value="Operator Cuci"><option value="Setrika &amp; Packing"><option value="Kurir">
</datalist>

<section class="kotak">
    <h3>Tambah karyawan baru</h3>
    <form method="POST" action="?page=karyawan" class="form-baris">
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
    <form method="POST" action="?page=karyawan" class="form-baris">
        <input type="hidden" name="karyawan_id" value="<?= e($edit_karyawan['karyawan_id']) ?>">
        <input type="text" name="nama" maxlength="50" value="<?= e($edit_karyawan['nama_karyawan']) ?>" required>
        <input type="text" name="telp" maxlength="15" value="<?= e($edit_karyawan['no_telp_kary']) ?>" required>
        <input type="text" name="peran" maxlength="30" list="daftar-peran" value="<?= e($edit_karyawan['peran']) ?>" required>
        <input type="text" name="cabang" maxlength="30" value="<?= e($edit_karyawan['cabang']) ?>" required>
        <input type="number" name="gaji" min="0" value="<?= e($edit_karyawan['gaji_pokok']) ?>" required>
        <button type="submit" name="update_karyawan" class="tombol">Simpan perubahan</button>
        <a href="?page=karyawan" class="batal">Batal</a>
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
                    <a href="?page=karyawan&amp;edit_karyawan=<?= urlencode($row['karyawan_id']) ?>">Edit</a>
                    <form method="POST" action="?page=karyawan" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
