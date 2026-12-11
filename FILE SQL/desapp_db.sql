-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2026 at 04:50 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `desapp_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `pegawai_id` int(10) UNSIGNED DEFAULT NULL,
  `operator_name` varchar(120) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `module` varchar(40) NOT NULL,
  `record_id` bigint(20) UNSIGNED DEFAULT NULL,
  `description` text NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `pegawai_id`, `operator_name`, `action`, `module`, `record_id`, `description`, `ip_address`, `created_at`) VALUES
(1, 1, NULL, 'Admin Desa', 'login', 'auth', NULL, 'Login berhasil sebagai Admin (Admin Desa).', '::1', '2026-12-11 21:11:13'),
(2, 1, NULL, 'Admin Desa', 'create', 'pegawai', 1, 'Menambahkan data pegawai: Ahmad Fahru Rozi (001/PGW/2026)', '::1', '2026-12-11 22:41:22'),
(3, 1, NULL, 'Admin Desa', 'create', 'users', 2, 'Membuat akun pengguna baru: FahruRozi (Fahru Rozi)', '::1', '2026-12-11 22:42:16'),
(4, 1, NULL, 'Admin Desa', 'logout', 'auth', NULL, 'Pengguna AdminDesa keluar dari sistem.', '::1', '2026-12-11 22:42:23'),
(5, 2, NULL, 'Fahru Rozi', 'login_pending_operator', 'auth', NULL, 'Akun bersama Petugas login; menunggu pemilihan nama pegawai operator.', '::1', '2026-12-11 22:42:38'),
(6, 2, 1, 'Ahmad Fahru Rozi', 'select_operator', 'auth', NULL, 'Operator bertugas dipilih pada akun bersama Petugas: Ahmad Fahru Rozi.', '::1', '2026-12-11 22:42:50'),
(7, 2, 1, 'Ahmad Fahru Rozi', 'logout', 'auth', NULL, 'Pengguna FahruRozi keluar dari sistem.', '::1', '2026-12-11 22:42:55'),
(8, 1, NULL, 'Admin Desa', 'login', 'auth', NULL, 'Login berhasil sebagai Admin (Admin Desa).', '::1', '2026-12-11 22:43:08');

-- --------------------------------------------------------

--
-- Table structure for table `arsip_files`
--

CREATE TABLE `arsip_files` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `module` varchar(40) NOT NULL,
  `record_id` bigint(20) UNSIGNED NOT NULL,
  `file_role` enum('utama','pendukung','foto','dokumen_kepemilikan') NOT NULL DEFAULT 'utama',
  `version_number` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` bigint(20) UNSIGNED NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED NOT NULL,
  `pegawai_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `arsip_files`
--

INSERT INTO `arsip_files` (`id`, `module`, `record_id`, `file_role`, `version_number`, `original_name`, `stored_name`, `file_path`, `mime_type`, `file_size`, `is_active`, `uploaded_by`, `pegawai_id`, `created_at`, `deleted_at`) VALUES
(1, 'pegawai', 1, 'foto', 1, '20261124_140727.jpg', '20261211_224121_00ab9ce7b5b10fc5.jpg', 'uploads/pegawai/20261211_224121_00ab9ce7b5b10fc5.jpg', 'image/jpeg', 55194, 1, 1, NULL, '2026-12-11 22:41:22', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `backup_logs`
--

CREATE TABLE `backup_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_size` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('success','failed') NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dokumen_keuangan`
--

CREATE TABLE `dokumen_keuangan` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `doc_number` varchar(100) NOT NULL,
  `doc_type` varchar(120) NOT NULL,
  `fiscal_year` year(4) NOT NULL,
  `field_name` varchar(150) DEFAULT NULL,
  `subfield_name` varchar(150) DEFAULT NULL,
  `activity_name` varchar(255) DEFAULT NULL,
  `funding_source` varchar(100) DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `transaction_date` date DEFAULT NULL,
  `ratification_date` date DEFAULT NULL,
  `vendor_recipient` varchar(150) DEFAULT NULL,
  `completeness_status` enum('Lengkap','Belum Lengkap') NOT NULL DEFAULT 'Belum Lengkap',
  `verification_notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dokumen_perencanaan`
--

