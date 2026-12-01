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
    $no_bulan = array_search($bulan, $daftar_bulan); // 0 = Januari ... 11 = Desember, false kalau tidak ada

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

// Update: total_gaji dihitung ulang dari gaji pokok saat itu (total lama dikurangi bonus lama) ditambah bonus baru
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
        "SELECT g.*, k.nama_karyawan FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id WHERE g.penggajian_id = $1",
        array($_GET['edit_gaji']));
    $edit_gaji = pg_fetch_assoc($res) ?: null;
}

$daftar_karyawan = pg_fetch_all(pg_query($conn, "SELECT karyawan_id, nama_karyawan, peran, gaji_pokok FROM karyawan ORDER BY karyawan_id")) ?: array();
$daftar_gaji = pg_fetch_all(pg_query($conn,
    "SELECT g.*, k.nama_karyawan, k.peran, (g.total_gaji - COALESCE(g.bonus, 0)) AS gaji_pokok
     FROM penggajian g JOIN karyawan k ON k.karyawan_id = g.karyawan_id
     ORDER BY g.tanggal_bayar DESC, g.penggajian_id DESC")) ?: array();

render_header('Penggajian & Bonus', 'gaji');
?>

<section class="kotak">
    <h3>Catat gaji bulanan (total = gaji pokok + bonus)</h3>
    <form method="POST" action="?page=gaji" class="form-baris">
        <select name="karyawan_id" required>
            <option value="">Pilih karyawan</option>
            <?php foreach ($daftar_karyawan as $k): ?>
                <option value="<?= e($k['karyawan_id']) ?>"><?= e($k['nama_karyawan']) ?> - <?= e($k['peran']) ?> (<?= rupiah($k['gaji_pokok']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <select name="bulan"><?php opsi($daftar_bulan, $daftar_bulan[(int) date('n') - 1]); ?></select>
        <input type="number" name="tahun" min="2000" max="2100" value="<?= date('Y') ?>" required>
        <input type="number" name="bonus" min="0" placeholder="Bonus (Rp)">
        <input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required>
        <button type="submit" name="submit_gaji" class="tombol">Simpan gaji</button>
    </form>
</section>

<?php if ($edit_gaji): ?>
<section class="kotak kotak-edit">
    <h3>Edit gaji: <?= e($edit_gaji['nama_karyawan']) ?> - <?= e($edit_gaji['periode']) ?></h3>
    <form method="POST" action="?page=gaji" class="form-baris">
        <input type="hidden" name="penggajian_id" value="<?= e($edit_gaji['penggajian_id']) ?>">
        <input type="number" name="bonus" min="0" value="<?= e($edit_gaji['bonus']) ?>" placeholder="Bonus (Rp)">
        <input type="date" name="tgl" value="<?= e($edit_gaji['tanggal_bayar']) ?>" required>
        <button type="submit" name="update_gaji" class="tombol">Simpan perubahan</button>
        <a href="?page=gaji" class="batal">Batal</a>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Riwayat penggajian</h3>
        <input class="cari" data-tabel="tabel-gaji" placeholder="Cari karyawan atau periode..." aria-label="Cari penggajian">
    </div>
    <div class="tabel-wrap">
        <table id="tabel-gaji">
            <tr><th>ID</th><th>Karyawan</th><th>Periode</th><th>Gaji Pokok</th><th>Bonus</th><th>Total Gaji</th><th>Tgl Bayar</th><th>Aksi</th></tr>
            <?php if (!$daftar_gaji): ?>
                <tr><td colspan="8" class="kosong">Belum ada data penggajian.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_gaji as $row): ?>
            <tr>
                <td><?= e($row['penggajian_id']) ?></td>
                <td><?= e($row['nama_karyawan']) ?></td>
                <td><?= e($row['periode']) ?></td>
                <td><?= rupiah($row['gaji_pokok']) ?></td>
                <td><?= rupiah($row['bonus']) ?></td>
                <td><?= rupiah($row['total_gaji']) ?></td>
                <td><?= e($row['tanggal_bayar']) ?></td>
                <td class="aksi">
                    <a href="?page=gaji&amp;edit_gaji=<?= urlencode($row['penggajian_id']) ?>">Edit</a>
                    <form method="POST" action="?page=gaji" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus gaji ' . $row['nama_karyawan'] . ' periode ' . $row['periode'] . '?') ?>">
                        <input type="hidden" name="delete_gaji" value="<?= e($row['penggajian_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</section>

<?php render_footer(); ?>
