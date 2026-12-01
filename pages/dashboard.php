<?php
// ==========================================
// HALAMAN DASHBOARD / RINGKASAN
// ==========================================

$ringkas_pesanan = pg_fetch_assoc(pg_query($conn,
    "SELECT
        COUNT(*) AS total_pesanan,
        COUNT(*) FILTER (WHERE status_pesanan <> 'Selesai') AS jml_aktif,
        COUNT(*) FILTER (WHERE status_pesanan = 'Selesai') AS jml_selesai,
        COALESCE(SUM(total_tagihan) FILTER (WHERE status_pesanan = 'Selesai'), 0) AS pendapatan
     FROM pesanan"));

$jml_pelanggan = (int) pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM pelanggan"), 0, 0);
$jml_komplain_aktif = (int) pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM komplain WHERE status_komplain <> 'Selesai'"), 0, 0);

$status_counts_raw = pg_fetch_all(pg_query($conn,
    "SELECT status_pesanan, COUNT(*) AS jml FROM pesanan GROUP BY status_pesanan")) ?: array();
$status_counts = array();
foreach ($status_counts_raw as $sc) {
    $status_counts[$sc['status_pesanan']] = (int) $sc['jml'];
}
$total_semua_pesanan = max(1, (int) $ringkas_pesanan['total_pesanan']);

$pesanan_aktif_terbaru = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan, p.tanggal_terima, p.status_pesanan, p.total_tagihan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     WHERE p.status_pesanan <> 'Selesai'
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC
     LIMIT 6")) ?: array();

$bahan_menipis = pg_fetch_all(pg_query_params($conn,
    "SELECT * FROM bahan WHERE stok < $1 ORDER BY stok ASC, bahan_id ASC",
    array($batas_stok_menipis))) ?: array();

$antar_aktif = pg_fetch_all(pg_query($conn,
    "SELECT a.ambil_antar_id, a.status_pengiriman, a.waktu_penjemputan, p.nomor_nota, pl.nama_pelanggan, k.nama_karyawan
     FROM ambil_antar a
     JOIN pesanan p ON p.pesanan_id = a.pesanan_id
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     JOIN karyawan k ON k.karyawan_id = a.karyawan_id
     WHERE a.status_pengiriman <> 'Terkirim'
     ORDER BY a.waktu_penjemputan ASC
     LIMIT 5")) ?: array();

$aksi_header = '<a href="?page=pesanan&amp;tambah=1" class="tombol">+ Pesanan Baru</a>'
             . '<a href="?page=bayar&amp;tambah=1" class="tombol-sekunder">+ Catat Bayar</a>'
             . '<a href="?page=antar&amp;tambah=1" class="tombol-sekunder">+ Jadwal Antar</a>';

render_header('Dashboard Ringkasan', 'dashboard', array(
    'subjudul'    => 'Pantau pesanan aktif, alur proses cucian, pengiriman kurir, dan stok bahan baku.',
    'aksi_header' => $aksi_header,
));
?>

<div class="kpi-grid">
    <a class="kpi-kartu kpi-klik kpi-ungu" href="?page=pesanan&amp;filter=aktif" title="Lihat pesanan yang masih berjalan">
        <div>
            <span class="kpi-label">Pesanan Aktif</span>
            <b class="kpi-nilai"><?= (int) $ringkas_pesanan['jml_aktif'] ?></b>
            <span class="kpi-sub">Sedang diproses / diantar</span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
        </div>
    </a>

    <a class="kpi-kartu kpi-klik kpi-sukses" href="?page=pesanan&amp;filter=selesai" title="Lihat pesanan yang sudah selesai">
        <div>
            <span class="kpi-label">Pesanan Selesai</span>
            <b class="kpi-nilai"><?= (int) $ringkas_pesanan['jml_selesai'] ?></b>
            <span class="kpi-sub">Total selesai diproses</span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></svg>
        </div>
    </a>

    <a class="kpi-kartu kpi-klik kpi-sukses" href="?page=bayar" title="Lihat detail pembayaran">
        <div>
            <span class="kpi-label">Pendapatan Selesai</span>
            <b class="kpi-nilai"><?= rupiah($ringkas_pesanan['pendapatan']) ?></b>
            <span class="kpi-sub">Dari pesanan berstatus selesai</span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
        </div>
    </a>

    <a class="kpi-kartu kpi-klik kpi-info" href="?page=pelanggan" title="Lihat daftar pelanggan">
        <div>
            <span class="kpi-label">Total Pelanggan</span>
            <b class="kpi-nilai"><?= $jml_pelanggan ?></b>
            <span class="kpi-sub">Pelanggan terdaftar</span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        </div>
    </a>

    <a class="kpi-kartu kpi-klik <?= count($bahan_menipis) > 0 ? 'kpi-bahaya kpi-sorot' : 'kpi-peringatan' ?>" href="?page=bahan" title="Lihat stok bahan baku">
        <div>
            <span class="kpi-label">Bahan Menipis (&lt; <?= $batas_stok_menipis ?>)</span>
            <b class="kpi-nilai"><?= count($bahan_menipis) ?></b>
            <span class="kpi-sub"><?= count($bahan_menipis) > 0 ? 'Perlu segera restock' : 'Semua stok aman' ?></span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
    </a>

    <a class="kpi-kartu kpi-klik <?= $jml_komplain_aktif > 0 ? 'kpi-bahaya kpi-sorot' : 'kpi-ungu' ?>" href="?page=komplain" title="Lihat komplain pelanggan">
        <div>
            <span class="kpi-label">Komplain Aktif</span>
            <b class="kpi-nilai"><?= $jml_komplain_aktif ?></b>
            <span class="kpi-sub"><?= $jml_komplain_aktif > 0 ? 'Butuh tindak lanjut' : 'Tidak ada keluhan terbuka' ?></span>
        </div>
        <div class="kpi-ikon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M12 8v4M12 15h.01"/></svg>
        </div>
    </a>
</div>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Alur Status Pesanan</h3>
        <a href="?page=pesanan" class="tautan-kanan">Kelola semua pesanan &rarr;</a>
    </div>
    <div class="pipeline-grid">
        <?php foreach ($daftar_status as $st):
            $jml = isset($status_counts[$st]) ? $status_counts[$st] : 0;
            $persen = round(($jml / $total_semua_pesanan) * 100);
            $kelas = 's-' . str_replace(' ', '', $st);
        ?>
        <a class="pipeline-item" href="?page=pesanan&amp;status=<?= urlencode($st) ?>">
            <div class="pipeline-atas">
                <span class="status <?= $kelas ?>"><?= e($st) ?></span>
                <b class="pipeline-jumlah"><?= $jml ?></b>
            </div>
            <div class="pipeline-bar"><span style="width: <?= $persen ?>%"></span></div>
        </a>
        <?php endforeach; ?>
    </div>
</section>

<div class="grid-dua">
    <section class="kotak">
        <div class="judul-tabel">
            <h3>Pesanan Aktif Terbaru</h3>
            <a href="?page=pesanan&amp;filter=aktif" class="tautan-kanan">Lihat semua &rarr;</a>
        </div>
        <div class="tabel-wrap">
            <table style="min-width: 480px;">
                <tr><th>Nota &amp; Pelanggan</th><th>Terima</th><th>Status</th><th class="angka">Tagihan</th></tr>
                <?php if (!$pesanan_aktif_terbaru): ?>
                    <tr><td colspan="4" class="kosong">Tidak ada pesanan aktif saat ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($pesanan_aktif_terbaru as $row):
                    $kelas = 's-' . str_replace(' ', '', $row['status_pesanan']);
                ?>
                <tr>
                    <td>
                        <a href="?page=detail&amp;pesanan_id=<?= urlencode($row['pesanan_id']) ?>" class="tautan-halus"><?= e($row['nomor_nota']) ?></a>
                        <span class="sub-sel"><?= e($row['nama_pelanggan']) ?></span>
                    </td>
                    <td><?= e($row['tanggal_terima']) ?></td>
                    <td><span class="status <?= $kelas ?>"><?= e($row['status_pesanan']) ?></span></td>
                    <td class="angka"><?= rupiah($row['total_tagihan']) ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </section>

    <div>
        <section class="kotak">
            <div class="judul-tabel">
                <h3>Stok Bahan Perlu Perhatian</h3>
                <a href="?page=bahan" class="tautan-kanan">Kelola stok &rarr;</a>
            </div>
            <div class="tabel-wrap">
                <table style="min-width: 420px;">
                    <tr><th>Bahan</th><th>Stok</th><th>Status</th><th>Aksi</th></tr>
                    <?php if (!$bahan_menipis): ?>
                        <tr><td colspan="4" class="kosong">Semua stok bahan dalam kondisi aman.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($bahan_menipis as $row): ?>
                    <tr>
                        <td>
                            <strong><?= e($row['nama_bahan']) ?></strong>
                            <span class="sub-sel"><?= e($row['bahan_id']) ?> &middot; <?= e($row['satuan']) ?></span>
                        </td>
                        <td><strong><?= e($row['stok']) ?></strong></td>
                        <td><span class="badge-jenis badge-bahaya">Menipis</span></td>
                        <td><a href="?page=dpembelian&amp;bahan_id=<?= urlencode($row['bahan_id']) ?>&amp;tambah=1" class="tombol-kecil">+ Beli</a></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>

        <section class="kotak">
            <div class="judul-tabel">
                <h3>Jadwal Kurir Berjalan</h3>
                <a href="?page=antar" class="tautan-kanan">Kelola jadwal &rarr;</a>
            </div>
            <div class="tabel-wrap">
                <table style="min-width: 420px;">
                    <tr><th>Nota &amp; Pelanggan</th><th>Kurir</th><th>Status</th></tr>
                    <?php if (!$antar_aktif): ?>
                        <tr><td colspan="3" class="kosong">Semua jadwal pengiriman telah terkirim.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($antar_aktif as $row): ?>
                    <tr>
                        <td>
                            <span class="kode"><?= e($row['nomor_nota']) ?></span>
                            <span class="sub-sel"><?= e($row['nama_pelanggan']) ?></span>
                        </td>
                        <td><?= e($row['nama_karyawan']) ?></td>
                        <td><span class="badge-jenis <?= kelas_badge_status($row['status_pengiriman']) ?>"><?= e($row['status_pengiriman']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    </div>
</div>

<?php render_footer(); ?>
