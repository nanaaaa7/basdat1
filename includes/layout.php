<?php
// ==========================================
// TEMPLATE LAYOUT BERSAMA (HEADER, SIDEBAR, FOOTER)
// ==========================================

function ikon_menu($kode) {
    $ikon = array(
        'dashboard'  => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'pesanan'    => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/>',
        'detail'     => '<path d="M4 6h16M4 12h16M4 18h10"/><circle cx="18" cy="18" r="2"/>',
        'antar'      => '<path d="M3 7h11v10H3z"/><path d="M14 10h4l3 3v4h-7z"/><circle cx="7.5" cy="17.5" r="2"/><circle cx="17.5" cy="17.5" r="2"/>',
        'bayar'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'komplain'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M12 8v4M12 15h.01"/>',
        'pelanggan'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'bahan'      => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.27 6.96 12 12.01l8.73-5.05M12 22.08V12"/>',
        'pemasok'    => '<path d="M3 9l9-6 9 6v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'pembelian'  => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.4 12.4a1 1 0 0 0 1 .8h10.2a1 1 0 0 0 1-.8L21 7H6"/>',
        'dpembelian' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'karyawan'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="12" cy="10" r="2.5"/><path d="M7.5 17a4.5 4.5 0 0 1 9 0"/>',
        'gaji'       => '<circle cx="12" cy="12" r="9"/><path d="M14.5 9.5a2.5 2.5 0 0 0-5 0c0 2.5 5 1.5 5 4.5a2.5 2.5 0 0 1-5 0M12 6.5v11"/>',
    );
    $isi = isset($ikon[$kode]) ? $ikon[$kode] : '<circle cx="12" cy="12" r="4"/>';
    return '<svg class="ikon-nav" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $isi . '</svg>';
}

function render_header($judul, $halaman_aktif, $opsi = array()) {
    global $flash, $daftar_halaman;
    $css_ver  = @filemtime(__DIR__ . '/../../public/style.css') ?: '20261201';
    $css_href = ((base_path() !== '') ? base_path() . '/public/style.css' : '/style.css') . '?v=' . $css_ver;
    $subjudul = isset($opsi['subjudul']) ? $opsi['subjudul'] : '';
    $aksi_header = isset($opsi['aksi_header']) ? $opsi['aksi_header'] : '';

    $menu_grup = array(
        'Utama'       => array('dashboard'),
        'Operasional' => array('pesanan', 'detail', 'antar', 'bayar', 'komplain'),
        'Pelanggan'   => array('pelanggan'),
        'Inventaris'  => array('bahan', 'pemasok', 'pembelian', 'dpembelian'),
        'SDM'         => array('karyawan', 'gaji'),
    );
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> - RAN Laundry Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($css_href) ?>">
</head>
<body>

<?php
if ($flash) {
    $tipe = ($flash[0] == 'sukses') ? 'sukses' : 'gagal';
    $ikon_toast = ($tipe === 'sukses')
        ? '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>'
        : '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>';
    echo '<div class="toast ' . $tipe . '" id="toast-notifikasi" role="status">'
        . '<span class="toast-ikon">' . $ikon_toast . '</span>'
        . '<span class="toast-teks">' . e($flash[1]) . '</span>'
        . '<button type="button" class="toast-tutup" onclick="tutupToast()" aria-label="Tutup notifikasi">&times;</button>'
        . '</div>';
}
?>

<!-- ===== TOPBAR MOBILE ===== -->
<header class="topbar-mobile">
    <button type="button" class="btn-menu-mobile" onclick="toggleSidebar(true)" aria-label="Buka menu navigasi">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <div class="topbar-brand">RAN Laundry</div>
    <div class="topbar-halaman"><?= e($judul) ?></div>
</header>
<div class="sidebar-backdrop" id="sidebar-backdrop" onclick="toggleSidebar(false)"></div>

<!-- ===== SIDEBAR ===== -->
<aside class="sidebar" id="sidebar-utama">
    <div class="sidebar-brand">
        <div class="brand-logo" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="2" width="18" height="20" rx="3"/>
                <circle cx="12" cy="13" r="5"/>
                <path d="M9.5 13a2.5 2.5 0 0 1 5 0"/>
                <path d="M7 6h2M12 6h.01"/>
            </svg>
        </div>
        <div>
            <h1>RAN Laundry</h1>
            <span>Admin Operasional</span>
        </div>
        <button type="button" class="btn-tutup-sidebar" onclick="toggleSidebar(false)" aria-label="Tutup menu">&times;</button>
    </div>
    <nav aria-label="Navigasi utama">
        <?php foreach ($menu_grup as $nama_grup => $daftar_kode): ?>
            <div class="nav-grup">
                <div class="nav-grup-judul"><?= e($nama_grup) ?></div>
                <?php foreach ($daftar_kode as $kode):
                    if (!isset($daftar_halaman[$kode])) continue;
                    $label = $daftar_halaman[$kode];
                ?>
                    <a href="?page=<?= e($kode) ?>" class="menu-link<?= ($kode === $halaman_aktif) ? ' aktif' : '' ?>">
                        <?= ikon_menu($kode) ?>
                        <span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>
</aside>

<main class="isi">
    <div class="bagian">
        <div class="header-halaman">
            <div>
                <h2><?= e($judul) ?></h2>
                <?php if ($subjudul !== ''): ?>
                    <p class="subjudul"><?= e($subjudul) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($aksi_header !== ''): ?>
                <div class="header-aksi"><?= $aksi_header ?></div>
            <?php endif; ?>
        </div>
    <?php
}

