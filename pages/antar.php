<?php
// ==========================================
// HALAMAN CRUD TABEL AMBIL_ANTAR (JADWAL JEMPUT/ANTAR + KURIR)
// ==========================================

if (isset($_POST['submit_antar'])) {
    $id      = trim($_POST['ambil_antar_id']);
    $pesanan = $_POST['pesanan_id'];
    $kurir   = $_POST['karyawan_id'];
    $jemput  = $_POST['jemput'];
    $antar   = $_POST['antar'];
    $status  = $_POST['status'];

    if (!($id && $pesanan && $kurir && $jemput && in_array($status, $daftar_status_antar))) {
        flash('gagal', 'Input tidak valid. Pastikan nota, kurir, dan waktu jemput terisi.');
    } elseif ($antar && $antar < $jemput) {
        flash('gagal', 'Waktu pengantaran tidak boleh lebih awal dari waktu penjemputan.');
    } else {
        $result = pg_query_params($conn,
            "INSERT INTO ambil_antar (ambil_antar_id, waktu_penjemputan, waktu_pengantaran, status_pengiriman, pesanan_id, karyawan_id)
             VALUES ($1, $2, $3, $4, $5, $6)",
            array($id, $jemput, ($antar ? $antar : null), $status, $pesanan, $kurir));

        if ($result) flash('sukses', 'Jadwal ambil-antar berhasil ditambahkan!');
        else         flash('gagal', pesan_error(pg_last_error($conn), "ID '$id' sudah dipakai, atau pesanan ini sudah punya jadwal ambil-antar."));
    }
    kembali('antar');
}

if (isset($_POST['update_antar'])) {
    $id     = $_POST['ambil_antar_id'];
    $kurir  = $_POST['karyawan_id'];
    $jemput = $_POST['jemput'];
    $antar  = $_POST['antar'];
    $status = $_POST['status'];

    if (!($id && $kurir && $jemput && in_array($status, $daftar_status_antar))) {
        flash('gagal', 'Input tidak valid. Pastikan kurir dan waktu jemput terisi.');
    } elseif ($antar && $antar < $jemput) {
        flash('gagal', 'Waktu pengantaran tidak boleh lebih awal dari waktu penjemputan.');
    } else {
        $result = pg_query_params($conn,
            "UPDATE ambil_antar SET waktu_penjemputan = $1, waktu_pengantaran = $2, status_pengiriman = $3, karyawan_id = $4
             WHERE ambil_antar_id = $5",
            array($jemput, ($antar ? $antar : null), $status, $kurir, $id));

        if ($result) flash('sukses', 'Jadwal ambil-antar berhasil diperbarui!');
        else         flash('gagal', 'Gagal memperbarui jadwal ambil-antar.');
    }
    kembali('antar');
}

// Update status cepat langsung dari tabel
if (isset($_POST['update_status_antar'])) {
    $id     = $_POST['ambil_antar_id'];
    $status = $_POST['status'];

    if (!($id && in_array($status, $daftar_status_antar))) {
        flash('gagal', 'Status pengiriman tidak valid.');
    } else {
        if ($status === 'Terkirim') {
            $query = "UPDATE ambil_antar SET status_pengiriman = $1, waktu_pengantaran = COALESCE(waktu_pengantaran, CURRENT_TIMESTAMP) WHERE ambil_antar_id = $2";
        } else {
            $query = "UPDATE ambil_antar SET status_pengiriman = $1 WHERE ambil_antar_id = $2";
        }
        $result = pg_query_params($conn, $query, array($status, $id));
        if ($result) flash('sukses', 'Status pengiriman diubah menjadi ' . $status . '.');
        else         flash('gagal', 'Gagal memperbarui status pengiriman.');
    }
    kembali('antar');
}

if (isset($_POST['delete_antar'])) {
    hapus_baris($conn, 'ambil_antar', 'ambil_antar_id', $_POST['delete_antar'], 'Jadwal ambil-antar');
    kembali('antar');
}

$edit_antar = isset($_GET['edit_antar']) ? ambil_satu($conn, 'ambil_antar', 'ambil_antar_id', $_GET['edit_antar']) : null;
$prefill_pesanan = isset($_GET['pesanan_id']) ? trim($_GET['pesanan_id']) : '';

$daftar_kurir = pg_fetch_all(pg_query($conn,
    "SELECT karyawan_id, nama_karyawan, cabang FROM karyawan WHERE peran = 'Kurir' ORDER BY karyawan_id")) ?: array();

$pesanan_belum_antar = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan
     FROM pesanan p JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     WHERE NOT EXISTS (SELECT 1 FROM ambil_antar a WHERE a.pesanan_id = p.pesanan_id)
     ORDER BY p.nomor_nota")) ?: array();

