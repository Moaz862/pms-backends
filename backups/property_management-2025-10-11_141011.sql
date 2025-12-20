-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: property_management
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `bank_accounts`
--

DROP TABLE IF EXISTS `bank_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bank_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `contact_id` bigint(20) unsigned NOT NULL,
  `bank_name` varchar(255) NOT NULL,
  `account_number` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bank_accounts_contact_id_foreign` (`contact_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bank_accounts`
--

LOCK TABLES `bank_accounts` WRITE;
/*!40000 ALTER TABLE `bank_accounts` DISABLE KEYS */;
INSERT INTO `bank_accounts` VALUES (1,1,'DIB','5548785454','2025-10-10 09:56:33','2025-10-10 09:56:33');
/*!40000 ALTER TABLE `bank_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chart_of_accounts`
--

DROP TABLE IF EXISTS `chart_of_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chart_of_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_code` varchar(255) NOT NULL,
  `account_name` varchar(255) NOT NULL,
  `account_type` enum('asset','liability','equity','revenue','expense') NOT NULL,
  `parent_account_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chart_of_accounts_account_code_unique` (`account_code`),
  KEY `chart_of_accounts_account_type_is_active_index` (`account_type`,`is_active`),
  KEY `chart_of_accounts_account_code_index` (`account_code`),
  KEY `chart_of_accounts_parent_account_id_index` (`parent_account_id`),
  CONSTRAINT `chart_of_accounts_parent_account_id_foreign` FOREIGN KEY (`parent_account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chart_of_accounts`
--

LOCK TABLES `chart_of_accounts` WRITE;
/*!40000 ALTER TABLE `chart_of_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `chart_of_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cheque_events`
--

DROP TABLE IF EXISTS `cheque_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cheque_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cheque_id` bigint(20) unsigned NOT NULL,
  `event_type` enum('hold','unhold','bounce','reverse_clear','submit','clear','return','cancel','replace') NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `user_id` bigint(20) unsigned NOT NULL,
  `user_name` varchar(255) NOT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cheque_events_cheque_id_timestamp_index` (`cheque_id`,`timestamp`),
  KEY `cheque_events_event_type_timestamp_index` (`event_type`,`timestamp`),
  KEY `cheque_events_user_id_index` (`user_id`),
  CONSTRAINT `cheque_events_cheque_id_foreign` FOREIGN KEY (`cheque_id`) REFERENCES `cheques` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cheque_events`
--

LOCK TABLES `cheque_events` WRITE;
/*!40000 ALTER TABLE `cheque_events` DISABLE KEYS */;
INSERT INTO `cheque_events` VALUES (1,1,'submit','2025-10-10 13:30:41',1,'System','Status changed from new to submitted: Submitted to bank: ENBD, Handed over to: Waleed','2025-10-10 13:30:41','2025-10-10 13:30:41'),(2,5,'cancel','2025-10-10 13:31:10',1,'System','Status changed from new to cancelled: Replaced Cash','2025-10-10 13:31:10','2025-10-10 13:31:10'),(3,9,'hold','2025-10-10 13:31:27',1,'System','Status changed from new to on_hold: Put on hold: Internal Verification','2025-10-10 13:31:27','2025-10-10 13:31:27'),(4,2,'submit','2025-10-10 17:51:53',1,'System','Status changed from new to submitted: Submitted to bank: ENBD, Handed over to: jasim','2025-10-10 17:51:53','2025-10-10 17:51:53');
/*!40000 ALTER TABLE `cheque_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cheque_vouchers`
--

DROP TABLE IF EXISTS `cheque_vouchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cheque_vouchers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cheque_id` bigint(20) unsigned NOT NULL,
  `voucher_number` varchar(255) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `debit_account` varchar(255) NOT NULL,
  `credit_account` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `posting_date` date NOT NULL,
  `is_reversed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cheque_vouchers_voucher_number_unique` (`voucher_number`),
  KEY `cheque_vouchers_cheque_id_posting_date_index` (`cheque_id`,`posting_date`),
  KEY `cheque_vouchers_voucher_number_index` (`voucher_number`),
  KEY `cheque_vouchers_posting_date_index` (`posting_date`),
  CONSTRAINT `cheque_vouchers_cheque_id_foreign` FOREIGN KEY (`cheque_id`) REFERENCES `cheques` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cheque_vouchers`
--

LOCK TABLES `cheque_vouchers` WRITE;
/*!40000 ALTER TABLE `cheque_vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `cheque_vouchers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cheques`
--

DROP TABLE IF EXISTS `cheques`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cheques` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cheque_number` varchar(255) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'AED',
  `method` varchar(255) DEFAULT NULL,
  `issue_date` date DEFAULT NULL,
  `issued_date` date DEFAULT NULL,
  `due_date` date NOT NULL,
  `submission_date` date DEFAULT NULL,
  `deposit_date` date DEFAULT NULL,
  `clearance_date` date DEFAULT NULL,
  `bounce_date` date DEFAULT NULL,
  `return_date` date DEFAULT NULL,
  `status_date` timestamp NULL DEFAULT NULL,
  `bank_name` varchar(255) NOT NULL,
  `account_number` varchar(255) DEFAULT NULL,
  `status` enum('new','submitted','cleared','bounced','on_hold','cancelled','pending','returned','deposited','replaced','hold_cheque','unhold_cheque','change_date','change_bank','change_number') NOT NULL DEFAULT 'new',
  `submitted_to_bank` varchar(255) DEFAULT NULL,
  `handed_over_to` varchar(255) DEFAULT NULL,
  `hold_date` date DEFAULT NULL,
  `hold_notes` text DEFAULT NULL,
  `receipt` varchar(255) DEFAULT NULL,
  `received_from` varchar(255) DEFAULT NULL,
  `fee_item` varchar(255) DEFAULT NULL,
  `pay_to` varchar(255) DEFAULT NULL,
  `replaced` text DEFAULT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `contract_reference` varchar(255) DEFAULT NULL,
  `property_id` bigint(20) unsigned DEFAULT NULL,
  `property_name` varchar(255) DEFAULT NULL,
  `unit_id` char(36) DEFAULT NULL,
  `unit_number` varchar(255) DEFAULT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `tenant_name` varchar(255) DEFAULT NULL,
  `payment_plan_id` bigint(20) unsigned DEFAULT NULL,
  `replaced_by_cheque_id` bigint(20) unsigned DEFAULT NULL,
  `replacement_status` enum('pending','partial','replaced') DEFAULT NULL,
  `partial_paid_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `voucher_number` varchar(255) DEFAULT NULL,
  `processing_days` int(11) DEFAULT NULL,
  `is_on_hold` tinyint(1) NOT NULL DEFAULT 0,
  `hold_reason` text DEFAULT NULL,
  `cancel_reason` text DEFAULT NULL,
  `cancel_notes` text DEFAULT NULL,
  `status_updated_by` bigint(20) unsigned DEFAULT NULL,
  `status_updated_at` timestamp NULL DEFAULT NULL,
  `return_reason` text DEFAULT NULL,
  `reverse_reason` text DEFAULT NULL,
  `bounce_reason` text DEFAULT NULL,
  `tenant_status` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cheques_replaced_by_cheque_id_foreign` (`replaced_by_cheque_id`),
  KEY `cheques_status_due_date_index` (`status`,`due_date`),
  KEY `cheques_contract_id_status_index` (`contract_id`,`status`),
  KEY `cheques_tenant_id_status_index` (`tenant_id`,`status`),
  KEY `cheques_cheque_number_bank_name_index` (`cheque_number`,`bank_name`),
  KEY `cheques_due_date_index` (`due_date`),
  KEY `cheques_property_id_unit_id_index` (`property_id`,`unit_id`),
  KEY `cheques_payment_plan_id_index` (`payment_plan_id`),
  KEY `cheques_status_updated_at_index` (`status_updated_at`),
  CONSTRAINT `cheques_payment_plan_id_foreign` FOREIGN KEY (`payment_plan_id`) REFERENCES `payment_plans` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cheques_replaced_by_cheque_id_foreign` FOREIGN KEY (`replaced_by_cheque_id`) REFERENCES `cheques` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cheques`
--

LOCK TABLES `cheques` WRITE;
/*!40000 ALTER TABLE `cheques` DISABLE KEYS */;
INSERT INTO `cheques` VALUES (1,'323',12500.00,'AED','Cheque','2025-10-10',NULL,'2025-10-10','2025-10-10',NULL,NULL,NULL,NULL,'2025-10-10 13:30:41','DIB','5548785454','submitted','ENBD','Waleed',NULL,NULL,'RCP-2025-00001','khalid','1st Installment','',NULL,3,'251010-6',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',3,'khalid',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,1,'2025-10-10 13:30:41',NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','2025-10-10 13:30:41'),(2,'324',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-01-10','2025-10-10',NULL,NULL,NULL,NULL,'2025-10-10 17:51:53','DIB','5548785454','submitted','ENBD','jasim',NULL,NULL,'RCP-2025-00002','khalid','2nd Installment','',NULL,3,'251010-6',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',3,'khalid',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,1,'2025-10-10 17:51:53',NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','2025-10-10 17:51:53'),(3,'325',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-04-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','DIB','5548785454','new',NULL,NULL,NULL,NULL,'RCP-2025-00003','khalid','3rd Installment','',NULL,3,'251010-6',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',3,'khalid',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','2025-10-10 13:15:49'),(4,'326',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-07-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','DIB','5548785454','new',NULL,NULL,NULL,NULL,'RCP-2025-00004','khalid','4th Installment','',NULL,3,'251010-6',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',3,'khalid',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:15:49','2025-10-10 13:15:49'),(5,'555',12500.00,'AED','Cheque','2025-10-10',NULL,'2025-10-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:31:10','DIB','5548785454','cancelled',NULL,NULL,NULL,NULL,'RCP-2025-00001','Mostafa Mohamed','1st Installment','',NULL,4,'251010-7',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',2,'Mostafa Mohamed',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,'Replaced Cash','{\"replacedChequeNumber\":\"\",\"replacedChequeDueDate\":\"\",\"replacedChequeBankName\":\"\",\"cashAmount\":\"5000\",\"cashPaymentDate\":\"2025-10-10\",\"tenantTerminationReason\":\"\",\"agreementCancellationReason\":\"\"}',1,'2025-10-10 13:31:10',NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','2025-10-10 13:31:10'),(6,'556',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-01-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','DIB','5548785454','new',NULL,NULL,NULL,NULL,'RCP-2025-00002','Mostafa Mohamed','2nd Installment','',NULL,4,'251010-7',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',2,'Mostafa Mohamed',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','2025-10-10 13:17:59'),(7,'557',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-04-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','DIB','5548785454','new',NULL,NULL,NULL,NULL,'RCP-2025-00003','Mostafa Mohamed','3rd Installment','',NULL,4,'251010-7',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',2,'Mostafa Mohamed',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','2025-10-10 13:17:59'),(8,'558',12500.00,'AED','Cheque','2025-10-10',NULL,'2026-07-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','DIB','5548785454','new',NULL,NULL,NULL,NULL,'RCP-2025-00004','Mostafa Mohamed','4th Installment','',NULL,4,'251010-7',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',2,'Mostafa Mohamed',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','2025-10-10 13:17:59'),(9,'12212',500.00,'AED','Cheque','2025-10-10',NULL,'2025-10-10',NULL,NULL,NULL,NULL,NULL,'2025-10-10 13:31:27','','','on_hold',NULL,NULL,'2025-10-10','{\"changeDate\":\"\",\"changeBankName\":\"\",\"changeChequeNumber\":\"\",\"replacedWith\":\"\",\"replacementAmount\":\"\",\"replacementDate\":\"2025-10-10\"}','RCP-2025-00005','Mostafa Mohamed','Administration Fees','',NULL,4,'251010-7',1,'Mirdif Tower','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101',2,'Mostafa Mohamed',NULL,NULL,NULL,0.00,NULL,NULL,NULL,NULL,1,'Internal Verification',NULL,NULL,1,'2025-10-10 13:31:27',NULL,NULL,NULL,NULL,'2025-10-10 13:17:59','2025-10-10 13:31:27');
/*!40000 ALTER TABLE `cheques` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contacts`
--

DROP TABLE IF EXISTS `contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(255) NOT NULL,
  `secondary_phone` varchar(255) DEFAULT NULL,
  `type` enum('owner','tenant','service_provider') NOT NULL,
  `vat_number` varchar(255) DEFAULT NULL,
  `language` varchar(255) NOT NULL,
  `gender` varchar(255) DEFAULT NULL,
  `nationality` varchar(255) DEFAULT NULL,
  `passport_expiry` date DEFAULT NULL,
  `visa_number` varchar(255) DEFAULT NULL,
  `visa_expiry` date DEFAULT NULL,
  `marital_status` varchar(255) DEFAULT NULL,
  `marriage_certificate` varchar(255) DEFAULT NULL,
  `po_box` varchar(255) DEFAULT NULL,
  `trn_number` varchar(255) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `number_of_children` int(11) DEFAULT NULL,
  `id_number` varchar(255) NOT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `country` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `profile_complete` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `new_id` char(36) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contacts_email_unique` (`email`),
  UNIQUE KEY `contacts_id_number_unique` (`id_number`),
  KEY `contacts_new_id_index` (`new_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contacts`
--

LOCK TABLES `contacts` WRITE;
/*!40000 ALTER TABLE `contacts` DISABLE KEYS */;
INSERT INTO `contacts` VALUES (1,'Yasir','hr201590@gmail.com','0509907608',NULL,'owner',NULL,'en','male',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,'222111','Dubai - ports saeedD',NULL,NULL,NULL,0,'2025-10-10 09:52:04','2025-10-10 09:52:04','9a8c3735-a60c-11f0-a0bd-1866da2ff813'),(2,'Mostafa Mohamed','info@topconnect.tech','971525494603',NULL,'tenant',NULL,'en',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,'548578745',NULL,NULL,NULL,NULL,0,'2025-10-10 09:52:44','2025-10-10 09:52:44','9a8c4d41-a60c-11f0-a0bd-1866da2ff813'),(3,'khalid','h1232@gmail.com','0525494603',NULL,'tenant',NULL,'en','male',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,'1231232234',NULL,NULL,NULL,NULL,0,'2025-10-10 09:54:18','2025-10-10 09:54:18','9a8c58e2-a60c-11f0-a0bd-1866da2ff813'),(4,'Property management','h@gmail.com','0525494603',NULL,'service_provider',NULL,'en',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,'1231232',NULL,NULL,NULL,NULL,0,'2025-10-10 09:59:38','2025-10-10 09:59:38','9a8c5b3b-a60c-11f0-a0bd-1866da2ff813');
/*!40000 ALTER TABLE `contacts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contracts`
--

DROP TABLE IF EXISTS `contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contracts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` varchar(255) NOT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `property_id` varchar(255) DEFAULT NULL,
  `property_name` varchar(255) DEFAULT NULL,
  `property_owner` varchar(255) DEFAULT NULL,
  `property_type` varchar(255) NOT NULL DEFAULT 'Residential',
  `address` text DEFAULT NULL,
  `unit_id` varchar(255) DEFAULT NULL,
  `unit_number` varchar(255) DEFAULT NULL,
  `tenant_id` varchar(255) DEFAULT NULL,
  `tenant_name` varchar(255) DEFAULT NULL,
  `tenant_contact` varchar(255) DEFAULT NULL,
  `tenant_email` varchar(255) DEFAULT NULL,
  `tenant_id_number` varchar(255) DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `rent_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `security_deposit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `parking_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `ejari_registration_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `administration_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `attestation_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `booking_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `guarantee_cheque` decimal(15,2) NOT NULL DEFAULT 0.00,
  `commission_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sewerage_fees` decimal(15,2) NOT NULL DEFAULT 0.00,
  `agent_commission` decimal(15,2) NOT NULL DEFAULT 0.00,
  `vat_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `payment_frequency` varchar(255) NOT NULL DEFAULT 'MONTHLY',
  `number_of_installments` int(11) NOT NULL DEFAULT 1,
  `fees_installments` int(11) NOT NULL DEFAULT 1,
  `commission_company` decimal(15,2) NOT NULL DEFAULT 0.00,
  `commission_sales_person` decimal(15,2) NOT NULL DEFAULT 0.00,
  `commission_agent` decimal(15,2) NOT NULL DEFAULT 0.00,
  `include_utilities` tinyint(1) NOT NULL DEFAULT 0,
  `include_internet` tinyint(1) NOT NULL DEFAULT 0,
  `include_cleaning` tinyint(1) NOT NULL DEFAULT 0,
  `include_parking` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('draft','active','expired','pending','terminated') NOT NULL DEFAULT 'draft',
  `contract_type` varchar(255) NOT NULL DEFAULT 'new',
  `notes` text DEFAULT NULL,
  `installment_schedule` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`installment_schedule`)),
  `manual_installments` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`manual_installments`)),
  `cheque_details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`cheque_details`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contracts_contract_id_unique` (`contract_id`),
  KEY `contracts_status_created_at_index` (`status`,`created_at`),
  KEY `contracts_property_id_status_index` (`property_id`,`status`),
  KEY `contracts_tenant_id_status_index` (`tenant_id`,`status`),
  KEY `contracts_start_date_end_date_index` (`start_date`,`end_date`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contracts`
--

LOCK TABLES `contracts` WRITE;
/*!40000 ALTER TABLE `contracts` DISABLE KEYS */;
INSERT INTO `contracts` VALUES (3,'CON-2025-00001','251010-6','1','Mirdif Tower',NULL,'Residential','Dubai - ports saeed','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101','3','khalid','0525494603','h1232@gmail.com','1231232234','2025-10-10','2026-10-10',50000.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'MONTHLY',4,1,0.00,0.00,0.00,0,0,0,0,'draft','new',NULL,'[{\"dueDate\":\"2025-10-10\",\"amount\":12500,\"periodFrom\":\"2025-10-10\",\"periodTo\":\"2026-01-09\"},{\"dueDate\":\"2026-01-10\",\"amount\":12500,\"periodFrom\":\"2026-01-10\",\"periodTo\":\"2026-04-09\"},{\"dueDate\":\"2026-04-10\",\"amount\":12500,\"periodFrom\":\"2026-04-10\",\"periodTo\":\"2026-07-09\"},{\"dueDate\":\"2026-07-10\",\"amount\":12500,\"periodFrom\":\"2026-07-10\",\"periodTo\":\"2026-10-10\"}]','[]','[{\"cheque_number\":\"323\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"324\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"325\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"326\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false}]','2025-10-10 13:15:49','2025-10-10 13:15:49'),(4,'CON-2025-00002','251010-7','1','Mirdif Tower',NULL,'Residential','Dubai - ports saeed','a014c415-1a7b-47cc-9c76-d43d4a0c9590','101','2','Mostafa Mohamed','971525494603','info@topconnect.tech','548578745','2025-10-10','2026-10-10',50000.00,0.00,0.00,0.00,500.00,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'MONTHLY',4,1,0.00,0.00,0.00,0,0,0,0,'draft','new',NULL,'[{\"dueDate\":\"2025-10-10\",\"amount\":12500,\"periodFrom\":\"2025-10-10\",\"periodTo\":\"2026-01-09\"},{\"dueDate\":\"2026-01-10\",\"amount\":12500,\"periodFrom\":\"2026-01-10\",\"periodTo\":\"2026-04-09\"},{\"dueDate\":\"2026-04-10\",\"amount\":12500,\"periodFrom\":\"2026-04-10\",\"periodTo\":\"2026-07-09\"},{\"dueDate\":\"2026-07-10\",\"amount\":12500,\"periodFrom\":\"2026-07-10\",\"periodTo\":\"2026-10-10\"}]','[{\"feeItem\":\"Administration Fees\",\"dueDate\":\"2025-10-10\",\"amount\":500,\"periodFrom\":\"2025-10-10\",\"periodTo\":\"2026-10-10\",\"paid\":false,\"saved\":true}]','[{\"cheque_number\":\"555\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"556\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"557\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"558\",\"account_number\":\"5548785454\",\"bank_name\":\"DIB\",\"payment_type\":\"\",\"paid\":false},{\"cheque_number\":\"12212\",\"account_number\":\"\",\"bank_name\":\"\",\"payment_type\":\"\",\"paid\":false}]','2025-10-10 13:17:59','2025-10-10 13:17:59');
/*!40000 ALTER TABLE `contracts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expenses`
--

DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `category` enum('maintenance','legal','utilities','insurance','management','other') NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `status` enum('pending','approved','paid','rejected') NOT NULL DEFAULT 'pending',
  `expense_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `paid_date` date DEFAULT NULL,
  `property_id` bigint(20) unsigned DEFAULT NULL,
  `unit_id` bigint(20) unsigned DEFAULT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `maintenance_request_id` bigint(20) unsigned DEFAULT NULL,
  `requested_by` bigint(20) unsigned NOT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `payment_method` enum('cash','cheque','bank_transfer','credit_card','online') DEFAULT NULL,
  `receipt_number` varchar(255) DEFAULT NULL,
  `debit_account` varchar(255) DEFAULT NULL,
  `credit_account` varchar(255) DEFAULT NULL,
  `attachments` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attachments`)),
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `expenses_status_category_index` (`status`,`category`),
  KEY `expenses_property_id_status_index` (`property_id`,`status`),
  KEY `expenses_expense_date_status_index` (`expense_date`,`status`),
  KEY `expenses_requested_by_index` (`requested_by`),
  KEY `expenses_approved_by_index` (`approved_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expenses`
--

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `failed_jobs`
--

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `financial_audit_logs`
--

DROP TABLE IF EXISTS `financial_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `financial_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('invoice','expense','journal_entry','voucher') NOT NULL,
  `entity_id` bigint(20) unsigned NOT NULL,
  `action` enum('created','updated','deleted','posted','approved') NOT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `user_id` bigint(20) unsigned NOT NULL,
  `user_email` varchar(255) NOT NULL,
  `ip_address` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `financial_audit_logs_entity_type_entity_id_action_index` (`entity_type`,`entity_id`,`action`),
  KEY `financial_audit_logs_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `financial_audit_logs_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `financial_audit_logs`
--

LOCK TABLES `financial_audit_logs` WRITE;
/*!40000 ALTER TABLE `financial_audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `financial_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `financial_reports`
--

DROP TABLE IF EXISTS `financial_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `financial_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_type` enum('profit_loss','balance_sheet','cashflow','trial_balance') NOT NULL,
  `title` varchar(255) NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `generated_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `financial_reports_report_type_period_start_period_end_index` (`report_type`,`period_start`,`period_end`),
  KEY `financial_reports_generated_by_index` (`generated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `financial_reports`
--

LOCK TABLES `financial_reports` WRITE;
/*!40000 ALTER TABLE `financial_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `financial_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice_items`
--

DROP TABLE IF EXISTS `invoice_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `invoice_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint(20) unsigned NOT NULL,
  `description` text NOT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `unit_price` decimal(15,2) NOT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `discount_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `invoice_items_invoice_id_index` (`invoice_id`),
  CONSTRAINT `invoice_items_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice_items`
--

LOCK TABLES `invoice_items` WRITE;
/*!40000 ALTER TABLE `invoice_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoice_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoices`
--

DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `status` enum('draft','sent','paid','overdue','cancelled') NOT NULL DEFAULT 'draft',
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `paid_date` date DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `property_id` bigint(20) unsigned DEFAULT NULL,
  `unit_id` bigint(20) unsigned DEFAULT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `bill_to_name` varchar(255) NOT NULL,
  `bill_to_email` varchar(255) DEFAULT NULL,
  `bill_to_address` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `terms` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_invoice_number_unique` (`invoice_number`),
  KEY `invoices_status_due_date_index` (`status`,`due_date`),
  KEY `invoices_contract_id_status_index` (`contract_id`,`status`),
  KEY `invoices_tenant_id_status_index` (`tenant_id`,`status`),
  KEY `invoices_invoice_number_index` (`invoice_number`),
  KEY `invoices_issue_date_due_date_index` (`issue_date`,`due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoices`
--

LOCK TABLES `invoices` WRITE;
/*!40000 ALTER TABLE `invoices` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `journal_entries`
--

DROP TABLE IF EXISTS `journal_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journal_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `entry_number` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `entry_date` date NOT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `total_debit` decimal(15,2) NOT NULL,
  `total_credit` decimal(15,2) NOT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `expense_id` bigint(20) unsigned DEFAULT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `is_posted` tinyint(1) NOT NULL DEFAULT 0,
  `posted_date` timestamp NULL DEFAULT NULL,
  `posted_by` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `journal_entries_entry_number_unique` (`entry_number`),
  KEY `journal_entries_expense_id_foreign` (`expense_id`),
  KEY `journal_entries_entry_date_is_posted_index` (`entry_date`,`is_posted`),
  KEY `journal_entries_entry_number_index` (`entry_number`),
  KEY `journal_entries_invoice_id_expense_id_index` (`invoice_id`,`expense_id`),
  CONSTRAINT `journal_entries_expense_id_foreign` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `journal_entries_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `journal_entries`
--

LOCK TABLES `journal_entries` WRITE;
/*!40000 ALTER TABLE `journal_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `journal_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `journal_entry_lines`
--

DROP TABLE IF EXISTS `journal_entry_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journal_entry_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `journal_entry_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `account_code` varchar(255) NOT NULL,
  `account_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `debit_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `credit_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `journal_entry_lines_journal_entry_id_index` (`journal_entry_id`),
  KEY `journal_entry_lines_account_id_index` (`account_id`),
  CONSTRAINT `journal_entry_lines_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`),
  CONSTRAINT `journal_entry_lines_journal_entry_id_foreign` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `journal_entry_lines`
--

LOCK TABLES `journal_entry_lines` WRITE;
/*!40000 ALTER TABLE `journal_entry_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `journal_entry_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_vendors`
--

DROP TABLE IF EXISTS `maintenance_vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `maintenance_vendors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vendor_name` varchar(255) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(255) NOT NULL,
  `mobile` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `country` varchar(255) NOT NULL DEFAULT 'UAE',
  `trade_license` varchar(255) DEFAULT NULL,
  `tax_registration_number` varchar(255) DEFAULT NULL,
  `vendor_type` enum('individual','company') NOT NULL DEFAULT 'company',
  `services_offered` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`services_offered`)),
  `status` enum('active','inactive','blacklisted') NOT NULL DEFAULT 'active',
  `rating` decimal(3,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `bank_details` text DEFAULT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `emergency_contact` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `maintenance_vendors_vendor_name_index` (`vendor_name`),
  KEY `maintenance_vendors_status_index` (`status`),
  KEY `maintenance_vendors_phone_index` (`phone`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_vendors`
--

LOCK TABLES `maintenance_vendors` WRITE;
/*!40000 ALTER TABLE `maintenance_vendors` DISABLE KEYS */;
INSERT INTO `maintenance_vendors` VALUES (1,'Sharjah Mainetance company','Sharjah Mainetance company','contact@dubaihvac.ae','+971 4 567 8901',NULL,'Business Bay, Dubai',NULL,'UAE',NULL,NULL,'company','[\"plumbing\"]','active',0.00,NULL,NULL,'Mohammed Ali',NULL,'2025-10-10 13:44:08','2025-10-10 15:07:27',NULL);
/*!40000 ALTER TABLE `maintenance_vendors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2014_10_12_000000_create_users_table',1),(2,'2014_10_12_100000_create_password_reset_tokens_table',1),(3,'2019_08_19_000000_create_failed_jobs_table',1),(4,'2019_12_14_000001_create_personal_access_tokens_table',1),(5,'2024_10_04_000001_create_contracts_table',1),(6,'2024_10_04_000002_create_cheques_tables',1),(7,'2024_10_04_000003_create_finance_tables',1),(8,'2025_10_03_024839_create_contacts_table',1),(11,'2025_10_03_024930_create_bank_accounts_table',2),(12,'2025_10_03_102521_create_properties_table',2),(13,'2025_10_10_101024_add_role_fields_to_users_table',3),(14,'2025_10_10_120639_create_role_permissions_table',4),(15,'2025_10_07_185950_add_service_provider_to_contacts_type_enum',5),(16,'2025_10_04_002041_create_units_table',6),(17,'2025_10_06_000004_add_property_owner_to_contracts',7),(18,'2025_10_06_045715_fix_unit_id_type_in_cheques_table',8),(19,'2025_10_08_064203_add_status_transition_fields_to_cheques_table',9),(20,'2025_10_06_000005_add_receipt_column_to_cheques',10),(21,'2025_10_09_101325_create_maintenance_vendors_table',11),(22,'2025_10_09_130434_create_maintenance_request_comments_table',12);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_plans`
--

DROP TABLE IF EXISTS `payment_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_plans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('cash','one_cheque','three_cheques','four_cheques','six_cheques','twelve_cheques','custom') NOT NULL DEFAULT 'cash',
  `contract_id` bigint(20) unsigned NOT NULL,
  `contract_reference` varchar(255) DEFAULT NULL,
  `total_amount` decimal(15,2) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `number_of_cheques` int(11) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payment_plans_contract_id_type_index` (`contract_id`,`type`),
  KEY `payment_plans_contract_reference_index` (`contract_reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_plans`
--

LOCK TABLES `payment_plans` WRITE;
/*!40000 ALTER TABLE `payment_plans` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_vouchers`
--

DROP TABLE IF EXISTS `payment_vouchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_vouchers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `voucher_number` varchar(255) NOT NULL,
  `payment_date` date NOT NULL,
  `payment_method` enum('cash','cheque','bank_transfer','credit_card','online') NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payee_name` varchar(255) NOT NULL,
  `payee_account` varchar(255) DEFAULT NULL,
  `expense_id` bigint(20) unsigned DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `cheque_number` varchar(255) DEFAULT NULL,
  `transfer_reference` varchar(255) DEFAULT NULL,
  `approved_by` bigint(20) unsigned NOT NULL,
  `approval_date` date NOT NULL,
  `description` text NOT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_vouchers_voucher_number_unique` (`voucher_number`),
  KEY `payment_vouchers_invoice_id_foreign` (`invoice_id`),
  KEY `payment_vouchers_payment_date_payment_method_index` (`payment_date`,`payment_method`),
  KEY `payment_vouchers_voucher_number_index` (`voucher_number`),
  KEY `payment_vouchers_expense_id_invoice_id_index` (`expense_id`,`invoice_id`),
  CONSTRAINT `payment_vouchers_expense_id_foreign` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_vouchers_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_vouchers`
--

LOCK TABLES `payment_vouchers` WRITE;
/*!40000 ALTER TABLE `payment_vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_vouchers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personal_access_tokens`
--

DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personal_access_tokens`
--

LOCK TABLES `personal_access_tokens` WRITE;
/*!40000 ALTER TABLE `personal_access_tokens` DISABLE KEYS */;
INSERT INTO `personal_access_tokens` VALUES (6,'App\\Models\\User',7,'auth-token','8bcf83c7db3b9cc21ace9dd3210bb0736466bc66b939d957d4784ed525070d53','[\"*\"]','2025-10-10 10:30:38',NULL,'2025-10-10 10:21:16','2025-10-10 10:30:38'),(7,'App\\Models\\User',7,'auth-token','558e8212a05e4d834be43ad4720d60c10b29da4eb9ad2d785fcc2443ed59a6c6','[\"*\"]','2025-10-10 10:40:26',NULL,'2025-10-10 10:30:39','2025-10-10 10:40:26');
/*!40000 ALTER TABLE `personal_access_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `properties`
--

DROP TABLE IF EXISTS `properties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `properties` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `reference` varchar(255) NOT NULL,
  `type` enum('residential','commercial','industrial','land','mixed_use') NOT NULL,
  `building_name` varchar(255) DEFAULT NULL,
  `address` varchar(255) NOT NULL,
  `city` varchar(255) NOT NULL,
  `state` varchar(255) DEFAULT NULL,
  `postal_code` varchar(255) DEFAULT NULL,
  `country` varchar(255) NOT NULL,
  `plot_id` varchar(255) DEFAULT NULL,
  `basin_no` varchar(255) DEFAULT NULL,
  `total_area` decimal(12,2) DEFAULT NULL,
  `built_up_area` decimal(12,2) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `property_type_detail` varchar(255) DEFAULT NULL,
  `model` varchar(255) DEFAULT NULL,
  `year_built` int(11) DEFAULT NULL,
  `status` enum('available','fully_occupied','partially_occupied','under_maintenance','under_construction','for_sale') NOT NULL,
  `purchase_price` decimal(12,2) DEFAULT NULL,
  `market_value` decimal(12,2) DEFAULT NULL,
  `amenities` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`amenities`)),
  `owner_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `properties_reference_unique` (`reference`),
  KEY `properties_type_status_index` (`type`,`status`),
  KEY `properties_city_type_index` (`city`,`type`),
  KEY `properties_owner_id_status_index` (`owner_id`,`status`),
  KEY `properties_created_at_index` (`created_at`),
  KEY `properties_name_index` (`name`),
  KEY `properties_city_index` (`city`),
  KEY `properties_country_index` (`country`),
  KEY `properties_status_index` (`status`),
  KEY `properties_market_value_index` (`market_value`),
  KEY `properties_is_active_index` (`is_active`),
  CONSTRAINT `properties_owner_id_foreign` FOREIGN KEY (`owner_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `properties`
--

LOCK TABLES `properties` WRITE;
/*!40000 ALTER TABLE `properties` DISABLE KEYS */;
INSERT INTO `properties` VALUES (1,'Mirdif Tower','PROP-001','residential',NULL,'Dubai - ports saeed','Dubai',NULL,NULL,'UAE',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'available',NULL,NULL,'[]',1,1,'2025-10-10 11:22:40','2025-10-10 11:22:40',NULL),(2,'Garhood Tower','PROP-002','residential',NULL,'Dubai - ports saeed','Dubai',NULL,NULL,'UAE',NULL,NULL,NULL,NULL,NULL,NULL,'mixed',NULL,'available',NULL,NULL,'[\"Swimming Pool\"]',1,1,'2025-10-10 13:26:40','2025-10-10 13:26:40',NULL),(3,'Reyam','PROP-003','residential',NULL,'Sharjah - Mahatta','Sharjah',NULL,NULL,'UAE',NULL,NULL,NULL,NULL,NULL,NULL,'mixed',2003,'available',NULL,NULL,'[]',1,1,'2025-10-10 18:53:20','2025-10-10 18:53:20',NULL);
/*!40000 ALTER TABLE `properties` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receipt_vouchers`
--

DROP TABLE IF EXISTS `receipt_vouchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `receipt_vouchers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `voucher_number` varchar(255) NOT NULL,
  `receipt_date` date NOT NULL,
  `payment_method` enum('cash','cheque','bank_transfer','credit_card','online') NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payer_name` varchar(255) NOT NULL,
  `payer_account` varchar(255) DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `cheque_number` varchar(255) DEFAULT NULL,
  `transfer_reference` varchar(255) DEFAULT NULL,
  `description` text NOT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipt_vouchers_voucher_number_unique` (`voucher_number`),
  KEY `receipt_vouchers_receipt_date_payment_method_index` (`receipt_date`,`payment_method`),
  KEY `receipt_vouchers_voucher_number_index` (`voucher_number`),
  KEY `receipt_vouchers_invoice_id_contract_id_tenant_id_index` (`invoice_id`,`contract_id`,`tenant_id`),
  CONSTRAINT `receipt_vouchers_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receipt_vouchers`
--

LOCK TABLES `receipt_vouchers` WRITE;
/*!40000 ALTER TABLE `receipt_vouchers` DISABLE KEYS */;
/*!40000 ALTER TABLE `receipt_vouchers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `role` enum('manager','property_executive','accountant','maintenance','technician') NOT NULL,
  `permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`permissions`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permissions_role_unique` (`role`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES (1,'manager','[\"dashboard\",\"properties\",\"contacts\",\"rentals\",\"cheques\",\"finance\",\"maintenance\",\"assets\",\"legal-cases\",\"human-resources\",\"leads\",\"alerts\",\"administration\",\"sales\",\"reports\",\"settings\"]','2025-10-10 08:40:13','2025-10-10 08:40:13'),(2,'property_executive','[\"dashboard\",\"properties\",\"contacts\",\"rentals\",\"maintenance\",\"assets\",\"leads\",\"reports\",\"settings\"]','2025-10-10 08:40:13','2025-10-10 08:40:13'),(3,'accountant','[\"dashboard\",\"cheques\",\"finance\",\"reports\",\"settings\"]','2025-10-10 08:40:13','2025-10-10 08:40:13'),(4,'maintenance','[\"dashboard\",\"properties\",\"maintenance\",\"assets\",\"settings\"]','2025-10-10 08:40:13','2025-10-10 08:40:13'),(5,'technician','[\"maintenance\"]','2025-10-10 08:40:13','2025-10-10 09:27:25');
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `security_deposits`
--

DROP TABLE IF EXISTS `security_deposits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `security_deposits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` bigint(20) unsigned NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `status` enum('held','refunded','forfeited') NOT NULL DEFAULT 'held',
  `received_date` date NOT NULL,
  `refund_date` date DEFAULT NULL,
  `deduction_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `deduction_reason` text DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `account_number` varchar(255) DEFAULT NULL,
  `cheque_number` varchar(255) DEFAULT NULL,
  `refund_amount` decimal(15,2) DEFAULT NULL,
  `refund_method` enum('cash','cheque','bank_transfer','credit_card','online') DEFAULT NULL,
  `refund_reference` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `security_deposits_contract_id_status_index` (`contract_id`,`status`),
  KEY `security_deposits_status_received_date_index` (`status`,`received_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `security_deposits`
--

LOCK TABLES `security_deposits` WRITE;
/*!40000 ALTER TABLE `security_deposits` DISABLE KEYS */;
/*!40000 ALTER TABLE `security_deposits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `units`
--

DROP TABLE IF EXISTS `units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `units` (
  `id` char(36) NOT NULL,
  `property_id` bigint(20) unsigned NOT NULL,
  `unit_number` varchar(255) NOT NULL,
  `type` enum('flat','villa','shop','retail','office','land','warehouse','studio') NOT NULL,
  `status` enum('vacant','occupied','reserved','under_maintenance','sold','for_rent','for_sale') NOT NULL DEFAULT 'vacant',
  `area` decimal(8,2) DEFAULT NULL,
  `bedrooms` int(11) DEFAULT NULL,
  `bathrooms` int(11) DEFAULT NULL,
  `floor` int(11) DEFAULT NULL,
  `is_furnished` tinyint(1) NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `amenities` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`amenities`)),
  `rent_amount` decimal(12,2) DEFAULT NULL,
  `sale_price` decimal(12,2) DEFAULT NULL,
  `service_charge` decimal(8,2) DEFAULT NULL,
  `primary_image_url` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(255) DEFAULT NULL,
  `updated_by` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `units_property_id_unit_number_unique` (`property_id`,`unit_number`),
  KEY `units_property_id_unit_number_index` (`property_id`,`unit_number`),
  KEY `units_property_id_status_index` (`property_id`,`status`),
  KEY `units_property_id_type_index` (`property_id`,`type`),
  KEY `units_status_index` (`status`),
  KEY `units_type_index` (`type`),
  CONSTRAINT `units_property_id_foreign` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `units`
--

LOCK TABLES `units` WRITE;
/*!40000 ALTER TABLE `units` DISABLE KEYS */;
INSERT INTO `units` VALUES ('a014c415-1a7b-47cc-9c76-d43d4a0c9590',1,'101','flat','vacant',NULL,2,2,1,0,NULL,'[]',50000.00,NULL,NULL,NULL,1,'system','system','2025-10-10 11:34:55','2025-10-10 14:33:33',NULL),('a0150320-ae9b-44ca-9f71-dcf6744e1f2e',1,'102','flat','vacant',NULL,2,2,1,0,NULL,'[]',30000.00,NULL,NULL,NULL,1,'system','system','2025-10-10 14:31:12','2025-10-10 14:33:47',NULL),('a015034f-4cda-4d1f-a418-4782a624c164',1,'103','flat','vacant',NULL,2,2,0,0,NULL,'[]',35000.00,NULL,NULL,NULL,1,'system','system','2025-10-10 14:31:42','2025-10-10 14:33:54',NULL),('a0151134-9b72-463f-9af5-7e4d7f9388e7',2,'101','flat','vacant',NULL,2,2,1,0,NULL,'[]',35000.00,NULL,NULL,NULL,1,'system',NULL,'2025-10-10 15:10:34','2025-10-10 15:10:34',NULL);
/*!40000 ALTER TABLE `units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `role` enum('super_admin','manager','property_executive','accountant','maintenance','technician') NOT NULL DEFAULT 'technician',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_created_by_foreign` (`created_by`),
  CONSTRAINT `users_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'John Manager','manager@pms.com','+971501234567','Dubai, UAE','manager',1,NULL,'$2y$10$7lxXjMt0qNaTonlFwK/1ZeLRVUIoDVoBNcKPSSHBBVh6IVUICk6Eu',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(2,'Emily Executive','executive@pms.com','+971501112222','Dubai Marina, UAE','property_executive',1,NULL,'$2y$10$tPZj.TDr9K9oTv0iyHKoiOJBlwu6dJTQnJwzCxNL0jgHfukZWSSaq',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(3,'Sarah Accountant','accountant@pms.com','+971502345678','Abu Dhabi, UAE','accountant',1,NULL,'$2y$10$K5qAjnVVnOefJ/NcguPSZ.9cJ8TIB/02YjMxv/OyS6VX08q2Oohru',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(4,'Mike Maintenance','maintenance@pms.com','+971503456789','Sharjah, UAE','maintenance',1,NULL,'$2y$10$YTVzUdUQErNCMK.db0zVEu2OIXXzZAQV4Ll0dY.8/FhL4ZpCOPve6',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(5,'Tom Technician','technician@pms.com','+971504567890','Ajman, UAE','technician',1,NULL,'$2y$10$mEi.5G1lRAesChcIwhPW8OewUSOwo56FG9bNKPbMvb.E7.IjX.8Gq',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(6,'Inactive User','inactive@pms.com','+971505678901','Dubai, UAE','technician',0,NULL,'$2y$10$50PE9mtQmJaD9MyHi2KsaeVcf4O4DaB8yQtyQa6Pu1ogC8P1MOj/y',NULL,NULL,'2025-10-10 08:40:25','2025-10-10 08:40:25',NULL),(7,'Super Admin','admin@pms.com','+971500000000','Dubai, UAE','super_admin',1,NULL,'$2y$10$OmKKzRioNCA2aECQhTHfG.GzKh1DbuLHbj0RbEXfJFG/4bfLXbox.',NULL,NULL,'2025-10-10 09:21:28','2025-10-10 09:21:28',NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'property_management'
--

--
-- Dumping routines for database 'property_management'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2025-10-11 14:10:11
