<?php
// ==========================================
// HALAMAN CRUD TABEL PENGGAJIAN
// total_gaji = gaji pokok karyawan + bonus
// ==========================================

if (isset($_POST['submit_gaji'])) {
    $karyawan = $_POST['karyawan_id'];
    $bulan    = $_POST['bulan'];
    $tahun    = (int) $_POST['tahun'];
    $bonus    = trim($_POST['bonus']) === '' ? 0 : (int) $_POST['bonus'];
    $tgl      = $_POST['tgl'];

    $kary     = ambil_satu($conn, 'karyawan', 'karyawan_id', $karyawan);
    $no_bulan = array_search($bulan, $daftar_bulan);

    if (!$kary || $no_bulan === false || $tahun < 2000 || !$tgl) {
        flash('gagal', 'Input tidak valid. Pilih karyawan, bulan, tahun, dan tanggal bayar.');
    } elseif ($bonus < 0) {
        flash('gagal', 'Bonus tidak boleh negatif.');
    } else {
        $periode = $bulan . ' ' . $tahun;
        $cek = pg_query_params($conn, "SELECT 1 FROM penggajian WHERE karyawan_id = $1 AND periode = $2", array($karyawan, $periode));

        if (pg_num_rows($cek) > 0) {
            flash('gagal', 'Gaji ' . $kary['nama_karyawan'] . ' untuk periode ' . $periode . ' sudah tercatat. Gunakan tombol Edit.');
        } else {
            $id    = id_berikutnya($conn, 'penggajian', 'penggajian_id', 'GJ-' . $tahun . str_pad($no_bulan + 1, 2, '0', STR_PAD_LEFT) . '-', 2);
            $total = (int) $kary['gaji_pokok'] + $bonus;
            $result = pg_query_params($conn,
                "INSERT INTO penggajian (penggajian_id, karyawan_id, periode, bonus, total_gaji, tanggal_bayar) VALUES ($1, $2, $3, $4, $5, $6)",
                array($id, $karyawan, $periode, $bonus, $total, $tgl));

            if ($result) flash('sukses', 'Gaji ' . $kary['nama_karyawan'] . ' periode ' . $periode . ' berhasil dicatat!');
            else         flash('gagal', 'Gagal mencatat penggajian.');
        }
    }
    kembali('gaji');
}

if (isset($_POST['update_gaji'])) {
    $id    = $_POST['penggajian_id'];
    $bonus = trim($_POST['bonus']) === '' ? 0 : (int) $_POST['bonus'];
    $tgl   = $_POST['tgl'];

    if (!($id && $tgl)) {
        flash('gagal', 'Input tidak valid. Pastikan tanggal bayar terisi.');
    } elseif ($bonus < 0) {
        flash('gagal', 'Bonus tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE penggajian SET total_gaji = (total_gaji - COALESCE(bonus, 0)) + $1, bonus = $1, tanggal_bayar = $2
             WHERE penggajian_id = $3",
            array($bonus, $tgl, $id));

        if ($result) flash('sukses', 'Data penggajian berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data penggajian.');
    }
    kembali('gaji');
}

if (isset($_POST['delete_gaji'])) {
    hapus_baris($conn, 'penggajian', 'penggajian_id', $_POST['delete_gaji'], 'Data penggajian');
    kembali('gaji');
}

$edit_gaji = null;
if (isset($_GET['edit_gaji'])) {
    $res = pg_query_params($conn,
        "SELECT g.*, k.nama_karyawan, (g.total_gaji - COALESCE(g.bonus, 0)) AS gaji_pokok
         FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id WHERE g.penggajian_id = $1",
        array($_GET['edit_gaji']));
    $edit_gaji = pg_fetch_assoc($res) ?: null;
}

$prefill_karyawan = isset($_GET['karyawan_id']) ? trim($_GET['karyawan_id']) : '';

