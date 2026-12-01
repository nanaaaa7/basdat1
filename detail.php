<?php
// ==========================================
// HALAMAN CRUD TABEL DETAIL_PESANAN (RINCIAN LAYANAN)
// (kunci tabel ini = pesanan_id + layanan_id)
// ==========================================

// Create Detail
if (isset($_POST['submit_detail'])) {
    $pesanan_id = $_POST['pesanan_id'];
    $layanan_id = $_POST['layanan_id'];
    $berat      = isset($_POST['berat'])  ? (float) $_POST['berat']  : 0; // input yang terkunci tidak terkirim
    $jumlah     = isset($_POST['jumlah']) ? (int) $_POST['jumlah']   : 0;
    $layanan    = ambil_layanan($conn, $layanan_id);

    if (!$pesanan_id || !$layanan) {
        flash('gagal', 'Pilih nomor nota dan layanan terlebih dahulu.');
    } else {
        $jenis = $layanan['jenis_layanan'];
        // Kiloan: harga SELALU harga paket (tidak bisa diubah). Satuan: boleh diubah, kosong = harga paket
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
    kembali('detail');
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

        // Kiloan: harga tidak boleh diubah, pakai harga yang sudah tersimpan di rincian ini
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
        "SELECT d.*, l.jenis_layanan, COALESCE(k.nama_paket, s.nama_item) AS nama_layanan
         FROM detail_pesanan d
         JOIN layanan l ON l.layanan_id = d.layanan_id
         LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
         LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
         WHERE d.pesanan_id = $1 AND d.layanan_id = $2",
        array($_GET['edit_detail'], $_GET['layanan']));
    $edit_detail = pg_fetch_assoc($res) ?: null;
}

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

