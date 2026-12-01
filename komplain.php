<?php
// ==========================================
// HALAMAN CRUD TABEL KOMPLAIN
// ==========================================

if (isset($_POST['submit_komplain'])) {
    $id         = trim($_POST['komplain_id']);
    $pesanan    = $_POST['pesanan_id'];
    $tgl        = $_POST['tgl'];
    $deskripsi  = trim($_POST['deskripsi']);
    $kompensasi = trim($_POST['kompensasi']);
    $status     = $_POST['status'];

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
    $id         = $_POST['komplain_id'];
    $tgl        = $_POST['tgl'];
    $deskripsi  = trim($_POST['deskripsi']);
    $kompensasi = trim($_POST['kompensasi']);
    $status     = $_POST['status'];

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

$daftar_pesanan = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC")) ?: array();

$daftar_komplain = pg_fetch_all(pg_query($conn,
    "SELECT c.*, p.nomor_nota, pl.nama_pelanggan
     FROM komplain c
     JOIN pesanan p    ON p.pesanan_id = c.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY c.tanggal_komplain DESC, c.komplain_id DESC")) ?: array();
$total_kompensasi = 0;
foreach ($daftar_komplain as $c) { $total_kompensasi += $c['nilai_kompensasi']; }

render_header('Komplain Pelanggan', 'komplain');
?>

<section class="kotak">
    <h3>Catat komplain baru</h3>
    <form method="POST" action="?page=komplain" class="form-baris">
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
    <form method="POST" action="?page=komplain" class="form-baris">
        <input type="hidden" name="komplain_id" value="<?= e($edit_komplain['komplain_id']) ?>">
        <input type="date" name="tgl" value="<?= e($edit_komplain['tanggal_komplain']) ?>" required>
        <input type="number" name="kompensasi" min="0" value="<?= e($edit_komplain['nilai_kompensasi']) ?>" placeholder="Nilai kompensasi (Rp)">
        <select name="status"><?php opsi($daftar_status_komplain, $edit_komplain['status_komplain']); ?></select>
        <input type="text" name="deskripsi" maxlength="255" value="<?= e($edit_komplain['deskripsi']) ?>" class="lebar" required>
        <button type="submit" name="update_komplain" class="tombol">Simpan perubahan</button>
        <a href="?page=komplain" class="batal">Batal</a>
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
                    <a href="?page=komplain&amp;edit_komplain=<?= urlencode($row['komplain_id']) ?>">Edit</a>
                    <form method="POST" action="?page=komplain" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
