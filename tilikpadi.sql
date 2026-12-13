-- MySQL dump 10.13  Distrib 8.4.3, for Win64 (x86_64)
--
-- Host: localhost    Database: tilikpadi
-- ------------------------------------------------------
-- Server version	8.4.3

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `api_token`
--

DROP TABLE IF EXISTS `api_token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_token` (
  `id_api_token` bigint unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id_api_token`),
  UNIQUE KEY `uq_api_token_hash` (`token_hash`),
  KEY `idx_api_token_user_expiration` (`id_user`,`expires_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `api_token`
--

LOCK TABLES `api_token` WRITE;
/*!40000 ALTER TABLE `api_token` DISABLE KEYS */;
/*!40000 ALTER TABLE `api_token` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `detection`
--

DROP TABLE IF EXISTS `detection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `detection` (
  `id_detection` int NOT NULL AUTO_INCREMENT,
  `id_user` int DEFAULT NULL,
  `image_path` varchar(255) NOT NULL,
  `source_ref` varchar(160) DEFAULT NULL,
  `nama_penyakit` varchar(100) NOT NULL,
  `confidence` float DEFAULT NULL,
  `id_keparahan` int DEFAULT NULL,
  `tanggal_deteksi` datetime DEFAULT CURRENT_TIMESTAMP,
  `infected_ratio_percent` decimal(5,2) DEFAULT NULL COMMENT 'Estimasi persentase area daun yang terinfeksi',
  PRIMARY KEY (`id_detection`),
  UNIQUE KEY `uq_detection_user_source_ref` (`id_user`,`source_ref`),
  KEY `id_keparahan` (`id_keparahan`),
  CONSTRAINT `detection_ibfk_1` FOREIGN KEY (`id_user`) REFERENCES `user` (`id_user`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `detection_ibfk_2` FOREIGN KEY (`id_keparahan`) REFERENCES `tingkat_keparahan` (`id_keparahan`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `detection`
--

LOCK TABLES `detection` WRITE;
/*!40000 ALTER TABLE `detection` DISABLE KEYS */;
INSERT INTO `detection` VALUES (2,4,'','qCw6c7dFzytMryouX8U9','Tungro',NULL,NULL,'2026-12-10 13:49:18',NULL),(3,4,'','KMHLk1XmH5Ua92g2ghpJ','Tungro',NULL,NULL,'2026-12-10 13:48:04',NULL),(4,4,'','D4GAuZIIwwXgXicJC0AQ','Blass Padi',NULL,NULL,'2026-12-10 13:46:35',NULL),(5,4,'','8rGxErlFvZme8foFRtMF','Blass Padi',NULL,NULL,'2026-12-10 13:45:40',NULL),(6,4,'','Fo3KBLaG0DWjDSdhjIho','Blass Padi',NULL,NULL,'2026-12-10 12:14:04',NULL),(7,4,'','yLvvXPjcAKeF8fTLtsnB','Blass Padi',NULL,NULL,'2026-12-10 11:57:33',NULL),(8,4,'','5gM3CX0T6hpiiEXxMO3H','Blass Padi',NULL,NULL,'2026-12-10 11:55:04',NULL),(23,4,'','1797170005195270','Tungro',0.469727,NULL,'2026-12-13 20:53:25',NULL);
/*!40000 ALTER TABLE `detection` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `disease_catalog`
--

DROP TABLE IF EXISTS `disease_catalog`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `disease_catalog` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `disease_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cause` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `prevention` text COLLATE utf8mb4_unicode_ci,
  `infected_ratio` decimal(5,2) DEFAULT NULL,
  `recommendation` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(512) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_disease_catalog_name` (`disease_name`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `disease_catalog`
--

LOCK TABLES `disease_catalog` WRITE;
/*!40000 ALTER TABLE `disease_catalog` DISABLE KEYS */;
INSERT INTO `disease_catalog` VALUES (7,'Blas Padi','Jamur penyebab: Blas disebabkan oleh Magnaporthe oryzae yang dapat menyerang daun dan bagian tanaman lainnya.\r\nKondisi lingkungan: Kelembapan tinggi dan daun yang lama basah dapat mendukung perkembangan penyakit.','Gunakan varietas tahan: Pilih varietas yang sesuai dan direkomendasikan untuk wilayah setempat.\r\nJaga kesehatan tanaman: Gunakan benih sehat, pemupukan berimbang, dan pantau pertanaman secara berkala.',NULL,'Gunakan varietas tahan, benih sehat, pemupukan berimbang, dan pantau tanaman secara rutin. Konsultasikan penggunaan fungisida dengan penyuluh setempat.\nPeriksa gejala: Amati bercak pada daun dan bagian tanaman lain, lalu catat perkembangannya.\nKonsultasikan pengendalian: Gunakan fungisida hanya sesuai label dan anjuran penyuluh pertanian setempat.','local:disease-catalog/b29ab449e3c357800928165a7448c165.jpg','2026-12-13 20:26:53','2026-12-13 20:27:50'),(8,'Bercak Coklat','Jamur penyebab: Penyakit bercak cokelat disebabkan oleh Cochliobolus miyabeanus (sinonim: Bipolaris oryzae atau Helminthosporium oryzae).\r\nKekurangan unsur hara: Tanah yang miskin Kalium (K), Silika (Si), atau Nitrogen (N) dapat melemahkan daun dan membuatnya lebih rentan.\r\nKelembapan dan suhu: Daun yang lama basah, kelembapan tinggi, dan suhu hangat dapat mendukung perkembangan jamur.\r\nSumber infeksi: Benih atau sisa tanaman yang terinfeksi dapat menjadi sumber penyebaran penyakit.\r\nPertanaman terlalu rapat: Sirkulasi udara yang buruk membuat daun lebih lama lembap.','Gunakan benih sehat dan varietas yang sesuai: Pilih benih bersertifikat dan varietas yang direkomendasikan untuk kondisi setempat.\r\nPemupukan berimbang: Berikan unsur hara sesuai kebutuhan tanaman dan hasil pengujian tanah; hindari pemupukan berlebihan.\r\nAtur jarak tanam: Jaga jarak tanam agar sirkulasi udara baik dan daun tidak terus-menerus lembap.\r\nJaga kebersihan lahan: Bersihkan gulma dan sisa tanaman terinfeksi sesuai anjuran setempat.\r\nPantau tanaman: Periksa daun secara berkala, terutama setelah cuaca lembap atau hujan.',NULL,'Pilih benih sehat: Gunakan benih sehat dan lakukan perlakuan benih hanya mengikuti petunjuk resmi.\nPerbaiki budidaya: Atur pemupukan, jarak tanam, dan pengairan agar tanaman tumbuh sehat dan daun tidak lama basah.\nSanitasi lahan: Kelola sisa tanaman terinfeksi sesuai saran penyuluh untuk mengurangi sumber inokulum.\nKonsultasikan pengendalian: Pastikan diagnosis dan penggunaan pestisida dikonsultasikan dengan penyuluh pertanian setempat.','','2026-12-13 20:26:53','2026-12-13 20:27:50'),(9,'Tungro','Virus tungro: Tungro disebabkan oleh virus yang ditularkan terutama oleh wereng hijau.\r\nTanaman inang: Tanaman padi yang terinfeksi dapat menjadi sumber virus bagi tanaman lain.','Pilih varietas tahan: Gunakan varietas yang direkomendasikan untuk daerah setempat.\r\nTanam serempak: Ikuti jadwal tanam setempat dan pantau populasi wereng hijau.',NULL,'Gunakan varietas tahan, tanam serempak, cabut tanaman bergejala sesuai anjuran setempat, dan pantau keberadaan wereng hijau.\r\nPantau wereng hijau: Periksa tanaman dan keberadaan vektor secara rutin.\r\nMinta arahan penyuluh: Konfirmasikan gejala dan tindakan pengendalian sebelum mengambil tindakan di lahan.','local:disease-catalog/bc0a5c476709324272161f82f453658e.jpg','2026-12-13 20:26:53','2026-12-13 20:56:46'),(10,'Hawar Daun','Bakteri penyebab: Hawar daun bakteri disebabkan oleh Xanthomonas oryzae pv. oryzae.\r\nPenyebaran: Bakteri dapat menyebar melalui air, sisa tanaman, dan luka pada tanaman, terutama pada kondisi yang mendukung.','Gunakan varietas tahan: Pilih varietas sesuai rekomendasi penyuluh dan kondisi wilayah.\r\nJaga sanitasi dan pemupukan: Hindari nitrogen berlebihan dan kelola sisa tanaman terinfeksi dengan benar.',NULL,'Gunakan varietas tahan, hindari pemupukan nitrogen berlebihan, jaga sanitasi lahan, dan minta saran penyuluh untuk pengendalian.\nSeleksi varietas dan perlakuan benih: Gunakan varietas yang direkomendasikan dan benih sehat; lakukan perlakuan benih hanya sesuai dosis anjuran serta hindari melukai bibit.\nPemupukan berimbang: Cukupi kebutuhan Kalium (K) dan Silika (Si), serta hindari Nitrogen (Urea) berlebihan.\nPengaturan jarak tanam: Jaga sirkulasi udara dan kurangi kelembapan di area pertanaman.\nSanitasi dan pengairan berselang: Kelola gulma dan sisa tanaman terinfeksi, jaga drainase, serta ikuti anjuran pengairan setempat.','','2026-12-13 20:26:53','2026-12-13 20:27:50'),(11,'Hispa Padi','Hama penyebab: Hispa padi adalah kumbang yang merusak jaringan daun pada fase dewasa maupun larva.\r\nGulma inang: Gulma di sekitar pertanaman dapat menjadi tempat berlindung hama.','Pantau pertanaman: Periksa daun secara berkala untuk menemukan guratan putih atau kerusakan awal.\r\nKelola gulma: Jaga kebersihan pematang dan kendalikan gulma inang sesuai anjuran setempat.',NULL,'Nilai tingkat serangan: Pantau sebaran kerusakan dan jumlah hama sebelum memilih tindakan.\nIkuti rekomendasi lokal: Lakukan pengendalian sesuai ambang dan arahan penyuluh pertanian.','local:disease-catalog/f78d867e09ce7d60811f6ad76029cc92.jpg','2026-12-13 20:26:53','2026-12-13 20:27:50');
/*!40000 ALTER TABLE `disease_catalog` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role`
--

DROP TABLE IF EXISTS `role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role` (
  `id_role` int NOT NULL AUTO_INCREMENT,
  `nama_role` varchar(50) NOT NULL,
  PRIMARY KEY (`id_role`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role`
--

LOCK TABLES `role` WRITE;
/*!40000 ALTER TABLE `role` DISABLE KEYS */;
INSERT INTO `role` VALUES (1,'Administrator'),(2,'Petani');
/*!40000 ALTER TABLE `role` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tingkat_keparahan`
--

DROP TABLE IF EXISTS `tingkat_keparahan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tingkat_keparahan` (
  `id_keparahan` int NOT NULL AUTO_INCREMENT,
  `label_keparahan` varchar(50) NOT NULL,
  `deskripsi` text,
  PRIMARY KEY (`id_keparahan`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tingkat_keparahan`
--

LOCK TABLES `tingkat_keparahan` WRITE;
/*!40000 ALTER TABLE `tingkat_keparahan` DISABLE KEYS */;
INSERT INTO `tingkat_keparahan` VALUES (1,'Ringan','Rasio area daun yang terinfeksi masih kecil, tahap awal penyakit.'),(2,'Sedang','Rasio area daun yang terinfeksi menengah, membutuhkan penanganan taktis.'),(3,'Parah','Infeksi sangat luas, berpotensi mengurangi hasil panen secara signifikan hingga gagal panen.');
/*!40000 ALTER TABLE `tingkat_keparahan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user` (
  `id_user` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `id_role` int DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `firebase_uid` varchar(128) DEFAULT NULL,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_user_firebase_uid` (`firebase_uid`),
  KEY `id_role` (`id_role`),
  KEY `idx_user_last_login_at` (`last_login_at`),
  CONSTRAINT `user_ibfk_1` FOREIGN KEY (`id_role`) REFERENCES `role` (`id_role`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user`
--

LOCK TABLES `user` WRITE;
/*!40000 ALTER TABLE `user` DISABLE KEYS */;
INSERT INTO `user` VALUES (1,'Admin TilikPadi','admin@tilikpadi.com','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',1,'2026-12-13 20:15:40',NULL),(4,'2025 E Mala Fauziati','cecantm@gmail.com','$2y$10$U0uUiXMNltSnhpLv2I8c9.AHlc/Xz8zZuQd.XBaPVi.6irQtoN2Vi',2,'2026-12-13 20:51:08','3PTYU60PabVN7F7c4rAu2EGvBAW2');
/*!40000 ALTER TABLE `user` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-14  3:34:45
