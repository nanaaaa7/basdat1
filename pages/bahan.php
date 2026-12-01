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
$daftar_bahan = pg_fetch_all(pg_query($conn, "SELECT * FROM bahan ORDER BY stok ASC, bahan_id ASC")) ?: array();

$jml_menipis = 0;
$jml_aman = 0;
foreach ($daftar_bahan as $b) {
    if ((int) $b['stok'] < $batas_stok_menipis) $jml_menipis++;
    else $jml_aman++;
}

$buka_tambah = !$edit_bahan && panel_tambah_terbuka();
$aksi_header = $edit_bahan
    ? '<a href="?page=bahan" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Bahan</button>';

render_header('Stok Bahan Baku', 'bahan', array(
    'subjudul'    => 'Pantau persediaan deterjen, pewangi, dan perlengkapan laundry (batas aman >= ' . $batas_stok_menipis . ').',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Jenis Bahan</span>
        <b><?= count($daftar_bahan) ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Kondisi Aman</span>
        <b><?= $jml_aman ?></b>
    </div>
    <div class="stat-item <?= $jml_menipis > 0 ? 'stat-aksen-bahaya' : '' ?>">
        <span>Stok Menipis (&lt; <?= $batas_stok_menipis ?>)</span>
        <b><?= $jml_menipis ?></b>
    </div>
</div>

<?php if ($edit_bahan): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Bahan <span class="kode"><?= e($edit_bahan['bahan_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=bahan">
        <input type="hidden" name="bahan_id" value="<?= e($edit_bahan['bahan_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-bhn-nama">Nama Bahan</label>
                <input id="edit-bhn-nama" type="text" name="nama" maxlength="50" value="<?= e($edit_bahan['nama_bahan']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-bhn-satuan">Satuan</label>
                <input id="edit-bhn-satuan" type="text" name="satuan" maxlength="20" value="<?= e($edit_bahan['satuan']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-bhn-stok">Jumlah Stok</label>
                <input id="edit-bhn-stok" type="number" name="stok" min="0" value="<?= e($edit_bahan['stok']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_bahan" class="tombol">Simpan Perubahan</button>
            <a href="?page=bahan" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Bahan Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=bahan">
        <div class="form-grid">
            <div class="field">
                <label for="add-bhn-id">ID Bahan</label>
                <input id="add-bhn-id" type="text" name="bahan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'bahan', 'bahan_id', 'BHN-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-bhn-nama">Nama Bahan</label>
                <input id="add-bhn-nama" type="text" name="nama" maxlength="50" placeholder="Mis. Deterjen Cair" required>
            </div>
            <div class="field">
                <label for="add-bhn-satuan">Satuan</label>
                <input id="add-bhn-satuan" type="text" name="satuan" maxlength="20" placeholder="Mis. Jerigen 5L" required>
            </div>
            <div class="field">
                <label for="add-bhn-stok">Stok Awal</label>
                <input id="add-bhn-stok" type="number" name="stok" min="0" placeholder="0" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_bahan" class="tombol">Simpan Bahan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Stok Bahan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-bahan"><?= count($daftar_bahan) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-bahan" data-filter="semua">Semua</button>
            <button type="button" class="btn-filter" data-tabel="tabel-bahan" data-filter="menipis">Menipis</button>
            <button type="button" class="btn-filter" data-tabel="tabel-bahan" data-filter="aman">Aman</button>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-bahan" placeholder="Cari nama atau satuan bahan..." aria-label="Cari bahan">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-bahan">
            <tr><th>ID</th><th>Nama Bahan</th><th>Satuan</th><th class="angka">Stok</th><th>Kondisi</th><th>Aksi</th></tr>
            <?php if (!$daftar_bahan): ?>
                <tr><td colspan="6" class="kosong">Belum ada data bahan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_bahan as $row):
                $menipis = ((int) $row['stok'] < $batas_stok_menipis);
                $ket     = $menipis ? 'Menipis' : 'Aman';
            ?>
            <tr data-row="1" data-filter="<?= strtolower($ket) ?>">
                <td><span class="kode"><?= e($row['bahan_id']) ?></span></td>
                <td><strong><?= e($row['nama_bahan']) ?></strong></td>
                <td><?= e($row['satuan']) ?></td>
                <td class="angka"><strong><?= e($row['stok']) ?></strong></td>
                <td><span class="badge-jenis <?= kelas_badge_status($ket) ?>"><?= $ket ?></span></td>
                <td class="aksi">
                    <a href="?page=dpembelian&amp;bahan_id=<?= urlencode($row['bahan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Restock lewat rincian pengadaan">+ Beli</a>
                    <a href="?page=bahan&amp;edit_bahan=<?= urlencode($row['bahan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=bahan" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus bahan ' . $row['nama_bahan'] . '?') ?>">
                        <input type="hidden" name="delete_bahan" value="<?= e($row['bahan_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="6" class="kosong">Tidak ada bahan yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
