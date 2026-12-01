-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 01, 2026 at 05:43 AM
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
-- Database: `auto pro`
--

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE IF NOT EXISTS `bookings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `service_id` bigint(20) UNSIGNED NOT NULL,
  `customer_name` varchar(120) NOT NULL,
  `customer_email` varchar(190) NOT NULL,
  `customer_phone` varchar(40) NOT NULL,
  `booking_date` date NOT NULL,
  `vehicle` varchar(160) NOT NULL DEFAULT '',
  `message` text NOT NULL,
  `status` enum('pending','confirmed','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `admin_note` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_bookings_user_date` (`user_id`,`booking_date`),
  KEY `idx_bookings_status_date` (`status`,`booking_date`),
  KEY `fk_bookings_service` (`service_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE IF NOT EXISTS `services` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `description` varchar(500) NOT NULL DEFAULT '',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `services`
--

INSERT IGNORE INTO `services` (`id`, `name`, `description`, `active`, `created_at`) VALUES
(1, 'Riparime mekanike', 'Kontroll dhe riparim profesional i motorit dhe pjesëve mekanike.', 1, '2026-11-04 10:24:20'),
(2, 'Diagnostikim OBD', 'Identifikim i saktë i problemeve me pajisje diagnostikuese.', 1, '2026-11-04 10:24:20'),
(3, 'Vaj dhe filtra', 'Ndërrim i vajit dhe filtrave për mirëmbajtje të rregullt.', 1, '2026-11-04 10:24:20'),
(4, 'Sistemi i frenave', 'Kontroll dhe servis i frenave për siguri në rrugë.', 1, '2026-11-04 10:24:20'),
(5, 'Goma dhe balancim', 'Montim gomash, balancim dhe kontroll i rrotave.', 1, '2026-11-04 10:24:20'),
(6, 'Klimatizimi', 'Kontroll dhe mirëmbajtje e sistemit të klimatizimit.', 1, '2026-11-04 10:24:20'),
(7, 'Kontroll i përgjithshëm', 'Kontroll i përgjithshëm i gjendjes së veturës.', 1, '2026-11-04 10:24:20'),
(8, 'Tjetër', 'Shërbim tjetër i kërkuar nga klienti.', 1, '2026-11-04 10:24:20');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE IF NOT EXISTS `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('client','admin','mechanic') NOT NULL DEFAULT 'client',
  `vehicle_id` bigint(20) UNSIGNED DEFAULT NULL,
  `vehicle_plate` varchar(30) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_users_vehicle_plate` (`vehicle_plate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Combined InfinityFree tables for tasks and pricing
--

CREATE TABLE IF NOT EXISTS `service_tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_plate` varchar(30) DEFAULT NULL,
  `vehicle_description` varchar(160) NOT NULL DEFAULT '',
  `customer_user_id` bigint(20) unsigned DEFAULT NULL,
  `booking_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `status` enum('TODO','IN_PROGRESS','DONE') DEFAULT 'TODO',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_service_tasks_booking` (`booking_id`),
  KEY `idx_service_tasks_customer` (`customer_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `service_tasks` (`id`, `vehicle_id`, `assigned_to`, `title`, `status`, `created_at`) VALUES
  (1,101,3,'BMW 320d - Ndërrim frenash','TODO','2026-11-03 23:54:57'),
  (2,102,4,'Audi A4 - Diagnostikim OBD','IN_PROGRESS','2026-11-03 23:58:54'),
  (3,103,3,'VW Golf 7 - Ndërrim vaj dhe filtra','DONE','2026-11-04 00:02:19'),
  (4,104,4,'Mercedes C220 - Shërbim klimatizimi','TODO','2026-11-04 00:02:23'),
  (5,105,3,'Toyota Corolla - Kontroll pezullimi','IN_PROGRESS','2026-11-04 09:08:09'),
  (6,106,4,'Skoda Octavia - Kalibrim asistimi','DONE','2026-11-04 09:08:13'),
  (7,107,3,'Ford Focus - Kontroll i përgjithshëm','TODO','2026-11-04 10:14:26');

CREATE TABLE IF NOT EXISTS `service_catalog` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_name` varchar(150) NOT NULL,
  `default_price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_service_catalog_name` (`service_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `service_catalog` (`service_name`, `default_price`) VALUES
  ('Ndërrimi i 4 gomave + Balancimi',20.00),
  ('Vetëm Balancimi i gomave (4 copë)',10.00),
  ('Ndërrim vaji dhe filtra (Punë dore + Vaj)',55.00),
  ('Ndërrim diskave dhe pllakave të frenave',85.00),
  ('Diagnostikë kompjuterike (OBD2)',15.00),
  ('Regjistrim/Gjeometri e rrotave (Optika)',25.00),
  ('Mbushje e klimës (Freon R134a)',30.00);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
