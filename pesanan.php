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

        if ($result) flash('sukses', 'Pesanan baru berhasil dibuat!');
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
        // Tanggal selesai terisi sejak status Diantar / Selesai dan tidak ditimpa kalau sudah ada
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

// Delete Pesanan (rincian, pembayaran, komplain, ambil_antar ikut terhapus via ON DELETE CASCADE)
if (isset($_POST['delete_pesanan'])) {
    $result = pg_query_params($conn, "DELETE FROM pesanan WHERE pesanan_id = $1", array($_POST['delete_pesanan']));

    if ($result) flash('sukses', 'Pesanan berhasil dihapus.');
    else         flash('gagal', 'Gagal menghapus pesanan.');
    kembali('pesanan');
}

// Ambil data edit & data Pesanan
$edit_pesanan = isset($_GET['edit_pesanan']) ? ambil_satu($conn, 'pesanan', 'pesanan_id', $_GET['edit_pesanan']) : null;
$filter_awal  = isset($_GET['filter']) && in_array($_GET['filter'], array('semua', 'aktif', 'selesai')) ? $_GET['filter'] : 'semua';

$daftar_pelanggan = pg_fetch_all(pg_query($conn, "SELECT pelanggan_id, nama_pelanggan FROM pelanggan ORDER BY pelanggan_id")) ?: array();
$daftar_pesanan = pg_fetch_all(pg_query($conn,
    "SELECT p.*, pl.nama_pelanggan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC")) ?: array();

render_header('Pesanan', 'pesanan');
?>

<section class="kotak">
    <h3>Buat pesanan baru</h3>
    <form method="POST" action="?page=pesanan" class="form-baris">
        <input type="text" name="pesanan_id" maxlength="20" value="<?= e(id_berikutnya($conn, 'pesanan', 'pesanan_id', 'PSN-', 8)) ?>" required>
        <input type="text" name="nota" maxlength="25" value="<?= e(id_berikutnya($conn, 'pesanan', 'nomor_nota', 'NOTA-' . date('Y') . '-', 4)) ?>" required>
        <select name="pelanggan_id" required>
            <option value="">Pilih pelanggan</option>
            <?php foreach ($daftar_pelanggan as $p): ?>
                <option value="<?= e($p['pelanggan_id']) ?>"><?= e($p['nama_pelanggan']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
        <select name="status">
            <?php foreach ($daftar_status as $s): ?>
                <option><?= e($s) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" name="submit_pesanan" class="tombol">Buat pesanan</button>
    </form>
</section>

<?php if ($edit_pesanan): ?>
<section class="kotak kotak-edit">
    <h3>Edit data pesanan <?= e($edit_pesanan['pesanan_id']) ?></h3>
    <form method="POST" action="?page=pesanan" class="form-baris">
        <input type="hidden" name="pesanan_id" value="<?= e($edit_pesanan['pesanan_id']) ?>">
        <input type="text" name="nota" maxlength="25" value="<?= e($edit_pesanan['nomor_nota']) ?>" required>
        <select name="pelanggan_id" required>
            <?php foreach ($daftar_pelanggan as $p): ?>
                <option value="<?= e($p['pelanggan_id']) ?>" <?= ($p['pelanggan_id'] == $edit_pesanan['pelanggan_id']) ? 'selected' : '' ?>>
                    <?= e($p['nama_pelanggan']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="tgl" value="<?= e($edit_pesanan['tanggal_terima']) ?>" required>
        <button type="submit" name="update_pesanan" class="tombol">Simpan perubahan</button>
        <a href="?page=pesanan" class="batal">Batal</a>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Daftar pesanan</h3>
        <div class="filter-grup">
            <button type="button" class="btn-filter<?= ($filter_awal === 'semua') ? ' aktif' : '' ?>" id="flt-semua" onclick="filterPesanan('semua')">Semua</button>
            <button type="button" class="btn-filter<?= ($filter_awal === 'aktif') ? ' aktif' : '' ?>" id="flt-aktif" onclick="filterPesanan('aktif')">Aktif</button>
            <button type="button" class="btn-filter<?= ($filter_awal === 'selesai') ? ' aktif' : '' ?>" id="flt-selesai" onclick="filterPesanan('selesai')">Selesai</button>
            <input class="cari" data-tabel="tabel-pesanan" placeholder="Cari nota atau nama..." aria-label="Cari pesanan">
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-pesanan">
            <tr><th>ID</th><th>Nota</th><th>Pelanggan</th><th>Tgl Terima</th><th>Tgl Selesai</th><th>Status</th><th>Total</th><th>Aksi</th></tr>
            <?php if (!$daftar_pesanan): ?>
                <tr><td colspan="8" class="kosong">Belum ada pesanan. Buat pesanan pertama lewat form di atas.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_pesanan as $row):
                $grup  = ($row['status_pesanan'] == 'Selesai') ? 'selesai' : 'aktif';
                $kelas = 's-' . str_replace(' ', '', $row['status_pesanan']);
            ?>
            <tr data-grup="<?= $grup ?>">
                <td><?= e($row['pesanan_id']) ?></td>
                <td><?= e($row['nomor_nota']) ?></td>
                <td><?= e($row['nama_pelanggan']) ?></td>
                <td><?= e($row['tanggal_terima']) ?></td>
                <td><?= $row['tanggal_selesai'] ? e($row['tanggal_selesai']) : '-' ?></td>
                <td>
                    <!-- Dropdown status: begitu dipilih, form langsung terkirim -->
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
                <td><?= rupiah($row['total_tagihan']) ?></td>
                <td class="aksi">
                    <a href="?page=pesanan&amp;edit_pesanan=<?= urlencode($row['pesanan_id']) ?>">Edit</a>
                    <form method="POST" action="?page=pesanan" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Hapus pesanan ' . $row['nomor_nota'] . '? Rincian, pembayaran, komplain, dan data ambil-antarnya ikut terhapus.') ?>">
                        <input type="hidden" name="delete_pesanan" value="<?= e($row['pesanan_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</section>

<?php
$skrip_pesanan = '<script>
var kategoriAktif = ' . json_encode($filter_awal) . ';

function terapkanFilterPesanan() {
    var kata = document.querySelector(\'[data-tabel="tabel-pesanan"]\').value.toLowerCase();
    document.querySelectorAll("#tabel-pesanan tr").forEach(function (tr, i) {
        if (i === 0) return;
        var cocokGrup = (kategoriAktif === "semua" || tr.dataset.grup === kategoriAktif);
        var cocokKata = tr.textContent.toLowerCase().includes(kata);
        tr.style.display = (cocokGrup && cocokKata) ? "" : "none";
    });
}

function filterPesanan(kategori) {
    kategoriAktif = kategori;
    document.querySelectorAll(".btn-filter").forEach(function (b) { b.classList.remove("aktif"); });
    document.getElementById("flt-" + kategori).classList.add("aktif");
    terapkanFilterPesanan();
}

terapkanFilterPesanan();
</script>';

render_footer($skrip_pesanan);
?>