$daftar_antar = pg_fetch_all(pg_query($conn,
    "SELECT a.*, p.nomor_nota, pl.nama_pelanggan, pl.alamat, k.nama_karyawan
     FROM ambil_antar a
     JOIN pesanan p    ON p.pesanan_id = a.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN karyawan k   ON k.karyawan_id = a.karyawan_id
     ORDER BY a.waktu_penjemputan DESC, a.ambil_antar_id DESC")) ?: array();

$jml_menunggu = 0;
$jml_proses = 0;
$jml_terkirim = 0;
foreach ($daftar_antar as $a) {
    if ($a['status_pengiriman'] === 'Menunggu Dijemput') $jml_menunggu++;
    elseif ($a['status_pengiriman'] === 'Terkirim') $jml_terkirim++;
    else $jml_proses++;
}

$buka_tambah = !$edit_antar && panel_tambah_terbuka(array('pesanan_id'));
$aksi_header = $edit_antar
    ? '<a href="?page=antar" class="tombol-sekunder">&larr; Batal Edit</a>'
    : '<button type="button" class="tombol" id="btn-toggle-tambah" onclick="togglePanelTambah()" aria-expanded="' . ($buka_tambah ? 'true' : 'false') . '">+ Jadwalkan Antar</button>';

render_header('Jadwal Ambil & Antar', 'antar', array(
    'subjudul'    => 'Atur jadwal penjemputan, pengantaran kurir, dan perbarui status pengiriman.',
    'aksi_header' => $aksi_header,
));
?>

<div class="stat-strip">
    <div class="stat-item stat-aksen-ungu">
        <span>Total Jadwal</span>
        <b><?= count($daftar_antar) ?></b>
    </div>
    <div class="stat-item stat-aksen-peringatan">
        <span>Menunggu Dijemput</span>
        <b><?= $jml_menunggu ?></b>
    </div>
    <div class="stat-item">
        <span>Dijemput / Diantar</span>
        <b><?= $jml_proses ?></b>
    </div>
    <div class="stat-item stat-aksen-sukses">
        <span>Terkirim</span>
        <b><?= $jml_terkirim ?></b>
    </div>
</div>

<?php if ($edit_antar): ?>
<section class="kotak kotak-edit">
    <div class="kotak-header">
        <h3>Edit Jadwal <span class="kode"><?= e($edit_antar['ambil_antar_id']) ?></span></h3>
        <span class="pill-mode">Mode Edit</span>
    </div>
    <form method="POST" action="?page=antar">
        <input type="hidden" name="ambil_antar_id" value="<?= e($edit_antar['ambil_antar_id']) ?>">
        <div class="form-grid">
            <div class="field">
                <label for="edit-aa-kurir">Kurir Bertugas</label>
                <select id="edit-aa-kurir" name="karyawan_id" required>
                    <?php foreach ($daftar_kurir as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>" <?= ($k['karyawan_id'] == $edit_antar['karyawan_id']) ? 'selected' : '' ?>>
                            <?= e($k['nama_karyawan']) ?> (<?= e($k['cabang']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="edit-aa-jemput">Waktu Penjemputan</label>
                <input id="edit-aa-jemput" type="datetime-local" name="jemput" value="<?= e(nilai_waktu($edit_antar['waktu_penjemputan'])) ?>" required>
            </div>
            <div class="field">
                <label for="edit-aa-antar">Waktu Pengantaran (Opsional)</label>
                <input id="edit-aa-antar" type="datetime-local" name="antar" value="<?= e(nilai_waktu($edit_antar['waktu_pengantaran'])) ?>">
            </div>
            <div class="field">
                <label for="edit-aa-status">Status Pengiriman</label>
                <select id="edit-aa-status" name="status"><?php opsi($daftar_status_antar, $edit_antar['status_pengiriman']); ?></select>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="update_antar" class="tombol">Simpan Perubahan</button>
            <a href="?page=antar" class="batal">Batal</a>
        </div>
    </form>
</section>
<?php else: ?>
<section class="kotak kotak-tambah" id="panel-tambah" <?= $buka_tambah ? '' : 'hidden' ?>>
    <div class="kotak-header">
        <h3>Jadwalkan Penjemputan / Pengantaran</h3>
        <button type="button" class="batal" onclick="togglePanelTambah(false)">Tutup</button>
    </div>
    <?php if (!$pesanan_belum_antar): ?>
        <div class="info-banner">Semua pesanan yang ada saat ini sudah memiliki jadwal ambil-antar.</div>
    <?php endif; ?>
    <form method="POST" action="?page=antar">
        <div class="form-grid">
            <div class="field">
                <label for="add-aa-id">ID Jadwal</label>
                <input id="add-aa-id" type="text" name="ambil_antar_id" maxlength="12" value="<?= e(id_berikutnya($conn, 'ambil_antar', 'ambil_antar_id', 'AA-', 3)) ?>" required>
            </div>
            <div class="field">
                <label for="add-aa-psn">Nomor Nota</label>
                <select id="add-aa-psn" name="pesanan_id" required>
                    <option value="">Pilih nota (belum dijadwalkan)...</option>
                    <?php foreach ($pesanan_belum_antar as $p): ?>
                        <option value="<?= e($p['pesanan_id']) ?>" <?= ($prefill_pesanan === $p['pesanan_id']) ? 'selected' : '' ?>>
                            <?= e($p['nomor_nota']) ?> - <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-aa-kurir">Kurir Bertugas</label>
                <select id="add-aa-kurir" name="karyawan_id" required>
                    <option value="">Pilih kurir...</option>
                    <?php foreach ($daftar_kurir as $k): ?>
                        <option value="<?= e($k['karyawan_id']) ?>"><?= e($k['nama_karyawan']) ?> (<?= e($k['cabang']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="add-aa-jemput">Waktu Penjemputan</label>
                <input id="add-aa-jemput" type="datetime-local" name="jemput" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
            <div class="field">
                <label for="add-aa-antar">Waktu Pengantaran (Opsional)</label>
                <input id="add-aa-antar" type="datetime-local" name="antar">
            </div>
            <div class="field">
                <label for="add-aa-status">Status Pengiriman</label>
                <select id="add-aa-status" name="status"><?php opsi($daftar_status_antar); ?></select>
            </div>
        </div>
        <div class="form-aksi">
            <button type="submit" name="submit_antar" class="tombol">Simpan Jadwal</button>
            <button type="button" class="batal" onclick="togglePanelTambah(false)">Batal</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="kotak">
    <div class="judul-tabel">
        <div class="judul-tabel-kiri">
            <h3>Daftar Jadwal Ambil-Antar</h3>
            <span class="jumlah-tampil" data-tabel="tabel-antar"><?= count($daftar_antar) ?> data</span>
        </div>
        <div class="filter-grup">
            <button type="button" class="btn-filter aktif" data-tabel="tabel-antar" data-filter="semua">Semua</button>
            <?php foreach ($daftar_status_antar as $st):
                $slug = 'aa-' . strtolower(str_replace(' ', '-', $st));
            ?>
                <button type="button" class="btn-filter" data-tabel="tabel-antar" data-filter="<?= e($slug) ?>"><?= e($st) ?></button>
            <?php endforeach; ?>
            <div class="cari-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input class="cari cari-ikon" data-tabel="tabel-antar" placeholder="Cari nota, pelanggan, kurir..." aria-label="Cari jadwal">
            </div>
        </div>
    </div>
    <div class="tabel-wrap">
        <table id="tabel-antar">
            <tr><th>ID &amp; Nota</th><th>Pelanggan &amp; Alamat</th><th>Kurir</th><th>Waktu Jemput</th><th>Waktu Antar</th><th>Status Pengiriman</th><th>Aksi</th></tr>
            <?php if (!$daftar_antar): ?>
                <tr><td colspan="7" class="kosong">Belum ada jadwal ambil-antar.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_antar as $row):
                $slug = 'aa-' . strtolower(str_replace(' ', '-', $row['status_pengiriman']));
                $kelas_badge = kelas_badge_status($row['status_pengiriman']);
            ?>
            <tr data-row="1" data-filter="<?= e($slug) ?>">
                <td>
                    <span class="kode"><?= e($row['ambil_antar_id']) ?></span>
                    <span class="sub-sel"><?= e($row['nomor_nota']) ?></span>
                </td>
                <td>
                    <strong><?= e($row['nama_pelanggan']) ?></strong>
                    <span class="sub-sel"><?= e($row['alamat']) ?></span>
                </td>
                <td><?= e($row['nama_karyawan']) ?></td>
                <td><?= waktu($row['waktu_penjemputan']) ?></td>
                <td><?= waktu($row['waktu_pengantaran']) ?></td>
                <td>
                    <form method="POST" action="?page=antar">
                        <input type="hidden" name="ambil_antar_id" value="<?= e($row['ambil_antar_id']) ?>">
                        <input type="hidden" name="update_status_antar" value="1">
                        <select name="status" class="status <?= $kelas_badge ?>" onchange="this.form.submit()" aria-label="Status pengiriman <?= e($row['nomor_nota']) ?>">
                            <?php opsi($daftar_status_antar, $row['status_pengiriman']); ?>
                        </select>
                    </form>
                </td>
                <td class="aksi">
                    <a href="?page=antar&amp;edit_antar=<?= urlencode($row['ambil_antar_id']) ?>" class="aksi-edit">Edit</a>
                    <form method="POST" action="?page=antar" onsubmit="return konfirmasiHapus(this)"
                          data-pesan="<?= e('Yakin ingin menghapus jadwal ' . $row['ambil_antar_id'] . ' (nota ' . $row['nomor_nota'] . ')?') ?>">
                        <input type="hidden" name="delete_antar" value="<?= e($row['ambil_antar_id']) ?>">
                        <button type="submit" class="tombol-hapus">Hapus</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr class="baris-kosong-filter" style="display:none;"><td colspan="7" class="kosong">Tidak ada jadwal yang cocok dengan filter atau pencarian.</td></tr>
        </table>
    </div>
</section>

<?php render_footer(); ?>