$daftar_detail = pg_fetch_all(pg_query($conn,
    "SELECT d.pesanan_id, d.layanan_id, p.nomor_nota, pl.nama_pelanggan, l.jenis_layanan,
            COALESCE(k.nama_paket, s.nama_item) AS nama_layanan,
            d.berat_kg, d.jumlah_item, d.harga_satuan, d.subtotal
     FROM detail_pesanan d
     JOIN pesanan p ON p.pesanan_id = d.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN layanan l ON l.layanan_id = d.layanan_id
     LEFT JOIN item_kiloan k ON k.layanan_id = l.layanan_id
     LEFT JOIN item_satuan s ON s.layanan_id = l.layanan_id
     ORDER BY p.nomor_nota")) ?: array();

render_header('Rincian Layanan', 'detail');
?>

<section class="kotak">
    <h3>Tambah rincian ke pesanan</h3>
    <form method="POST" action="?page=detail" class="form-baris">
        <select name="pesanan_id" required>
            <option value="">Pilih nomor nota</option>
            <?php foreach ($daftar_pesanan as $p): ?>
                <option value="<?= e($p['pesanan_id']) ?>"><?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="layanan_id" id="pilih-layanan" onchange="aturInputLayanan()" required>
            <option value="" data-jenis="">Pilih paket / item layanan</option>
            <?php foreach ($daftar_layanan as $l): ?>
                <option value="<?= e($l['layanan_id']) ?>" data-jenis="<?= e($l['jenis_layanan']) ?>" data-harga="<?= e($l['harga']) ?>">
                    <?= e($l['jenis_layanan']) ?> - <?= e($l['nama_layanan']) ?> (<?= rupiah($l['harga']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <input type="number" name="berat" id="input-berat" step="0.01" min="0" placeholder="Berat (kg) jika kiloan">
        <input type="number" name="jumlah" id="input-jumlah" min="0" placeholder="Jumlah item jika satuan">
        <input type="number" name="harga" id="input-harga" min="0" placeholder="Harga satuan (kosong = harga paket)">
        <button type="submit" name="submit_detail" class="tombol">Tambah item</button>
    </form>
</section>

<?php if ($edit_detail): ?>
<section class="kotak kotak-edit">
    <h3>Edit rincian: <?= e($edit_detail['pesanan_id']) ?> - <?= e($edit_detail['nama_layanan']) ?></h3>
    <form method="POST" action="?page=detail" class="form-baris">
        <input type="hidden" name="pesanan_id" value="<?= e($edit_detail['pesanan_id']) ?>">
        <input type="hidden" name="layanan_id" value="<?= e($edit_detail['layanan_id']) ?>">
        <?php if ($edit_detail['jenis_layanan'] == 'Kiloan'): ?>
            <input type="number" name="berat" step="0.01" min="0" value="<?= e($edit_detail['berat_kg']) ?>" placeholder="Berat (kg)" required>
            <input type="hidden" name="jumlah" value="0">
        <?php else: ?>
            <input type="hidden" name="berat" value="0">
            <input type="number" name="jumlah" min="1" value="<?= e($edit_detail['jumlah_item']) ?>" placeholder="Jumlah item" required>
        <?php endif; ?>
        <input type="number" name="harga" min="0" value="<?= e($edit_detail['harga_satuan']) ?>" placeholder="Harga satuan" <?= ($edit_detail['jenis_layanan'] == 'Kiloan') ? 'disabled' : 'required' ?>>
        <button type="submit" name="update_detail" class="tombol">Simpan perubahan</button>
        <a href="?page=detail" class="batal">Batal</a>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Rincian per pesanan</h3>
        <input class="cari" data-tabel="tabel-detail" placeholder="Cari nota atau layanan..." aria-label="Cari rincian">
    </div>
    <div class="tabel-wrap">
        <table id="tabel-detail">
            <tr><th>Nota</th><th>Pelanggan</th><th>Jenis</th><th>Paket / Item</th><th>Berat</th><th>Jumlah</th><th>Harga</th><th>Subtotal</th><th>Aksi</th></tr>
            <?php if (!$daftar_detail): ?>
                <tr><td colspan="9" class="kosong">Belum ada rincian layanan. Tambahkan lewat form di atas.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_detail as $row):
                $kiloan = ($row['jenis_layanan'] == 'Kiloan');
            ?>
            <tr>
                <td><?= e($row['nomor_nota']) ?></td>
                <td><?= e($row['nama_pelanggan']) ?></td>
                <td><span class="badge-jenis <?= $kiloan ? 'badge-kiloan' : 'badge-satuan' ?>"><?= e($row['jenis_layanan']) ?></span></td>
                <td><?= e($row['nama_layanan']) ?></td>
                <td><?= $kiloan ? e($row['berat_kg']) . ' kg' : '-' ?></td>
                <td><?= !$kiloan ? e($row['jumlah_item']) : '-' ?></td>
                <td><?= rupiah($row['harga_satuan']) ?></td>
                <td><?= rupiah($row['subtotal']) ?></td>
                <td class="aksi">
                    <a href="?page=detail&amp;edit_detail=<?= urlencode($row['pesanan_id']) ?>&amp;layanan=<?= urlencode($row['layanan_id']) ?>">Edit</a>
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
        </table>
    </div>
</section>

<?php
$skrip_detail = '<script>
function aturInputLayanan() {
    var pilihan = document.getElementById("pilih-layanan");
    var opt     = pilihan.options[pilihan.selectedIndex];
    var jenis   = opt.getAttribute("data-jenis");
    var berat   = document.getElementById("input-berat");
    var jumlah  = document.getElementById("input-jumlah");
    var harga   = document.getElementById("input-harga");

    // Kiloan: harga dikunci dan diisi otomatis dengan harga paket. Satuan: harga boleh diubah.
    harga.disabled = (jenis === "Kiloan");
    harga.value    = (jenis === "Kiloan") ? parseInt(opt.getAttribute("data-harga"), 10) : "";

    berat.disabled  = (jenis === "Satuan");
    jumlah.disabled = (jenis === "Kiloan");
    berat.required  = (jenis === "Kiloan");
    jumlah.required = (jenis === "Satuan");
    if (berat.disabled)  berat.value  = "";
    if (jumlah.disabled) jumlah.value = "";
}
aturInputLayanan();
</script>';

render_footer($skrip_detail);
?>
