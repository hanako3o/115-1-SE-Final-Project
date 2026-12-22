-- MySQL dump 10.13  Distrib 8.0.44, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: se_final_project
-- ------------------------------------------------------
-- Server version	8.0.44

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
-- Table structure for table `auth_groups_users`
--

DROP TABLE IF EXISTS `auth_groups_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_groups_users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `group` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `auth_groups_users_user_id_foreign` (`user_id`),
  CONSTRAINT `auth_groups_users_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_groups_users`
--

LOCK TABLES `auth_groups_users` WRITE;
/*!40000 ALTER TABLE `auth_groups_users` DISABLE KEYS */;
INSERT INTO `auth_groups_users` VALUES (6,1,'admin','2026-12-15 06:53:51');
INSERT INTO `auth_groups_users` VALUES (7,2,'teacher','2026-12-15 14:53:51');
INSERT INTO `auth_groups_users` VALUES (8,3,'teacher','2026-12-15 14:53:52');
INSERT INTO `auth_groups_users` VALUES (9,4,'member','2026-12-15 14:53:52');
INSERT INTO `auth_groups_users` VALUES (10,5,'member','2026-12-15 14:53:53');
INSERT INTO `auth_groups_users` VALUES (11,6,'member','2026-12-15 10:47:28');
/*!40000 ALTER TABLE `auth_groups_users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_identities`
--

DROP TABLE IF EXISTS `auth_identities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_identities` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `secret` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `secret2` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `expires` datetime DEFAULT NULL,
  `extra` text COLLATE utf8mb4_general_ci,
  `force_reset` tinyint(1) NOT NULL DEFAULT '0',
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `type_secret` (`type`,`secret`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `auth_identities_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_identities`
--

LOCK TABLES `auth_identities` WRITE;
/*!40000 ALTER TABLE `auth_identities` DISABLE KEYS */;
INSERT INTO `auth_identities` VALUES (1,1,'email_password',NULL,'admin1@example.test','$2y$12$kSyB9i72f7XoslsxpOrTOuUH5ceSspOIdqAgbhZXlOZvNoxdmpuMq',NULL,NULL,0,NULL,'2026-12-15 06:53:37','2026-12-15 11:02:28');
INSERT INTO `auth_identities` VALUES (2,2,'email_password',NULL,'teacher1@example.test','$2y$12$ymoA5OMRl.3IfH5L5gdQ3OM4LkEXnjUIGrzInQlco7mKyKyktyZuK',NULL,NULL,0,NULL,'2026-12-15 06:53:39','2026-12-15 11:21:05');
INSERT INTO `auth_identities` VALUES (3,3,'email_password',NULL,'teacher2@example.test','$2y$12$dt/0CblQTf826EUeJssC5OYB0FdVBxv0TCv0wxpJui5Tq5ykNmFe.',NULL,NULL,0,NULL,'2026-12-15 06:53:43','2026-12-15 06:54:21');
INSERT INTO `auth_identities` VALUES (4,4,'email_password',NULL,'member1@example.test','$2y$12$jWCk3z8M1asQOaDh4rFVp.G6uYtpnzl4XW3hhWIp9ITJlMqfxbxgy',NULL,NULL,0,NULL,'2026-12-15 06:53:46','2026-12-15 10:31:58');
INSERT INTO `auth_identities` VALUES (5,5,'email_password',NULL,'member2@example.test','$2y$12$5.uIgs92wn4GcP9saDL/eutMUawhMrXW.H0NDqL38h3dhKAEG/kIq',NULL,NULL,0,NULL,'2026-12-15 06:53:48','2026-12-15 11:09:51');
INSERT INTO `auth_identities` VALUES (6,6,'email_password',NULL,'student01@example.test','$2y$12$VH9eQD2c3ucGvl25ym9RAumk4ZjYJqrEmf3RAhk.teN3KAIIeOcD6',NULL,NULL,0,NULL,'2026-12-15 10:47:28','2026-12-15 10:47:28');
/*!40000 ALTER TABLE `auth_identities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_logins`
--

DROP TABLE IF EXISTS `auth_logins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_logins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `id_type` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `identifier` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `date` datetime NOT NULL,
  `success` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_type_identifier` (`id_type`,`identifier`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_logins`
--

