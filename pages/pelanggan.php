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

// Ambil data edit & daftar Pelanggan beserta ringkasan transaksi
$edit_pelanggan = isset($_GET['edit_pelanggan']) ? ambil_satu($conn, 'pelanggan', 'pelanggan_id', $_GET['edit_pelanggan']) : null;
$daftar_pelanggan = pg_fetch_all(pg_query($conn,
    "SELECT pl.*,
            COUNT(p.pesanan_id) AS jml_pesanan,
            COALESCE(SUM(p.total_tagihan), 0) AS total_belanja
     FROM pelanggan pl
     LEFT JOIN pesanan p ON p.pelanggan_id = pl.pelanggan_id
     GROUP BY pl.pelanggan_id, pl.nama_pelanggan, pl.no_telp_plg, pl.alamat
     ORDER BY pl.pelanggan_id")) ?: array();

$pelanggan_bertransaksi = 0;
$total_omzet_pelanggan = 0;
foreach ($daftar_pelanggan as $pl) {
    if ((int) $pl['jml_pesanan'] > 0) $pelanggan_bertransaksi++;
    $total_omzet_pelanggan += (int) $pl['total_belanja'];
}

$buka_tambah = !$edit_pelanggan && panel_tambah_terbuka();
$aksi_header = $edit_pelanggan
    ? '<a href="?page=pelanggan" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Pelanggan</button>';

render_header('Pelanggan', 'pelanggan', array(
    'subjudul'    => 'Kelola data pelanggan, kontak, alamat antar-jemput, dan riwayat ordernya.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Pelanggan</span>
        <b><?= count($daftar_pelanggan) ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Pernah Memesan</span>
        <b><?= $pelanggan_bertransaksi ?></b>
    </div>
    <div class="stat-item">
        <span>Akumulasi Nilai Pesanan</span>
        <b><?= rupiah($total_omzet_pelanggan) ?></b>
    </div>
</div>

<?php if ($edit_pelanggan): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Pelanggan <span class="kode"><?= e($edit_pelanggan['pelanggan_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=pelanggan">
        <input type="hidden" name="pelanggan_id" value="<?= e($edit_pelanggan['pelanggan_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-plg-nama">Nama Lengkap</label>
                <input id="edit-plg-nama" type="text" name="nama" maxlength="50" value="<?= e($edit_pelanggan['nama_pelanggan']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-plg-telp">No. Telepon</label>
                <input id="edit-plg-telp" type="text" name="telp" maxlength="15" value="<?= e($edit_pelanggan['no_telp_plg']) ?>" required>
            </div>
            <div class="field lebar">
                <label for="edit-plg-alamat">Alamat Lengkap</label>
                <input id="edit-plg-alamat" type="text" name="alamat" maxlength="100" value="<?= e($edit_pelanggan['alamat']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_pelanggan" class="tombol">Simpan Perubahan</button>
            <a href="?page=pelanggan" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Pelanggan Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=pelanggan">
        <div class="form-grid">
            <div class="field">
                <label for="add-plg-id">ID Pelanggan</label>
                <input id="add-plg-id" type="text" name="pelanggan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pelanggan', 'pelanggan_id', 'PLG-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-plg-nama">Nama Lengkap</label>
                <input id="add-plg-nama" type="text" name="nama" maxlength="50" placeholder="Mis. Nadia Kusuma" required>
            </div>
            <div class="field">
                <label for="add-plg-telp">No. Telepon (8-15 digit)</label>
                <input id="add-plg-telp" type="text" name="telp" maxlength="15" placeholder="Mis. 081234567890" required>
            </div>
            <div class="field lebar">
                <label for="add-plg-alamat">Alamat Lengkap</label>
                <input id="add-plg-alamat" type="text" name="alamat" maxlength="100" placeholder="Alamat penjemputan / pengantaran" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_pelanggan" class="tombol">Simpan Pelanggan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Pelanggan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-pelanggan"><?= count($daftar_pelanggan) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-pelanggan" data-filter="semua">Semua</button>
            <button type="button" class="btn-filter" data-tabel="tabel-pelanggan" data-filter="bertransaksi">Pernah Pesan</button>
            <button type="button" class="btn-filter" data-tabel="tabel-pelanggan" data-filter="baru">Belum Pesan</button>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-pelanggan" placeholder="Cari nama, telepon, alamat..." aria-label="Cari pelanggan">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-pelanggan">
            <tr><th>ID</th><th>Nama Pelanggan</th><th>No. Telepon</th><th>Alamat</th><th class="angka">Pesanan</th><th class="angka">Total Belanja</th><th>Aksi</th></tr>
            <?php if (!$daftar_pelanggan): ?>
                <tr><td colspan="7" class="kosong">Belum ada pelanggan. Klik <strong>+ Tambah Pelanggan</strong> untuk menambahkan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_pelanggan as $row):
                $jml_p = (int) $row['jml_pesanan'];
                $flt   = $jml_p > 0 ? 'bertransaksi' : 'baru';
            ?>
            <tr data-row="1" data-filter="<?= $flt ?>">
                <td><span class="kode"><?= e($row['pelanggan_id']) ?></span></td>
                <td><strong><?= e($row['nama_pelanggan']) ?></strong></td>
                <td><a class="tautan-telp" href="tel:<?= e($row['no_telp_plg']) ?>"><?= e($row['no_telp_plg']) ?></a></td>
                <td><?= e($row['alamat']) ?></td>
                <td class="angka">
                    <?php if ($jml_p > 0): ?>
                        <span class="badge-jenis badge-ungu"><?= $jml_p ?> order</span>
                    <?php else: ?>
                        <span class="badge-jenis badge-netral">0</span>
                    <?php endif; ?>
                </td>
                <td class="angka"><?= rupiah($row['total_belanja']) ?></td>
                <td class="aksi">
                    <a href="?page=pesanan&amp;pelanggan_id=<?= urlencode($row['pelanggan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Buat pesanan untuk pelanggan ini">+ Pesanan</a>
                    <a href="?page=pelanggan&amp;edit_pelanggan=<?= urlencode($row['pelanggan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=pelanggan" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus pelanggan ' . $row['nama_pelanggan'] . '?') ?>">
                        <input type="hidden" name="delete_pelanggan" value="<?= e($row['pelanggan_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada pelanggan yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
