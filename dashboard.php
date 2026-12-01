<?php
// ==========================================
// HALAMAN DASHBOARD / RINGKASAN
// ==========================================

$ringkas_pesanan = pg_fetch_assoc(pg_query($conn,
    "SELECT
        COUNT(*) FILTER (WHERE status_pesanan <> 'Selesai') AS jml_aktif,
        COUNT(*) FILTER (WHERE status_pesanan = 'Selesai') AS jml_selesai,
        COALESCE(SUM(total_tagihan) FILTER (WHERE status_pesanan = 'Selesai'), 0) AS pendapatan
     FROM pesanan"));

$jml_pelanggan = (int) pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM pelanggan"), 0, 0);
$jml_komplain_aktif = (int) pg_fetch_result(pg_query($conn, "SELECT COUNT(*) FROM komplain WHERE status_komplain <> 'Selesai'"), 0, 0);

$pesanan_aktif_terbaru = pg_fetch_all(pg_query($conn,
    "SELECT p.pesanan_id, p.nomor_nota, pl.nama_pelanggan, p.tanggal_terima, p.status_pesanan, p.total_tagihan
     FROM pesanan p
     JOIN pelanggan pl ON pl.pelanggan_id = p.pelanggan_id
     WHERE p.status_pesanan <> 'Selesai'
     ORDER BY p.tanggal_terima DESC, p.pesanan_id DESC
     LIMIT 5")) ?: array();

$bahan_menipis = pg_fetch_all(pg_query_params($conn,
    "SELECT * FROM bahan WHERE stok < $1 ORDER BY stok ASC, bahan_id ASC",
    array($batas_stok_menipis))) ?: array();

render_header('Dashboard Ringkasan', 'dashboard');
?>

<div class="kartu-ringkas">
    <a class="kartu kartu-klik" href="?page=pesanan&amp;filter=aktif" title="Lihat pesanan yang masih berjalan">
        <span>Pesanan aktif</span><b><?= (int) $ringkas_pesanan['jml_aktif'] ?></b>
    </a>
    <a class="kartu kartu-klik" href="?page=pesanan&amp;filter=selesai" title="Lihat pesanan yang sudah selesai">
        <span>Pesanan selesai</span><b><?= (int) $ringkas_pesanan['jml_selesai'] ?></b>
    </a>
    <div class="kartu">
        <span>Pendapatan (pesanan selesai)</span><b><?= rupiah($ringkas_pesanan['pendapatan']) ?></b>
    </div>
    <a class="kartu kartu-klik" href="?page=pelanggan" title="Lihat daftar pelanggan">
        <span>Total pelanggan</span><b><?= $jml_pelanggan ?></b>
    </a>
    <a class="kartu kartu-klik" href="?page=bahan" title="Lihat stok bahan baku">
        <span>Bahan menipis (&lt; <?= $batas_stok_menipis ?>)</span><b><?= count($bahan_menipis) ?></b>
    </a>
    <a class="kartu kartu-klik" href="?page=komplain" title="Lihat komplain pelanggan">
        <span>Komplain aktif</span><b><?= $jml_komplain_aktif ?></b>
    </a>
</div>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Pesanan aktif terbaru</h3>
        <a href="?page=pesanan&amp;filter=aktif" class="tautan-kanan">Lihat semua pesanan &rarr;</a>
    </div>
    <div class="tabel-wrap">
        <table>
            <tr><th>ID</th><th>Nota</th><th>Pelanggan</th><th>Tgl Terima</th><th>Status</th><th>Total</th></tr>
            <?php if (!$pesanan_aktif_terbaru): ?>
                <tr><td colspan="6" class="kosong">Tidak ada pesanan aktif saat ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($pesanan_aktif_terbaru as $row):
                $kelas = 's-' . str_replace(' ', '', $row['status_pesanan']);
            ?>
            <tr>
                <td><?= e($row['pesanan_id']) ?></td>
                <td><?= e($row['nomor_nota']) ?></td>
                <td><?= e($row['nama_pelanggan']) ?></td>
                <td><?= e($row['tanggal_terima']) ?></td>
                <td><span class="status <?= $kelas ?>"><?= e($row['status_pesanan']) ?></span></td>
                <td><?= rupiah($row['total_tagihan']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</section>

<section class="kotak">
    <div class="judul-tabel">
        <h3>Stok bahan perlu perhatian</h3>
        <a href="?page=bahan" class="tautan-kanan">Kelola stok bahan &rarr;</a>
    </div>
    <div class="tabel-wrap">
        <table>
            <tr><th>ID</th><th>Nama Bahan</th><th>Satuan</th><th>Stok</th><th>Keterangan</th></tr>
            <?php if (!$bahan_menipis): ?>
                <tr><td colspan="5" class="kosong">Semua stok bahan dalam kondisi aman.</td></tr>
            <?php endif; ?>
            <?php foreach ($bahan_menipis as $row): ?>
            <tr>
                <td><?= e($row['bahan_id']) ?></td>
                <td><?= e($row['nama_bahan']) ?></td>
                <td><?= e($row['satuan']) ?></td>
                <td><?= e($row['stok']) ?></td>
                <td>Menipis</td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</section>

<?php render_footer(); ?>
