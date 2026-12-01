-- Membuat tabel
CREATE TABLE pelanggan (
    pelanggan_id VARCHAR(12) PRIMARY KEY,
    nama_pelanggan VARCHAR(50) NOT NULL,
    no_telp_plg VARCHAR(15) NOT NULL,
    alamat VARCHAR(100) NOT NULL
);

CREATE TABLE karyawan (
    karyawan_id VARCHAR(12) PRIMARY KEY,
    nama_karyawan VARCHAR(50) NOT NULL,
    no_telp_kary VARCHAR(15) NOT NULL,
    peran VARCHAR(30) NOT NULL,
    cabang VARCHAR(30) NOT NULL,
    gaji_pokok INT NOT NULL CHECK (gaji_pokok >= 0)
);

CREATE TABLE layanan (
    layanan_id VARCHAR(12) PRIMARY KEY,
    jenis_layanan VARCHAR(30) NOT NULL
);

CREATE TABLE item_kiloan (
    layanan_id VARCHAR(12) PRIMARY KEY,
    nama_paket VARCHAR(50) NOT NULL,
    lama_hari INT NOT NULL CHECK (lama_hari > 0),
    harga_per_kg INT NOT NULL CHECK (harga_per_kg > 0),
    CONSTRAINT fk_kiloan_layanan FOREIGN KEY (layanan_id) 
        REFERENCES layanan(layanan_id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE item_satuan (
    layanan_id VARCHAR(12) PRIMARY KEY,
    nama_item VARCHAR(50) NOT NULL,
    harga_tetap INT NOT NULL CHECK (harga_tetap > 0),
    CONSTRAINT fk_satuan_layanan FOREIGN KEY (layanan_id) 
        REFERENCES layanan(layanan_id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE pesanan (
    pesanan_id VARCHAR(20) PRIMARY KEY,
    nomor_nota VARCHAR(25) UNIQUE NOT NULL,
    tanggal_terima DATE NOT NULL,
    tanggal_selesai DATE,
    status_pesanan VARCHAR(30) NOT NULL,
    total_tagihan INT NOT NULL CHECK (total_tagihan >= 0),
    pelanggan_id VARCHAR(12) NOT NULL,
    CONSTRAINT fk_pesanan_pelanggan FOREIGN KEY (pelanggan_id) 
        REFERENCES pelanggan(pelanggan_id) ON UPDATE CASCADE
);

CREATE TABLE detail_pesanan (
    pesanan_id VARCHAR(20) NOT NULL,
    layanan_id VARCHAR(12) NOT NULL,
    berat_kg DECIMAL(5,2) CHECK (berat_kg >= 0),
    jumlah_item INT CHECK (jumlah_item >= 0),
    harga_satuan INT NOT NULL CHECK (harga_satuan >= 0),
    subtotal INT NOT NULL CHECK (subtotal >= 0),
    PRIMARY KEY (pesanan_id, layanan_id),
    CONSTRAINT fk_detail_pesanan FOREIGN KEY (pesanan_id) 
        REFERENCES pesanan(pesanan_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detail_layanan FOREIGN KEY (layanan_id) 
        REFERENCES layanan(layanan_id) ON UPDATE CASCADE
);

CREATE TABLE ambil_antar (
    ambil_antar_id VARCHAR(12) PRIMARY KEY,
    waktu_penjemputan TIMESTAMP,
    waktu_pengantaran TIMESTAMP,
    status_pengiriman VARCHAR(30) NOT NULL,
    pesanan_id VARCHAR(20) UNIQUE NOT NULL,
    karyawan_id VARCHAR(12) NOT NULL,
    CONSTRAINT fk_ambilantar_pesanan FOREIGN KEY (pesanan_id) 
        REFERENCES pesanan(pesanan_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ambilantar_karyawan FOREIGN KEY (karyawan_id) 
        REFERENCES karyawan(karyawan_id) ON UPDATE CASCADE
);

CREATE TABLE pembayaran (
    pembayaran_id VARCHAR(12) PRIMARY KEY,
    pesanan_id VARCHAR(20) UNIQUE NOT NULL,
    tanggal_bayar DATE NOT NULL,
    jumlah_bayar INT NOT NULL CHECK (jumlah_bayar >= 0),
    metode_bayar VARCHAR(30) NOT NULL,
    CONSTRAINT fk_pembayaran_pesanan FOREIGN KEY (pesanan_id) 
        REFERENCES pesanan(pesanan_id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE komplain (
    komplain_id VARCHAR(12) PRIMARY KEY,
    pesanan_id VARCHAR(20) NOT NULL,
    tanggal_komplain DATE NOT NULL,
    deskripsi VARCHAR(255) NOT NULL,
    nilai_kompensasi INT CHECK (nilai_kompensasi >= 0),
    status_komplain VARCHAR(30) NOT NULL,
    CONSTRAINT fk_komplain_pesanan FOREIGN KEY (pesanan_id) 
        REFERENCES pesanan(pesanan_id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE pemasok (
    pemasok_id VARCHAR(12) PRIMARY KEY,
    nama_pemasok VARCHAR(50) NOT NULL,
    jenis_pasokan VARCHAR(40) NOT NULL,
    no_telp_pemasok VARCHAR(15) NOT NULL,
    alamat_pemasok VARCHAR(100) NOT NULL
);

CREATE TABLE pembelian_bahan (
    pembelian_id VARCHAR(20) PRIMARY KEY,
    tanggal_pembelian DATE NOT NULL,
    total_harga INT NOT NULL CHECK (total_harga >= 0),
    pemasok_id VARCHAR(12) NOT NULL,
    CONSTRAINT fk_pembelian_pemasok FOREIGN KEY (pemasok_id) 
        REFERENCES pemasok(pemasok_id) ON UPDATE CASCADE
);

CREATE TABLE bahan (
    bahan_id VARCHAR(12) PRIMARY KEY,
    nama_bahan VARCHAR(50) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    stok INT NOT NULL CHECK (stok >= 0)
);

CREATE TABLE detail_pembelian (
    pembelian_id VARCHAR(20) NOT NULL,
    bahan_id VARCHAR(12) NOT NULL,
    jumlah INT NOT NULL CHECK (jumlah > 0),
    harga_satuan INT NOT NULL CHECK (harga_satuan >= 0),
    subtotal INT NOT NULL CHECK (subtotal >= 0),
    PRIMARY KEY (pembelian_id, bahan_id),
    CONSTRAINT fk_detbeli_pembelian FOREIGN KEY (pembelian_id) 
        REFERENCES pembelian_bahan(pembelian_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detbeli_bahan FOREIGN KEY (bahan_id) 
        REFERENCES bahan(bahan_id) ON UPDATE CASCADE
);

CREATE TABLE penggajian (
    penggajian_id VARCHAR(12) PRIMARY KEY,
    karyawan_id VARCHAR(12) NOT NULL,
    periode VARCHAR(25) NOT NULL,
    bonus INT CHECK (bonus >= 0),
    total_gaji INT NOT NULL CHECK (total_gaji >= 0),
    tanggal_bayar DATE NOT NULL,
    CONSTRAINT fk_penggajian_karyawan FOREIGN KEY (karyawan_id) 
        REFERENCES karyawan(karyawan_id) ON UPDATE CASCADE
);

-- Memasukkan data contoh
INSERT INTO pelanggan (pelanggan_id, nama_pelanggan, no_telp_plg, alamat) VALUES
('PLG-001', 'Nadia Kusuma', '081234567801', 'Jl. Babakan Raya No. 12, Dramaga'),
('PLG-002', 'Rizky Pratama', '081234567802', 'Perum Alam Sinarsari Blok B4, Dramaga'),
('PLG-003', 'Siti Rahmawati', '081234567803', 'Jl. Raya Dramaga Km. 7 No. 45'),
('PLG-004', 'Budi Santoso', '081234567804', 'Kost Putri Melati Jl. Bara 3 No. 8'),
('PLG-005', 'Aulia Maharani', '081234567805', 'Jl. Cibeureum Tengah No. 19, Bogor');

INSERT INTO karyawan (karyawan_id, nama_karyawan, no_telp_kary, peran, cabang, gaji_pokok) VALUES
('KRY-001', 'Andi Saputra', '085711223301', 'Kasir', 'Cabang Dramaga', 2800000),
('KRY-002', 'Dewi Lestari', '085711223302', 'Operator Cuci', 'Cabang Dramaga', 2600000),
('KRY-003', 'Fajar Nugroho', '085711223303', 'Kurir', 'Cabang Dramaga', 2500000),
('KRY-004', 'Rina Marlina', '085711223304', 'Setrika & Packing', 'Cabang Bara', 2600000),
('KRY-005', 'Hendra Wijaya', '085711223305', 'Kurir', 'Cabang Bara', 2500000);

INSERT INTO layanan (layanan_id, jenis_layanan) VALUES
('LYN-K01', 'Kiloan'),
('LYN-K02', 'Kiloan'),
('LYN-S01', 'Satuan'),
('LYN-S02', 'Satuan'),
('LYN-S03', 'Satuan');

INSERT INTO item_kiloan (layanan_id, nama_paket, lama_hari, harga_per_kg) VALUES
('LYN-K01', 'Cuci Kering Lipat Reguler', 3, 6000),
('LYN-K02', 'Cuci Komplit Setrika Reguler', 3, 8000);

INSERT INTO item_satuan (layanan_id, nama_item, harga_tetap) VALUES
('LYN-S01', 'Bed Cover Besar (King/Queen)', 35000),
('LYN-S02', 'Jas / Blazer Formal', 25000),
('LYN-S03', 'Sepatu Sneakers Canvas', 30000);

INSERT INTO pesanan (pesanan_id, nomor_nota, tanggal_terima, tanggal_selesai, status_pesanan, total_tagihan, pelanggan_id) VALUES
 ('PSN-20261101', 'NOTA-2026-0001', '2026-11-01', '2026-11-04', 'Selesai', 24000, 'PLG-001'),
 ('PSN-20261102', 'NOTA-2026-0002', '2026-11-02', '2026-11-03', 'Selesai', 48000, 'PLG-002'), 
('PSN-20261103', 'NOTA-2026-0003', '2026-11-05', '2026-11-08', 'Diantar', 35000, 'PLG-003'), 
('PSN-20261104', 'NOTA-2026-0004', '2026-11-10', NULL, 'Proses Cuci', 30000, 'PLG-004'), 
('PSN-20261105', 'NOTA-2026-0005', '2026-11-12', NULL, 'Menunggu Setrika', 40000, 'PLG-005');

INSERT INTO detail_pesanan (pesanan_id, layanan_id, berat_kg, jumlah_item, harga_satuan, subtotal) VALUES
('PSN-20261101', 'LYN-K02', 3.00, 0, 8000, 24000),
('PSN-20261102', 'LYN-K01', 8.00, 0, 6000, 48000),
('PSN-20261103', 'LYN-S01', 0.00, 1, 35000, 35000),
('PSN-20261104', 'LYN-K01', 5.00, 0, 6000, 30000),
('PSN-20261105', 'LYN-K02', 5.00, 0, 8000, 40000);

INSERT INTO ambil_antar (ambil_antar_id, waktu_penjemputan, waktu_pengantaran, status_pengiriman, pesanan_id, karyawan_id) VALUES
('AA-001', '2026-11-01 09:00:00', '2026-11-04 16:30:00', 'Terkirim', 'PSN-20261101', 'KRY-003'),
('AA-002', '2026-11-02 10:15:00', '2026-11-03 14:00:00', 'Terkirim', 'PSN-20261102', 'KRY-003'),
('AA-003', '2026-11-05 08:30:00', NULL, 'Sedang Diantar', 'PSN-20261103', 'KRY-005'),
('AA-004', '2026-11-10 11:00:00', NULL, 'Sudah Dijemput', 'PSN-20261104', 'KRY-003'),
('AA-005', '2026-11-12 13:20:00', NULL, 'Sudah Dijemput', 'PSN-20261105', 'KRY-005');

INSERT INTO pembayaran (pembayaran_id, pesanan_id, tanggal_bayar, jumlah_bayar, metode_bayar) VALUES
('BYR-001', 'PSN-20261101', '2026-11-01', 24000, 'QRIS'),
('BYR-002', 'PSN-20261102', '2026-11-03', 48000, 'Cash'),
('BYR-003', 'PSN-20261103', '2026-11-05', 35000, 'Transfer Bank'),
('BYR-004', 'PSN-20261104', '2026-11-10', 30000, 'QRIS'),
('BYR-005', 'PSN-20261105', '2026-11-12', 40000, 'E-Wallet');

INSERT INTO komplain (komplain_id, pesanan_id, tanggal_komplain, deskripsi, nilai_kompensasi, status_komplain) VALUES
('KMP-001', 'PSN-20261101', '2026-11-04', 'Kancing kemeja putih terlepas satu buah', 10000, 'Selesai'),
('KMP-002', 'PSN-20261102', '2026-11-03', 'Pengantaran terlambat 1 jam dari jadwal', 0, 'Selesai'),
('KMP-003', 'PSN-20261103', '2026-11-08', 'Parfum terlalu menyengat pada jas', 5000, 'Diproses'),
('KMP-004', 'PSN-20261101', '2026-11-05', 'Plastik kemasan bed cover sedikit robek', 0, 'Selesai'),
('KMP-005', 'PSN-20261102', '2026-11-04', 'Kaos kaki tertukar dengan milik pelanggan lain', 15000, 'Diproses');

INSERT INTO pemasok (pemasok_id, nama_pemasok, jenis_pasokan, no_telp_pemasok, alamat_pemasok) VALUES
('PMS-001', 'PT Kimia Bersih Nusantara', 'Detergen & Pelembut', '02518321001', 'Jl. Sholeh Iskandar No. 88, Bogor'),
('PMS-002', 'CV Aroma Wangi Sejahtera', 'Parfum Laundry', '02518321002', 'Jl. Pajajaran Indah V No. 14, Bogor'),
('PMS-003', 'UD Plastik Kemas Jaya', 'Plastik & Hanger', '02518321003', 'Jl. Raya Ciomas No. 210, Bogor'),
('PMS-004', 'Toko Sabun Berkah Mandiri', 'Pemutih & Penghilang Noda', '02518321004', 'Pasar Anyar Blok C No. 12, Bogor'),
('PMS-005', 'PT Mitra Logistik Kemasan', 'Lakban & Label Nota', '02518321005', 'Jl. Raya Tajur No. 55, Bogor');

INSERT INTO pembelian_bahan (pembelian_id, tanggal_pembelian, total_harga, pemasok_id) VALUES
('PB-20261001', '2026-10-05', 450000, 'PMS-001'),
('PB-20261002', '2026-10-12', 300000, 'PMS-002'),
('PB-20261003', '2026-10-18', 250000, 'PMS-003'),
('PB-20261004', '2026-10-25', 180000, 'PMS-004'),
('PB-20261101', '2026-11-02', 120000, 'PMS-005');

INSERT INTO bahan (bahan_id, nama_bahan, satuan, stok) VALUES
('BHN-001', 'Detergen Cair Konsentrat', 'Jerigen 5L', 18),
('BHN-002', 'Pelembut & Pewangi Pakaian', 'Jerigen 5L', 15),
('BHN-003', 'Parfum Laundry Sakura Grade A', 'Botol 1L', 25),
('BHN-004', 'Plastik Packing PP Tebal', 'Pack 1 Kg', 40),
('BHN-005', 'Cairan Penghilang Noda Membandel', 'Botol 1L', 12);

INSERT INTO detail_pembelian (pembelian_id, bahan_id, jumlah, harga_satuan, subtotal) VALUES
('PB-20261001', 'BHN-001', 5, 90000, 450000),
('PB-20261002', 'BHN-003', 5, 60000, 300000),
('PB-20261003', 'BHN-004', 10, 25000, 250000),
('PB-20261004', 'BHN-005', 4, 45000, 180000),
('PB-20261101', 'BHN-002', 2, 60000, 120000);

INSERT INTO penggajian (penggajian_id, karyawan_id, periode, bonus, total_gaji, tanggal_bayar) VALUES
('GJ-202610-01', 'KRY-001', 'Oktober 2026', 200000, 3000000, '2026-11-01'),
('GJ-202610-02', 'KRY-002', 'Oktober 2026', 150000, 2750000, '2026-11-01'),
('GJ-202610-03', 'KRY-003', 'Oktober 2026', 250000, 2750000, '2026-11-01'),
('GJ-202610-04', 'KRY-004', 'Oktober 2026', 150000, 2750000, '2026-11-01'),
('GJ-202610-05', 'KRY-005', 'Oktober 2026', 200000, 2700000, '2026-11-01');
