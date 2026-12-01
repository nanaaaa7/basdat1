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

// Update status komplain cepat langsung dari tabel
if (isset($_POST['update_status_komplain'])) {
    $id     = $_POST['komplain_id'];
    $status = $_POST['status'];
    if (!($id && in_array($status, $daftar_status_komplain))) {
        flash('gagal', 'Status komplain tidak valid.');
    } else {
        $result = pg_query_params($conn, "UPDATE komplain SET status_komplain = $1 WHERE komplain_id = $2", array($status, $id));
        if ($result) flash('sukses', 'Status komplain diubah menjadi ' . $status . '.');
        else         flash('gagal', 'Gagal memperbarui status komplain.');
    }
    kembali('komplain');
}

if (isset($_POST['delete_komplain'])) {
    hapus_baris($conn, 'komplain', 'komplain_id', $_POST['delete_komplain'], 'Komplain');
    kembali('komplain');
}

$edit_komplain = isset($_GET['edit_komplain']) ? ambil_satu($conn, 'komplain', 'komplain_id', $_GET['edit_komplain']) : null;
$prefill_pesanan = isset($_GET['pesanan_id']) ? trim($_GET['pesanan_id']) : '';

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
$jml_diterima = 0;
$jml_diproses = 0;
$jml_selesai = 0;
foreach ($daftar_komplain as $c) {
    $total_kompensasi += (int) $c['nilai_kompensasi'];
    if ($c['status_komplain'] === 'Selesai') $jml_selesai++;
    elseif ($c['status_komplain'] === 'Diproses') $jml_diproses++;
    else $jml_diterima++;
}

$buka_tambah = !$edit_komplain && panel_tambah_terbuka(array('pesanan_id'));
$aksi_header = $edit_komplain
    ? '<a href="?page=komplain" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Catat Komplain</button>';

