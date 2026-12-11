# DESAPP — Sistem Informasi Manajemen Arsip Digital Desa

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-InnoDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-198754?style=flat-square)

**DESAPP** adalah aplikasi web sistem informasi manajemen arsip dan tata kelola administrasi pemerintahan desa. Aplikasi ini dirancang untuk menggantikan pencatatan buku agenda manual dengan sistem register digital terpadu, penomoran otomatis, rekapitulasi laporan siap cetak/ekspor, serta pengawasan audit log dan pencadangan basis data.

---

## Fitur Utama

### 1. Modul Kearsipan & Administrasi Desa
* **Agenda Surat (Surat Masuk & Surat Keluar):** Pencatatan lalu lintas surat resmi lengkap dengan nomor register otomatis, tanggal, nomor surat, asal/tujuan, perihal, status disposisi/pengiriman, dan lampiran dokumen.
* **Produk Hukum Desa:** Dokumentasi regulasi desa (Perdes, Perkades, SK Kepala Desa) beserta nomor, tahun penetapan, pokok bahasan, dan tanggal pengundangan.
* **Inventaris Desa:** Buku inventaris aset dan kekayaan desa mencakup kode barang, asal-usul, sumber dana, jumlah, nilai perolehan, kondisi fisik, dan lokasi.
* **Pegawai Desa:** Pengelolaan buku induk data perangkat dan staf desa beserta status keaktifan.
* **Pelayanan Masyarakat:** Register surat keterangan dan pelayanan warga (NIK pemohon, nama, jenis layanan, tujuan surat, dan penandatangan).
* **Keuangan Desa:** Arsip dokumen penatausahaan keuangan desa (APBDes, SPP, SPJ, realisasi anggaran) per tahun anggaran.
* **Perencanaan Desa:** Pengarsipan dokumen perencanaan pembangunan desa (RPJMDes, RKPDes, Musrenbangdes) beserta periode perencanaan.
* **Laporan Arsip & Ekspor Data:** Rekapitulasi data lintas modul berdasarkan tahun dan bulan lengkap dengan kop surat desa, ekspor **CSV** (UTF-8 BOM), dan cetak siap **PDF**.

### 2. Administrasi Sistem & Keamanan (Khusus Admin)
* **Role-Based Access Control (RBAC):** Pembagian hak akses pengguna menjadi **Admin**, **Petugas**, dan **Pembaca** (*read-only*).
* **Riwayat Aktivitas (Audit Log):** Pencatatan kronologis aktivitas pengguna (`login`, `create`, `update`, `delete`, `export_csv`, `backup_sql`) beserta alamat IP.
* **Tempat Sampah (*Soft Delete* & *Restore*):** Arsip yang dihapus dipindahkan ke tempat sampah terlebih dahulu sehingga dapat dipulihkan kembali atau dihapus permanen oleh Admin.
* **Manajemen Pengguna:** Pengelolaan akun login, kata sandi, peran akses, dan status aktif pengguna.
* **Pengaturan Sistem:** Kustomisasi profil instansi desa (nama desa, kecamatan, kabupaten, alamat, logo) serta format templat penomoran register otomatis (`{SEQ}` dan `{YEAR}`).
* **Backup Data (`.sql`):** Ekspor salinan penuh struktur dan isi tabel basis data dalam satu klik.

---

## Tangkapan Layar (Screenshots)

> *Ganti placeholder di bawah ini dengan tangkapan layar aplikasi Anda di folder `docs/screenshots/`.*

| Dashboard Utama | Laporan Arsip & Ekspor |
| :---: | :---: |
| ![Dashboard DESAPP](docs/screenshots/dashboard.png) | ![Laporan Arsip](docs/screenshots/laporan.png) |

| Modul Kearsipan | Administrasi & Audit Log |
| :---: | :---: |
| ![Modul Kearsipan](docs/screenshots/modul-arsip.png) | ![Audit Log](docs/screenshots/audit-log.png) |

---

## Struktur Direktori

```text
DESAPP/
├── config/
│   └── database.php          # Koneksi database MySQLi & pengaturan zona waktu
├── includes/
│   ├── auth.php              # Autentikasi sesi & pengecekan role (RBAC)
│   ├── footer.php            # Penutup tata letak & skrip global
│   ├── functions.php         # Helper sanitasi, CSRF, penomoran register, & audit log
│   ├── header.php            # Header HTML & aset Bootstrap 5
│   ├── navbar.php            # Bilah navigasi atas
│   └── sidebar.php           # Navigasi bilah sisi utama
├── modules/
│   ├── inventaris/           # Modul Inventaris Desa
│   ├── keuangan/             # Modul Keuangan Desa
│   ├── pegawai/              # Modul Pegawai Desa
│   ├── pelayanan/            # Modul Pelayanan Masyarakat
│   ├── perencanaan/          # Modul Perencanaan Desa
│   ├── produk_hukum/         # Modul Produk Hukum Desa
│   ├── surat_keluar/         # Modul Surat Keluar
│   └── surat_masuk/          # Modul Surat Masuk
├── uploads/                  # Direktori penyimpanan lampiran arsip & logo desa
├── backup.php                # Halaman backup database (.sql)
├── index.php                 # Halaman Dashboard utama
├── login.php                 # Halaman masuk pengguna
├── logout.php                # Proses keluar sesi
├── logs.php                  # Halaman Audit Log / Riwayat Aktivitas
├── reports.php               # Halaman Laporan Arsip (CSV & Cetak PDF)
├── settings.php              # Pengaturan profil desa & format nomor register
├── trash.php                 # Halaman Tempat Sampah (Restore / Hapus Permanen)
└── users.php                 # Halaman Manajemen Pengguna
```

---

## Teknologi yang Digunakan

* **Backend:** PHP 8.2+ (`strict_types=1`)
* **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4`, `MySQLi Prepared Statements`)
* **Frontend:** HTML5, CSS3, Bootstrap 5, Bootstrap Icons
* **Keamanan:** Proteksi akses langsung (`DESAPP_INIT`), *Prepared Statements* SQL, Token CSRF pada seluruh form `POST`, sanitasi keluaran XSS (`htmlspecialchars`), dan pencegahan *CSV Injection*.

---

## Cara Penggunaan Singkat

1. **Clone / Unduh Repositori**
   ```bash
   git clone https://github.com/username-anda/desapp.git
   ```
2. **Siapkan Basis Data**
   * Buat basis data MySQL dengan pengkodean `utf8mb4_unicode_ci` dan impor berkas skema SQL proyek.
   * Sesuaikan parameter koneksi pada `config/database.php`.
3. **Jalankan Aplikasi**
   * Letakkan berkas proyek pada direktori root web server (`htdocs/`), buka peramban web, lalu masuk menggunakan akun **Admin** yang terdaftar.

---

## Kontribusi & Pengembangan

Kontribusi, pelaporan *bug*, maupun saran pengembangan fitur baru sangat terbuka melalui *Issues* dan *Pull Requests* pada repositori ini.

## Lisensi

Proyek ini didistribusikan di bawah lisensi **MIT**. Silakan gunakan dan kembangkan sesuai kebutuhan tata kelola administrasi pemerintahan desa.