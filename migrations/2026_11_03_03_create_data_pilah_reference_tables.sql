-- Migration: 2026_11_03_03_create_data_pilah_reference_tables.sql
-- Purpose: Create and populate reference tables for Data Pilah module
-- Tables: ref_kapanewon, ref_kalurahan, ref_instansi, ref_tahun

SET FOREIGN_KEY_CHECKS = 0;

-- ========================================================
-- ref_kapanewon (17 rows) - 17 baris
-- ========================================================
DROP TABLE IF EXISTS `ref_kapanewon`;

CREATE TABLE IF NOT EXISTS `ref_kapanewon` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_bps` char(7) DEFAULT NULL,
  `nama` varchar(60) NOT NULL,
  `nama_key` varchar(60) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ref_kapanewon_nama_unique` (`nama`),
  UNIQUE KEY `ref_kapanewon_nama_key_unique` (`nama_key`),
  UNIQUE KEY `kode_bps` (`kode_bps`)
) ENGINE=InnoDB AUTO_INCREMENT=119 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ref_kapanewon` (`id`, `kode_bps`, `nama`, `nama_key`, `created_at`, `updated_at`) VALUES
('1', '3404010', 'Moyudan', 'MOYUDAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('2', '3404020', 'Minggir', 'MINGGIR', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('3', '3404030', 'Seyegan', 'SEYEGAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('4', '3404040', 'Godean', 'GODEAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('5', '3404050', 'Gamping', 'GAMPING', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('6', '3404060', 'Mlati', 'MLATI', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('7', '3404070', 'Depok', 'DEPOK', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('8', '3404080', 'Berbah', 'BERBAH', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('9', '3404090', 'Prambanan', 'PRAMBANAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('10', '3404100', 'Kalasan', 'KALASAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('11', '3404110', 'Ngemplak', 'NGEMPLAK', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('12', '3404120', 'Ngaglik', 'NGAGLIK', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('13', '3404130', 'Sleman', 'SLEMAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('14', '3404140', 'Tempel', 'TEMPEL', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('15', '3404150', 'Turi', 'TURI', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('16', '3404160', 'Pakem', 'PAKEM', '2026-09-15 15:09:34', '2026-09-23 11:37:36'),
('17', '3404170', 'Cangkringan', 'CANGKRINGAN', '2026-09-15 15:09:34', '2026-09-23 11:37:36');

-- ========================================================
-- ref_kalurahan (86 rows) - 86 baris, pastikan foreign key ke ref_kapanewon aman
-- ========================================================
DROP TABLE IF EXISTS `ref_kalurahan`;

CREATE TABLE IF NOT EXISTS `ref_kalurahan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_bps` char(10) DEFAULT NULL,
  `kode_bps_kapanewon` char(7) DEFAULT NULL,
  `nama` varchar(80) NOT NULL,
  `nama_key` varchar(80) NOT NULL,
  `kapanewon_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `puskesmas` varchar(8) DEFAULT NULL,
  `kecamatan_legacy` varchar(80) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ref_kalurahan_nama_key_unique` (`nama_key`),
  UNIQUE KEY `kode_bps` (`kode_bps`),
  KEY `ref_kalurahan_kapanewon_idx` (`kapanewon_id`),
  KEY `ref_kalurahan_kode_bps_kapanewon_idx` (`kode_bps_kapanewon`),
  CONSTRAINT `ref_kalurahan_kapanewon_fk` FOREIGN KEY (`kapanewon_id`) REFERENCES `ref_kapanewon` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=88 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ref_kalurahan` (`id`, `kode_bps`, `kode_bps_kapanewon`, `nama`, `nama_key`, `kapanewon_id`, `created_at`, `updated_at`, `puskesmas`, `kecamatan_legacy`) VALUES