$daftar_karyawan = pg_fetch_all(pg_query($conn, "SELECT karyawan_id, nama_karyawan, peran, gaji_pokok FROM karyawan ORDER BY nama_karyawan")) ?: array();
$daftar_gaji = pg_fetch_all(pg_query($conn,
    "SELECT g.*, k.nama_karyawan, k.peran, (g.total_gaji - COALESCE(g.bonus, 0)) AS gaji_pokok
     FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id
     ORDER BY g.tanggal_bayar DESC, g.penggajian_id DESC")) ?: array();

$total_pokok_bayar = 0;
$total_bonus_bayar = 0;
$total_gaji_bayar = 0;
$periode_unik = array();
foreach ($daftar_gaji as $g) {
    $total_pokok_bayar += (int) $g['gaji_pokok'];
    $total_bonus_bayar += (int) $g['bonus'];
    $total_gaji_bayar  += (int) $g['total_gaji'];
    $periode_unik[$g['periode']] = true;
}

$buka_tambah = !$edit_gaji && panel_tambah_terbuka(array('karyawan_id'));
$aksi_header = $edit_gaji
    ? '<a href="?page=gaji" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Catat Gaji</button>';

render_header('Penggajian & Bonus', 'gaji', array(
    'subjudul'    => 'Catat pembayaran gaji bulanan dan bonus karyawan (total = gaji pokok + bonus).',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Slip Gaji</span>
        <b><?= count($daftar_gaji) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Gaji Pokok</span>
        <b><?= rupiah($total_pokok_bayar) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Bonus</span>
        <b><?= rupiah($total_bonus_bayar) ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Total Dibayarkan</span>
        <b><?= rupiah($total_gaji_bayar) ?></b>
    </div>
</div>

<?php if ($edit_gaji): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Gaji: <?= e($edit_gaji['nama_karyawan']) ?> &mdash; <?= e($edit_gaji['periode']) ?></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=gaji">
        <input type="hidden" name="penggajian_id" value="<?= e($edit_gaji['penggajian_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label>Gaji Pokok</label>
                <input type="text" value="<?= rupiah($edit_gaji['gaji_pokok']) ?>" disabled>
            </div>
            <div class="field">
                <label for="edit-gj-bonus">Bonus (Rp)</label>
                <input id="edit-gj-bonus" type="number" name="bonus" min="0" value="<?= e($edit_gaji['bonus']) ?>" data-pokok="<?= (int) $edit_gaji['gaji_pokok'] ?>" oninput="hitungTotalGajiEdit()">
            </div>
            <div class="field">
                <label for="edit-gj-tgl">Tanggal Bayar</label>
                <input id="edit-gj-tgl" type="date" name="tgl" value="<?= e($edit_gaji['tanggal_bayar']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_gaji" class="tombol">Simpan Perubahan</button>
            <a href="?page=gaji" class="batal">Batal</a>
            <div class="pratinjau-hitung" id="pratinjau-gaji-edit">Total Gaji: <strong><?= rupiah($edit_gaji['total_gaji']) ?></strong></div>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Catat Gaji Bulanan</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=gaji">
        <div class="form-grid">
            <div class="field">
                <label for="add-gj-kry">Karyawan</label>
                <select id="add-gj-kry" name="karyawan_id" onchange="hitungTotalGajiBaru()" required>
                    <option value="" data-pokok="0">Pilih karyawan...</option>
                    <?php foreach ($daftar_karyawan as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>" data-pokok="<?= (int) $k['gaji_pokok'] ?>" <?= ($prefill_karyawan === $k['karyawan_id']) ? 'selected' : '' ?>>
                            <?= e($k['nama_karyawan']) ?> - <?= e($k['peran']) ?> (<?= rupiah($k['gaji_pokok']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-gj-bln">Bulan</label>
                <select id="add-gj-bln" name="bulan"><?php opsi($daftar_bulan, $daftar_bulan[(int) date('n') - 1]); ?></select>
            </div>
            <div class="field">
                <label for="add-gj-thn">Tahun</label>
                <input id="add-gj-thn" type="number" name="tahun" min="2000" max="2100" value="<?= date('Y') ?>" required>
            </div>
            <div class="field">
                <label for="add-gj-bonus">Bonus (Rp)</label>
                <input id="add-gj-bonus" type="number" name="bonus" min="0" value="0" placeholder="0" oninput="hitungTotalGajiBaru()">
            </div>
            <div class="field">
                <label for="add-gj-tgl">Tanggal Bayar</label>
                <input id="add-gj-tgl" type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_gaji" class="tombol">Simpan Gaji</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
            <div class="pratinjau-hitung" id="pratinjau-gaji-baru">Estimasi Total Gaji: <strong>Rp 0</strong></div>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Riwayat Penggajian</h3>
            <span class="jumlah-tampil" data-tabel="tabel-gaji"><?= count($daftar_gaji) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-gaji" data-filter="semua">Semua</button>
            <?php foreach (array_slice(array_keys($periode_unik), 0, 4) as $pr):
                $slug = 'per-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($pr));
            ?>
                <button type="button" class="btn-filter" data-tabel="tabel-gaji" data-filter="<?= e($slug) ?>"><?= e($pr) ?></button>
            <?php endforeach; ?>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-gaji" placeholder="Cari karyawan atau periode..." aria-label="Cari penggajian">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-gaji">
            <tr><th>ID</th><th>Karyawan</th><th>Periode</th><th class="angka">Gaji Pokok</th><th class="angka">Bonus</th><th class="angka">Total Gaji</th><th>Tgl Bayar</th><th>Aksi</th></tr>
            <?php if (!$daftar_gaji): ?>
                <tr><td colspan="8" class="kosong">Belum ada data penggajian.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_gaji as $row):
                $slug = 'per-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($row['periode']));
            ?>
            <tr data-row="1" data-filter="<?= e($slug) ?>">
                <td><span class="kode"><?= e($row['penggajian_id']) ?></span></td>
                <td>
                    <strong><?= e($row['nama_karyawan']) ?></strong>
                    <span class="sub-sel"><?= e($row['peran']) ?></span>
                </td>
                <td><span class="badge-jenis badge-ungu"><?= e($row['periode']) ?></span></td>
                <td class="angka"><?= rupiah($row['gaji_pokok']) ?></td>
                <td class="angka"><?= rupiah($row['bonus']) ?></td>
                <td class="angka"><strong><?= rupiah($row['total_gaji']) ?></strong></td>
                <td><?= e($row['tanggal_bayar']) ?></td>
                <td class="aksi">
                    <a href="?page=gaji&amp;edit_gaji=<?= urlencode($row['penggajian_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=gaji" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus gaji ' . $row['nama_karyawan'] . ' periode ' . $row['periode'] . '?') ?>">
                        <input type="hidden" name="delete_gaji" value="<?= e($row['penggajian_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="8" class="kosong">Tidak ada data penggajian yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php
$skrip_gaji = '<script>
function hitungTotalGajiBaru() {
    var sel = document.getElementById("add-gj-kry");
    var bonusEl = document.getElementById("add-gj-bonus");
    var box = document.getElementById("pratinjau-gaji-baru");
    if (!sel || !bonusEl || !box) return;
    var opt = sel.options[sel.selectedIndex];
    var pokok = parseInt((opt && opt.getAttribute("data-pokok")) || "0", 10);
    var bonus = Math.max(0, parseInt(bonusEl.value || "0", 10));
    box.innerHTML = "Pokok Rp " + pokok.toLocaleString("id-ID") + " + Bonus Rp " + bonus.toLocaleString("id-ID") + " = <strong>Rp " + (pokok + bonus).toLocaleString("id-ID") + "</strong>";
}
function hitungTotalGajiEdit() {
    var bonusEl = document.getElementById("edit-gj-bonus");
    var box = document.getElementById("pratinjau-gaji-edit");
    if (!bonusEl || !box) return;
    var pokok = parseInt(bonusEl.getAttribute("data-pokok") || "0", 10);
    var bonus = Math.max(0, parseInt(bonusEl.value || "0", 10));
    box.innerHTML = "Total Gaji: <strong>Rp " + (pokok + bonus).toLocaleString("id-ID") + "</strong>";
}
hitungTotalGajiBaru();
</script>';

render_footer($skrip_gaji);
?>
