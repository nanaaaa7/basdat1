<?php
// ==========================================
// HALAMAN CRUD TABEL AMBIL_ANTAR (JADWAL JEMPUT/ANTAR + KURIR)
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

$daftar_kurir = pg_fetch_all(pg_query($conn,
    "SELECT karyawan_id, nama_karyawan, cabang FROM karyawan WHERE peran = 'Kurir' ORDER BY karyawan_id")) ?: array();

$pesanan_belum_antar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan
     FROM pesanan p JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     WHERE NOT EXISTS (SELECT 1 FROM ambil_antar a WHERE a.pesanan_id = p.pesanan_id)
     ORDER BY p.nomor_nota")) ?: array();

$daftar_antar = pg_fetch_all(pg_query($conn,
    "SELECT a.*, p.nomor_nota, pl.nama_pelanggan, k.nama_karyawan
     FROM ambil_antar a
     JOIN pesanan p    ON p.pesanan_id = a.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN karyawan k   ON k.karyawan_id = a.karyawan_id
     ORDER BY a.waktu_penjemputan DESC, a.ambil_antar_id DESC")) ?: array();

render_header('Jadwal Ambil & Antar', 'antar');
?>

<section class="kotak">
    <h3>Jadwalkan penjemputan / pengantaran</h3>
    <form method="POST" action="?page=antar" class="form-baris">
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
    <form method="POST" action="?page=antar" class="form-baris">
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
        <a href="?page=antar" class="batal">Batal</a>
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
                    <a href="?page=antar&amp;edit_antar=<?= urlencode($row['ambil_antar_id']) ?>">Edit</a>
                    <form method="POST" action="?page=antar" onsubmit="return konfirmasiHapus(this)"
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

<?php render_footer(); ?>
