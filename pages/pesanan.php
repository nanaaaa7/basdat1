<?php
// ==========================================
// HALAMAN CRUD TABEL PESANAN
// ==========================================

// Create Pesanan
if (isset($_POST['submit_pesanan'])) {
    $id        = trim($_POST['pesanan_id']);
    $nota      = trim($_POST['nota']);
    $pelanggan = $_POST['pelanggan_id'];
    $tgl       = $_POST['tgl'];
    $status    = $_POST['status'];

    if (!($id && $nota && $pelanggan && $tgl && in_array($status, $daftar_status))) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $tgl_selesai = in_array($status, $status_selesai_proses) ? $tgl : null;
        $result = pg_query_params($conn,
            "INSERT INTO pesanan (pesanan_id, nomor_nota, pelanggan_id, tanggal_terima, tanggal_selesai, status_pesanan, total_tagihan)
             VALUES ($1, $2, $3, $4, $5, $6, 0)",
            array($id, $nota, $pelanggan, $tgl, $tgl_selesai, $status));

        if ($result) flash('sukses', 'Pesanan baru berhasil dibuat! Silakan tambahkan rincian layanan.');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Pesanan '$id' atau Nomor Nota '$nota' sudah dipakai. Gunakan nomor lain."));
    }
    kembali('pesanan');
}

// Update data Pesanan (nomor nota, pelanggan, tanggal terima)
if (isset($_POST['update_pesanan'])) {
    $id        = $_POST['pesanan_id'];
    $nota      = trim($_POST['nota']);
    $pelanggan = $_POST['pelanggan_id'];
    $tgl       = $_POST['tgl'];

    if (!($id && $nota && $pelanggan && $tgl)) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE pesanan SET nomor_nota = $1, pelanggan_id = $2, tanggal_terima = $3 WHERE pesanan_id = $4",
            array($nota, $pelanggan, $tgl, $id));

        if ($result) flash('sukses', 'Data pesanan berhasil diperbarui!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "Nomor Nota '$nota' sudah dipakai pesanan lain."));
    }
    kembali('pesanan');
}

// Update Status Pesanan (langsung dari dropdown di tabel)
if (isset($_POST['update_status'])) {
    $id     = $_POST['pesanan_id'];
    $status = $_POST['status'];

    if (!($id && in_array($status, $daftar_status))) {
        flash('gagal', 'Status tidak valid.');
    } else {
        if (in_array($status, $status_selesai_proses)) {
            $query = "UPDATE pesanan SET status_pesanan = $1, tanggal_selesai = COALESCE(tanggal_selesai, CURRENT_DATE) WHERE pesanan_id = $2";
        } else {
            $query = "UPDATE pesanan SET status_pesanan = $1, tanggal_selesai = NULL WHERE pesanan_id = $2";
        }
        $result = pg_query_params($conn, $query, array($status, $id));

        if ($result) flash('sukses', 'Status pesanan diubah menjadi ' . $status . '.');
        else         flash('gagal', 'Gagal memperbarui status pesanan.');
    }
    kembali('pesanan');
}

// Delete Pesanan
if (isset($_POST['delete_pesanan'])) {
    $result = pg_query_params($conn, "DELETE FROM pesanan WHERE pesanan_id = $1", array($_POST['delete_pesanan']));

    if ($result) flash('sukses', 'Pesanan berhasil dihapus.');
    else         flash('gagal', 'Gagal menghapus pesanan.');
    kembali('pesanan');
}

$edit_pesanan = isset($_GET['edit_pesanan']) ? ambil_satu($conn, 'pesanan', 'pesanan_id', $_GET['edit_pesanan']) : null;
$prefill_pelanggan = isset($_GET['pelanggan_id']) ? trim($_GET['pelanggan_id']) : '';

// Filter awal dari URL (?filter=aktif/selesai atau ?status=Proses+Cuci)
$filter_awal = 'semua';
if (isset($_GET['status']) && in_array($_GET['status'], $daftar_status)) {
    $filter_awal = 'st-' . strtolower(str_replace(' ', '-', $_GET['status']));
} elseif (isset($_GET['filter']) && in_array($_GET['filter'], array('semua', 'aktif', 'selesai'))) {
    $filter_awal = $_GET['filter'];
}