function render_footer($skrip_tambahan = '') {
    ?>
    </div>
</main>

<!-- Modal konfirmasi hapus -->
<div class="modal-backdrop" id="modal-hapus" hidden role="dialog" aria-modal="true" aria-labelledby="modal-hapus-judul">
    <div class="modal-kartu">
        <div class="modal-ikon-bahaya" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>
        </div>
        <h3 id="modal-hapus-judul">Konfirmasi Hapus</h3>
        <p id="modal-hapus-pesan">Yakin ingin menghapus data ini?</p>
        <div class="modal-aksi">
            <button type="button" class="tombol-sekunder" id="btn-batal-hapus" onclick="tutupModalHapus()">Batal</button>
            <button type="button" class="tombol tombol-bahaya" id="btn-konfirmasi-hapus">Ya, Hapus</button>
        </div>
    </div>
</div>

<script>
// 1. Sidebar mobile drawer
function toggleSidebar(buka) {
    document.body.classList.toggle('sidebar-terbuka', buka);
}

// 2. Toast notifikasi
function tutupToast() {
    var el = document.getElementById('toast-notifikasi');
    if (el) el.classList.add('toast-keluar');
}
(function () {
    var el = document.getElementById('toast-notifikasi');
    if (!el) return;
    var timer = setTimeout(tutupToast, 4500);
    el.addEventListener('mouseenter', function () { clearTimeout(timer); });
    el.addEventListener('mouseleave', function () { timer = setTimeout(tutupToast, 2200); });
})();

// 3. Panel tambah yang bisa dibuka/tutup
function togglePanelTambah(paksaBuka) {
    var panel = document.getElementById('panel-tambah');
    var btn   = document.getElementById('btn-toggle-tambah');
    if (!panel) return;
    var buka = (typeof paksaBuka === 'boolean') ? paksaBuka : panel.hasAttribute('hidden');
    if (buka) {
        panel.removeAttribute('hidden');
        if (btn) btn.setAttribute('aria-expanded', 'true');
        var fokus = panel.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea');
        if (fokus) {
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            setTimeout(function () { fokus.focus(); }, 120);
        }
    } else {
        panel.setAttribute('hidden', '');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }
}

// 4. Konfirmasi hapus via modal kustom
var formHapusTertunda = null;
function konfirmasiHapus(form) {
    if (form.dataset.confirmed === '1') return true;
    formHapusTertunda = form;
    var modal = document.getElementById('modal-hapus');
    var pesan = document.getElementById('modal-hapus-pesan');
    if (!modal || !pesan) return confirm(form.dataset.pesan);
    pesan.textContent = form.dataset.pesan || 'Yakin ingin menghapus data ini?';
    modal.removeAttribute('hidden');
    setTimeout(function () {
        var btnBatal = document.getElementById('btn-batal-hapus');
        if (btnBatal) btnBatal.focus();
    }, 30);
    return false;
}

function tutupModalHapus() {
    var modal = document.getElementById('modal-hapus');
    if (modal) modal.setAttribute('hidden', '');
    formHapusTertunda = null;
}

(function () {
    var btnOk = document.getElementById('btn-konfirmasi-hapus');
    var modal = document.getElementById('modal-hapus');
    if (btnOk) {
        btnOk.addEventListener('click', function () {
            if (!formHapusTertunda) return;
            var target = formHapusTertunda;
            target.dataset.confirmed = '1';
            tutupModalHapus();
            target.submit();
        });
    }
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) tutupModalHapus();
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            tutupModalHapus();
            toggleSidebar(false);
        }
    });
})();