LOCK TABLES `auth_logins` WRITE;
/*!40000 ALTER TABLE `auth_logins` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_logins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_permissions_users`
--

DROP TABLE IF EXISTS `auth_permissions_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_permissions_users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `permission` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `auth_permissions_users_user_id_foreign` (`user_id`),
  CONSTRAINT `auth_permissions_users_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_permissions_users`
--

LOCK TABLES `auth_permissions_users` WRITE;
/*!40000 ALTER TABLE `auth_permissions_users` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_permissions_users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_remember_tokens`
--

DROP TABLE IF EXISTS `auth_remember_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_remember_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `selector` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `hashedValidator` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` int unsigned NOT NULL,
  `expires` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `selector` (`selector`),
  KEY `auth_remember_tokens_user_id_foreign` (`user_id`),
  CONSTRAINT `auth_remember_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_remember_tokens`
--

LOCK TABLES `auth_remember_tokens` WRITE;
/*!40000 ALTER TABLE `auth_remember_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_remember_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_token_logins`
--

DROP TABLE IF EXISTS `auth_token_logins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_token_logins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `id_type` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `identifier` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `date` datetime NOT NULL,
  `success` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_type_identifier` (`id_type`,`identifier`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `auth_token_logins`
--

LOCK TABLES `auth_token_logins` WRITE;
/*!40000 ALTER TABLE `auth_token_logins` DISABLE KEYS */;
/*!40000 ALTER TABLE `auth_token_logins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `items`
--

DROP TABLE IF EXISTS `items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `quantity` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `items`
--

LOCK TABLES `items` WRITE;
/*!40000 ALTER TABLE `items` DISABLE KEYS */;
INSERT INTO `items` VALUES (1,'會議室鑰匙',10,'2026-12-15 14:53:53','2026-12-15 14:53:53');
INSERT INTO `items` VALUES (2,'投影筆',5,'2026-12-15 14:53:53','2026-12-15 14:53:53');
INSERT INTO `items` VALUES (3,'筆記型電腦',3,'2026-12-15 14:53:53','2026-12-15 14:53:53');
INSERT INTO `items` VALUES (4,'HDMI 轉接頭',5,'2026-12-15 14:53:53','2026-12-15 14:53:53');
INSERT INTO `items` VALUES (5,'延長線',4,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (6,'無線麥克風',2,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (7,'單槍投影機',3,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (8,'投影布幕',2,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (9,'擴音喇叭',2,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (10,'HDMI 線',6,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (11,'白板筆組',10,'2026-12-15 14:53:54','2026-12-15 14:53:54');
INSERT INTO `items` VALUES (12,'網路攝影機',2,'2026-12-15 14:53:55','2026-12-15 14:53:55');
/*!40000 ALTER TABLE `items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `class` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `group` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `namespace` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `time` int NOT NULL,
  `batch` int unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2020-12-28-223112','CodeIgniter\\Shield\\Database\\Migrations\\CreateAuthTables','default','CodeIgniter\\Shield',1797317571,1);
INSERT INTO `migrations` VALUES (2,'2021-07-04-041948','CodeIgniter\\Settings\\Database\\Migrations\\CreateSettingsTable','default','CodeIgniter\\Settings',1797317572,1);
INSERT INTO `migrations` VALUES (3,'2021-11-14-143905','CodeIgniter\\Settings\\Database\\Migrations\\AddContextColumn','default','CodeIgniter\\Settings',1797317572,1);
INSERT INTO `migrations` VALUES (4,'2026-07-20-181246','CodeIgniter\\Settings\\Database\\Migrations\\ConvertSqlsrvValueColumn','default','CodeIgniter\\Settings',1797317573,1);
INSERT INTO `migrations` VALUES (5,'2026-12-04-070000','App\\Database\\Migrations\\CreateRooms','default','App',1797317575,1);
INSERT INTO `migrations` VALUES (6,'2026-12-07-041223','App\\Database\\Migrations\\CreateSchedulesTable','default','App',1797317576,1);
INSERT INTO `migrations` VALUES (7,'2026-12-08-100000','App\\Database\\Migrations\\CreateReservationTables','default','App',1797317586,1);
INSERT INTO `migrations` VALUES (8,'2026-12-12-120000','App\\Database\\Migrations\\CreateRoomPhotoSettings','default','App',1797317589,1);
INSERT INTO `migrations` VALUES (9,'2026-12-13-100000','App\\Database\\Migrations\\CreateReservationAuditLogs','default','App',1797317592,1);
INSERT INTO `migrations` VALUES (10,'2026-12-14-120000','App\\Database\\Migrations\\AddSchedulePreferenceFields','default','App',1797945523,2);
INSERT INTO `migrations` VALUES (11,'2026-12-16-100000','App\\Database\\Migrations\\AddRoomFloorPlanCoordinates','default','App',1797945523,2);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_audit_logs`
--

DROP TABLE IF EXISTS `reservation_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_audit_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `level` varchar(10) COLLATE utf8mb4_general_ci NOT NULL,
  `category` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `event` varchar(40) COLLATE utf8mb4_general_ci NOT NULL,
  `reasons` varchar(200) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `actor_id` int unsigned DEFAULT NULL,
  `reservation_id` int unsigned DEFAULT NULL,
  `item_id` int unsigned DEFAULT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `date` date DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `message` varchar(500) COLLATE utf8mb4_general_ci NOT NULL,
  `method` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `path` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`),
  KEY `level_created_at` (`level`,`created_at`),
  KEY `actor_id` (`actor_id`),
  KEY `reservation_id` (`reservation_id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_audit_logs`
--

LOCK TABLES `reservation_audit_logs` WRITE;
/*!40000 ALTER TABLE `reservation_audit_logs` DISABLE KEYS */;
INSERT INTO `reservation_audit_logs` VALUES (1,'2026-12-15 14:54:33','info','reservation','created',NULL,4,1,NULL,4,'2026-12-16','09:10:00','11:00:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (2,'2026-12-15 14:54:37','info','reservation','created',NULL,5,2,NULL,4,'2026-12-17','14:30:00','16:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (3,'2026-12-15 14:54:39','warning','blocked','booking_blocked','room_booked',5,NULL,NULL,4,'2026-12-16','10:10:00','12:00:00','申請被擋：2026-12-16 09:10–11:00 已有人預約（待審核）。',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (4,'2026-12-15 14:54:42','warning','blocked','booking_blocked','stock_short',4,NULL,NULL,3,'2026-12-18','10:10:00','12:00:00','申請被擋：「無線麥克風」這個時段只剩 2 個，無法借 5 個。',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (5,'2026-12-15 14:54:51','info','reservation','approved',NULL,1,1,NULL,4,'2026-12-16','09:10:00','11:00:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (6,'2026-12-15 16:18:30','info','reservation','created',NULL,4,3,NULL,4,'2026-12-17','11:10:00','14:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (7,'2026-12-15 16:19:15','info','reservation','approved',NULL,1,3,NULL,4,'2026-12-17','11:10:00','14:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (8,'2026-12-15 16:21:23','info','reservation','approved',NULL,1,2,NULL,4,'2026-12-17','14:30:00','16:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (12,'2026-12-10 20:15:00','info','reservation','created',NULL,5,5,NULL,3,'2026-12-14','13:30:00','15:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (13,'2026-12-11 09:02:00','info','reservation','approved',NULL,1,5,NULL,3,'2026-12-14','13:30:00','15:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (14,'2026-12-14 13:22:00','info','reservation','checked_out',NULL,1,5,NULL,3,'2026-12-14','13:30:00','15:20:00','領用',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (15,'2026-12-12 14:40:00','info','reservation','created',NULL,4,6,NULL,5,'2026-12-15','18:30:00','20:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (16,'2026-12-13 10:05:00','info','reservation','approved',NULL,1,6,NULL,5,'2026-12-15','18:30:00','20:20:00','核准：請準時歸還鑰匙',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (17,'2026-12-15 18:20:00','info','reservation','checked_out',NULL,1,6,NULL,5,'2026-12-15','18:30:00','20:20:00','領用',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (18,'2026-12-08 22:10:00','info','reservation','created',NULL,4,7,NULL,6,'2026-12-11','09:10:00','11:00:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (19,'2026-12-09 08:50:00','info','reservation','approved',NULL,1,7,NULL,6,'2026-12-11','09:10:00','11:00:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (20,'2026-12-11 09:00:00','info','reservation','checked_out',NULL,1,7,NULL,6,'2026-12-11','09:10:00','11:00:00','領用',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (21,'2026-12-11 11:05:00','info','reservation','returned',NULL,1,7,NULL,6,'2026-12-11','09:10:00','11:00:00','歸還',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (22,'2026-12-09 16:00:00','info','reservation','created',NULL,2,8,NULL,8,'2026-12-12','13:30:00','15:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (23,'2026-12-10 09:30:00','info','reservation','approved',NULL,1,8,NULL,8,'2026-12-12','13:30:00','15:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (24,'2026-12-14 23:40:00','info','reservation','created',NULL,5,9,NULL,8,'2026-12-15','13:30:00','15:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (25,'2026-12-13 12:00:00','info','reservation','created',NULL,5,10,NULL,7,'2026-12-18','13:30:00','15:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (26,'2026-12-14 09:15:00','warning','reservation','rejected',NULL,1,10,NULL,7,'2026-12-18','13:30:00','15:20:00','退件：該時段系上已安排期末考，請改借其他教室。',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (27,'2026-12-13 18:30:00','info','reservation','created',NULL,4,11,NULL,3,'2026-12-19','10:10:00','12:00:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (28,'2026-12-14 20:00:00','warning','reservation','cancelled',NULL,4,11,NULL,3,'2026-12-19','10:10:00','12:00:00','取消',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (29,'2026-12-15 08:30:00','info','reservation','created',NULL,5,12,NULL,2,'2026-12-22','08:10:00','10:00:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (30,'2026-12-15 10:12:00','info','reservation','created',NULL,3,13,NULL,1,'2026-12-23','13:30:00','16:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (31,'2026-12-15 12:45:00','info','reservation','created',NULL,4,14,NULL,7,'2026-12-16','16:30:00','17:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (32,'2026-12-11 19:00:00','info','reservation','created',NULL,5,15,NULL,7,'2026-12-24','10:10:00','11:00:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (33,'2026-12-12 09:10:00','info','reservation','approved',NULL,1,15,NULL,7,'2026-12-24','10:10:00','11:00:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (34,'2026-12-15 18:47:37','info','reservation','checked_out',NULL,1,15,NULL,7,'2026-12-24','10:10:00','11:00:00','領用',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (35,'2026-12-15 19:10:37','info','reservation','created',NULL,5,16,NULL,11,'2026-12-17','14:30:00','17:20:00','送出申請',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (36,'2026-12-15 19:10:59','info','reservation','approved',NULL,1,14,NULL,7,'2026-12-16','16:30:00','17:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (37,'2026-12-15 19:11:45','info','reservation','approved',NULL,1,9,NULL,8,'2026-12-15','13:30:00','15:20:00','核准',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (38,'2026-12-15 19:11:50','info','reservation','checked_out',NULL,1,3,NULL,4,'2026-12-17','11:10:00','14:20:00','領用',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (39,'2026-12-15 19:11:55','info','reservation','returned',NULL,1,15,NULL,7,'2026-12-24','10:10:00','11:00:00','歸還',NULL,NULL,'::1');
INSERT INTO `reservation_audit_logs` VALUES (40,'2026-12-15 19:19:45','info','reservation','created',NULL,5,17,NULL,3,'2026-12-17','14:30:00','17:20:00','送出申請',NULL,NULL,'::1');
/*!40000 ALTER TABLE `reservation_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_items`
--

DROP TABLE IF EXISTS `reservation_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` int unsigned NOT NULL,
  `item_id` int unsigned NOT NULL,
  `qty` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reservation_id_item_id` (`reservation_id`,`item_id`),
  KEY `reservation_items_item_id_foreign` (`item_id`),
  CONSTRAINT `reservation_items_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `reservation_items_reservation_id_foreign` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_items`
--

LOCK TABLES `reservation_items` WRITE;
/*!40000 ALTER TABLE `reservation_items` DISABLE KEYS */;
INSERT INTO `reservation_items` VALUES (1,1,7,1);
INSERT INTO `reservation_items` VALUES (2,1,6,2);
INSERT INTO `reservation_items` VALUES (3,2,2,1);
INSERT INTO `reservation_items` VALUES (4,3,10,1);
INSERT INTO `reservation_items` VALUES (5,3,5,1);
INSERT INTO `reservation_items` VALUES (6,3,2,1);
INSERT INTO `reservation_items` VALUES (7,3,1,1);
INSERT INTO `reservation_items` VALUES (11,5,3,1);
INSERT INTO `reservation_items` VALUES (12,5,5,1);
INSERT INTO `reservation_items` VALUES (13,6,7,1);
INSERT INTO `reservation_items` VALUES (14,6,8,1);
INSERT INTO `reservation_items` VALUES (15,6,1,1);
INSERT INTO `reservation_items` VALUES (16,7,11,1);
INSERT INTO `reservation_items` VALUES (17,7,10,1);
INSERT INTO `reservation_items` VALUES (18,8,12,1);
INSERT INTO `reservation_items` VALUES (19,9,9,1);
INSERT INTO `reservation_items` VALUES (20,11,12,1);
INSERT INTO `reservation_items` VALUES (21,12,11,2);
INSERT INTO `reservation_items` VALUES (22,13,9,1);
INSERT INTO `reservation_items` VALUES (23,13,6,2);
INSERT INTO `reservation_items` VALUES (24,13,7,1);
INSERT INTO `reservation_items` VALUES (25,15,3,1);
INSERT INTO `reservation_items` VALUES (26,16,10,1);
INSERT INTO `reservation_items` VALUES (27,16,4,1);
INSERT INTO `reservation_items` VALUES (28,16,5,1);
INSERT INTO `reservation_items` VALUES (29,17,10,5);
INSERT INTO `reservation_items` VALUES (30,17,4,4);
/*!40000 ALTER TABLE `reservation_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_logs`
--

DROP TABLE IF EXISTS `reservation_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservation_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` int unsigned NOT NULL,
  `action` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `from_status` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `to_status` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `actor_id` int unsigned NOT NULL,
  `comment` varchar(200) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `reservation_id` (`reservation_id`),
  CONSTRAINT `reservation_logs_reservation_id_foreign` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_logs`
--

LOCK TABLES `reservation_logs` WRITE;
/*!40000 ALTER TABLE `reservation_logs` DISABLE KEYS */;
INSERT INTO `reservation_logs` VALUES (1,1,'created',NULL,'pending',4,NULL,'::1','2026-12-15 14:54:28');
INSERT INTO `reservation_logs` VALUES (2,2,'created',NULL,'pending',5,NULL,'::1','2026-12-15 14:54:37');
INSERT INTO `reservation_logs` VALUES (3,1,'approved','pending','approved',1,NULL,'::1','2026-12-15 14:54:51');
INSERT INTO `reservation_logs` VALUES (4,3,'created',NULL,'pending',4,NULL,'::1','2026-12-15 16:18:29');
INSERT INTO `reservation_logs` VALUES (5,3,'approved','pending','approved',1,NULL,'::1','2026-12-15 16:19:15');
INSERT INTO `reservation_logs` VALUES (6,2,'approved','pending','approved',1,NULL,'::1','2026-12-15 16:21:23');
INSERT INTO `reservation_logs` VALUES (10,5,'created',NULL,'pending',5,NULL,'::1','2026-12-10 20:15:00');
INSERT INTO `reservation_logs` VALUES (11,5,'approved','pending','approved',1,NULL,'::1','2026-12-11 09:02:00');
INSERT INTO `reservation_logs` VALUES (12,5,'checked_out','approved','checked_out',1,NULL,'::1','2026-12-14 13:22:00');
INSERT INTO `reservation_logs` VALUES (13,6,'created',NULL,'pending',4,NULL,'::1','2026-12-12 14:40:00');
INSERT INTO `reservation_logs` VALUES (14,6,'approved','pending','approved',1,'請準時歸還鑰匙','::1','2026-12-13 10:05:00');
INSERT INTO `reservation_logs` VALUES (15,6,'checked_out','approved','checked_out',1,NULL,'::1','2026-12-15 18:20:00');
INSERT INTO `reservation_logs` VALUES (16,7,'created',NULL,'pending',4,NULL,'::1','2026-12-08 22:10:00');
INSERT INTO `reservation_logs` VALUES (17,7,'approved','pending','approved',1,NULL,'::1','2026-12-09 08:50:00');
INSERT INTO `reservation_logs` VALUES (18,7,'checked_out','approved','checked_out',1,NULL,'::1','2026-12-11 09:00:00');
INSERT INTO `reservation_logs` VALUES (19,7,'returned','checked_out','returned',1,NULL,'::1','2026-12-11 11:05:00');
INSERT INTO `reservation_logs` VALUES (20,8,'created',NULL,'pending',2,NULL,'::1','2026-12-09 16:00:00');
INSERT INTO `reservation_logs` VALUES (21,8,'approved','pending','approved',1,NULL,'::1','2026-12-10 09:30:00');
INSERT INTO `reservation_logs` VALUES (22,9,'created',NULL,'pending',5,NULL,'::1','2026-12-14 23:40:00');
INSERT INTO `reservation_logs` VALUES (23,10,'created',NULL,'pending',5,NULL,'::1','2026-12-13 12:00:00');
INSERT INTO `reservation_logs` VALUES (24,10,'rejected','pending','rejected',1,'該時段系上已安排期末考，請改借其他教室。','::1','2026-12-14 09:15:00');
INSERT INTO `reservation_logs` VALUES (25,11,'created',NULL,'pending',4,NULL,'::1','2026-12-13 18:30:00');
INSERT INTO `reservation_logs` VALUES (26,11,'cancelled','pending','cancelled',4,NULL,'::1','2026-12-14 20:00:00');
INSERT INTO `reservation_logs` VALUES (27,12,'created',NULL,'pending',5,NULL,'::1','2026-12-15 08:30:00');
INSERT INTO `reservation_logs` VALUES (28,13,'created',NULL,'pending',3,NULL,'::1','2026-12-15 10:12:00');
INSERT INTO `reservation_logs` VALUES (29,14,'created',NULL,'pending',4,NULL,'::1','2026-12-15 12:45:00');
INSERT INTO `reservation_logs` VALUES (30,15,'created',NULL,'pending',5,NULL,'::1','2026-12-11 19:00:00');
INSERT INTO `reservation_logs` VALUES (31,15,'approved','pending','approved',1,NULL,'::1','2026-12-12 09:10:00');
INSERT INTO `reservation_logs` VALUES (32,15,'checked_out','approved','checked_out',1,NULL,'::1','2026-12-15 18:47:37');
INSERT INTO `reservation_logs` VALUES (33,16,'created',NULL,'pending',5,NULL,'::1','2026-12-15 19:10:37');
INSERT INTO `reservation_logs` VALUES (34,14,'approved','pending','approved',1,NULL,'::1','2026-12-15 19:10:59');
INSERT INTO `reservation_logs` VALUES (35,9,'approved','pending','approved',1,NULL,'::1','2026-12-15 19:11:45');
INSERT INTO `reservation_logs` VALUES (36,3,'checked_out','approved','checked_out',1,NULL,'::1','2026-12-15 19:11:50');
INSERT INTO `reservation_logs` VALUES (37,15,'returned','checked_out','returned',1,NULL,'::1','2026-12-15 19:11:55');
INSERT INTO `reservation_logs` VALUES (38,17,'created',NULL,'pending',5,NULL,'::1','2026-12-15 19:19:45');
/*!40000 ALTER TABLE `reservation_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservations`
--

DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `room_id` int unsigned NOT NULL,
  `date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `purpose` varchar(200) COLLATE utf8mb4_general_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  `review_comment` varchar(200) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `reviewed_by` int unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `checked_out_by` int unsigned DEFAULT NULL,
  `checked_out_at` datetime DEFAULT NULL,
  `returned_by` int unsigned DEFAULT NULL,
  `returned_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `room_id_date` (`room_id`,`date`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
INSERT INTO `reservations` VALUES (1,4,4,'2026-12-16','09:10:00','11:00:00','專題討論','approved',NULL,1,'2026-12-15 14:54:51',NULL,NULL,NULL,NULL,'2026-12-15 14:54:28','2026-12-15 14:54:51');
INSERT INTO `reservations` VALUES (2,5,4,'2026-12-17','14:30:00','16:20:00','社團會議','approved',NULL,1,'2026-12-15 16:21:23',NULL,NULL,NULL,NULL,'2026-12-15 14:54:37','2026-12-15 16:21:23');
INSERT INTO `reservations` VALUES (3,4,4,'2026-12-17','11:10:00','14:20:00','上課','checked_out',NULL,1,'2026-12-15 16:19:15',1,'2026-12-15 19:11:50',NULL,NULL,'2026-12-15 16:18:29','2026-12-15 19:11:50');
INSERT INTO `reservations` VALUES (5,5,3,'2026-12-14','13:30:00','15:20:00','課程分組報告','checked_out',NULL,1,'2026-12-11 09:02:00',1,'2026-12-14 13:22:00',NULL,NULL,'2026-12-10 20:15:00','2026-12-14 13:22:00');
INSERT INTO `reservations` VALUES (6,4,5,'2026-12-15','18:30:00','20:20:00','系學會幹部會議','checked_out','請準時歸還鑰匙',1,'2026-12-13 10:05:00',1,'2026-12-15 18:20:00',NULL,NULL,'2026-12-12 14:40:00','2026-12-15 18:20:00');
INSERT INTO `reservations` VALUES (7,4,6,'2026-12-11','09:10:00','11:00:00','讀書會','returned',NULL,1,'2026-12-09 08:50:00',1,'2026-12-11 09:00:00',1,'2026-12-11 11:05:00','2026-12-08 22:10:00','2026-12-11 11:05:00');
INSERT INTO `reservations` VALUES (8,2,8,'2026-12-12','13:30:00','15:20:00','研究生 meeting','approved',NULL,1,'2026-12-10 09:30:00',NULL,NULL,NULL,NULL,'2026-12-09 16:00:00','2026-12-10 09:30:00');
INSERT INTO `reservations` VALUES (9,5,8,'2026-12-15','13:30:00','15:20:00','社課練習','approved',NULL,1,'2026-12-15 19:11:45',NULL,NULL,NULL,NULL,'2026-12-14 23:40:00','2026-12-15 19:11:45');
INSERT INTO `reservations` VALUES (10,5,7,'2026-12-18','13:30:00','15:20:00','桌遊社活動','rejected','該時段系上已安排期末考，請改借其他教室。',1,'2026-12-14 09:15:00',NULL,NULL,NULL,NULL,'2026-12-13 12:00:00','2026-12-14 09:15:00');
INSERT INTO `reservations` VALUES (11,4,3,'2026-12-19','10:10:00','12:00:00','專題拍攝','cancelled',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-13 18:30:00','2026-12-14 20:00:00');
INSERT INTO `reservations` VALUES (12,5,2,'2026-12-22','08:10:00','10:00:00','期末考前讀書會','pending',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-15 08:30:00','2026-12-15 08:30:00');
INSERT INTO `reservations` VALUES (13,3,1,'2026-12-23','13:30:00','16:20:00','業界專題演講','pending',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-15 10:12:00','2026-12-15 10:12:00');
INSERT INTO `reservations` VALUES (14,4,7,'2026-12-16','16:30:00','17:20:00','小組討論','approved',NULL,1,'2026-12-15 19:10:59',NULL,NULL,NULL,NULL,'2026-12-15 12:45:00','2026-12-15 19:10:59');
INSERT INTO `reservations` VALUES (15,5,7,'2026-12-24','10:10:00','11:00:00','專題口試練習','returned',NULL,1,'2026-12-12 09:10:00',1,'2026-12-15 18:47:37',1,'2026-12-15 19:11:55','2026-12-11 19:00:00','2026-12-15 19:11:55');
INSERT INTO `reservations` VALUES (16,5,11,'2026-12-17','14:30:00','17:20:00','上課','pending',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-15 19:10:37','2026-12-15 19:10:37');
INSERT INTO `reservations` VALUES (17,5,3,'2026-12-17','14:30:00','17:20:00','上課','pending',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-15 19:19:45','2026-12-15 19:19:45');
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `room_photo_settings`
--

DROP TABLE IF EXISTS `room_photo_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_photo_settings` (
  `room_id` int unsigned NOT NULL,
  `revision` int unsigned NOT NULL,
  `settings` text COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`room_id`),
  CONSTRAINT `room_photo_settings_room_id_foreign` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `room_photo_settings`
--

LOCK TABLES `room_photo_settings` WRITE;
/*!40000 ALTER TABLE `room_photo_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `room_photo_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rooms`
--

DROP TABLE IF EXISTS `rooms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rooms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `floor` varchar(12) COLLATE utf8mb4_general_ci NOT NULL,
  `description` text COLLATE utf8mb4_general_ci,
  `map_x` decimal(5,2) DEFAULT NULL,
  `map_y` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rooms`
--

LOCK TABLES `rooms` WRITE;
/*!40000 ALTER TABLE `rooms` DISABLE KEYS */;
INSERT INTO `rooms` VALUES (1,'B11','B11袁頌西','B1','可容納 100 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (2,'B15','B15未來教室','B1','可容納 40 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (3,'115','管115教室','1F','可容納 50 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (4,'112','管112教室','1F','可容納 50 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (5,'213','管213教室','2F','可容納 50 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (6,'215','管215教室','2F','可容納 100 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (7,'226','管226教室','2F','可容納 80 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (8,'228','管228教室','2F','可容納 80 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (9,'241','管241教室','2F','可容納 100 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (10,'255','管255會議室','2F','可容納 30 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (11,'260','管260教室','2F','可容納 120 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (12,'268','管268教室','2F','可容納 270 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (13,'312','管312教室','3F','可容納 40 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (14,'352','默契咖啡','3F','可容納 42 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (15,'371','管371教室','3F','可容納 250 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (16,'427','管427教室','4F','可容納 40 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (17,'443','管443教室','4F','可容納 50 人。',NULL,NULL);
INSERT INTO `rooms` VALUES (18,'457','管457教室','4F','可容納 60 人。',NULL,NULL);
/*!40000 ALTER TABLE `rooms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schedules`
--

DROP TABLE IF EXISTS `schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schedules` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `teacher_id` int unsigned NOT NULL,
  `room_id` int unsigned DEFAULT NULL,
  `course_name` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `schedule_date` date DEFAULT NULL,
  `day_of_week` tinyint(1) DEFAULT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `preference_rank` tinyint unsigned NOT NULL DEFAULT '1',
  `notes` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `reject_reason` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schedules`
--

LOCK TABLES `schedules` WRITE;
/*!40000 ALTER TABLE `schedules` DISABLE KEYS */;
INSERT INTO `schedules` VALUES (1,2,4,'軟體工程',NULL,5,'09:10:00','12:00:00','rejected','2026-12-15 06:54:43','2026-12-15 10:30:55',1,NULL,NULL);
INSERT INTO `schedules` VALUES (2,3,5,'資料庫系統','2026-12-17',4,'09:10:00','12:00:00','pending','2026-12-15 06:54:48','2026-12-15 06:54:48',1,NULL,NULL);
INSERT INTO `schedules` VALUES (4,2,5,'管理學',NULL,1,'09:10:00','12:00:00','approved','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (5,2,3,'統計學',NULL,3,'13:30:00','16:20:00','approved','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (6,3,7,'資訊管理導論',NULL,4,'10:10:00','12:00:00','approved','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (7,3,8,'行銷管理（夜間班）',NULL,2,'18:30:00','21:20:00','pending','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (8,2,4,'期末報告彩排','2026-12-19',6,'13:30:00','15:20:00','pending','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (9,3,2,'專題成果展','2026-12-22',2,'13:30:00','16:20:00','rejected','2026-12-13 10:00:00','2026-12-14 09:00:00',1,NULL,NULL);
INSERT INTO `schedules` VALUES (10,2,6,'補課：作業研究','2026-12-21',1,'09:10:00','12:00:00','rejected','2026-12-13 10:00:00','2026-12-15 11:08:51',1,NULL,NULL);
/*!40000 ALTER TABLE `schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settings`
--

DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `class` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `key` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `value` text COLLATE utf8mb4_general_ci,
  `type` varchar(31) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'string',
  `context` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settings`
--

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status_message` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `last_active` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'admin1','approved',NULL,1,NULL,'2026-12-15 06:53:37','2026-12-15 06:53:51',NULL);
INSERT INTO `users` VALUES (2,'teacher1','approved',NULL,1,NULL,'2026-12-15 06:53:38','2026-12-15 06:53:38',NULL);
INSERT INTO `users` VALUES (3,'teacher2','approved',NULL,1,NULL,'2026-12-15 06:53:43','2026-12-15 06:53:43',NULL);
INSERT INTO `users` VALUES (4,'member1','approved',NULL,1,NULL,'2026-12-15 06:53:45','2026-12-15 06:53:45',NULL);
INSERT INTO `users` VALUES (5,'member2','approved',NULL,1,NULL,'2026-12-15 06:53:47','2026-12-15 06:53:47',NULL);
INSERT INTO `users` VALUES (6,'student01','pending',NULL,0,NULL,'2026-12-15 10:47:28','2026-12-15 10:47:28',NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-22 21:19:04