$daftar_pelanggan = pg_fetch_all(pg_query($conn, "SELECT pelanggan_id, nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan")) ?: array();
$daftar_pesanan = pg_fetch_all(pg_query($conn,
    "SELECT p.*, pl.nama_pelanggan,
            COALESCE(d.jml_item, 0) AS jml_item,
            b.pembayaran_id, b.jumlah_bayar,
            a.ambil_antar_id, a.status_pengiriman
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     LEFT JOIN (
         SELECT pesanan_id, COUNT(*) AS jml_item
         FROM detail_pesanan
         GROUP BY pesanan_id
     ) d ON d.pesanan_id = p.pesanan_id
     LEFT JOIN pembayaran b ON b.pesanan_id = p.pesanan_id
     LEFT JOIN ambil_antar a ON a.pesanan_id = p.pesanan_id
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC")) ?: array();

$jml_aktif = 0;
$jml_selesai = 0;
$jml_belum_bayar = 0;
$total_nilai = 0;
foreach ($daftar_pesanan as $row) {
    if ($row['status_pesanan'] == 'Selesai') $jml_selesai++;
    else $jml_aktif++;
    if (!$row['pembayaran_id'] || $row['jumlah_bayar'] < $row['total_tagihan']) $jml_belum_bayar++;
    $total_nilai += (int) $row['total_tagihan'];
}

$buka_tambah = !$edit_pesanan && panel_tambah_terbuka(array('pelanggan_id'));
$aksi_header = $edit_pesanan
    ? '<a href="?page=pesanan" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Buat Pesanan</button>';

render_header('Pesanan', 'pesanan', array(
    'subjudul'    => 'Kelola pesanan masuk, ubah status proses secara langsung, dan akses rincian layanan atau pembayaran.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Pesanan</span>
        <b><?= count($daftar_pesanan) ?></b>
    </div>
    <div class="stat-item">
        <span>Sedang Berjalan</span>
        <b><?= $jml_aktif ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Selesai</span>
        <b><?= $jml_selesai ?></b>
    </div>
    <div class="stat-item <?= $jml_belum_bayar > 0 ? 'stat-aksen-peringatan' : '' ?>">
        <span>Belum Lunas</span>
        <b><?= $jml_belum_bayar ?></b>
    </div>
    <div class="stat-item">
        <span>Total Nilai Tagihan</span>
        <b><?= rupiah($total_nilai) ?></b>
    </div>
</div>

<?php if ($edit_pesanan): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Pesanan <span class="kode"><?= e($edit_pesanan['pesanan_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=pesanan">
        <input type="hidden" name="pesanan_id" value="<?= e($edit_pesanan['pesanan_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-psn-nota">Nomor Nota</label>
                <input id="edit-psn-nota" type="text" name="nota" maxlength="25" value="<?= e($edit_pesanan['nomor_nota']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-psn-plg">Pelanggan</label>
                <select id="edit-psn-plg" name="pelanggan_id" required>
                    <?php foreach ($daftar_pelanggan as $p): ?>
                        <option value="<?= e($p['pelanggan_id']) ?>" <?= ($p['pelanggan_id'] == $edit_pesanan['pelanggan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="edit-psn-tgl">Tanggal Terima</label>
                <input id="edit-psn-tgl" type="date" name="tgl" value="<?= e($edit_pesanan['tanggal_terima']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_pesanan" class="tombol">Simpan Perubahan</button>
            <a href="?page=pesanan" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Buat Pesanan Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=pesanan">
        <div class="form-grid">
            <div class="field">
                <label for="add-psn-id">ID Pesanan</label>
                <input id="add-psn-id" type="text" name="pesanan_id" maxlength="20" value="<?= e(id_berikutnya($conn, 'pesanan', 'pesanan_id', 'PSN-', 8)) ?>" required>
            </div>
            <div class="field">
                <label for="add-psn-nota">Nomor Nota</label>
                <input id="add-psn-nota" type="text" name="nota" maxlength="25" value="<?= e(id_berikutnya($conn, 'pesanan', 'nomor_nota', 'NOTA-' . date('Y') . '-', 4)) ?>" required>
            </div>
            <div class="field">
                <label for="add-psn-plg">Pelanggan</label>
                <select id="add-psn-plg" name="pelanggan_id" required>
                    <option value="">Pilih pelanggan...</option>
                    <?php foreach ($daftar_pelanggan as $p): ?>
                        <option value="<?= e($p['pelanggan_id']) ?>" <?= ($prefill_pelanggan === $p['pelanggan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-psn-tgl">Tanggal Terima</label>
                <input id="add-psn-tgl" type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="field">
                <label for="add-psn-status">Status Awal</label>
                <select id="add-psn-status" name="status">
                    <?php foreach ($daftar_status as $s): ?>
                        <option><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_pesanan" class="tombol">Buat Pesanan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Pesanan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-pesanan"><?= count($daftar_pesanan) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter<?= ($filter_awal === 'semua') ? ' aktif' : '' ?>" data-tabel="tabel-pesanan" data-filter="semua">Semua</button>
            <button type="button" class="btn-filter<?= ($filter_awal === 'aktif') ? ' aktif' : '' ?>" data-tabel="tabel-pesanan" data-filter="aktif">Aktif</button>
            <?php foreach ($daftar_status as $st):
                $slug = 'st-' . strtolower(str_replace(' ', '-', $st));
            ?>
                <button type="button" class="btn-filter<?= ($filter_awal === $slug) ? ' aktif' : '' ?>" data-tabel="tabel-pesanan" data-filter="<?= e($slug) ?>"><?= e($st) ?></button>
            <?php endforeach; ?>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-pesanan" placeholder="Cari nota atau nama..." aria-label="Cari pesanan">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-pesanan" data-filter-aktif="<?= e($filter_awal) ?>">
            <tr><th>Nota &amp; ID</th><th>Pelanggan</th><th>Tanggal</th><th>Status Proses</th><th class="angka">Tagihan &amp; Bayar</th><th>Aksi &amp; Tindak Lanjut</th></tr>
            <?php if (!$daftar_pesanan): ?>
                <tr><td colspan="6" class="kosong">Belum ada pesanan. Klik <strong>+ Buat Pesanan</strong> untuk mulai.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_pesanan as $row):
                $grup = ($row['status_pesanan'] == 'Selesai') ? 'selesai' : 'aktif';
                $slug = 'st-' . strtolower(str_replace(' ', '-', $row['status_pesanan']));
                $kelas = 's-' . str_replace(' ', '', $row['status_pesanan']);

                if (!$row['pembayaran_id']) $status_bayar = 'Belum Bayar';
                elseif ($row['jumlah_bayar'] >= $row['total_tagihan']) $status_bayar = 'Lunas';
                else $status_bayar = 'Kurang Bayar';
            ?>
            <tr data-row="1" data-filter="<?= e($grup . ' ' . $slug) ?>">
                <td>
                    <a href="?page=detail&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>" class="tautan-halus"><?= e($row['nomor_nota']) ?></a>
                    <span class="sub-sel"><?= e($row['pesanan_id']) ?> &middot; <?= (int) $row['jml_item'] ?> layanan</span>
                </td>
                <td><strong><?= e($row['nama_pelanggan']) ?></strong></td>
                <td>
                    <span>Masuk: <?= e($row['tanggal_terima']) ?></span>
                    <span class="sub-sel">Selesai: <?= $row['tanggal_selesai'] ? e($row['tanggal_selesai']) : '-' ?></span>
                </td>
                <td>
                    <form method="POST" action="?page=pesanan">
                        <input type="hidden" name="pesanan_id" value="<?= e($row['pesanan_id']) ?>">
                        <input type="hidden" name="update_status" value="1">
                        <select name="status" class="status <?= $kelas ?>" onchange="this.form.submit()" aria-label="Status pesanan <?= e($row['nomor_nota']) ?>">
                            <?php foreach ($daftar_status as $s): ?>
                                <option <?= ($s == $row['status_pesanan']) ? 'selected' : '' ?>><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </td>
                <td class="angka">
                    <strong><?= rupiah($row['total_tagihan']) ?></strong>
                    <span class="sub-sel">
                        <span class="badge-jenis <?= kelas_badge_status($status_bayar) ?>"><?= e($status_bayar) ?></span>
                    </span>
                </td>
                <td class="aksi">
                    <a href="?page=detail&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Lihat / tambah rincian layanan">+ Rincian</a>
                    <?php if (!$row['pembayaran_id']): ?>
                        <a href="?page=bayar&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Catat pembayaran">Bayar</a>
                    <?php endif; ?>
                    <?php if (!$row['ambil_antar_id']): ?>
                        <a href="?page=antar&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Buat jadwal jemput/antar">Antar</a>
                    <?php endif; ?>
                    <a href="?page=pesanan&amp;edit_pesanan=<?= urlencode($row['pesanan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=pesanan" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Hapus pesanan ' . $row['nomor_nota'] . '? Rincian, pembayaran, komplain, dan data ambil-antarnya ikut terhapus.') ?>">
                        <input type="hidden" name="delete_pesanan" value="<?= e($row['pesanan_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="6" class="kosong">Tidak ada pesanan yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
