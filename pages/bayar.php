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
$prefill_pesanan = isset($_GET['pesanan_id']) ? trim($_GET['pesanan_id']) : '';

$daftar_bayar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, p.total_tagihan, pl.nama_pelanggan,
            b.pembayaran_id, b.tanggal_bayar, b.jumlah_bayar, b.metode_bayar
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     LEFT JOIN pembayaran b ON b.pesanan_id = p.pesanan_id
     ORDER BY p.tanggal_terima DESC, p.nomor_nota DESC")) ?: array();

$pesanan_belum_bayar = array();
$jml_lunas = 0;
$jml_kurang = 0;
$jml_belum = 0;
foreach ($daftar_bayar as $b) {
    if (!$b['pembayaran_id']) {
        $pesanan_belum_bayar[] = $b;
        $jml_belum++;
    } elseif ($b['jumlah_bayar'] >= $b['total_tagihan']) {
        $jml_lunas++;
    } else {
        $jml_kurang++;
    }
}

$rekap_bayar = pg_fetch_all(pg_query($conn,
    "SELECT metode_bayar, COUNT(*) AS jumlah_transaksi, SUM(jumlah_bayar) AS total
     FROM pembayaran GROUP BY metode_bayar ORDER BY total DESC")) ?: array();
$total_semua_bayar = 0;
foreach ($rekap_bayar as $r) { $total_semua_bayar += $r['total']; }

$buka_tambah = !$edit_bayar && panel_tambah_terbuka(array('pesanan_id'));
$aksi_header = $edit_bayar
    ? '<a href="?page=bayar" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Catat Pembayaran</button>';

render_header('Pembayaran', 'bayar', array(
    'subjudul'    => 'Catat transaksi pembayaran nota, pantau status pelunasan, dan lihat ringkasan per metode.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-sukses">
        <span>Total Pemasukan</span>
        <b><?= rupiah($total_semua_bayar) ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Nota Lunas</span>
        <b><?= $jml_lunas ?></b>
    </div>
    <div class="stat-item stat-aksen-peringatan">
        <span>Kurang Bayar</span>
        <b><?= $jml_kurang ?></b>
    </div>
    <div class="stat-item <?= $jml_belum > 0 ? 'stat-aksen-bahaya' : '' ?>">
        <span>Belum Bayar</span>
        <b><?= $jml_belum ?></b>
    </div>
</div>

<?php if ($edit_bayar): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Pembayaran <span class="kode"><?= e($edit_bayar['pembayaran_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=bayar">
        <input type="hidden" name="pembayaran_id" value="<?= e($edit_bayar['pembayaran_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-byr-tgl">Tanggal Bayar</label>
                <input id="edit-byr-tgl" type="date" name="tgl" value="<?= e($edit_bayar['tanggal_bayar']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-byr-jml">Jumlah Bayar (Rp)</label>
                <input id="edit-byr-jml" type="number" name="jumlah" min="0" value="<?= e($edit_bayar['jumlah_bayar']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-byr-metode">Metode Bayar</label>
                <select id="edit-byr-metode" name="metode"><?php opsi($daftar_metode, $edit_bayar['metode_bayar']); ?></select>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_bayar" class="tombol">Simpan Perubahan</button>
            <a href="?page=bayar" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Catat Pembayaran Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <?php if (!$pesanan_belum_bayar): ?>
        <div class="info-banner">Semua pesanan sudah memiliki catatan pembayaran.</div>
    <?php endif; ?>
    <form method="POST" action="?page=bayar">
        <div class="form-grid">
            <div class="field">
                <label for="add-byr-id">ID Pembayaran</label>
                <input id="add-byr-id" type="text" name="pembayaran_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'pembayaran', 'pembayaran_id', 'BYR-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="pilih-bayar">Nomor Nota</label>
                <select name="pesanan_id" id="pilih-bayar" required>
                    <option value="">Pilih nota (belum dibayar)...</option>
                    <?php foreach ($pesanan_belum_bayar as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>" data-total="<?= e($p['total_tagihan']) ?>" <?= ($prefill_pesanan === $p['pesanan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?> (<?= rupiah($p['total_tagihan']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-byr-tgl">Tanggal Bayar</label>
                <input id="add-byr-tgl" type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="field">
                <label for="input-bayar">Jumlah Bayar (Rp)</label>
                <input type="number" name="jumlah" id="input-bayar" min="0" placeholder="Otomatis terisi sesuai tagihan" required>
            </div>
            <div class="field">
                <label for="add-byr-metode">Metode Bayar</label>
                <select id="add-byr-metode" name="metode"><?php opsi($daftar_metode); ?></select>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_bayar" class="tombol">Simpan Pembayaran</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Rekap Pembayaran per Metode</h3>
        <span class="subjudul" style="margin:0;">Total terkumpul: <strong><?= rupiah($total_semua_bayar) ?></strong></span>
    </div>
    <?php if (!$rekap_bayar): ?>
        <div class="kosong">Belum ada transaksi pembayaran tercatat.</div>
    <?php else: ?>
    <div class="metode-grid">
        <?php foreach ($rekap_bayar as $r):
            $persen = $total_semua_bayar > 0 ? round(($r['total'] / $total_semua_bayar) * 100) : 0;
        ?>
        <div class="metode-kartu">
            <div class="metode-atas">
                <span class="metode-nama"><?= e($r['metode_bayar']) ?></span>
                <span class="metode-trx"><?= (int) $r['jumlah_transaksi'] ?> trx (<?= $persen ?>%)</span>
            </div>
            <div class="metode-total"><?= rupiah($r['total']) ?></div>
            <div class="pipeline-bar"><span style="width: <?= $persen ?>%"></span></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Status Pembayaran per Pesanan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-bayar"><?= count($daftar_bayar) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-bayar" data-filter="semua">Semua</button>
            <button type="button" class="btn-filter" data-tabel="tabel-bayar" data-filter="belum">Belum Bayar</button>
            <button type="button" class="btn-filter" data-tabel="tabel-bayar" data-filter="kurang">Kurang Bayar</button>
            <button type="button" class="btn-filter" data-tabel="tabel-bayar" data-filter="lunas">Lunas</button>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-bayar" placeholder="Cari nota, pelanggan, metode..." aria-label="Cari pembayaran">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-bayar">
            <tr><th>Nota</th><th>Pelanggan</th><th class="angka">Tagihan</th><th class="angka">Dibayar</th><th>Metode &amp; Tgl</th><th>Status</th><th>Aksi</th></tr>
            <?php if (!$daftar_bayar): ?>
                <tr><td colspan="7" class="kosong">Belum ada pesanan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_bayar as $row):
                if (!$row['pembayaran_id']) {
                    $status_bayar = 'Belum Bayar';
                    $slug = 'belum';
                } elseif ($row['jumlah_bayar'] >= $row['total_tagihan']) {
                    $status_bayar = 'Lunas';
                    $slug = 'lunas';
                } else {
                    $status_bayar = 'Kurang Bayar';
                    $slug = 'kurang';
                }
            ?>
            <tr data-row="1" data-filter="<?= $slug ?>">
                <td><a href="?page=detail&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>" class="tautan-halus"><?= e($row['nomor_nota']) ?></a></td>
                <td><strong><?= e($row['nama_pelanggan']) ?></strong></td>
                <td class="angka"><?= rupiah($row['total_tagihan']) ?></td>
                <td class="angka"><strong><?= $row['pembayaran_id'] ? rupiah($row['jumlah_bayar']) : '-' ?></strong></td>
                <td>
                    <?php if ($row['pembayaran_id']): ?>
                        <span><?= e($row['metode_bayar']) ?></span>
                        <span class="sub-sel"><?= e($row['tanggal_bayar']) ?></span>
                    <?php else: ?>
                        <span class="sub-sel">-</span>
                    <?php endif; ?>
                </td>
                <td><span class="badge-jenis <?= kelas_badge_status($status_bayar) ?>"><?= e($status_bayar) ?></span></td>
                <td class="aksi">
                    <?php if ($row['pembayaran_id']): ?>
                        <a href="?page=bayar&amp;edit_bayar=<?= urlencode($row['pembayaran_id']) ?>" class="aksi-edit">Edit</a>
                        <form method="POST" action="?page=bayar" onsubmit="return konfirmasiHapus(this)"
                              data-pesan="<?= e('Yakin ingin menghapus pembayaran nota ' . $row['nomor_nota'] . '?') ?>">
                            <input type="hidden" name="delete_bayar" value="<?= e($row['pembayaran_id']) ?>">
                            <button type="submit" class="tombol-hapus">Hapus</button>
                        </form>
                    <?php else: ?>
                        <a href="?page=bayar&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>&amp;tambah=1" class="tombol-kecil">+ Bayar</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada data pembayaran yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php
$skrip_bayar = '<script>
function isiNominalTagihan() {
    var sel = document.getElementById("pilih-bayar");
    var inp = document.getElementById("input-bayar");
    if (!sel || !inp) return;
    var opt = sel.options[sel.selectedIndex];
    var total = opt ? opt.getAttribute("data-total") : "";
    inp.value = total ? total : "";
}
var selBayar = document.getElementById("pilih-bayar");
if (selBayar) {
    selBayar.addEventListener("change", isiNominalTagihan);
    if (selBayar.value) isiNominalTagihan();
}
</script>';

render_footer($skrip_bayar);
?>