CREATE TABLE `dokumen_perencanaan` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,
  `doc_number` varchar(100) DEFAULT NULL,
  `doc_type` varchar(120) NOT NULL,
  `planning_year` year(4) NOT NULL,
  `period_start` year(4) DEFAULT NULL,
  `period_end` year(4) DEFAULT NULL,
  `musdes_date` date DEFAULT NULL,
  `musrenbangdes_date` date DEFAULT NULL,
  `enacted_date` date DEFAULT NULL,
  `promulgated_date` date DEFAULT NULL,
  `indicative_value` decimal(15,2) DEFAULT NULL,
  `doc_status` varchar(80) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `file_approvals`
--

CREATE TABLE `file_approvals` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `module` varchar(40) NOT NULL,
  `record_id` bigint(20) UNSIGNED NOT NULL,
  `old_file_id` bigint(20) UNSIGNED DEFAULT NULL,
  `file_id` bigint(20) UNSIGNED NOT NULL,
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_by` int(10) UNSIGNED NOT NULL,
  `pegawai_id` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventaris`
--

CREATE TABLE `inventaris` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `item_name` varchar(200) NOT NULL,
  `item_code` varchar(100) NOT NULL,
  `brand_type` varchar(150) DEFAULT NULL,
  `specification` text DEFAULT NULL,
  `origin` enum('Pembelian','Bantuan pemerintah','Hibah/donasi','Kekayaan asli desa') NOT NULL,
  `funding_source` varchar(100) NOT NULL,
  `acquired_date` date NOT NULL,
  `acquired_year` year(4) NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `unit` varchar(50) NOT NULL,
  `acquisition_value` decimal(15,2) NOT NULL DEFAULT 0.00,
  `condition_status` enum('Baik','Rusak ringan','Rusak berat') NOT NULL DEFAULT 'Baik',
  `location` varchar(150) NOT NULL,
  `person_in_charge` varchar(150) DEFAULT NULL,
  `disposal_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `keuangan`
--

CREATE TABLE `keuangan` (
  `id` int(10) UNSIGNED NOT NULL,
  `nomor_register` varchar(50) NOT NULL,
  `budget_year` year(4) NOT NULL,
  `doc_type` varchar(100) NOT NULL,
  `doc_number` varchar(100) NOT NULL,
  `doc_date` date NOT NULL,
  `title` varchar(255) NOT NULL,
  `funding_source` varchar(100) NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `notif_type` varchar(50) NOT NULL,
  `module` varchar(40) DEFAULT NULL,
  `record_id` bigint(20) UNSIGNED DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pegawai`
--

CREATE TABLE `pegawai` (
  `id` int(10) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) DEFAULT NULL,
  `full_name` varchar(120) NOT NULL,
  `nik` varchar(20) NOT NULL,
  `niap` varchar(40) DEFAULT NULL,
  `nrpdes` varchar(40) DEFAULT NULL,
  `birth_place` varchar(80) NOT NULL,
  `birth_date` date NOT NULL,
  `gender` enum('L','P') NOT NULL,
  `religion` varchar(30) NOT NULL,
  `address` text NOT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pegawai`
--

INSERT INTO `pegawai` (`id`, `nomor_register`, `full_name`, `nik`, `niap`, `nrpdes`, `birth_place`, `birth_date`, `gender`, `religion`, `address`, `photo_path`, `is_active`, `created_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, '001/PGW/2026', 'Ahmad Fahru Rozi', '3602100911050002', NULL, NULL, 'LEBAK', '2005-11-09', 'L', 'Islam', 'kp. kadu pocol', 'uploads/pegawai/20261211_224121_00ab9ce7b5b10fc5.jpg', 1, 1, '2026-12-11 22:41:22', '2026-12-11 22:41:22', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `pelayanan`
--

CREATE TABLE `pelayanan` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `letter_date` date NOT NULL,
  `service_type` varchar(120) NOT NULL,
  `applicant_nik` varchar(20) NOT NULL,
  `applicant_name` varchar(150) NOT NULL,
  `birth_place` varchar(80) NOT NULL,
  `birth_date` date NOT NULL,
  `address` text NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `signatory` varchar(150) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `perencanaan`
--

