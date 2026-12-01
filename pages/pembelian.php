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

        if ($result) flash('sukses', 'Pengadaan baru berhasil dibuat! Tambahkan bahan lewat tombol + Item.');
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
$prefill_pemasok = isset($_GET['pemasok_id']) ? trim($_GET['pemasok_id']) : '';

$daftar_pemasok = pg_fetch_all(pg_query($conn, "SELECT pemasok_id, nama_pemasok FROM pemasok ORDER BY nama_pemasok")) ?: array();
$daftar_pembelian = pg_fetch_all(pg_query($conn,
    "SELECT pb.*, ps.nama_pemasok,
            COALESCE(d.jml_item, 0) AS jml_item
     FROM pembelian_bahan pb
     JOIN pemasok ps ON ps.pemasok_id = pb.pemasok_id
     LEFT JOIN (
         SELECT pembelian_id, COUNT(*) AS jml_item
         FROM detail_pembelian
         GROUP BY pembelian_id
     ) d ON d.pembelian_id = pb.pembelian_id
     ORDER BY pb.tanggal_pembelian DESC, pb.pembelian_id DESC")) ?: array();

$total_pengadaan = 0;
$total_item_dibeli = 0;
foreach ($daftar_pembelian as $pb) {
    $total_pengadaan += (int) $pb['total_harga'];
    $total_item_dibeli += (int) $pb['jml_item'];
}

$buka_tambah = !$edit_pembelian && panel_tambah_terbuka(array('pemasok_id'));
$aksi_header = $edit_pembelian
    ? '<a href="?page=pembelian" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Buat Pengadaan</button>';

render_header('Pengadaan Bahan', 'pembelian', array(
    'subjudul'    => 'Catat transaksi pembelian bahan baku dari pemasok dan kelola rincian barangnya.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Pengadaan</span>
        <b><?= count($daftar_pembelian) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Baris Item</span>
        <b><?= $total_item_dibeli ?></b>
    </div>
    <div class="stat-item">
        <span>Total Pengeluaran Bahan</span>
        <b><?= rupiah($total_pengadaan) ?></b>
    </div>
</div>

<?php if ($edit_pembelian): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Pengadaan <span class="kode"><?= e($edit_pembelian['pembelian_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=pembelian">
        <input type="hidden" name="pembelian_id" value="<?= e($edit_pembelian['pembelian_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-pb-pms">Pemasok</label>
                <select id="edit-pb-pms" name="pemasok_id" required>
                    <?php foreach ($daftar_pemasok as $p): ?>
                        <option value="<?= e($p['pemasok_id']) ?>" <?= ($p['pemasok_id'] == $edit_pembelian['pemasok_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pemasok']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="edit-pb-tgl">Tanggal Pembelian</label>
                <input id="edit-pb-tgl" type="date" name="tgl" value="<?= e($edit_pembelian['tanggal_pembelian']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_pembelian" class="tombol">Simpan Perubahan</button>
            <a href="?page=pembelian" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Buat Pengadaan Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=pembelian">
        <div class="form-grid">
            <div class="field">
                <label for="add-pb-id">ID Pengadaan</label>
                <input id="add-pb-id" type="text" name="pembelian_id" maxlength="20" value="<?= e(id_berikutnya($conn, 'pembelian_bahan', 'pembelian_id', 'PB-' . date('Ym'), 2)) ?>" required>
            </div>
            <div class="field">
                <label for="add-pb-pms">Pemasok</label>
                <select id="add-pb-pms" name="pemasok_id" required>
                    <option value="">Pilih pemasok...</option>
                    <?php foreach ($daftar_pemasok as $p): ?>
                        <option value="<?= e($p['pemasok_id']) ?>" <?= ($prefill_pemasok === $p['pemasok_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pemasok']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-pb-tgl">Tanggal Pembelian</label>
                <input id="add-pb-tgl" type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_pembelian" class="tombol">Buat Pengadaan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Pengadaan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-pembelian"><?= count($daftar_pembelian) ?> data</span>
        </div>
        <div class="cari-wrap">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input class="cari cari-ikon" data-tabel="tabel-pembelian" placeholder="Cari ID pengadaan atau pemasok..." aria-label="Cari pengadaan">
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-pembelian">
            <tr><th>ID Pengadaan</th><th>Tanggal</th><th>Pemasok</th><th class="angka">Rincian</th><th class="angka">Total Harga</th><th>Aksi</th></tr>
            <?php if (!$daftar_pembelian): ?>
                <tr><td colspan="6" class="kosong">Belum ada pengadaan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_pembelian as $row): ?>
            <tr data-row="1">
                <td><a href="?page=dpembelian&amp;pembelian_id=<?= urlencode($row['pembelian_id']) ?>" class="tautan-halus"><?= e($row['pembelian_id']) ?></a></td>
                <td><?= e($row['tanggal_pembelian']) ?></td>
                <td><strong><?= e($row['nama_pemasok']) ?></strong></td>
                <td class="angka"><span class="badge-jenis badge-netral"><?= (int) $row['jml_item'] ?> item</span></td>
                <td class="angka"><strong><?= rupiah($row['total_harga']) ?></strong></td>
                <td class="aksi">
                    <a href="?page=dpembelian&amp;pembelian_id=<?= urlencode($row['pembelian_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Tambah bahan ke pengadaan ini">+ Item</a>
                    <a href="?page=pembelian&amp;edit_pembelian=<?= urlencode($row['pembelian_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=pembelian" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Hapus pengadaan ' . $row['pembelian_id'] . '? Rinciannya ikut terhapus dan stok bahan akan dikurangi.') ?>">
                        <input type="hidden" name="delete_pembelian" value="<?= e($row['pembelian_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="6" class="kosong">Tidak ada pengadaan yang cocok dengan pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
