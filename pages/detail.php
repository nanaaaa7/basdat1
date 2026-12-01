<?php
// ==========================================
// HALAMAN CRUD TABEL DETAIL_PESANAN (RINCIAN LAYANAN)
// (kunci tabel ini = pesanan_id + layanan_id)
// ==========================================

// Create Detail
if (isset($_POST['submit_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];
    $berat      = isset($_POST['berat'])  ? (float) $_POST['berat']  : 0;
    $jumlah     = isset($_POST['jumlah']) ? (int) $_POST['jumlah']   : 0;
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$pesanan_id || !$layanan) {
        flash('gagal', 'Pilih nomor nota dan layanan terlebih dahulu.');
    } else {
        $jenis = $layanan['jenis_layanan'];
        if ($jenis == 'Kiloan' || !isset($_POST['harga']) || $_POST['harga'] === '') $harga = (int) $layanan['harga'];
        else                                                                       $harga = (int) $_POST['harga'];

        if ($jenis == 'Kiloan' && $berat <= 0) {
            flash('gagal', 'Layanan kiloan: isi berat (kg) lebih dari 0.');
        } elseif ($jenis == 'Satuan' && $jumlah <= 0) {
            flash('gagal', 'Layanan satuan: isi jumlah item lebih dari 0.');
        } elseif ($harga < 0) {
            flash('gagal', 'Harga satuan tidak boleh negatif.');
        } else {
            if ($jenis == 'Kiloan') { $jumlah = 0; $subtotal = round($berat * $harga); }
            else                    { $berat  = 0; $subtotal = $jumlah * $harga; }

            $err = ubah_detail($conn, $pesanan_id,
                "INSERT INTO detail_pesanan (pesanan_id, layanan_id, berat_kg, jumlah_item, harga_satuan, subtotal)
                 VALUES ($1, $2, $3, $4, $5, $6)",
                array($pesanan_id, $layanan_id, $berat, $jumlah, $harga, $subtotal));

            if ($err === '') flash('sukses', 'Rincian layanan berhasil ditambahkan!');
            else             flash('gagal', pesan_error($err, 'Layanan ini sudah ada di nota tersebut. Gunakan tombol Edit pada tabel rincian.'));
        }
    }
    kembali('detail', $pesanan_id ? array('pesanan_id' => $pesanan_id) : array());
}

// Update Detail
if (isset($_POST['update_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];
    $berat      = (float) $_POST['berat'];
    $jumlah     = (int) $_POST['jumlah'];
    $harga      = isset($_POST['harga']) ? (int) $_POST['harga'] : 0;
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$layanan) {
        flash('gagal', 'Layanan tidak ditemukan.');
    } else {
        $jenis = $layanan['jenis_layanan'];

        if ($jenis == 'Kiloan') {
            $res_lama = pg_query_params($conn, "SELECT harga_satuan FROM detail_pesanan WHERE pesanan_id = $1 AND layanan_id = $2", array($pesanan_id, $layanan_id));
            $lama = pg_fetch_assoc($res_lama);
            if ($lama) $harga = (int) $lama['harga_satuan'];
        }

        if ($jenis == 'Kiloan' && $berat <= 0) {
            flash('gagal', 'Berat harus lebih dari 0.');
        } elseif ($jenis == 'Satuan' && $jumlah <= 0) {
            flash('gagal', 'Jumlah item harus lebih dari 0.');
        } elseif ($harga < 0) {
            flash('gagal', 'Harga satuan tidak boleh negatif.');
        } else {
            if ($jenis == 'Kiloan') { $jumlah = 0; $subtotal = round($berat * $harga); }
            else                    { $berat  = 0; $subtotal = $jumlah * $harga; }

            $err = ubah_detail($conn, $pesanan_id,
                "UPDATE detail_pesanan SET berat_kg = $1, jumlah_item = $2, harga_satuan = $3, subtotal = $4
                 WHERE pesanan_id = $5 AND layanan_id = $6",
                array($berat, $jumlah, $harga, $subtotal, $pesanan_id, $layanan_id));

            if ($err === '') flash('sukses', 'Rincian layanan berhasil diperbarui!');
            else             flash('gagal', 'Gagal memperbarui rincian layanan.');
        }
    }
    kembali('detail');
}

// Delete Detail
if (isset($_POST['delete_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];

    $err = ubah_detail($conn, $pesanan_id,
        "DELETE FROM detail_pesanan WHERE pesanan_id = $1 AND layanan_id = $2",
        array($pesanan_id, $layanan_id));

    if ($err === '') flash('sukses', 'Rincian layanan berhasil dihapus.');
    else             flash('gagal', 'Gagal menghapus rincian layanan.');
    kembali('detail');
}

// Ambil data edit Detail
$edit_detail = null;
if (isset($_GET['edit_detail']) && isset($_GET['layanan'])) {
    $res = pg_query_params($conn,
        "SELECT d.*, l.jenis_layanan, COALESCE(k.nama_paket, s.nama_item) AS nama_layanan, p.nomor_nota
         FROM detail_pesanan d
         JOIN pesanan p ON p.pesanan_id = d.pesanan_id
         JOIN layanan l ON l.layanan_id = d.layanan_id
         LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
         LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
         WHERE d.pesanan_id = $1 AND d.layanan_id = $2",
        array($_GET['edit_detail'], $_GET['layanan']));
    $edit_detail = pg_fetch_assoc($res) ?: null;
}

$filter_pesanan_id = isset($_GET['pesanan_id']) ? trim($_GET['pesanan_id']) : '';

$daftar_pesanan = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC")) ?: array();

$daftar_layanan = pg_fetch_all(pg_query($conn,
    "SELECT l.layanan_id, l.jenis_layanan,
            COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
            COALESCE(k.harga_per_kg, s.harga_tetap) AS harga
     FROM layanan l
     LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
     LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
     ORDER BY l.jenis_layanan, nama_layanan")) ?: array();

$sql_detail =
    "SELECT d.pesanan_id, d.layanan_id, p.nomor_nota, pl.nama_pelanggan, l.jenis_layanan,
            COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
            d.berat_kg, d.jumlah_item, d.harga_satuan, d.subtotal
     FROM detail_pesanan d
     JOIN pesanan p ON p.pesanan_id = d.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN layanan l ON l.layanan_id = d.layanan_id
     LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
     LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id";

if ($filter_pesanan_id !== '') {
    $daftar_detail = pg_fetch_all(pg_query_params($conn,
        $sql_detail . " WHERE d.pesanan_id = $1 ORDER BY p.nomor_nota, l.jenis_layanan",
        array($filter_pesanan_id))) ?: array();
} else {
    $daftar_detail = pg_fetch_all(pg_query($conn,
        $sql_detail . " ORDER BY p.nomor_nota DESC, l.jenis_layanan")) ?: array();
}

$jml_kiloan = 0;
$jml_satuan = 0;
$total_subtotal = 0;
foreach ($daftar_detail as $d) {
    if ($d['jenis_layanan'] == 'Kiloan') $jml_kiloan++;
    else $jml_satuan++;
    $total_subtotal += (int) $d['subtotal'];
}

$buka_tambah = !$edit_detail && panel_tambah_terbuka(array('pesanan_id'));
$aksi_header = $edit_detail
    ? '<a href="?page=detail" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Item Layanan</button>';

render_header('Rincian Layanan', 'detail', array(
    'subjudul'    => 'Tambahkan layanan kiloan atau satuan ke setiap nota pesanan; total tagihan dihitung otomatis.',
    'aksi_header' => $aksi_header,
));
?>

<?php if ($filter_pesanan_id !== ''): ?>
<div class="info-banner" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <span>Menampilkan rincian khusus pesanan <span class="kode"><?= e($filter_pesanan_id) ?></span></span>
    <div style="display:flex; gap:8px;">
        <a href="?page=bayar&amp;pesanan_id=<?= urlencode($filter_pesanan_id) ?>&amp;tambah=1" class="tombol-kecil">Catat Pembayaran</a>
        <a href="?page=detail" class="tombol-kecil">Tampilkan Semua Nota</a>
    </div>
</div>
<?php endif; ?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Baris Rincian</span>
        <b><?= count($daftar_detail) ?></b>
    </div>
    <div class="stat-item">
        <span>Layanan Kiloan</span>
        <b><?= $jml_kiloan ?></b>
    </div>
    <div class="stat-item">
        <span>Layanan Satuan</span>
        <b><?= $jml_satuan ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Total Subtotal<?= $filter_pesanan_id !== '' ? ' Nota' : '' ?></span>
        <b><?= rupiah($total_subtotal) ?></b>
    </div>
</div>

<?php if ($edit_detail): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Rincian <span class="kode"><?= e($edit_detail['nomor_nota']) ?></span> &mdash; <?= e($edit_detail['nama_layanan']) ?></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=detail">
        <input type="hidden" name="pesanan_id" value="<?= e($edit_detail['pesanan_id']) ?>">
        <input type="hidden" name="layanan_id" value="<?= e($edit_detail['layanan_id']) ?>">
        <div class="form-grid">
            <?php if ($edit_detail['jenis_layanan'] == 'Kiloan'): ?>
                <div class="field">
                    <label for="edit-dtl-berat">Berat (kg)</label>
                    <input id="edit-dtl-berat" type="number" name="berat" step="0.01" min="0.01" value="<?= e($edit_detail['berat_kg']) ?>" required>
                    <input type="hidden" name="jumlah" value="0">
                </div>
            <?php else: ?>
                <input type="hidden" name="berat" value="0">
                <div class="field">
                    <label for="edit-dtl-jumlah">Jumlah Item</label>
                    <input id="edit-dtl-jumlah" type="number" name="jumlah" min="1" value="<?= e($edit_detail['jumlah_item']) ?>" required>
                </div>
            <?php endif; ?>
            <div class="field">
                <label for="edit-dtl-harga">Harga Satuan (Rp)<?= ($edit_detail['jenis_layanan'] == 'Kiloan') ? ' (Tetap)' : '' ?></label>
                <input id="edit-dtl-harga" type="number" name="harga" min="0" value="<?= e($edit_detail['harga_satuan']) ?>" <?= ($edit_detail['jenis_layanan'] == 'Kiloan') ? 'disabled' : 'required' ?>>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_detail" class="tombol">Simpan Perubahan</button>
            <a href="?page=detail" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Rincian ke Pesanan</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=detail">
        <div class="form-grid">
            <div class="field">
                <label for="add-dtl-psn">Nomor Nota</label>
                <select id="add-dtl-psn" name="pesanan_id" required>
                    <option value="">Pilih nomor nota...</option>
                    <?php foreach ($daftar_pesanan as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>" <?= ($filter_pesanan_id === $p['pesanan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="pilih-layanan">Paket / Item Layanan</label>
                <select name="layanan_id" id="pilih-layanan" onchange="aturInputLayanan()" required>
                    <option value="" data-jenis="" data-harga="0">Pilih layanan...</option>
                    <?php foreach ($daftar_layanan as $l): ?>
                        <option value="<?= e($l['layanan_id']) ?>" data-jenis="<?= e($l['jenis_layanan']) ?>" data-harga="<?= e($l['harga']) ?>">
                            <?= e($l['jenis_layanan']) ?> - <?= e($l['nama_layanan']) ?> (<?= rupiah($l['harga']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="input-berat">Berat (kg)</label>
                <input type="number" name="berat" id="input-berat" step="0.01" min="0" placeholder="Khusus Kiloan" oninput="hitungPratinjau()">
            </div>
            <div class="field">
                <label for="input-jumlah">Jumlah Item</label>
                <input type="number" name="jumlah" id="input-jumlah" min="0" placeholder="Khusus Satuan" oninput="hitungPratinjau()">
            </div>
            <div class="field">
                <label for="input-harga">Harga Satuan (Rp)</label>
                <input type="number" name="harga" id="input-harga" min="0" placeholder="Kosong = harga standar" oninput="hitungPratinjau()">
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_detail" class="tombol">Tambah Item</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
            <div class="pratinjau-hitung" id="pratinjau-subtotal">Estimasi Subtotal: <strong>Rp 0</strong></div>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Rincian per Pesanan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-detail"><?= count($daftar_detail) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-detail" data-filter="semua">Semua</button>
            <button type="button" class="btn-filter" data-tabel="tabel-detail" data-filter="kiloan">Kiloan</button>
            <button type="button" class="btn-filter" data-tabel="tabel-detail" data-filter="satuan">Satuan</button>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-detail" placeholder="Cari nota, pelanggan, layanan..." aria-label="Cari rincian">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-detail">
            <tr><th>Nota &amp; Pelanggan</th><th>Jenis</th><th>Paket / Item</th><th class="angka">Kuantitas</th><th class="angka">Harga</th><th class="angka">Subtotal</th><th>Aksi</th></tr>
            <?php if (!$daftar_detail): ?>
                <tr><td colspan="7" class="kosong">Belum ada rincian layanan. Klik <strong>+ Tambah Item Layanan</strong> untuk menambahkan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_detail as $row):
                $kiloan = ($row['jenis_layanan'] == 'Kiloan');
            ?>
            <tr data-row="1" data-filter="<?= $kiloan ? 'kiloan' : 'satuan' ?>">
                <td>
                    <a href="?page=detail&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>" class="tautan-halus"><?= e($row['nomor_nota']) ?></a>
                    <span class="sub-sel"><?= e($row['nama_pelanggan']) ?></span>
                </td>
                <td><span class="badge-jenis <?= $kiloan ? 'badge-kiloan' : 'badge-satuan' ?>"><?= e($row['jenis_layanan']) ?></span></td>
                <td><strong><?= e($row['nama_layanan']) ?></strong></td>
                <td class="angka"><?= $kiloan ? e($row['berat_kg']) . ' kg' : e($row['jumlah_item']) . ' item' ?></td>
                <td class="angka"><?= rupiah($row['harga_satuan']) ?></td>
                <td class="angka"><strong><?= rupiah($row['subtotal']) ?></strong></td>
                <td class="aksi">
                    <a href="?page=detail&amp;edit_detail=<?= urlencode($row['pesanan_id']) ?>&amp;layanan=<?= urlencode($row['layanan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=detail" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus ' . $row['nama_layanan'] . ' dari nota ' . $row['nomor_nota'] . '?') ?>">
                        <input type="hidden" name="pesanan_id" value="<?= e($row['pesanan_id']) ?>">
                        <input type="hidden" name="layanan_id" value="<?= e($row['layanan_id']) ?>">
                        <input type="hidden" name="delete_detail" value="1">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada rincian yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php
$skrip_detail = '<script>
function formatRupiah(n) {
    return "Rp " + Math.round(n).toLocaleString("id-ID");
}

function hitungPratinjau() {
    var pilihan = document.getElementById("pilih-layanan");
    var box     = document.getElementById("pratinjau-subtotal");
    if (!pilihan || !box) return;
    var opt     = pilihan.options[pilihan.selectedIndex];
    var jenis   = opt.getAttribute("data-jenis");
    var hargaDef = parseInt(opt.getAttribute("data-harga") || "0", 10);
    var inputHarga = document.getElementById("input-harga").value;
    var harga = (jenis === "Kiloan" || inputHarga === "") ? hargaDef : parseInt(inputHarga || "0", 10);
    var qty = 0;
    if (jenis === "Kiloan") qty = parseFloat(document.getElementById("input-berat").value || "0");
    else if (jenis === "Satuan") qty = parseInt(document.getElementById("input-jumlah").value || "0", 10);
    var subtotal = Math.max(0, qty * harga);
    box.innerHTML = "Estimasi Subtotal: <strong>" + formatRupiah(subtotal) + "</strong>";
}

function aturInputLayanan() {
    var pilihan = document.getElementById("pilih-layanan");
    if (!pilihan) return;
    var opt     = pilihan.options[pilihan.selectedIndex];
    var jenis   = opt.getAttribute("data-jenis");
    var berat   = document.getElementById("input-berat");
    var jumlah  = document.getElementById("input-jumlah");
    var harga   = document.getElementById("input-harga");

    harga.disabled = (jenis === "Kiloan");
    harga.value    = (jenis === "Kiloan") ? parseInt(opt.getAttribute("data-harga"), 10) : "";

    berat.disabled  = (jenis === "Satuan");
    jumlah.disabled = (jenis === "Kiloan");
    berat.required  = (jenis === "Kiloan");
    jumlah.required = (jenis === "Satuan");
    if (berat.disabled)  berat.value  = "";
    if (jumlah.disabled) jumlah.value = "";
    hitungPratinjau();
}
aturInputLayanan();
</script>';

render_footer($skrip_detail);
?>