('1', '3404010001', '3404010', 'Sumberrahayu', 'SUMBERRAHAYU', '1', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '1', 'Moyudan'),
('2', '3404010002', '3404010', 'Sumbersari', 'SUMBERSARI', '1', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '2', 'Moyudan'),
('3', '3404010003', '3404010', 'Sumberagung', 'SUMBERAGUNG', '1', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '3', 'Moyudan'),
('4', '3404010004', '3404010', 'Sumberarum', 'SUMBERARUM', '1', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '4', 'Moyudan'),
('5', '3404020001', '3404020', 'Sendangmulyo', 'SENDANGMULYO', '2', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '5', 'Minggir'),
('6', '3404020002', '3404020', 'Sendangarum', 'SENDANGARUM', '2', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '6', 'Minggir'),
('7', '3404020003', '3404020', 'Sendangrejo', 'SENDANGREJO', '2', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '7', 'Minggir'),
('8', '3404020004', '3404020', 'Sendangsari', 'SENDANGSARI', '2', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '8', 'Minggir'),
('9', '3404020005', '3404020', 'Sendangagung', 'SENDANGAGUNG', '2', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '9', 'Minggir'),
('10', '3404030001', '3404030', 'Margoluwih', 'MARGOLUWIH', '3', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '10', 'Seyegan'),
('11', '3404030002', '3404030', 'Margodadi', 'MARGODADI', '3', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '11', 'Seyegan'),
('12', '3404030003', '3404030', 'Margomulyo', 'MARGOMULYO', '3', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '12', 'Seyegan'),
('13', '3404030004', '3404030', 'Margoagung', 'MARGOAGUNG', '3', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '13', 'Seyegan'),
('14', '3404030005', '3404030', 'Margokaton', 'MARGOKATON', '3', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '14', 'Seyegan'),
('15', '3404040002', '3404040', 'Sidoluhur', 'SIDOLUHUR', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '15', 'GODEAN I'),
('16', '3404040003', '3404040', 'Sidomulyo', 'SIDOMULYO', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '16', 'GODEAN I'),
('17', '3404040004', '3404040', 'Sidoagung', 'SIDOAGUNG', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '17', 'GODEAN I'),
('18', '3404040007', '3404040', 'Sidomoyo', 'SIDOMOYO', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '18', 'GODEAN I'),
('19', '3404040001', '3404040', 'Sidorejo', 'SIDOREJO', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '19', 'GODEAN II'),
('20', '3404040005', '3404040', 'Sidokarto', 'SIDOKARTO', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '20', 'GODEAN II'),
('21', '3404040006', '3404040', 'Sidoarum', 'SIDOARUM', '4', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '21', 'GODEAN II'),
('22', '3404050001', '3404050', 'Balecatur', 'BALECATUR', '5', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '22', 'GAMPING I'),
('23', '3404050002', '3404050', 'Ambarketawang', 'AMBARKETAWANG', '5', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '23', 'GAMPING I'),
('24', '3404050003', '3404050', 'Banyuraden', 'BANYURADEN', '5', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '24', 'GAMPING II'),
('25', '3404050004', '3404050', 'Nogotirto', 'NOGOTIRTO', '5', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '25', 'GAMPING II'),
('26', '3404050005', '3404050', 'Trihanggo', 'TRIHANGGO', '5', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '26', 'GAMPING II'),
('27', '3404060001', '3404060', 'Tirtoadi', 'TIRTOADI', '6', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '27', 'MLATI II'),
('28', '3404060002', '3404060', 'Sumberadi', 'SUMBERADI', '6', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '28', 'MLATI II'),
('29', '3404060003', '3404060', 'Tlogoadi', 'TLOGOADI', '6', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '29', 'MLATI II'),
('30', '3404060004', '3404060', 'Sendangadi', 'SENDANGADI', '6', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '30', 'MLATI I'),
('31', '3404060005', '3404060', 'Sinduadi', 'SINDUADI', '6', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '31', 'MLATI I'),
('32', '3404070002', '3404070', 'Maguwoharjo', 'MAGUWOHARJO', '7', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '32', 'DEPOK I'),
('33', '3404070003', '3404070', 'Condongcatur', 'CONDONGCATUR', '7', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '33', 'DEPOK II'),
('34', '3404070001', '3404070', 'Caturtunggal', 'CATURTUNGGAL', '7', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '34', 'DEPOK III'),
('35', '3404080001', '3404080', 'Sendangtirto', 'SENDANGTIRTO', '8', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '35', 'Berbah'),
('36', '3404080002', '3404080', 'Tegaltirto', 'TEGALTIRTO', '8', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '36', 'Berbah'),
('37', '3404080003', '3404080', 'Jogotirto', 'JOGOTIRTO', '8', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '37', 'Berbah'),
('38', '3404080004', '3404080', 'Kalitirto', 'KALITIRTO', '8', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '38', 'Berbah'),
('39', '3404090001', '3404090', 'Sumberharjo', 'SUMBERHARJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '39', 'Prambanan'),
('40', '3404090002', '3404090', 'Wukirharjo', 'WUKIRHARJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '40', 'Prambanan'),
('41', '3404090003', '3404090', 'Gayamharjo', 'GAYAMHARJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '41', 'Prambanan'),
('42', '3404090004', '3404090', 'Sambirejo', 'SAMBIREJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '42', 'Prambanan'),
('43', '3404090005', '3404090', 'Madurejo', 'MADUREJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '43', 'Prambanan'),
('44', '3404090006', '3404090', 'Bokoharjo', 'BOKOHARJO', '9', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '44', 'Prambanan'),
('45', '3404100001', '3404100', 'Purwomartani', 'PURWOMARTANI', '10', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '45', 'Kalasan'),
('46', '3404100002', '3404100', 'Tirtomartani', 'TIRTOMARTANI', '10', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '46', 'Kalasan'),
('47', '3404100003', '3404100', 'Tamanmartani', 'TAMANMARTANI', '10', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '47', 'Kalasan'),
('48', '3404100004', '3404100', 'Selomartani', 'SELOMARTANI', '10', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '48', 'Kalasan'),
('49', '3404110001', '3404110', 'Wedomartani', 'WEDOMARTANI', '11', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '49', 'NGEMPLAK II'),
('50', '3404110003', '3404110', 'Widodomartani', 'WIDODOMARTANI', '11', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '50', 'NGEMPLAK II'),
('51', '3404110002', '3404110', 'Umbulmartani', 'UMBULMARTANI', '11', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '51', 'NGEMPLAK I'),
('52', '3404110004', '3404110', 'Bimomartani', 'BIMOMARTANI', '11', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '52', 'NGEMPLAK I'),
('53', '3404110005', '3404110', 'Sindumartani', 'SINDUMARTANI', '11', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '53', 'NGEMPLAK I'),
('54', '3404120002', '3404120', 'Sinduharjo', 'SINDUHARJO', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '54', 'NGAGLIK I'),
('55', '3404120003', '3404120', 'Minomartani', 'MINOMARTANI', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '55', 'NGAGLIK I'),
('56', '3404120005', '3404120', 'Sardonoharjo', 'SARDONOHARJO', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '56', 'NGAGLIK I'),
('57', '3404120001', '3404120', 'Sariharjo', 'SARIHARJO', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '57', 'NGAGLIK II'),
('58', '3404120004', '3404120', 'Sukoharjo', 'SUKOHARJO', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '58', 'NGAGLIK II'),
('59', '3404120006', '3404120', 'Donoharjo', 'DONOHARJO', '12', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '59', 'NGAGLIK II'),
('60', '3404130001', '3404130', 'Caturharjo', 'CATURHARJO', '13', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '60', 'Sleman'),
('61', '3404130002', '3404130', 'Triharjo', 'TRIHARJO', '13', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '61', 'Sleman'),
('62', '3404130003', '3404130', 'Tridadi', 'TRIDADI', '13', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '62', 'Sleman'),
('63', '3404130004', '3404130', 'Pandowoharjo', 'PANDOWOHARJO', '13', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '63', 'Sleman'),
('64', '3404130005', '3404130', 'Trimulyo', 'TRIMULYO', '13', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '64', 'Sleman'),
('65', '3404140001', '3404140', 'Banyurejo', 'BANYUREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '65', 'TEMPEL II'),
('66', '3404140002', '3404140', 'Tambakrejo', 'TAMBAKREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '66', 'TEMPEL II'),
('67', '3404140003', '3404140', 'Sumberejo', 'SUMBERREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '67', 'TEMPEL II'),
('68', '3404140004', '3404140', 'Pondokrejo', 'PONDOKREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '68', 'TEMPEL II'),
('69', '3404140005', '3404140', 'Mororejo', 'MOROREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '69', 'TEMPEL I'),
('70', '3404140006', '3404140', 'Margorejo', 'MARGOREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '70', 'TEMPEL I'),
('71', '3404140007', '3404140', 'Lumbungrejo', 'LUMBUNGREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '71', 'TEMPEL I'),
('72', '3404140008', '3404140', 'Merdikorejo', 'MERDIKOREJO', '14', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '72', 'TEMPEL I'),
('73', '3404150001', '3404150', 'Bangunkerto', 'BANGUNKERTO', '15', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '73', 'Turi'),
('74', '3404150002', '3404150', 'Donokerto', 'DONOKERTO', '15', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '74', 'Turi'),
('75', '3404150003', '3404150', 'Girikerto', 'GIRIKERTO', '15', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '75', 'Turi'),
('76', '3404150004', '3404150', 'Wonokerto', 'WONOKERTO', '15', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '76', 'Turi'),
('77', '3404160001', '3404160', 'Purwobinangun', 'PURWOBINANGUN', '16', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '77', 'Pakem'),
('78', '3404160002', '3404160', 'Candibinangun', 'CANDIBINANGUN', '16', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '78', 'Pakem'),
('79', '3404160003', '3404160', 'Harjobinangun', 'HARJOBINANGUN', '16', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '79', 'Pakem'),
('80', '3404160004', '3404160', 'Pakembinangun', 'PAKEMBINANGUN', '16', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '80', 'Pakem'),
('81', '3404160005', '3404160', 'Hargobinangun', 'HARGOBINANGUN', '16', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '81', 'Pakem'),
('82', '3404170001', '3404170', 'Wukirsari', 'WUKIRSARI', '17', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '82', 'Cangkringan'),
('83', '3404170002', '3404170', 'Argomulyo', 'ARGOMULYO', '17', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '83', 'Cangkringan'),
('84', '3404170003', '3404170', 'Glagaharjo', 'GLAGAHARJO', '17', '2026-09-15 15:09:34', '2026-09-23 11:44:01', '84', 'Cangkringan'),
('85', '3404170004', '3404170', 'Kepuharjo', 'KEPUHHARJO', '17', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '85', 'Cangkringan'),
('86', '3404170005', '3404170', 'Umbulharjo', 'UMBULHARJO', '17', '2026-09-15 15:09:34', '2026-09-23 11:37:36', '86', 'Cangkringan');

-- ========================================================
-- ref_instansi (31 rows) - 31 baris
-- ========================================================
DROP TABLE IF EXISTS `ref_instansi`;

CREATE TABLE IF NOT EXISTS `ref_instansi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_instansi` varchar(50) NOT NULL,
  `nama_instansi` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_instansi` (`id_instansi`)
) ENGINE=InnoDB AUTO_INCREMENT=96 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ref_instansi` (`id`, `id_instansi`, `nama_instansi`) VALUES
('63', '1', 'Dinas Sosial'),
('64', '2', 'Dinas Tenaga Kerja'),
('65', '3', 'Dinas Pendidikan'),
('66', '4', 'Bidang Pemerintahan'),
('67', '5', 'Bidang KB'),
('68', '6', 'Dinas Dukcapil'),
('69', '7', 'Kemenag'),
('70', '8', 'Dinas Kesehatan'),
('71', '9', 'BPBD'),
('72', '10', 'Dinkopukm'),
('73', '11', 'BKPP'),
('74', '12', 'BNN'),
('75', '13', 'Setwan DPRD'),
('76', '14', 'Dinas LH'),
('77', '15', 'Pengadilan Negeri'),
('78', '16', 'Kepolisian'),
('79', '17', 'Kejaksaan'),
('80', '18', 'Pengadilan Agama'),
('81', '19', 'Kesbangpol'),
('82', '20', 'Dinas P3AP2KB'),
('83', '21', 'Dinas Perhubungan'),
('84', '22', 'Bappeda'),
('85', '23', 'Dinas Perpusarsip'),
('86', '24', 'Disabilitas'),
('87', '25', 'UPTD'),
('88', '26', 'PUSPAGA'),
('89', '27', 'Dinas Pertanian'),
('90', '28', 'Dinas PMK'),
('91', '29', 'DPMPPT'),
('92', '30', 'Dinas Perindag'),
('93', '31', 'BPRSR');

-- ========================================================
-- ref_tahun (7 rows) - 7 baris, pastikan kolom aktif TINYINT(1) DEFAULT 1
-- ========================================================
DROP TABLE IF EXISTS `ref_tahun`;

CREATE TABLE IF NOT EXISTS `ref_tahun` (
  `id_tahun` int(11) NOT NULL AUTO_INCREMENT,
  `tahun` varchar(4) NOT NULL,
  `semester` tinyint(1) NOT NULL DEFAULT 2,
  `aktif` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id_tahun`),
  UNIQUE KEY `uq_tahun_semester` (`tahun`,`semester`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ref_tahun` (`id_tahun`, `tahun`, `semester`, `aktif`) VALUES
('8', '2023', '2', '1'),
('9', '2024', '2', '1'),
('10', '2025', '2', '1'),
('11', '2026', '2', '1'),
('14', '2025', '1', '1'),
('15', '2024', '1', '1'),
('16', '2023', '1', '1');

SET FOREIGN_KEY_CHECKS = 1;
