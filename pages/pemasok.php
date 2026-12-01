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
$daftar_pemasok = pg_fetch_all(pg_query($conn,
    "SELECT ps.*,
            COUNT(pb.pembelian_id) AS jml_pengadaan,
            COALESCE(SUM(pb.total_harga), 0) AS total_belanja
     FROM pemasok ps
     LEFT JOIN pembelian_bahan pb ON pb.pemasok_id = ps.pemasok_id
     GROUP BY ps.pemasok_id, ps.nama_pemasok, ps.jenis_pasokan, ps.no_telp_pemasok, ps.alamat_pemasok
     ORDER BY ps.pemasok_id")) ?: array();

$total_transaksi_pms = 0;
$total_belanja_pms = 0;
foreach ($daftar_pemasok as $p) {
    $total_transaksi_pms += (int) $p['jml_pengadaan'];
    $total_belanja_pms += (int) $p['total_belanja'];
}

$buka_tambah = !$edit_pemasok && panel_tambah_terbuka();
$aksi_header = $edit_pemasok
    ? '<a href="?page=pemasok" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Pemasok</button>';

render_header('Pemasok', 'pemasok', array(
    'subjudul'    => 'Kelola data supplier bahan laundry, jenis pasokan, dan total transaksi pengadaan.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Pemasok</span>
        <b><?= count($daftar_pemasok) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Transaksi Pengadaan</span>
        <b><?= $total_transaksi_pms ?></b>
    </div>
    <div class="stat-item">
        <span>Total Nilai Belanja</span>
        <b><?= rupiah($total_belanja_pms) ?></b>
    </div>
</div>

<?php if ($edit_pemasok): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Pemasok <span class="kode"><?= e($edit_pemasok['pemasok_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=pemasok">
        <input type="hidden" name="pemasok_id" value="<?= e($edit_pemasok['pemasok_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-pms-nama">Nama Pemasok</label>
                <input id="edit-pms-nama" type="text" name="nama" maxlength="50" value="<?= e($edit_pemasok['nama_pemasok']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-pms-jenis">Jenis Pasokan</label>
                <input id="edit-pms-jenis" type="text" name="jenis" maxlength="40" value="<?= e($edit_pemasok['jenis_pasokan']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-pms-telp">No. Telepon</label>
                <input id="edit-pms-telp" type="text" name="telp" maxlength="15" value="<?= e($edit_pemasok['no_telp_pemasok']) ?>" required>
            </div>
            <div class="field lebar">
                <label for="edit-pms-alamat">Alamat Pemasok</label>
                <input id="edit-pms-alamat" type="text" name="alamat" maxlength="100" value="<?= e($edit_pemasok['alamat_pemasok']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_pemasok" class="tombol">Simpan Perubahan</button>
            <a href="?page=pemasok" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Pemasok Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=pemasok">
        <div class="form-grid">
            <div class="field">
                <label for="add-pms-id">ID Pemasok</label>
                <input id="add-pms-id" type="text" name="pemasok_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pemasok', 'pemasok_id', 'PMS-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-pms-nama">Nama Pemasok</label>
                <input id="add-pms-nama" type="text" name="nama" maxlength="50" placeholder="Mis. CV Bersih Sejahtera" required>
            </div>
            <div class="field">
                <label for="add-pms-jenis">Jenis Pasokan</label>
                <input id="add-pms-jenis" type="text" name="jenis" maxlength="40" placeholder="Mis. Deterjen & Pewangi" required>
            </div>
            <div class="field">
                <label for="add-pms-telp">No. Telepon (8-15 digit)</label>
                <input id="add-pms-telp" type="text" name="telp" maxlength="15" placeholder="Mis. 081298765432" required>
            </div>
            <div class="field lebar">
                <label for="add-pms-alamat">Alamat Pemasok</label>
                <input id="add-pms-alamat" type="text" name="alamat" maxlength="100" placeholder="Alamat lengkap supplier" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_pemasok" class="tombol">Simpan Pemasok</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Pemasok</h3>
            <span class="jumlah-tampil" data-tabel="tabel-pemasok"><?= count($daftar_pemasok) ?> data</span>
        </div>
        <div class="cari-wrap">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input class="cari cari-ikon" data-tabel="tabel-pemasok" placeholder="Cari pemasok, jenis, alamat..." aria-label="Cari pemasok">
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-pemasok">
            <tr><th>ID</th><th>Nama Pemasok</th><th>Jenis Pasokan</th><th>Telepon &amp; Alamat</th><th class="angka">Pengadaan</th><th class="angka">Total Belanja</th><th>Aksi</th></tr>
            <?php if (!$daftar_pemasok): ?>
                <tr><td colspan="7" class="kosong">Belum ada pemasok.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_pemasok as $row): ?>
            <tr data-row="1">
                <td><span class="kode"><?= e($row['pemasok_id']) ?></span></td>
                <td><strong><?= e($row['nama_pemasok']) ?></strong></td>
                <td><span class="badge-jenis badge-ungu"><?= e($row['jenis_pasokan']) ?></span></td>
                <td>
                    <a class="tautan-telp" href="tel:<?= e($row['no_telp_pemasok']) ?>"><?= e($row['no_telp_pemasok']) ?></a>
                    <span class="sub-sel"><?= e($row['alamat_pemasok']) ?></span>
                </td>
                <td class="angka"><?= (int) $row['jml_pengadaan'] ?>x</td>
                <td class="angka"><?= rupiah($row['total_belanja']) ?></td>
                <td class="aksi">
                    <a href="?page=pembelian&amp;pemasok_id=<?= urlencode($row['pemasok_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Buat pengadaan dari pemasok ini">+ Pengadaan</a>
                    <a href="?page=pemasok&amp;edit_pemasok=<?= urlencode($row['pemasok_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=pemasok" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus pemasok ' . $row['nama_pemasok'] . '?') ?>">
                        <input type="hidden" name="delete_pemasok" value="<?= e($row['pemasok_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada pemasok yang cocok dengan pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
