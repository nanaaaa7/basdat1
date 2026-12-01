<?php
// ==========================================
// TEMPLATE LAYOUT BERSAMA (HEADER, SIDEBAR, FOOTER)
// ==========================================

function render_header($judul, $halaman_aktif) {
    global $flash, $daftar_halaman;
    $css_href = (base_path() !== '') ? base_path() . '/public/style.css' : '/style.css';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> - RAN Laundry Admin</title>
    <link rel="stylesheet" href="<?= e($css_href) ?>">
</head>
<body>

<?php
// Notifikasi melayang: tampil sekali setelah aksi, hilang sendiri
if ($flash) {
    $tipe = ($flash[0] == 'sukses') ? 'sukses' : 'gagal';
    echo "<div class='toast $tipe' role='status'>" . e($flash[1]) . "</div>";
}
?>

<!-- ===== SIDEBAR ===== -->
<aside class="sidebar">
    <h1>RAN Laundry</h1>
    <nav>
        <?php foreach ($daftar_halaman as $kode => $label): ?>
            <a href="?page=<?= e($kode) ?>" class="menu-link<?= ($kode === $halaman_aktif) ? ' aktif' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</aside>

<main class="isi">
    <div class="bagian">
        <h2><?= e($judul) ?></h2>
    <?php
}

function render_footer($skrip_tambahan = '') {
    ?>
    </div>
</main>

<script>
// 1. Konfirmasi hapus: teks diambil dari atribut data-pesan (dibaca sebagai teks biasa, bukan kode)
function konfirmasiHapus(form) {
    return confirm(form.dataset.pesan);
}

// 2. Pencarian tabel (tabel pesanan ditangani terpisah jika ada filter status)
document.querySelectorAll('.cari').forEach(function (kotak) {
    kotak.addEventListener('input', function () {
        if (kotak.dataset.tabel === 'tabel-pesanan' && typeof terapkanFilterPesanan === 'function') {
            terapkanFilterPesanan();
            return;
        }
        var kata = kotak.value.toLowerCase();
        document.querySelectorAll('#' + kotak.dataset.tabel + ' tr').forEach(function (tr, i) {
            if (i === 0) return; // baris judul jangan disembunyikan
            tr.style.display = tr.textContent.toLowerCase().includes(kata) ? '' : 'none';
        });
    });
});
</script>
<?= $skrip_tambahan ?>
</body>
</html>
    <?php
}
