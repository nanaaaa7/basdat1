<?php
// ==========================================
// HALAMAN CRUD TABEL KARYAWAN
// ==========================================

if (isset($_POST['submit_karyawan'])) {
    $id     = trim($_POST['karyawan_id']);
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $peran  = trim($_POST['peran']);
    $cabang = trim($_POST['cabang']);
    $gaji   = trim($_POST['gaji']);

    if (!($id && $nama && $telp && $peran && $cabang && $gaji !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } elseif ((int) $gaji < 0) {
        flash('gagal', 'Gaji pokok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO karyawan (karyawan_id, nama_karyawan, no_telp_kary, peran, cabang, gaji_pokok) VALUES ($1, $2, $3, $4, $5, $6)",
            array($id, $nama, $telp, $peran, $cabang, (int) $gaji));

        if ($result) flash('sukses', 'Karyawan berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID Karyawan '$id' sudah terdaftar. Gunakan ID lain."));
    }
    kembali('karyawan');
}

if (isset($_POST['update_karyawan'])) {
    $id     = $_POST['karyawan_id'];
    $nama   = trim($_POST['nama']);
    $telp   = trim($_POST['telp']);
    $peran  = trim($_POST['peran']);
    $cabang = trim($_POST['cabang']);
    $gaji   = trim($_POST['gaji']);

    if (!($id && $nama && $telp && $peran && $cabang && $gaji !== '')) {
        flash('gagal', 'Input tidak valid. Pastikan semua kolom terisi.');
    } elseif (!telp_valid($telp)) {
        flash('gagal', 'No. telepon harus 8-15 digit angka.');
    } elseif ((int) $gaji < 0) {
        flash('gagal', 'Gaji pokok tidak boleh negatif.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE karyawan SET nama_karyawan = $1, no_telp_kary = $2, peran = $3, cabang = $4, gaji_pokok = $5 WHERE karyawan_id = $6",
            array($nama, $telp, $peran, $cabang, (int) $gaji, $id));

        if ($result) flash('sukses', 'Data karyawan berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui data karyawan.');
    }
    kembali('karyawan');
}

if (isset($_POST['delete_karyawan'])) {
    hapus_baris($conn, 'karyawan', 'karyawan_id', $_POST['delete_karyawan'], 'Karyawan');
    kembali('karyawan');
}

$edit_karyawan   = isset($_GET['edit_karyawan']) ? ambil_satu($conn, 'karyawan', 'karyawan_id', $_GET['edit_karyawan']) : null;
$daftar_karyawan = pg_fetch_all(pg_query($conn, "SELECT * FROM karyawan ORDER BY karyawan_id")) ?: array();

$daftar_cabang_unik = array();
$daftar_peran_unik = array();
$total_gaji_pokok = 0;
foreach ($daftar_karyawan as $k) {
    $daftar_cabang_unik[$k['cabang']] = true;
    $daftar_peran_unik[$k['peran']] = true;
    $total_gaji_pokok += (int) $k['gaji_pokok'];
}

function kelas_peran($peran) {
    switch ($peran) {
        case 'Kurir':             return 'badge-ungu';
        case 'Kasir':             return 'badge-sukses';
        case 'Operator Cuci':     return 'badge-info';
        case 'Setrika & Packing': return 'badge-peringatan';
        default:                  return 'badge-netral';
    }
}

$buka_tambah = !$edit_karyawan && panel_tambah_terbuka();
$aksi_header = $edit_karyawan
    ? '<a href="?page=karyawan" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Tambah Karyawan</button>';

render_header('Karyawan', 'karyawan', array(
    'subjudul'    => 'Kelola tim operasional per cabang, peran kerja, dan gaji pokok bulanan.',
    'aksi_header' => $aksi_header,
));
?>

<datalist id="daftar-peran">
    <option value="Kasir"><option value="Operator Cuci"><option value="Setrika &amp; Packing"><option value="Kurir">
</datalist>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Karyawan</span>
        <b><?= count($daftar_karyawan) ?></b>
    </div>
    <div class="stat-item">
        <span>Cabang Aktif</span>
        <b><?= count($daftar_cabang_unik) ?></b>
    </div>
    <div class="stat-item">
        <span>Total Gaji Pokok / Bulan</span>
        <b><?= rupiah($total_gaji_pokok) ?></b>
    </div>
</div>

<?php if ($edit_karyawan): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Karyawan <span class="kode"><?= e($edit_karyawan['karyawan_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=karyawan">
        <input type="hidden" name="karyawan_id" value="<?= e($edit_karyawan['karyawan_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-kry-nama">Nama Karyawan</label>
                <input id="edit-kry-nama" type="text" name="nama" maxlength="50" value="<?= e($edit_karyawan['nama_karyawan']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-kry-telp">No. Telepon</label>
                <input id="edit-kry-telp" type="text" name="telp" maxlength="15" value="<?= e($edit_karyawan['no_telp_kary']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-kry-peran">Peran</label>
                <input id="edit-kry-peran" type="text" name="peran" maxlength="30" list="daftar-peran" value="<?= e($edit_karyawan['peran']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-kry-cabang">Cabang</label>
                <input id="edit-kry-cabang" type="text" name="cabang" maxlength="30" value="<?= e($edit_karyawan['cabang']) ?>" required>
            </div>
            <div class="field">
                <label for="edit-kry-gaji">Gaji Pokok (Rp)</label>
                <input id="edit-kry-gaji" type="number" name="gaji" min="0" value="<?= e($edit_karyawan['gaji_pokok']) ?>" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_karyawan" class="tombol">Simpan Perubahan</button>
            <a href="?page=karyawan" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Tambah Karyawan Baru</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <form method="POST" action="?page=karyawan">
        <div class="form-grid">
            <div class="field">
                <label for="add-kry-id">ID Karyawan</label>
                <input id="add-kry-id" type="text" name="karyawan_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'karyawan', 'karyawan_id', 'KRY-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-kry-nama">Nama Karyawan</label>
                <input id="add-kry-nama" type="text" name="nama" maxlength="50" placeholder="Mis. Andi Saputra" required>
            </div>
            <div class="field">
                <label for="add-kry-telp">No. Telepon (8-15 digit)</label>
                <input id="add-kry-telp" type="text" name="telp" maxlength="15" placeholder="Mis. 085711223344" required>
            </div>
            <div class="field">
                <label for="add-kry-peran">Peran</label>
                <input id="add-kry-peran" type="text" name="peran" maxlength="30" list="daftar-peran" placeholder="Mis. Kurir" required>
            </div>
            <div class="field">
                <label for="add-kry-cabang">Cabang</label>
                <input id="add-kry-cabang" type="text" name="cabang" maxlength="30" placeholder="Mis. Cabang Dramaga" required>
            </div>
            <div class="field">
                <label for="add-kry-gaji">Gaji Pokok (Rp)</label>
                <input id="add-kry-gaji" type="number" name="gaji" min="0" placeholder="Mis. 2500000" required>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_karyawan" class="tombol">Simpan Karyawan</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Karyawan</h3>
            <span class="jumlah-tampil" data-tabel="tabel-karyawan"><?= count($daftar_karyawan) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-karyawan" data-filter="semua">Semua</button>
            <?php foreach (array_keys($daftar_peran_unik) as $pr):
                $slug = 'pr-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($pr));
            ?>
                <button type="button" class="btn-filter" data-tabel="tabel-karyawan" data-filter="<?= e($slug) ?>"><?= e($pr) ?></button>
            <?php endforeach; ?>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-karyawan" placeholder="Cari nama, peran, cabang..." aria-label="Cari karyawan">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-karyawan">
            <tr><th>ID</th><th>Nama Karyawan</th><th>No. Telepon</th><th>Peran</th><th>Cabang</th><th class="angka">Gaji Pokok</th><th>Aksi</th></tr>
            <?php if (!$daftar_karyawan): ?>
                <tr><td colspan="7" class="kosong">Belum ada karyawan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_karyawan as $row):
                $slug = 'pr-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($row['peran']));
            ?>
            <tr data-row="1" data-filter="<?= e($slug) ?>">
                <td><span class="kode"><?= e($row['karyawan_id']) ?></span></td>
                <td><strong><?= e($row['nama_karyawan']) ?></strong></td>
                <td><a class="tautan-telp" href="tel:<?= e($row['no_telp_kary']) ?>"><?= e($row['no_telp_kary']) ?></a></td>
                <td><span class="badge-jenis <?= kelas_peran($row['peran']) ?>"><?= e($row['peran']) ?></span></td>
                <td><?= e($row['cabang']) ?></td>
                <td class="angka"><strong><?= rupiah($row['gaji_pokok']) ?></strong></td>
                <td class="aksi">
                    <a href="?page=gaji&amp;karyawan_id=<?= urlencode($row['karyawan_id']) ?>&amp;tambah=1" class="tombol-kecil" title="Catat gaji karyawan ini">Catat Gaji</a>
                    <a href="?page=karyawan&amp;edit_karyawan=<?= urlencode($row['karyawan_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=karyawan" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus karyawan ' . $row['nama_karyawan'] . '?') ?>">
                        <input type="hidden" name="delete_karyawan" value="<?= e($row['karyawan_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada karyawan yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