// 5. Filter + pencarian tabel terpadu
function terapkanFilterTabel(tabelId) {
    var tabel = document.getElementById(tabelId);
    if (!tabel) return;

    var kotak = document.querySelector('.cari[data-tabel="' + tabelId + '"]');
    var kata  = kotak ? kotak.value.trim().toLowerCase() : '';
    var filterAktif = tabel.dataset.filterAktif || 'semua';

    var barisData = tabel.querySelectorAll('tr[data-row]');
    if (!barisData.length) {
        // Fallback jika tabel tidak memakai atribut data-row
        tabel.querySelectorAll('tr').forEach(function (tr, i) {
            if (i === 0 || tr.classList.contains('baris-kosong-filter')) return;
            tr.style.display = tr.textContent.toLowerCase().includes(kata) ? '' : 'none';
        });
        return;
    }

    var tampil = 0;
    barisData.forEach(function (tr) {
        var cocokKata = (kata === '' || tr.textContent.toLowerCase().includes(kata));
        var tokenFilter = (tr.dataset.filter || '').split(/\s+/).filter(Boolean);
        var cocokFilter = (filterAktif === 'semua' || tokenFilter.indexOf(filterAktif) !== -1);
        var terlihat = cocokKata && cocokFilter;
        tr.style.display = terlihat ? '' : 'none';
        if (terlihat) tampil++;
    });

    var kosongFilter = tabel.querySelector('.baris-kosong-filter');
    if (kosongFilter) {
        kosongFilter.style.display = (barisData.length > 0 && tampil === 0) ? '' : 'none';
    }

    var badgeHitung = document.querySelector('.jumlah-tampil[data-tabel="' + tabelId + '"]');
    if (badgeHitung) {
        badgeHitung.textContent = tampil + ' / ' + barisData.length + ' data';
    }
}

document.querySelectorAll('.cari[data-tabel]').forEach(function (kotak) {
    kotak.addEventListener('input', function () {
        terapkanFilterTabel(kotak.dataset.tabel);
    });
});

document.querySelectorAll('.btn-filter[data-tabel]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var tabelId = btn.dataset.tabel;
        var nilai   = btn.dataset.filter || 'semua';
        var tabel   = document.getElementById(tabelId);
        if (tabel) tabel.dataset.filterAktif = nilai;
        var grup = btn.closest('.filter-grup');
        if (grup) {
            grup.querySelectorAll('.btn-filter').forEach(function (b) { b.classList.remove('aktif'); });
        }
        btn.classList.add('aktif');
        terapkanFilterTabel(tabelId);
    });
});

// Inisialisasi counter tabel saat halaman selesai dimuat
document.querySelectorAll('table[id]').forEach(function (t) {
    if (t.querySelector('tr[data-row]')) {
        terapkanFilterTabel(t.id);
    }
});
</script>
<?= $skrip_tambahan ?>
</body>
</html>
    <?php
}
