<?php
// ==========================================
// HALAMAN CRUD TABEL PEMBAYARAN
// (satu pesanan = satu pembayaran; status Lunas/Kurang/Belum Bayar dihitung saat ditampilkan)
// ==========================================

if (isset($_POST['submit_bayar'])) {
    $id      = trim($_POST['pembayaran_id']);
    $pesanan = $_POST['pesanan_id'];
    $tgl     = $_POST['tgl'];
    $jumlah  = trim($_POST['jumlah']);
    $metode  = $_POST['metode'];

    if (!($id && $pesanan && $tgl && $jumlah !== '' && in_array($metode, $daftar_metode))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $jumlah < 0) {
        flash('gagal', 'Jumlah bayar tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO pembayaran (pembayaran_id, pesanan_id, tanggal_bayar, jumlah_bayar, metode_bayar) VALUES ($1, $2, $3, $4, $5)",
            array($id, $pesanan, $tgl, (int) $jumlah, $metode));

        if ($result) flash('sukses', 'Pembayaran berhasil dicatat!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID '$id' sudah dipakai, atau pesanan ini sudah punya pembayaran. Gunakan tombol Edit."));
    }
    kembali('bayar');
}

if (isset($_POST['update_bayar'])) {
    $id     = $_POST['pembayaran_id'];
    $tgl    = $_POST['tgl'];
    $jumlah = trim($_POST['jumlah']);
    $metode = $_POST['metode'];

    if (!($id && $tgl && $jumlah !== '' && in_array($metode, $daftar_metode))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif ((int) $jumlah < 0) {
        flash('gagal', 'Jumlah bayar tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pembayaran SET tanggal_bayar = $1, jumlah_bayar = $2, metode_bayar = $3 WHERE pembayaran_id = $4",
            array($tgl, (int) $jumlah, $metode, $id));

        if ($result) flash('sukses', 'Pembayaran berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui pembayaran.');
    }
    kembali('bayar');
}

if (isset($_POST['delete_bayar'])) {
    hapus_baris($conn, 'pembayaran', 'pembayaran_id', $_POST['delete_bayar'], 'Pembayaran');
    kembali('bayar');
}

$edit_bayar = isset($_GET['edit_bayar']) ? ambil_satu($conn, 'pembayaran', 'pembayaran_id', $_GET['edit_bayar']) : null;

$daftar_bayar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, p.total_tagihan, pl.nama_pelanggan,
            b.pembayaran_id, b.tanggal_bayar, b.jumlah_bayar, b.metode_bayar
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     LEFT JOIN pembayaran b ON b.pesanan_id = p.pesanan_id
     ORDER BY p.nomor_nota")) ?: array();

$pesanan_belum_bayar = array();
foreach ($daftar_bayar as $b) {
    if (!$b['pembayaran_id']) $pesanan_belum_bayar[] = $b;
}

$rekap_bayar = pg_fetch_all(pg_query($conn,
    "SELECT metode_bayar, COUNT(*) AS jumlah_transaksi, SUM(jumlah_bayar) AS total
     FROM pembayaran GROUP BY metode_bayar ORDER BY total DESC")) ?: array();
$total_semua_bayar = 0;
foreach ($rekap_bayar as $r) { $total_semua_bayar += $r['total']; }

render_header('Pembayaran', 'bayar');
?>

<section class="kotak">
    <h3>Catat pembayaran</h3>
    <form method="POST" action="?page=bayar" class="form-baris">
        <input type="text" name="pembayaran_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pembayaran', 'pembayaran_id', 'BYR-', 3)) ?>" required>
        <select name="pesanan_id" id="pilih-bayar" required>
            <option value="">Pilih nota (belum dibayar)</option>
            <?php foreach ($pesanan_belum_bayar as $p): ?>
                <option value="<?= e($p['pesanan_id']) ?>" data-total="<?= e($p['total_tagihan']) ?>">
                    <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?> (<?= rupiah($p['total_tagihan']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
        <input type="number" name="jumlah" id="input-bayar" min="0" placeholder="Jumlah bayar" required>
        <select name="metode"><?php opsi($daftar_metode); ?></select>
        <button type="submit" name="submit_bayar" class="tombol">Simpan pembayaran</button>
    </form>
</section>

<?php if ($edit_bayar): ?>
<section class="kotak kotak-edit">
    <h3>Edit pembayaran <?= e($edit_bayar['pembayaran_id']) ?></h3>
    <form method="POST" action="?page=bayar" class="form-baris">
        <input type="hidden" name="pembayaran_id" value="<?= e($edit_bayar['pembayaran_id']) ?>">
        <input type="date" name="tgl" value="<?= e($edit_bayar['tanggal_bayar']) ?>" required>
        <input type="number" name="jumlah" min="0" value="<?= e($edit_bayar['jumlah_bayar']) ?>" required>
        <select name="metode"><?php opsi($daftar_metode, $edit_bayar['metode_bayar']); ?></select>
        <button type="submit" name="update_bayar" class="tombol">Simpan perubahan</button>
        <a href="?page=bayar" class="batal">Batal</a>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <h3>Rekap pembayaran per metode</h3>
    <div class="tabel-wrap">
        <table>
            <tr><th>Metode bayar</th><th>Jumlah transaksi</th><th>Total pembayaran</th></tr>
            <?php if (!$rekap_bayar): ?>
                <tr><td colspan="3" class="kosong">Belum ada pembayaran.</td></tr>
            <?php endif; ?>
            <?php foreach ($rekap_bayar as $r): ?>
            <tr>
                <td><?= e($r['metode_bayar']) ?></td>
                <td><?= e($r['jumlah_transaksi']) ?></td>
                <td><?= rupiah($r['total']) ?></td>
            </tr>
            <?php endforeach; ?>
            <tr><th>Total</th><th></th><th><?= rupiah($total_semua_bayar) ?></th></tr>
        </table>
    </div>
</section>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Status pembayaran per pesanan</h3>
        <input class="cari" data-tabel="tabel-bayar" placeholder="Cari nota, pelanggan, metode..." aria-label="Cari pembayaran">
    </div>
    <div class="tabel-wrap">
        <table id="tabel-bayar">
            <tr><th>Nota</th><th>Pelanggan</th><th>Tagihan</th><th>Dibayar</th><th>Metode</th><th>Tgl Bayar</th><th>Status</th><th>Aksi</th></tr>
            <?php if (!$daftar_bayar): ?>
                <tr><td colspan="8" class="kosong">Belum ada pesanan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_bayar as $row):
                if (!$row['pembayaran_id'])                            $status_bayar = 'Belum Bayar';
                elseif ($row['jumlah_bayar'] >= $row['total_tagihan']) $status_bayar = 'Lunas';
                else                                                   $status_bayar = 'Kurang Bayar';
            ?>
            <tr>
                <td><?= e($row['nomor_nota']) ?></td>
                <td><?= e($row['nama_pelanggan']) ?></td>
                <td><?= rupiah($row['total_tagihan']) ?></td>
                <td><?= $row['pembayaran_id'] ? rupiah($row['jumlah_bayar']) : '-' ?></td>
                <td><?= $row['pembayaran_id'] ? e($row['metode_bayar']) : '-' ?></td>
                <td><?= $row['pembayaran_id'] ? e($row['tanggal_bayar']) : '-' ?></td>
                <td><span class="badge-jenis <?= ($status_bayar == 'Lunas') ? 'badge-satuan' : 'badge-kiloan' ?>"><?= e($status_bayar) ?></span></td>
                <td class="aksi">
                    <?php if ($row['pembayaran_id']): ?>
                        <a href="?page=bayar&amp;edit_bayar=<?= urlencode($row['pembayaran_id']) ?>">Edit</a>
                        <form method="POST" action="?page=bayar" onsubmit="return konfirmasiHapus(this)"
                              data-pesan="<?= e('Yakin ingin menghapus pembayaran nota ' . $row['nomor_nota'] . '?') ?>">
                            <input type="hidden" name="delete_bayar" value="<?= e($row['pembayaran_id']) ?>">
                            <button type="submit" class="tombol-hapus">Hapus</button>
                        </form>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</section>

<?php
$skrip_bayar = '<script>
document.getElementById("pilih-bayar").addEventListener("change", function () {
    var total = this.options[this.selectedIndex].getAttribute("data-total");
    document.getElementById("input-bayar").value = total ? total : "";
});
</script>';

render_footer($skrip_bayar);
?>