render_header('Komplain Pelanggan', 'komplain', array(
    'subjudul'    => 'Catat keluhan pelanggan, nilai kompensasi, dan pantau penyelesaiannya.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Komplain</span>
        <b><?= count($daftar_komplain) ?></b>
    </div>
    <div class="stat-item <?= $jml_diterima > 0 ? 'stat-aksen-bahaya' : '' ?>">
        <span>Baru Diterima</span>
        <b><?= $jml_diterima ?></b>
    </div>
    <div class="stat-item stat-aksen-peringatan">
        <span>Sedang Diproses</span>
        <b><?= $jml_diproses ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Selesai</span>
        <b><?= $jml_selesai ?></b>
    </div>
    <div class="stat-item">
        <span>Total Kompensasi</span>
        <b><?= rupiah($total_kompensasi) ?></b>
    </div>
</div>

<?php if ($edit_komplain): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Komplain <span class="kode"><?= e($edit_komplain['komplain_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=komplain">
        <input type="hidden" name="komplain_id" value="<?= e($edit_komplain['komplain_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-kmp-tgl">Tanggal Komplain</label>
                <input id="edit-kmp-tgl" type="date" name="tgl" value="<?= e($edit_komplain['tanggal_komplain']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-kmp-komp">Nilai Kompensasi (Rp)</label>
                <input id="edit-kmp-komp" type="number" name="kompensasi" min="0" value="<?= e($edit_komplain['nilai_kompensasi']) ?>">
            </div>
            <div class="field">
                <label for="edit-kmp-status">Status Penanganan</label>
                <select id="edit-kmp-status" name="status"><?php opsi($daftar_status_komplain, $edit_komplain['status_komplain']); ?></select>
            </div>
            <div class="field lebar">
                <label for="edit-kmp-desk">Deskripsi Keluhan</label>
                <textarea id="edit-kmp-desk" name="deskripsi" maxlength="255" rows="2" required><?= e($edit_komplain['deskripsi']) ?></textarea>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_komplain" class="tombol">Simpan Perubahan</button>
            <a href="?page=komplain" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Catat Komplain Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=komplain">
        <div class="form-grid">
            <div class="field">
                <label for="add-kmp-id">ID Komplain</label>
                <input id="add-kmp-id" type="text" name="komplain_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'komplain', 'komplain_id', 'KMP-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-kmp-psn">Nomor Nota</label>
                <select id="add-kmp-psn" name="pesanan_id" required>
                    <option value="">Pilih nota...</option>
                    <?php foreach ($daftar_pesanan as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>" <?= ($prefill_pesanan === $p['pesanan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-kmp-tgl">Tanggal Komplain</label>
                <input id="add-kmp-tgl" type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="field">
                <label for="add-kmp-komp">Nilai Kompensasi (Rp)</label>
                <input id="add-kmp-komp" type="number" name="kompensasi" min="0" value="0">
            </div>
            <div class="field">
                <label for="add-kmp-status">Status Awal</label>
                <select id="add-kmp-status" name="status"><?php opsi($daftar_status_komplain); ?></select>
            </div>
            <div class="field lebar">
                <label for="add-kmp-desk">Deskripsi Keluhan</label>
                <textarea id="add-kmp-desk" name="deskripsi" maxlength="255" rows="2" placeholder="Jelaskan keluhan pelanggan secara singkat..." required></textarea>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_komplain" class="tombol">Simpan Komplain</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Komplain</h3>
            <span class="jumlah-tampil" data-tabel="tabel-komplain"><?= count($daftar_komplain) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-komplain" data-filter="semua">Semua</button>
            <?php foreach ($daftar_status_komplain as $st): ?>
                <button type="button" class="btn-filter" data-tabel="tabel-komplain" data-filter="kmp-<?= strtolower($st) ?>"><?= e($st) ?></button>
            <?php endforeach; ?>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-komplain" placeholder="Cari nota, pelanggan, keluhan..." aria-label="Cari komplain">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-komplain">
            <tr><th>ID &amp; Nota</th><th>Pelanggan</th><th>Tanggal</th><th>Deskripsi Keluhan</th><th class="angka">Kompensasi</th><th>Status</th><th>Aksi</th></tr>
            <?php if (!$daftar_komplain): ?>
                <tr><td colspan="7" class="kosong">Belum ada komplain tercatat.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_komplain as $row):
                $badge_kmp = ($row['status_komplain'] === 'Diterima') ? 'badge-bahaya' : kelas_badge_status($row['status_komplain']);
            ?>
            <tr data-row="1" data-filter="kmp-<?= strtolower($row['status_komplain']) ?>">
                <td>
                    <span class="kode"><?= e($row['komplain_id']) ?></span>
                    <span class="sub-sel"><?= e($row['nomor_nota']) ?></span>
                </td>
                <td><strong><?= e($row['nama_pelanggan']) ?></strong></td>
                <td><?= e($row['tanggal_komplain']) ?></td>
                <td style="max-width: 300px;"><?= e($row['deskripsi']) ?></td>
                <td class="angka"><?= rupiah($row['nilai_kompensasi']) ?></td>
                <td>
                    <form method="POST" action="?page=komplain">
                        <input type="hidden" name="komplain_id" value="<?= e($row['komplain_id']) ?>">
                        <input type="hidden" name="update_status_komplain" value="1">
                        <select name="status" class="status <?= $badge_kmp ?>" onchange="this.form.submit()" aria-label="Status komplain <?= e($row['komplain_id']) ?>">
                            <?php opsi($daftar_status_komplain, $row['status_komplain']); ?>
                        </select>
                    </form>
                </td>
                <td class="aksi">
                    <a href="?page=komplain&amp;edit_komplain=<?= urlencode($row['komplain_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=komplain" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus komplain ' . $row['komplain_id'] . '?') ?>">
                        <input type="hidden" name="delete_komplain" value="<?= e($row['komplain_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada komplain yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