CREATE TABLE `perencanaan` (
  `id` int(10) UNSIGNED NOT NULL,
  `nomor_register` varchar(50) NOT NULL,
  `planning_year` year(4) NOT NULL,
  `doc_type` varchar(100) NOT NULL,
  `doc_number` varchar(100) DEFAULT NULL,
  `doc_date` date NOT NULL,
  `title` varchar(255) NOT NULL,
  `period_label` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `produk_hukum`
--

CREATE TABLE `produk_hukum` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `regulation_type` enum('Peraturan Desa','Peraturan Bersama Kepala Desa','Peraturan Kepala Desa') NOT NULL,
  `regulation_number` varchar(100) NOT NULL,
  `regulation_year` year(4) NOT NULL,
  `title` varchar(255) NOT NULL,
  `about` text NOT NULL,
  `enacted_date` date NOT NULL,
  `promulgated_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `register_counters`
--

CREATE TABLE `register_counters` (
  `id` int(10) UNSIGNED NOT NULL,
  `module` varchar(40) NOT NULL,
  `year_num` smallint(5) UNSIGNED NOT NULL,
  `last_number` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `prefix_format` varchar(100) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `register_counters`
--

INSERT INTO `register_counters` (`id`, `module`, `year_num`, `last_number`, `prefix_format`, `updated_at`) VALUES
(1, 'pegawai', 2026, 1, '{NO3}/PGW/{YEAR}', '2026-12-11 22:41:22');

-- --------------------------------------------------------

--
-- Table structure for table `register_number_formats`
--

CREATE TABLE `register_number_formats` (
  `id` int(10) UNSIGNED NOT NULL,
  `module` varchar(50) NOT NULL,
  `format_template` varchar(100) NOT NULL,
  `padding_length` tinyint(3) UNSIGNED NOT NULL DEFAULT 3,
  `reset_yearly` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `register_number_formats`
--

INSERT INTO `register_number_formats` (`id`, `module`, `format_template`, `padding_length`, `reset_yearly`, `updated_at`) VALUES
(1, 'surat_masuk', '{SEQ}/SM/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(2, 'surat_keluar', '{SEQ}/SK/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(3, 'produk_hukum', '{SEQ}/PH/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(4, 'inventaris', '{SEQ}/INV/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(5, 'pelayanan', '{SEQ}/PLY/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(6, 'keuangan', '{SEQ}/KEU/{YEAR}', 3, 1, '2026-12-11 22:27:43'),
(7, 'perencanaan', '{SEQ}/PRC/{YEAR}', 3, 1, '2026-12-11 22:27:43');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `role_name` varchar(30) NOT NULL,
  `description` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `role_name`, `description`, `created_at`) VALUES
(1, 'Admin', 'Administrator sistem dengan hak akses penuh dan pengelolaan konfigurasi', '2026-12-11 20:53:59'),
(2, 'Petugas', 'Operator arsip menggunakan akun bersama dengan pemilihan identitas pegawai', '2026-12-11 20:53:59'),
(3, 'Pemeriksa', 'Akun pemeriksa sementara (Inspektorat) dengan akses baca, filter, dan unduh', '2026-12-11 20:53:59');

-- --------------------------------------------------------

--
-- Table structure for table `surat_keluar`
--

CREATE TABLE `surat_keluar` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `sent_date` date NOT NULL,
  `letter_number` varchar(100) NOT NULL,
  `recipient` varchar(150) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `sent_by_unit` varchar(120) NOT NULL,
  `status` enum('Diproses','Dikirim','Selesai') NOT NULL DEFAULT 'Diproses',
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `surat_masuk`
--

CREATE TABLE `surat_masuk` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) NOT NULL,
  `received_date` date NOT NULL,
  `letter_date` date NOT NULL,
  `letter_number` varchar(100) NOT NULL,
  `sender` varchar(150) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `forwarded_to` varchar(150) DEFAULT NULL,
  `status` enum('Diterima','Diproses','Diteruskan','Selesai') NOT NULL DEFAULT 'Diterima',
  `notes` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `trash_logs`
--

CREATE TABLE `trash_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `module` varchar(40) NOT NULL,
  `record_id` bigint(20) UNSIGNED NOT NULL,
  `nomor_register` varchar(60) DEFAULT NULL,
  `record_summary` varchar(255) NOT NULL,
  `action` enum('soft_delete','restore','force_delete') NOT NULL,
  `performed_by` int(10) UNSIGNED DEFAULT NULL,
  `pegawai_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `role_id` tinyint(3) UNSIGNED NOT NULL,
  `username` varchar(60) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `expires_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `role_id`, `username`, `full_name`, `password_hash`, `is_active`, `expires_at`, `last_login_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'AdminDesa', 'Admin Desa', '$2y$10$dm9UpjCJomNTcF2LJecznuzE2UbwTcdQwjO3OHsMOEXBZK4asBeoy', 1, NULL, '2026-12-11 22:43:08', '2026-12-11 21:10:49', '2026-12-11 22:43:08'),
(2, 2, 'FahruRozi', 'Fahru Rozi', '$2y$10$H8hX..gRzPlNgeJ8dC2CYOmH4JuHHbIN3uMuQAEkvDynuS3SS8anO', 1, NULL, '2026-12-11 22:42:38', '2026-12-11 22:42:16', '2026-12-11 22:42:38');

-- --------------------------------------------------------

--
-- Table structure for table `village_profile`
--

CREATE TABLE `village_profile` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `village_name` varchar(120) NOT NULL,
  `district_name` varchar(120) NOT NULL,
  `regency_name` varchar(120) NOT NULL,
  `province_name` varchar(120) NOT NULL,
  `address` text NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `register_formats_json` text DEFAULT NULL,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `village_profile`
--

INSERT INTO `village_profile` (`id`, `village_name`, `district_name`, `regency_name`, `province_name`, `address`, `phone`, `email`, `logo_path`, `register_formats_json`, `updated_by`, `updated_at`) VALUES
(1, 'Desa Margamulya', 'Cileles', 'Lebak', 'Banten', 'Jl. Kantor Desa Margamulya, Kec. Cileles, Kab. Lebak, Prov. Banten', NULL, NULL, 'assets/images/logo-desa.png', '{\"surat_masuk\":\"{NO3}/SM/{YEAR}\",\"surat_keluar\":\"{NO3}/SK/{YEAR}\",\"produk_hukum\":\"{NO3}/PH/{YEAR}\",\"inventaris\":\"{NO3}/INV/{YEAR}\",\"pelayanan\":\"{NO3}/LYN/{YEAR}\",\"dokumen_keuangan\":\"{NO3}/KEU/{YEAR}\",\"dokumen_perencanaan\":\"{NO3}/REN/{YEAR}\"}', NULL, '2026-12-11 20:53:59');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_logs_created` (`created_at`),
  ADD KEY `idx_logs_module_action` (`module`,`action`),
  ADD KEY `idx_logs_user` (`user_id`),
  ADD KEY `idx_logs_pegawai` (`pegawai_id`);

--
-- Indexes for table `arsip_files`
--
ALTER TABLE `arsip_files`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_arsip_files_stored_name` (`stored_name`),
  ADD KEY `idx_files_module_record` (`module`,`record_id`,`is_active`),
  ADD KEY `idx_files_version` (`module`,`record_id`,`file_role`,`version_number`),
  ADD KEY `idx_files_uploaded_by` (`uploaded_by`),
  ADD KEY `idx_files_pegawai` (`pegawai_id`),
  ADD KEY `idx_files_deleted` (`deleted_at`);

--
-- Indexes for table `backup_logs`
--
ALTER TABLE `backup_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_backup_created` (`created_at`),
  ADD KEY `idx_backup_user` (`user_id`);

--
-- Indexes for table `dokumen_keuangan`
--
ALTER TABLE `dokumen_keuangan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_keu_nomor_register` (`nomor_register`),
  ADD KEY `idx_keu_doc_num` (`doc_number`),
  ADD KEY `idx_keu_year_type` (`fiscal_year`,`doc_type`),
  ADD KEY `idx_keu_status` (`completeness_status`),
  ADD KEY `idx_keu_deleted` (`deleted_at`),
  ADD KEY `idx_keu_created_by` (`created_by`);

--
-- Indexes for table `dokumen_perencanaan`
--
ALTER TABLE `dokumen_perencanaan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ren_nomor_register` (`nomor_register`),
  ADD KEY `idx_ren_parent` (`parent_id`),
  ADD KEY `idx_ren_year_type` (`planning_year`,`doc_type`),
  ADD KEY `idx_ren_deleted` (`deleted_at`),
  ADD KEY `idx_ren_created_by` (`created_by`);

--
-- Indexes for table `file_approvals`
--
ALTER TABLE `file_approvals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_approvals_status` (`status`,`created_at`),
  ADD KEY `idx_approvals_target` (`module`,`record_id`),
  ADD KEY `idx_approvals_old_file` (`old_file_id`),
  ADD KEY `idx_approvals_new_file` (`file_id`),
  ADD KEY `idx_approvals_requested_by` (`requested_by`),
  ADD KEY `idx_approvals_pegawai` (`pegawai_id`),
  ADD KEY `idx_approvals_reviewed_by` (`reviewed_by`);

--
-- Indexes for table `inventaris`
--
ALTER TABLE `inventaris`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inv_nomor_register` (`nomor_register`),
  ADD KEY `idx_inv_code` (`item_code`),
  ADD KEY `idx_inv_name` (`item_name`),
  ADD KEY `idx_inv_condition_year` (`condition_status`,`acquired_year`),
  ADD KEY `idx_inv_deleted` (`deleted_at`),
  ADD KEY `idx_inv_created_by` (`created_by`);

--
-- Indexes for table `keuangan`
--
ALTER TABLE `keuangan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nomor_register` (`nomor_register`),
  ADD KEY `idx_keuangan_budget_year` (`budget_year`),
  ADD KEY `idx_keuangan_doc_type` (`doc_type`),
  ADD KEY `idx_keuangan_funding_source` (`funding_source`),
  ADD KEY `idx_keuangan_doc_date` (`doc_date`),
  ADD KEY `idx_keuangan_deleted_at` (`deleted_at`),
  ADD KEY `fk_keuangan_created_by` (`created_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_user_read` (`user_id`,`is_read`,`created_at`),
  ADD KEY `idx_notif_target` (`module`,`record_id`);

--
-- Indexes for table `pegawai`
--
ALTER TABLE `pegawai`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pegawai_nik` (`nik`),
  ADD UNIQUE KEY `uq_pegawai_reg` (`nomor_register`),
  ADD KEY `idx_pegawai_name_active` (`full_name`,`is_active`),
  ADD KEY `idx_pegawai_deleted` (`deleted_at`),
  ADD KEY `idx_pegawai_created_by` (`created_by`);

--
-- Indexes for table `pelayanan`
--
ALTER TABLE `pelayanan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pel_nomor_register` (`nomor_register`),
  ADD KEY `idx_pel_nik` (`applicant_nik`),
  ADD KEY `idx_pel_name` (`applicant_name`),
  ADD KEY `idx_pel_type_date` (`service_type`,`letter_date`),
  ADD KEY `idx_pel_deleted` (`deleted_at`),
  ADD KEY `idx_pel_created_by` (`created_by`);

--
-- Indexes for table `perencanaan`
--
ALTER TABLE `perencanaan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nomor_register` (`nomor_register`),
  ADD KEY `idx_perencanaan_year` (`planning_year`),
  ADD KEY `idx_perencanaan_doc_type` (`doc_type`),
  ADD KEY `idx_perencanaan_doc_date` (`doc_date`),
  ADD KEY `idx_perencanaan_deleted_at` (`deleted_at`),
  ADD KEY `fk_perencanaan_created_by` (`created_by`);

--
-- Indexes for table `produk_hukum`
--
ALTER TABLE `produk_hukum`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ph_nomor_register` (`nomor_register`),
  ADD KEY `idx_ph_type_year` (`regulation_type`,`regulation_year`),
  ADD KEY `idx_ph_num` (`regulation_number`),
  ADD KEY `idx_ph_deleted` (`deleted_at`),
  ADD KEY `idx_ph_created_by` (`created_by`);

--
-- Indexes for table `register_counters`
--
ALTER TABLE `register_counters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_counter_module_year` (`module`,`year_num`);

--
-- Indexes for table `register_number_formats`
--
ALTER TABLE `register_number_formats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `module` (`module`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_roles_name` (`role_name`);

--
-- Indexes for table `surat_keluar`
--
ALTER TABLE `surat_keluar`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sk_nomor_register` (`nomor_register`),
  ADD KEY `idx_sk_letter_num` (`letter_number`),
  ADD KEY `idx_sk_recipient` (`recipient`),
  ADD KEY `idx_sk_sent` (`sent_date`),
  ADD KEY `idx_sk_status` (`status`),
  ADD KEY `idx_sk_deleted` (`deleted_at`),
  ADD KEY `idx_sk_created_by` (`created_by`);

--
-- Indexes for table `surat_masuk`
--
ALTER TABLE `surat_masuk`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sm_nomor_register` (`nomor_register`),
  ADD KEY `idx_sm_letter_num` (`letter_number`),
  ADD KEY `idx_sm_sender` (`sender`),
  ADD KEY `idx_sm_received` (`received_date`),
  ADD KEY `idx_sm_status` (`status`),
  ADD KEY `idx_sm_deleted` (`deleted_at`),
  ADD KEY `idx_sm_created_by` (`created_by`);

--
-- Indexes for table `trash_logs`
--
ALTER TABLE `trash_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_trash_module_record` (`module`,`record_id`),
  ADD KEY `idx_trash_action_date` (`action`,`created_at`),
  ADD KEY `idx_trash_performed_by` (`performed_by`),
  ADD KEY `idx_trash_pegawai` (`pegawai_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD KEY `idx_users_role_active` (`role_id`,`is_active`),
  ADD KEY `idx_users_expires` (`expires_at`);

--
-- Indexes for table `village_profile`
--
ALTER TABLE `village_profile`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_village_profile_updated_by` (`updated_by`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `arsip_files`
--
ALTER TABLE `arsip_files`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `backup_logs`
--
ALTER TABLE `backup_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dokumen_keuangan`
--
ALTER TABLE `dokumen_keuangan`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dokumen_perencanaan`
--
ALTER TABLE `dokumen_perencanaan`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `file_approvals`
--
ALTER TABLE `file_approvals`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventaris`
--
ALTER TABLE `inventaris`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `keuangan`
--
ALTER TABLE `keuangan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pegawai`
--
ALTER TABLE `pegawai`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pelayanan`
--
ALTER TABLE `pelayanan`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `perencanaan`
--
ALTER TABLE `perencanaan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `produk_hukum`
--
ALTER TABLE `produk_hukum`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `register_counters`
--
ALTER TABLE `register_counters`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `register_number_formats`
--
ALTER TABLE `register_number_formats`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` tinyint(3) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `surat_keluar`
--
ALTER TABLE `surat_keluar`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `surat_masuk`
--
ALTER TABLE `surat_masuk`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trash_logs`
--
ALTER TABLE `trash_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `village_profile`
--
ALTER TABLE `village_profile`
  MODIFY `id` tinyint(3) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `fk_logs_pegawai` FOREIGN KEY (`pegawai_id`) REFERENCES `pegawai` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `arsip_files`
--
ALTER TABLE `arsip_files`
  ADD CONSTRAINT `fk_files_pegawai` FOREIGN KEY (`pegawai_id`) REFERENCES `pegawai` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_files_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `backup_logs`
--
ALTER TABLE `backup_logs`
  ADD CONSTRAINT `fk_backup_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `dokumen_keuangan`
--
ALTER TABLE `dokumen_keuangan`
  ADD CONSTRAINT `fk_keu_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `dokumen_perencanaan`
--
ALTER TABLE `dokumen_perencanaan`
  ADD CONSTRAINT `fk_ren_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ren_parent` FOREIGN KEY (`parent_id`) REFERENCES `dokumen_perencanaan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `file_approvals`
--
ALTER TABLE `file_approvals`
  ADD CONSTRAINT `fk_approvals_new_file` FOREIGN KEY (`file_id`) REFERENCES `arsip_files` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_approvals_old_file` FOREIGN KEY (`old_file_id`) REFERENCES `arsip_files` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_approvals_pegawai` FOREIGN KEY (`pegawai_id`) REFERENCES `pegawai` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_approvals_requested_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_approvals_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `inventaris`
--
ALTER TABLE `inventaris`
  ADD CONSTRAINT `fk_inv_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `keuangan`
--
ALTER TABLE `keuangan`
  ADD CONSTRAINT `fk_keuangan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pegawai`
--
ALTER TABLE `pegawai`
  ADD CONSTRAINT `fk_pegawai_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pelayanan`
--
ALTER TABLE `pelayanan`
  ADD CONSTRAINT `fk_pel_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `perencanaan`
--
ALTER TABLE `perencanaan`
  ADD CONSTRAINT `fk_perencanaan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `produk_hukum`
--
ALTER TABLE `produk_hukum`
  ADD CONSTRAINT `fk_ph_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `surat_keluar`
--
ALTER TABLE `surat_keluar`
  ADD CONSTRAINT `fk_sk_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `surat_masuk`
--
ALTER TABLE `surat_masuk`
  ADD CONSTRAINT `fk_sm_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `trash_logs`
--
ALTER TABLE `trash_logs`
  ADD CONSTRAINT `fk_trash_pegawai` FOREIGN KEY (`pegawai_id`) REFERENCES `pegawai` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_trash_performed_by` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `village_profile`
--
ALTER TABLE `village_profile`
  ADD CONSTRAINT `fk_village_profile_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
